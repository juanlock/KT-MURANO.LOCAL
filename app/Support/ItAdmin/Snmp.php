<?php

namespace App\Support\ItAdmin;

use RuntimeException;

/**
 * IT Admin -> Monitoring (2026-12-20, ported from HTD-IT): a minimal READ-ONLY SNMP v1 / v2c client in plain PHP (no php_snmp extension on the servers): GET and GETNEXT (walk)
 * over UDP 161. Only reads — never SET. Values come back as PHP strings / ints.
 */
class Snmp
{
    public function __construct(private string $host, private string $community, private int $version = 1, private float $timeout = 2.0, private int $retries = 1)
    {
    }

    /** One OID → its value (null = noSuchObject / noSuchInstance). */
    public function get(string $oid)
    {
        [, $value] = $this->request(0xA0, $oid);

        return $value;
    }

    /** Every [oid => value] under $base (GETNEXT until it leaves the subtree; at most $max rows). */
    public function walk(string $base, int $max = 200): array
    {
        $base = trim($base, '.');
        $out = [];
        $oid = $base;
        for ($i = 0; $i < $max; $i++) {
            [$next, $value, $type] = $this->request(0xA1, $oid);
            if ($next === null || $type === 0x82 || !str_starts_with($next . '.', $base . '.') || $next === $oid) {
                break;
            }
            $out[$next] = $value;
            $oid = $next;
        }

        return $out;
    }

    // ----------------------------------------------------------------- protocol

    private function request(int $pdu, string $oid): array
    {
        $id = random_int(1, 0x7FFFFFFF);
        $varbind = self::tlv(0x30, self::tlv(0x30, self::oid($oid) . "\x05\x00"));
        $body = self::int($id) . self::int(0) . self::int(0) . $varbind;
        $msg = self::tlv(0x30, self::int($this->version === 2 ? 1 : 0) . self::tlv(0x04, $this->community) . self::tlv($pdu, $body));

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client('udp://' . $this->host . ':161', $errno, $errstr, $this->timeout);
        if (!$sock) {
            throw new RuntimeException('SNMP: cannot open UDP to ' . $this->host . ' (' . $errstr . ')');
        }
        $sec = (int) floor($this->timeout);
        stream_set_timeout($sock, $sec, (int) (($this->timeout - $sec) * 1e6));
        try {
            for ($try = 0; $try <= $this->retries; $try++) {
                @fwrite($sock, $msg);
                $resp = @fread($sock, 65535);
                if ($resp === false || $resp === '') {
                    continue;
                }
                $r = $this->parseResponse($resp, $id);
                if ($r !== null) {
                    return $r;
                }
            }
        } finally {
            fclose($sock);
        }

        throw new RuntimeException('SNMP: no answer from ' . $this->host . ' (community or access list?)');
    }

    private function parseResponse(string $data, int $id): ?array
    {
        $pos = 0;
        $msg = self::read($data, $pos);                // SEQUENCE
        if ($msg[0] !== 0x30) return null;
        $p = 0;
        self::read($msg[1], $p);                       // version
        self::read($msg[1], $p);                       // community
        $pdu = self::read($msg[1], $p);                // GetResponse
        if ($pdu[0] !== 0xA2) return null;
        $q = 0;
        $rid = self::decodeInt(self::read($pdu[1], $q)[1]);
        if ($rid !== $id) return null;
        $err = self::decodeInt(self::read($pdu[1], $q)[1]);
        self::read($pdu[1], $q);                       // error index
        $list = self::read($pdu[1], $q);
        if ($err === 2) {                              // noSuchName (v1) = end of the table / no such OID
            return [null, null, 0x82];
        }
        if ($err !== 0) {
            throw new RuntimeException('SNMP error ' . $err . ' from ' . $this->host);
        }
        $v = 0;
        $vb = self::read($list[1], $v);
        $w = 0;
        $oidT = self::read($vb[1], $w);
        $valT = self::read($vb[1], $w);

        return [self::decodeOid($oidT[1]), self::value($valT[0], $valT[1]), $valT[0]];
    }

    private static function value(int $type, string $raw)
    {
        return match ($type) {
            0x02 => self::decodeInt($raw),
            0x04 => rtrim($raw, "\0"),
            0x06 => self::decodeOid($raw),
            0x40 => implode('.', array_map('ord', str_split($raw))),
            0x41, 0x42, 0x43, 0x46 => self::decodeUint($raw),
            0x05, 0x80, 0x81, 0x82 => null,
            default => $raw,
        };
    }

    // ----------------------------------------------------------------- BER

    private static function tlv(int $tag, string $content): string
    {
        $n = strlen($content);
        if ($n < 0x80) {
            $len = chr($n);
        } else {
            $bytes = ltrim(pack('N', $n), "\0");
            $len = chr(0x80 | strlen($bytes)) . $bytes;
        }

        return chr($tag) . $len . $content;
    }

    private static function int(int $v): string
    {
        $bytes = '';
        do {
            $bytes = chr($v & 0xFF) . $bytes;
            $v >>= 8;
        } while ($v > 0 && $v !== -1);
        if (ord($bytes[0]) & 0x80) {
            $bytes = "\0" . $bytes;                    // keep it positive
        }

        return self::tlv(0x02, $bytes);
    }

    private static function oid(string $oid): string
    {
        $parts = array_map('intval', explode('.', trim($oid, '.')));
        $out = chr(40 * ($parts[0] ?? 1) + ($parts[1] ?? 3));
        foreach (array_slice($parts, 2) as $n) {
            $enc = chr($n & 0x7F);
            $n >>= 7;
            while ($n > 0) {
                $enc = chr(0x80 | ($n & 0x7F)) . $enc;
                $n >>= 7;
            }
            $out .= $enc;
        }

        return self::tlv(0x06, $out);
    }

    /** [tag, content] at $pos, moving $pos past it. */
    private static function read(string $data, int &$pos): array
    {
        if ($pos + 2 > strlen($data)) {
            throw new RuntimeException('SNMP: truncated answer');
        }
        $tag = ord($data[$pos++]);
        $len = ord($data[$pos++]);
        if ($len & 0x80) {
            $n = $len & 0x7F;
            $len = 0;
            for ($i = 0; $i < $n; $i++) {
                $len = ($len << 8) | ord($data[$pos++]);
            }
        }
        $content = substr($data, $pos, $len);
        $pos += $len;

        return [$tag, $content];
    }

    private static function decodeInt(string $raw): int
    {
        if ($raw === '') return 0;
        $v = ord($raw[0]) & 0x80 ? -1 : 0;
        foreach (str_split($raw) as $b) {
            $v = ($v << 8) | ord($b);
        }

        return $v;
    }

    private static function decodeUint(string $raw): int
    {
        $v = 0;
        foreach (str_split($raw) as $b) {
            $v = ($v << 8) | ord($b);
        }

        return $v;
    }

    private static function decodeOid(string $raw): string
    {
        if ($raw === '') return '';
        $first = ord($raw[0]);
        $parts = [intdiv($first, 40), $first % 40];
        $n = 0;
        for ($i = 1, $len = strlen($raw); $i < $len; $i++) {
            $b = ord($raw[$i]);
            $n = ($n << 7) | ($b & 0x7F);
            if (!($b & 0x80)) {
                $parts[] = $n;
                $n = 0;
            }
        }

        return implode('.', $parts);
    }
}
