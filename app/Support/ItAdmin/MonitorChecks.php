<?php

namespace App\Support\ItAdmin;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * IT Admin -> Monitoring (2026-12-20, ported from HTD-IT's App\Support\Monitor\Checks): the SNMP / NSClient / SSH checks
 * and the parallel server ping, done by this app (no Nagios plugins): each returns ['state' => OK | WARNING | CRITICAL |
 * UNKNOWN, 'output' => text]; Monitor::runServer turns it into Murano's [state 0-3, ms, output]. All READ ONLY -- ping, a TCP
 * read, SNMP GET / GETNEXT, an NSClient query. Secrets never come from a column in clear: the caller puts the decrypted
 * SNMP community ($p['community']) and NSClient password ($p['password']) in $p (check's own secret, else the company's
 * Monitoring settings).
 */
class MonitorChecks
{
    /** Per-run cache: address:port that refused / timed out (the host's other checks fail at once instead of waiting again). */
    private static array $dead = [];

    /** A generic SNMP GET of one OID: numeric thresholds (w / c, "reversed" when w > c) or an expected text. */
    public static function snmpGet(string $address, array $p): array
    {
        $oid = trim((string) ($p['oid'] ?? ''), '. ');
        if ($oid === '' || ! preg_match('/^[\d.]+$/', $oid)) {
            return ['state' => 'UNKNOWN', 'output' => 'SNMP: no valid OID'];
        }
        try {
            $v = self::snmp($p['address'] ?? $address, $p)->get($oid);
        } catch (Throwable $e) {
            return ['state' => 'CRITICAL', 'output' => 'SNMP CRITICAL - ' . $e->getMessage()];
        }
        if ($v === null) {
            return ['state' => 'UNKNOWN', 'output' => "SNMP UNKNOWN - no such object $oid"];
        }
        $label = trim((string) ($p['label'] ?? '')) ?: $oid;
        $text = is_string($v) ? trim($v) : (string) $v;
        $expect = trim((string) ($p['expect'] ?? ''));
        if ($expect !== '') {
            return stripos($text, $expect) !== false ? ['state' => 'OK', 'output' => "SNMP OK - $label = $text"]
                : ['state' => 'CRITICAL', 'output' => "SNMP CRITICAL - $label = $text (expected \"$expect\")"];
        }
        $w = isset($p['w']) && $p['w'] !== '' ? (float) $p['w'] : null;
        $c = isset($p['c']) && $p['c'] !== '' ? (float) $p['c'] : null;
        $st = 'OK';
        if (is_numeric($text) && ($w !== null || $c !== null)) {
            $n = (float) $text;
            if ($w !== null && $c !== null && $w > $c) {
                $st = $n <= $c ? 'CRITICAL' : ($n <= $w ? 'WARNING' : 'OK');
            } else {
                $st = $c !== null && $n >= $c ? 'CRITICAL' : ($w !== null && $n >= $w ? 'WARNING' : 'OK');
            }
        }

        return ['state' => $st, 'output' => "SNMP $st - $label = $text"];
    }

    public static function reset(): void
    {
        self::$dead = [];
    }

    // =============================================================== PING (in parallel)

    /**
     * Pings every address at once (Windows `ping -n`, Linux `ping -c`): [address => ['loss' => %, 'rta' => ms|null, 'error' => text|null]].
     * Windows counts "Destination host unreachable" as a reply, so only lines with a time are counted.
     */
    public static function pingMany(array $addresses, int $packets = 5, int $parallel = 40): array
    {
        $win = PHP_OS_FAMILY === 'Windows';
        $out = [];
        foreach (array_chunk(array_values(array_unique($addresses)), $parallel) as $chunk) {
            $procs = [];
            foreach ($chunk as $addr) {
                if (!preg_match('/^[A-Za-z0-9.\-:]+$/', $addr)) {
                    $out[$addr] = ['loss' => 100, 'rta' => null, 'error' => 'invalid address'];
                    continue;
                }
                $cmd = $win ? ['ping', '-n', (string) $packets, '-w', '1000', $addr] : ['ping', '-c', (string) $packets, '-W', '1', $addr];
                $p = new Process($cmd);
                $p->setTimeout($packets * 2 + 10);
                $p->start();
                $procs[$addr] = $p;
            }
            foreach ($procs as $addr => $p) {
                try {
                    $p->wait();
                } catch (Throwable $e) {
                    $out[$addr] = ['loss' => 100, 'rta' => null, 'error' => 'ping timed out'];
                    continue;
                }
                $text = $p->getOutput() . $p->getErrorOutput();
                preg_match_all('/time[=<]\s*([\d.]+)\s*ms/i', $text, $m);
                $times = array_map('floatval', $m[1]);
                $got = min(count($times), $packets);
                $error = null;
                if (!$got && preg_match('/could not find host|unknown host|Name or service not known|not known/i', $text)) {
                    $error = 'cannot resolve ' . $addr;
                }
                $out[$addr] = ['loss' => (int) round(($packets - $got) / $packets * 100), 'rta' => $got ? round(array_sum($times) / $got, 2) : null, 'error' => $error];
            }
        }

        return $out;
    }

    /** A ping answer against thresholds (Nagios check_ping: CRITICAL first, then WARNING). */
    public static function evalPing(?array $r, array $p): array
    {
        if (!$r) {
            return ['state' => 'UNKNOWN', 'output' => 'PING UNKNOWN - not pinged'];
        }
        if (!empty($r['error'])) {
            return ['state' => 'CRITICAL', 'output' => 'PING CRITICAL - ' . $r['error']];
        }
        $rta = $r['rta'];
        $loss = $r['loss'];
        $state = 'OK';
        if ($loss >= (float) $p['critLoss'] || ($rta !== null && $rta >= (float) $p['critRta'])) {
            $state = 'CRITICAL';
        } elseif ($loss >= (float) $p['warnLoss'] || ($rta !== null && $rta >= (float) $p['warnRta'])) {
            $state = 'WARNING';
        }

        return ['state' => $state, 'output' => 'PING ' . $state . ' - Packet loss = ' . $loss . '%' . ($rta !== null ? ', RTA = ' . number_format($rta, 2) . ' ms' : '')];
    }

    // =============================================================== NSClient (check_nt)

    private const NT_CODES = ['CLIENTVERSION' => 1, 'CPULOAD' => 2, 'UPTIME' => 3, 'USEDDISKSPACE' => 4, 'SERVICESTATE' => 5, 'PROCSTATE' => 6, 'MEMUSE' => 7, 'FILEAGE' => 9];

    public static function nt(string $address, array $p): array
    {
        $var = strtoupper((string) ($p['variable'] ?? ''));
        if (!isset(self::NT_CODES[$var])) {
            return ['state' => 'UNKNOWN', 'output' => 'NSClient: unknown variable ' . $var];
        }
        $pass = isset($p['password']) && $p['password'] !== '' ? (string) $p['password'] : null;
        if ($pass === null) {
            return ['state' => 'UNKNOWN', 'output' => 'NSClient password missing (Monitoring -> Setup -> Settings, or the check\'s own secret)'];
        }
        $port = (int) ($p['port'] ?? 12489);
        $l = (string) ($p['l'] ?? '');
        $w = isset($p['w']) && $p['w'] !== '' ? (float) $p['w'] : null;
        $c = isset($p['c']) && $p['c'] !== '' ? (float) $p['c'] : null;
        $show = strcasecmp((string) ($p['d'] ?? ''), 'SHOWALL') === 0 ? 'ShowAll' : 'ShowFail';
        $code = self::NT_CODES[$var];

        try {
            switch ($var) {
                case 'CLIENTVERSION':
                    return ['state' => 'OK', 'output' => trim(self::ntAsk($address, $port, "$pass&1"))];

                case 'CPULOAD': // l = minutes,warn,crit[,minutes,warn,crit…]
                    $parts = array_map('trim', explode(',', $l ?: '5,80,90'));
                    $state = 'OK';
                    $texts = [];
                    for ($i = 0; isset($parts[$i]) && $parts[$i] !== ''; $i += 3) {
                        $min = (int) $parts[$i];
                        $load = (float) self::ntAsk($address, $port, "$pass&2&$min");
                        $cw = isset($parts[$i + 1]) ? (float) $parts[$i + 1] : null;
                        $cc = isset($parts[$i + 2]) ? (float) $parts[$i + 2] : null;
                        $st = $cc !== null && $load >= $cc ? 'CRITICAL' : ($cw !== null && $load >= $cw ? 'WARNING' : 'OK');
                        $state = self::worst($state, $st);
                        $texts[] = $min . ' min average: ' . round($load) . '%';
                    }

                    return ['state' => $state, 'output' => 'CPU Load ' . implode(', ', $texts)];

                case 'UPTIME':
                    $sec = (int) self::ntAsk($address, $port, "$pass&3");
                    $min = intdiv($sec, 60);
                    $st = $c !== null && $min <= $c ? 'CRITICAL' : ($w !== null && $min <= $w ? 'WARNING' : 'OK');

                    return ['state' => $st, 'output' => sprintf('System Uptime - %d day(s) %d hour(s) %d minute(s)', intdiv($sec, 86400), intdiv($sec % 86400, 3600), intdiv($sec % 3600, 60))];

                case 'USEDDISKSPACE':
                    $drive = strtoupper(substr($l ?: 'C', 0, 1));
                    [$free, $total] = array_map('floatval', explode('&', self::ntAsk($address, $port, "$pass&4&$drive")) + [1 => 0]);
                    if ($total <= 0) {
                        return ['state' => 'UNKNOWN', 'output' => "Drive $drive: not found"];
                    }
                    $usedPct = ($total - $free) / $total * 100;
                    $st = $c !== null && $usedPct >= $c ? 'CRITICAL' : ($w !== null && $usedPct >= $w ? 'WARNING' : 'OK');
                    $gb = fn ($b) => number_format($b / 1073741824, 2);

                    return ['state' => $st, 'output' => sprintf('%s:\ - total: %s Gb - used: %s Gb (%d%%) - free %s Gb (%d%%)', $drive, $gb($total), $gb($total - $free), round($usedPct), $gb($free), round(100 - $usedPct))];

                case 'MEMUSE':
                    [$limit, $used] = array_map('floatval', explode('&', self::ntAsk($address, $port, "$pass&7")) + [1 => 0]);
                    if ($limit <= 0) {
                        return ['state' => 'UNKNOWN', 'output' => 'Memory: no answer'];
                    }
                    $pct = $used / $limit * 100;
                    $st = $c !== null && $pct >= $c ? 'CRITICAL' : ($w !== null && $pct >= $w ? 'WARNING' : 'OK');
                    $mb = fn ($b) => number_format($b / 1048576, 2);

                    return ['state' => $st, 'output' => sprintf('Memory usage: total:%s MB - used: %s MB (%d%%) - free: %s MB (%d%%)', $mb($limit), $mb($used), round($pct), $mb($limit - $used), round(100 - $pct))];

                case 'PROCSTATE':
                case 'SERVICESTATE':
                    $ans = self::ntAsk($address, $port, "$pass&$code&$show&$l");
                    [$rc, $text] = explode('&', $ans, 2) + [1 => ''];

                    return ['state' => [0 => 'OK', 1 => 'WARNING', 2 => 'CRITICAL'][(int) $rc] ?? 'UNKNOWN', 'output' => trim($text) ?: trim($ans)];

                case 'FILEAGE':
                    $ans = self::ntAsk($address, $port, "$pass&9&" . trim($l, '"'));
                    [$age, $text] = explode('&', $ans, 2) + [1 => ''];
                    $age = (int) $age;
                    if ($w !== null && $c !== null && $w > $c) { // reversed thresholds (younger = worse)
                        $st = $age <= $c ? 'CRITICAL' : ($age <= $w ? 'WARNING' : 'OK');
                    } else {
                        $st = $c !== null && $age >= $c ? 'CRITICAL' : ($w !== null && $age >= $w ? 'WARNING' : 'OK');
                    }

                    return ['state' => $st, 'output' => trim($text) ?: "File age: $age minutes"];
            }
        } catch (Throwable $e) {
            return ['state' => 'CRITICAL', 'output' => 'NSClient: ' . $e->getMessage()];
        }

        return ['state' => 'UNKNOWN', 'output' => 'NSClient: nothing done'];
    }

    private static function ntAsk(string $address, int $port, string $request): string
    {
        $ans = self::tcpAsk($address, $port, $request, 3.0, 6.0);
        $ans = trim($ans);
        if ($ans === '') {
            throw new \RuntimeException('empty answer (is ' . gethostname() . ' allowed in the server\'s NSClient allowed hosts?)');
        }
        if (stripos($ans, 'ERROR') === 0) {
            throw new \RuntimeException(mb_strimwidth($ans, 0, 160, '…'));
        }

        return $ans;
    }

    // =============================================================== Printer (check_hpjd) — Printer-MIB by SNMP

    private const PRINTER_ERRORS = [
        0 => [0x80 => 'Low paper', 0x40 => 'No paper', 0x20 => 'Low toner', 0x10 => 'No toner', 0x08 => 'Door open', 0x04 => 'Paper jam', 0x02 => 'Offline', 0x01 => 'Service requested'],
        1 => [0x80 => 'Input tray missing', 0x40 => 'Output tray missing', 0x20 => 'Supply missing', 0x10 => 'Output near full', 0x08 => 'Output full', 0x04 => 'Input tray empty', 0x02 => 'Maintenance overdue'],
    ];

    /** check_hpjd's HP OIDs (1.3.6.1.4.1.11.2.3.9.1.1.2.N.0) → problem name; line status / paper status / intervention included. */
    private const HPJD = [1 => 'Offline', 2 => 'Paper problem', 3 => 'Intervention required', 6 => 'Peripheral error', 8 => 'Paper jam',
        9 => 'Out of paper', 10 => 'Toner low', 11 => 'Data too slow (page punt)', 12 => 'Out of memory', 17 => 'Door open', 19 => 'Output tray full'];

    public static function printer(string $address, array $p): array
    {
        // 1 · HP's own status OIDs — exactly what Nagios' check_hpjd reads (0 = fine, 1 = the problem)
        try {
            $snmp = self::snmp($p['address'] ?? $address, $p);
            $hp = [];
            foreach (self::HPJD as $n => $label) {
                $hp[$label] = $snmp->get('1.3.6.1.4.1.11.2.3.9.1.1.2.' . $n . '.0');
            }
            if (array_filter($hp, fn ($v) => $v !== null)) {
                $display = trim((string) $snmp->get('1.3.6.1.4.1.11.2.3.9.1.1.3.0'));
                $found = array_keys(array_filter($hp, fn ($v) => (int) $v === 1));
                $tail = $display !== '' ? ' ("' . $display . '")' : '';

                return $found ? ['state' => 'WARNING', 'output' => implode(', ', $found) . $tail] : ['state' => 'OK', 'output' => 'Printer ok' . $tail];
            }
        } catch (Throwable $e) {
            return ['state' => 'CRITICAL', 'output' => 'Printer does not answer SNMP: ' . $e->getMessage()];
        }
        // 2 · not an HP: the standard Printer-MIB
        try {
            $errors = array_values($snmp->walk('1.3.6.1.2.1.25.3.5.1.2', 4))[0] ?? null;   // hrPrinterDetectedErrorState
            $status = array_values($snmp->walk('1.3.6.1.2.1.25.3.5.1.1', 4))[0] ?? null;   // hrPrinterStatus
            $display = trim((string) (array_values($snmp->walk('1.3.6.1.2.1.43.16.5.1.2', 4))[0] ?? ''));
        } catch (Throwable $e) {
            return ['state' => 'CRITICAL', 'output' => 'Printer does not answer SNMP: ' . $e->getMessage()];
        }
        if ($errors === null && $status === null) {
            return ['state' => 'UNKNOWN', 'output' => 'Printer: no Printer-MIB data' . ($display !== '' ? ' ("' . $display . '")' : '')];
        }
        $found = [];
        foreach (self::PRINTER_ERRORS as $byte => $bits) {
            $b = isset($errors[$byte]) ? ord($errors[$byte]) : 0;
            foreach ($bits as $mask => $label) {
                if ($b & $mask) $found[] = $label;
            }
        }
        $statusText = [1 => 'other', 2 => 'unknown', 3 => 'idle', 4 => 'printing', 5 => 'warming up'][(int) $status] ?? null;
        $tail = $display !== '' ? ' ("' . $display . '")' : ($statusText ? ' (' . $statusText . ')' : '');

        return $found
            ? ['state' => 'WARNING', 'output' => implode(', ', $found) . $tail]
            : ['state' => 'OK', 'output' => 'Printer ok' . $tail];
    }

    // =============================================================== QNAP NAS by SNMP (check_qnap)

    private const QNAP = '1.3.6.1.4.1.24681.1.2';

    public static function qnap(string $address, array $p): array
    {
        $what = strtolower((string) ($p['what'] ?? ''));
        $unit = strtoupper((string) ($p['unit'] ?? 'C')) === 'F' ? 'F' : 'C';
        $w = isset($p['w']) && $p['w'] !== '' ? (float) $p['w'] : null;
        $c = isset($p['c']) && $p['c'] !== '' ? (float) $p['c'] : null;
        $temp = function (string $text) use ($unit): ?float { // "54 C/129 F"
            if (preg_match_all('/(-?[\d.]+)\s*' . $unit . '/i', $text, $m)) return (float) end($m[1]);
            return is_numeric($text) ? (float) $text : null;
        };
        try {
            $snmp = self::snmp($p['address'] ?? $address, $p);
            switch ($what) {
                case 'cputemp':
                case 'systemp':
                    $v = (string) $snmp->get(self::QNAP . ($what === 'cputemp' ? '.5.0' : '.6.0'));
                    $t = $temp($v);
                    if ($t === null) return ['state' => 'UNKNOWN', 'output' => strtoupper($what) . ': no value'];
                    $st = $c !== null && $t >= $c ? 'CRITICAL' : ($w !== null && $t >= $w ? 'WARNING' : 'OK');

                    return ['state' => $st, 'output' => ($what === 'cputemp' ? 'CPU' : 'System') . ' temperature: ' . $t . ' ' . $unit];

                case 'hdtemp':
                    $rows = $snmp->walk(self::QNAP . '.11.1.3', 32);
                    if (!$rows) return ['state' => 'UNKNOWN', 'output' => 'HD temperature: no disks'];
                    $state = 'OK';
                    $texts = [];
                    foreach (array_values($rows) as $i => $v) {
                        $t = $temp((string) $v);
                        if ($t === null) continue;
                        $state = self::worst($state, $c !== null && $t >= $c ? 'CRITICAL' : ($w !== null && $t >= $w ? 'WARNING' : 'OK'));
                        $texts[] = 'HD' . ($i + 1) . ' ' . $t . $unit;
                    }

                    return ['state' => $state, 'output' => 'Disk temperatures: ' . implode(', ', $texts)];

                case 'hdstatus':
                    $smart = $snmp->walk(self::QNAP . '.11.1.7', 32);  // HdSmartInfo: GOOD / Normal / …
                    $state = 'OK';
                    $texts = [];
                    foreach (array_values($smart) as $i => $v) {
                        $v = trim((string) $v);
                        if ($v === '' || stripos($v, '--') !== false) continue; // empty bay
                        $bad = !preg_match('/good|normal|ok/i', $v);
                        if ($bad) $state = 'CRITICAL';
                        $texts[] = 'HD' . ($i + 1) . ' ' . $v;
                    }

                    return $texts ? ['state' => $state, 'output' => 'Disks: ' . implode(', ', $texts)] : ['state' => 'UNKNOWN', 'output' => 'Disks: no SMART data'];

                case 'fan':
                    $max = (float) ($p['max'] ?? 0);
                    $min = (float) ($p['min'] ?? 0);
                    $rows = $snmp->walk(self::QNAP . '.15.1.3', 16);  // "1200 RPM"
                    if (!$rows) return ['state' => 'UNKNOWN', 'output' => 'Fans: no data'];
                    $state = 'OK';
                    $texts = [];
                    foreach (array_values($rows) as $i => $v) {
                        $rpm = (float) preg_replace('/[^\d.]/', '', (string) $v);
                        if ($min && $rpm < $min) $state = 'CRITICAL';
                        elseif ($max && $rpm > $max) $state = self::worst($state, 'WARNING');
                        $texts[] = 'Fan' . ($i + 1) . ' ' . (int) $rpm . ' RPM';
                    }

                    return ['state' => $state, 'output' => implode(', ', $texts)];

                case 'raidstatus':
                    $rows = $snmp->walk(self::QNAP . '.17.1.6', 16);  // SysVolumeStatus: Ready / Degraded / …
                    if (!$rows) {
                        // newer QNAP MIB: RAID groups count + their status (a QuTS hero NAS reports 0 groups — Nagios showed "Raid 0 Ready")
                        $count = (int) $snmp->get('1.3.6.1.4.1.24681.1.4.1.1.1.2.1.1.0');
                        $rows = $count ? $snmp->walk('1.3.6.1.4.1.24681.1.4.1.1.1.2.1.2.1.5', 16) : [];
                        if (!$rows) return ['state' => 'OK', 'output' => 'RAID groups reported: ' . $count . ' (Ready)'];
                    }
                    $state = 'OK';
                    foreach ($rows as $v) {
                        if (!preg_match('/ready|ok|normal|good/i', (string) $v)) $state = 'CRITICAL';
                    }

                    return ['state' => $state, 'output' => 'Volumes: ' . implode(', ', array_map('strval', $rows))];

                case 'sysinfo':
                    $model = (string) $snmp->get(self::QNAP . '.12.0');
                    $name = (string) $snmp->get(self::QNAP . '.13.0');
                    $descr = (string) $snmp->get('1.3.6.1.2.1.1.1.0');

                    return ['state' => 'OK', 'output' => preg_replace('/\s+/', ' ', implode(' · ', array_filter(array_map('trim', [$name, $model, $descr]))))];

                case 'powerstatus':
                case 'lunstatus':
                    // only in the newer QNAP MIB (1.3.6.1.4.1.24681.1.4): power supplies / iSCSI LUNs
                    $base = $what === 'powerstatus' ? '1.3.6.1.4.1.24681.1.4.1.1.1.1.3.2.1.4' : '1.3.6.1.4.1.24681.1.4.1.1.2.1.10.2.1.5';
                    $rows = $snmp->walk($base, 16);
                    if (!$rows) return ['state' => 'OK', 'output' => ($what === 'powerstatus' ? 'Power supplies' : 'LUNs') . ': not reported by this NAS'];
                    $bad = array_filter($rows, fn ($v) => is_numeric($v) ? (int) $v !== 0 : !preg_match('/ok|ready|good|enabled|normal/i', (string) $v));

                    return ['state' => $bad ? 'CRITICAL' : 'OK', 'output' => ($what === 'powerstatus' ? 'Power supplies: ' : 'LUNs: ') . implode(', ', array_map('strval', $rows))];
            }
        } catch (Throwable $e) {
            return ['state' => 'CRITICAL', 'output' => 'QNAP does not answer SNMP: ' . $e->getMessage()];
        }

        return ['state' => 'UNKNOWN', 'output' => 'QNAP: unknown item ' . $what];
    }

    // =============================================================== SSH / TCP

    public static function ssh(string $address, array $p): array
    {
        $port = (int) ($p['port'] ?? 22);
        try {
            $banner = trim(strtok(self::tcpAsk($address, $port, null, 3.0, 4.0, 255), "\n"));
        } catch (Throwable $e) {
            return ['state' => 'CRITICAL', 'output' => 'SSH CRITICAL - ' . $e->getMessage()];
        }

        return str_starts_with($banner, 'SSH-')
            ? ['state' => 'OK', 'output' => 'SSH OK - ' . substr($banner, 4)]
            : ['state' => 'WARNING', 'output' => 'SSH WARNING - unexpected answer on port ' . $port];
    }

    public static function tcp(string $address, array $p): array
    {
        $port = (int) ($p['port'] ?? 0);
        if ($port < 1) {
            return ['state' => 'UNKNOWN', 'output' => 'TCP: no port'];
        }
        $t = microtime(true);
        $fp = @fsockopen($address, $port, $errno, $errstr, 3.0);
        if (!$fp) {
            return ['state' => 'CRITICAL', 'output' => "TCP CRITICAL - port $port: " . ($errstr ?: 'no answer')];
        }
        fclose($fp);

        return ['state' => 'OK', 'output' => sprintf('TCP OK - port %d answered in %.0f ms', $port, (microtime(true) - $t) * 1000)];
    }

    // =============================================================== helpers

    private static function tcpAsk(string $address, int $port, ?string $send, float $connect, float $read, int $max = 8192): string
    {
        $key = $address . ':' . $port;
        if (isset(self::$dead[$key])) {
            throw new \RuntimeException(self::$dead[$key]);
        }
        $fp = @fsockopen($address, $port, $errno, $errstr, $connect);
        if (!$fp) {
            $msg = "port $port: " . ($errstr ?: 'no answer');
            self::$dead[$key] = $msg;
            throw new \RuntimeException($msg);
        }
        $sec = (int) floor($read);
        stream_set_timeout($fp, $sec, (int) (($read - $sec) * 1e6));
        if ($send !== null) {
            fwrite($fp, $send);
        }
        $data = '';
        while (!feof($fp) && strlen($data) < $max) {
            $chunk = fread($fp, 1024);
            if ($chunk === false || $chunk === '') {
                if (stream_get_meta_data($fp)['timed_out']) break;
                if ($send === null && $data !== '') break;
                continue;
            }
            $data .= $chunk;
            if ($send === null && str_contains($data, "\n")) break;
        }
        fclose($fp);

        return $data;
    }

    private static function snmp(string $address, array $p): Snmp
    {
        $community = isset($p['community']) && $p['community'] !== '' ? (string) $p['community'] : null; // the check's own, else the company's
        if ($community === null) {
            throw new \RuntimeException('SNMP community missing (Monitoring -> Setup -> Settings, or the check\'s own secret)');
        }

        return new Snmp($address, $community, (int) ($p['snmpVersion'] ?? 1));
    }

    public static function worst(string $a, string $b): string
    {
        $rank = ['OK' => 0, 'UNKNOWN' => 1, 'WARNING' => 2, 'CRITICAL' => 3];

        return ($rank[$b] ?? 1) > ($rank[$a] ?? 1) ? $b : $a;
    }
}
