<?php

namespace App\Support;

/**
 * Encryption at rest for stored files (Document Archive + its transfers, user's choice 2026-12-23: "en el servidor").
 *
 * AES-256-GCM in 1 MB chunks, so a 200 MB file never sits whole in memory:
 *   "MFV1" + plaintext size (8 bytes, big endian) + per chunk: nonce (12) + ciphertext + tag (16).
 * Each chunk authenticates the header and its own index (AAD), so a chunk cannot be swapped, reordered or cut off.
 *
 * The key is NOT the APP_KEY (dev PCs and production have different ones, checked 2026-12-23): it lives in
 * `.env.vault` (FILE_VAULT_KEY=base64:...), git-ignored, never printed. Production's ~/murano_deploy/.env.vault is the
 * only source; every PC takes its copy with Wake-up (protocol_prod_jelaf.php), and Pa Llevar uploads this PC's copy the
 * first time production has none. Without a key files are stored as before (plain) and still served.
 */
final class FileVault
{
    private const MAGIC = 'MFV1';
    private const CHUNK = 1048576;
    private const HEADER = 12;   // magic (4) + size (8)

    private static ?string $key = null;
    private static bool $loaded = false;

    /** The places the key file is looked for, this PC's first. */
    public static function keyFiles(): array
    {
        $home = rtrim((string) (getenv('HOME') ?: ''), '/');

        return array_values(array_filter([base_path('.env.vault'), $home ? $home.'/murano_deploy/.env.vault' : null]));
    }

    public static function key(): ?string
    {
        if (self::$loaded) {
            return self::$key;
        }
        self::$loaded = true;
        foreach (self::keyFiles() as $file) {
            if (is_file($file) && preg_match('/^FILE_VAULT_KEY=base64:([A-Za-z0-9+\/=]+)\s*$/m', (string) file_get_contents($file), $m)) {
                $k = base64_decode($m[1], true);
                if ($k !== false && strlen($k) === 32) {
                    return self::$key = $k;
                }
            }
        }

        return null;
    }

    public static function enabled(): bool
    {
        return self::key() !== null && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
    }

    /** Content of a new key file (only for the very first key; see the class comment). */
    public static function newKeyFile(): string
    {
        return '# Murano file encryption key -- never in git, never printed. Same on every PC and production.'."\n"
            .'FILE_VAULT_KEY=base64:'.base64_encode(random_bytes(32))."\n";
    }

    public static function isEncrypted(string $absPath): bool
    {
        $h = @fopen($absPath, 'rb');
        if (! $h) {
            return false;
        }
        $magic = fread($h, 4);
        fclose($h);

        return $magic === self::MAGIC;
    }

    /** Plaintext size of an encrypted file (from its header), or the file size of a plain one. */
    public static function plainSize(string $absPath): int
    {
        if (! self::isEncrypted($absPath)) {
            return (int) @filesize($absPath);
        }
        $h = fopen($absPath, 'rb');
        $head = fread($h, self::HEADER);
        fclose($h);

        return (int) unpack('J', substr($head, 4, 8))[1];
    }

    /** Encrypts $in into $out (a new file). */
    public static function encryptFile(string $in, string $out): void
    {
        $key = self::key();
        if ($key === null) {
            throw new \RuntimeException('File vault key missing.');
        }
        $size = (int) filesize($in);
        $r = fopen($in, 'rb');
        $w = fopen($out, 'wb');
        if (! $r || ! $w) {
            throw new \RuntimeException('Cannot open the file to encrypt.');
        }
        $header = self::MAGIC.pack('J', $size);
        fwrite($w, $header);
        $done = 0;
        $i = 0;
        while ($done < $size) {
            $plain = self::readExactly($r, min(self::CHUNK, $size - $done));
            $nonce = random_bytes(12);
            $tag = '';
            $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $header.pack('N', $i), 16);
            if ($ct === false) {
                throw new \RuntimeException('Encryption failed.');
            }
            fwrite($w, $nonce.$ct.$tag);
            $done += strlen($plain);
            $i++;
        }
        fclose($r);
        fclose($w);
    }

    /** Decrypts chunk by chunk, handing each plaintext piece to $sink. Plain (legacy) files are passed through. */
    public static function decryptTo(string $absPath, callable $sink): void
    {
        $r = fopen($absPath, 'rb');
        if (! $r) {
            throw new \RuntimeException('Cannot open the file.');
        }
        $header = fread($r, self::HEADER);
        if (substr((string) $header, 0, 4) !== self::MAGIC) {
            fseek($r, 0);
            while (! feof($r)) {
                $sink(fread($r, self::CHUNK));
            }
            fclose($r);

            return;
        }
        $key = self::key();
        if ($key === null) {
            fclose($r);
            throw new \RuntimeException('File vault key missing: this file is encrypted.');
        }
        $size = (int) unpack('J', substr($header, 4, 8))[1];
        $done = 0;
        $i = 0;
        while ($done < $size) {
            $len = min(self::CHUNK, $size - $done);
            $block = self::readExactly($r, 12 + $len + 16);
            $plain = openssl_decrypt(substr($block, 12, $len), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
                substr($block, 0, 12), substr($block, 12 + $len), $header.pack('N', $i));
            if ($plain === false) {
                fclose($r);
                throw new \RuntimeException('The file is damaged or the key is wrong.');
            }
            $sink($plain);
            $done += $len;
            $i++;
        }
        fclose($r);
    }

    public static function decryptToFile(string $absPath, string $out): void
    {
        $w = fopen($out, 'wb');
        self::decryptTo($absPath, function ($b) use ($w) { fwrite($w, $b); });
        fclose($w);
    }

    private static function readExactly($h, int $len): string
    {
        $buf = '';
        while (strlen($buf) < $len && ! feof($h)) {
            $part = fread($h, $len - strlen($buf));
            if ($part === false) {
                break;
            }
            $buf .= $part;
        }
        if (strlen($buf) !== $len) {
            throw new \RuntimeException('The file is incomplete.');
        }

        return $buf;
    }
}
