<?php

namespace App\Support\ItAdmin;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * HTD-IT's endpoint imports (antivirus:import-sep, computers:import-goto), per company and from the screen:
 *  - sep   Symantec Endpoint Protection "SEP devices" CSV  -> it_asset_antivirus (one row per device);
 *  - goto  GoTo Resolve / Assist device export (xlsx / csv) -> it_asset_remote_access (tool GoTo).
 * Matching a row to a device of the company: the tool's own device id (SEP, earlier imports) -> one of its MAC addresses
 * -> its hostname (first 15 characters, as NetBIOS / GoTo cut it) against the device's hostname or tag, only when ONE
 * device has it. Unlike HTD-IT, a row with no device is NOT created: it is listed, to be added or fixed by hand (HTD's
 * creation depended on its own office names).
 * GoTo labels may carry PINs / passwords: those words are stripped before anything is stored (HTD-IT parseLabel).
 * check = dry run; run = writes. Re-importing a newer export refreshes the rows.
 */
class ItEndpointImport
{
    public const TOOLS = ['sep' => 'Symantec Endpoint Protection', 'goto' => 'GoTo'];

    public static function run(int $cid, string $tool, string $path, string $fileName, bool $write): array
    {
        $rows = self::read($path, $fileName);
        $out = ['matched' => 0, 'unmatched' => [], 'rows' => count($rows), 'error' => null];
        $need = $tool === 'sep' ? ['Device ID', 'Device Name', 'Hostname'] : ['Device name', 'Host name', 'Status'];
        if (! $rows || array_diff($need, array_keys($rows[0]))) {
            return ['error' => $tool === 'sep' ? __('This is not a SEP devices export (no "Device ID" / "Device Name" / "Hostname" columns).')
                : __('This is not a GoTo devices export (no "Device name" / "Host name" / "Status" columns).')] + $out;
        }
        [$byHost, $byMac, $byToolId] = self::indexes($cid, $tool);
        $exportedAt = Carbon::createFromTimestamp(filemtime($path) ?: time());
        foreach ($rows as $r) {
            $macs = $tool === 'sep' ? self::macs($r['Mac Address'] ?? null) : [];
            $host = $tool === 'sep' ? ($r['Hostname'] ?? null) : ($r['Host name'] ?? null);
            $assetId = $tool === 'sep' ? ($byToolId[$r['Device ID'] ?? ''] ?? null) : null;
            foreach ($macs as $m) {
                $assetId = $assetId ?: ($byMac[$m] ?? null);
            }
            if (! $assetId && $host) {
                $c = array_keys($byHost[substr(strtoupper($host), 0, 15)] ?? []);
                $assetId = count($c) === 1 ? $c[0] : null;
            }
            $label = $tool === 'sep' ? ($r['Device Name'] ?? '') : self::cleanLabel((string) ($r['Device name'] ?? ''));
            if (! $assetId) {
                $out['unmatched'][] = ['name' => $label, 'hostname' => $host];
                continue;
            }
            $out['matched']++;
            if (! $write) {
                continue;
            }
            $now = now();
            if ($tool === 'sep') {
                DB::table('it_asset_antivirus')->updateOrInsert(['asset_id' => $assetId], [
                    'company_id' => $cid, 'product' => 'Symantec Endpoint Protection', 'device_id' => $r['Device ID'] ?? null, 'device_name' => $label,
                    'logon_user' => $r['Logon User'] ?? null, 'device_group' => $r['Device Group'] ?? null, 'security_status' => $r['Security Status'] ?? null,
                    'status_reason' => self::cut($r['Status Reason'] ?? null, 255), 'connection_status' => $r['Connection Status'] ?? null,
                    'last_seen_at' => self::date($r['Last Updated'] ?? null), 'enrolled_at' => self::date($r['Enrollment Date'] ?? null),
                    'agent_version' => $r['SEP Version'] ?? null, 'esa_version' => $r['ESA Version'] ?? null, 'content_version' => $r['Antimalware Content Version'] ?? null,
                    'os' => $r['OS'] ?? null, 'os_version' => $r['OS Version'] ?? null, 'ip_addresses' => self::cut($r['IPV4 Address'] ?? null, 255),
                    'mac_addresses' => self::cut($r['Mac Address'] ?? null, 255), 'domain' => $r['Domain'] ?? null, 'source_file' => self::cut($fileName, 191),
                    'updated_at' => $now, 'created_at' => $now,
                ]);
            } else {
                $status = (string) ($r['Status'] ?? '');
                DB::table('it_asset_remote_access')->updateOrInsert(['asset_id' => $assetId, 'tool' => 'GoTo'], [
                    'company_id' => $cid, 'device_name' => self::cut($label, 191), 'hostname' => self::cut($host, 100),
                    'status' => str_starts_with(strtolower($status), 'online') ? 'ONLINE' : 'OFFLINE', 'status_text' => self::cut($status, 100),
                    'last_seen_at' => self::lastSeen($status, $exportedAt), 'agent_version' => $r['Version'] ?? null,
                    'os' => self::cut($r['Operating system name'] ?? null, 100), 'os_version' => self::cut($r['Operating system version'] ?? null, 100),
                    'ip_addresses' => self::cut($r['IP addresses'] ?? null, 255), 'source_file' => self::cut($fileName, 191),
                    'updated_at' => $now, 'created_at' => $now,
                ]);
            }
        }

        return $out;
    }

    /** [hostname(15) => [asset id => true]], [mac => asset id], [tool's device id => asset id] of the company. */
    private static function indexes(int $cid, string $tool): array
    {
        $byHost = [];
        foreach (DB::table('it_assets')->where('company_id', $cid)->where('status', '<>', 'Retired')->get(['id', 'asset_tag', 'details']) as $a) {
            $d = json_decode((string) $a->details, true) ?: [];
            foreach (array_filter([$d['hostname'] ?? null, $a->asset_tag]) as $h) {
                $byHost[substr(strtoupper((string) $h), 0, 15)][$a->id] = true;
            }
        }
        $byMac = [];
        foreach (DB::table('it_asset_macs as m')->join('it_assets as a', 'a.id', '=', 'm.asset_id')->where('a.company_id', $cid)->get(['m.mac', 'm.asset_id']) as $m) {
            $byMac[self::mac($m->mac)] = $m->asset_id;
        }
        $byToolId = $tool === 'sep' ? DB::table('it_asset_antivirus')->where('company_id', $cid)->whereNotNull('device_id')->pluck('asset_id', 'device_id')->all() : [];

        return [$byHost, $byMac, $byToolId];
    }

    private static function read(string $path, string $name): array
    {
        if (preg_match('/\.xlsx?$/i', $name)) {
            $sheet = IOFactory::load($path)->getActiveSheet()->toArray(null, true, true, false);
        } else {
            $sheet = [];
            $h = @fopen($path, 'r');
            while ($h && ($r = fgetcsv($h, null, ",", "\"", "\\")) !== false) {
                $sheet[] = $r;
            }
            $h && fclose($h);
        }
        $head = array_map(fn ($c) => trim((string) $c, "\xEF\xBB\xBF \""), array_shift($sheet) ?: []);
        $rows = [];
        foreach ($sheet as $r) {
            if (count(array_filter($r, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $r = array_slice(array_pad($r, count($head), null), 0, count($head));
            $rows[] = array_combine($head, array_map(fn ($v) => ($v = trim((string) $v)) === '' || $v === "'--" ? null : $v, $r));
        }

        return $rows;
    }

    /** HTD-IT parseLabel: a label without "PIN 1234", "Pass: x" or a word mixing lower / upper case and digits (a typed password). */
    public static function cleanLabel(string $name): string
    {
        $clean = preg_replace('/\b(PIN|Pass(word)?)\s*:?\s*\S+/i', '', $name);
        $clean = preg_replace('/\s*-?\s*\b(?=\S*[a-z])(?=\S*[A-Z])(?=\S*\d)[A-Za-z0-9!@#$%^&*]{6,}\b/', '', $clean);

        return trim(preg_replace('/\s{2,}/', ' ', $clean), " -");
    }

    /** "Online for 3 days" => the export time; "Offline for 67 days" => export time - 67 days. */
    private static function lastSeen(string $status, Carbon $at): ?string
    {
        if (str_starts_with(strtolower($status), 'online')) {
            return $at->format('Y-m-d H:i:s');
        }
        if (preg_match('/(\d+)\s+(minute|hour|day|week|month)s?/i', $status, $m)) {
            return $at->copy()->sub((int) $m[1] . ' ' . strtolower($m[2]))->format('Y-m-d H:i:s');
        }

        return null;
    }

    private static function macs(?string $cell): array
    {
        return array_values(array_filter(array_map(fn ($m) => self::mac($m), preg_split('/[\s,;]+/', (string) $cell)), fn ($m) => strlen($m) === 17));
    }

    private static function mac(string $mac): string
    {
        $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $mac));

        return strlen($hex) === 12 ? implode(':', str_split($hex, 2)) : '';
    }

    private static function date(?string $v): ?string
    {
        return $v && ($t = strtotime(str_replace(' UTC', '', $v))) ? date('Y-m-d H:i:s', $t) : null;
    }

    private static function cut(?string $v, int $n): ?string
    {
        return $v === null ? null : mb_substr($v, 0, $n);
    }
}
