<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use phpseclib3\Crypt\EC;
use phpseclib3\Crypt\PublicKeyLoader;

/**
 * Satellite (2026-12-04, HORDEX): a Murano install on the client's own PC (Windows + MySQL) that keeps working without
 * internet and sends its changes to the central (production) every hour.
 *
 * - The client's install has ONLY its company's data (Satellite::exportDatabase) and only the modules in
 *   config('satellite.modules'); the package has no source (compiled screens, PHP without comments), see SatellitePackage.
 * - Every change on the synced tables is written by MySQL triggers to `sat_changes` (whatever code made it), numbered
 *   and hash-chained, with the login that made it (@sat_user, set per request by SatelliteGuard).
 * - Rows born on the satellite get ids from OFFSET up; the central gives them its own id and keeps the pair in
 *   `satellite_id_map`, translating the foreign keys of later rows. Rows copied from the central keep their id.
 * - While a company has an active satellite, its people cannot write in the central (SatelliteGuard): the satellite is
 *   the only writer, so there are no conflicts. The SuperAdmin still can.
 * - A signed permit (Ed25519, sodium) renewed by every sync; a revoked or long-offline satellite stops.
 */
class Satellite
{
    public const OFFSET = 1000000000;

    /**
     * Synced tables => [pk, parent (for tables without company_id: [fk column, parent table]), only (columns sent), json id columns].
     * Order = parents first.
     */
    public const TABLES = [
        'units' => [], 'categories' => [], 'brands' => [],
        'clients' => [], 'providers' => [],
        'products' => [],
        'product_variants' => ['parent' => ['product_id', 'products']],
        'product_warehouse' => ['parent' => ['product_id', 'products']],
        'b2b_carriers' => [], 'b2b_payment_terms' => [], 'b2b_concepts' => [],
        'b2b_client_info' => [], 'b2b_client_addresses' => [], 'b2b_client_contacts' => [],
        'b2b_product_inputs' => [],
        'sales' => [],
        'sale_details' => ['parent' => ['sale_id', 'sales']],
        'payment_sales' => ['parent' => ['sale_id', 'sales']],
        'b2b_sale_info' => ['pk' => 'sale_id', 'json' => ['canceled_guide_ids' => 'b2b_guides']],
        'b2b_payment_info' => ['pk' => 'payment_sale_id'],
        'b2b_guides' => [],
        'b2b_guide_items' => ['parent' => ['guide_id', 'b2b_guides']],
        'purchases' => [],
        'purchase_details' => ['parent' => ['purchase_id', 'purchases']],
        'payment_purchases' => ['parent' => ['purchase_id', 'purchases']],
        'b2b_purchase_info' => [],
        'b2b_receipts' => [],
        'b2b_receipt_items' => ['parent' => ['receipt_id', 'b2b_receipts']],
        'b2b_kardex' => [],
        // the series counters (settings.b2b_settings.next); the rest of the settings row is the central's
        'settings' => ['only' => ['b2b_settings']],
    ];

    /** Foreign key column => table, when the name doesn't say it. */
    private const FK = [
        'guide_id' => 'b2b_guides', 'receipt_id' => 'b2b_receipts', 'address_id' => 'b2b_client_addresses',
        'carrier_id' => 'b2b_carriers', 'payment_term_id' => 'b2b_payment_terms', 'concept_id' => 'b2b_concepts',
        'payment_sale_id' => 'payment_sales', 'input_id' => 'products', 'sub_category_id' => 'categories',
        'sale_unit_id' => 'units', 'purchase_unit_id' => 'units', 'unit_sale_id' => 'units', 'unit_purchase_id' => 'units',
    ];

    public static function on(): bool
    {
        return (bool) config('satellite.mode');
    }

    public static function spec(string $table): array
    {
        return self::TABLES[$table] + ['pk' => 'id', 'parent' => null, 'only' => null, 'json' => []];
    }

    /** column => target table of the foreign keys of a synced table that point to synced tables. */
    public static function fks(string $table): array
    {
        static $memo = [];
        if (isset($memo[$table])) {
            return $memo[$table];
        }
        $out = [];
        foreach (Schema::getColumnListing($table) as $col) {
            if (! str_ends_with($col, '_id') || $col === 'company_id') {
                continue;
            }
            $target = self::FK[$col] ?? Str::plural(substr($col, 0, -3));
            if (isset(self::TABLES[$target]) && $target !== 'settings') {
                $out[$col] = $target;
            }
        }

        return $memo[$table] = $out;
    }

    // ----------------------------------------------------------------- permit (Ed25519)

    /** The central's Ed25519 signing key (phpseclib, no PHP extension needed; created once in storage/app/satellite/sign.key). */
    public static function keyPair(): array
    {
        $file = storage_path('app/satellite/sign.key');
        if (config('satellite.sign_secret')) {
            $pem = base64_decode(config('satellite.sign_secret'));
        } elseif (is_file($file)) {
            $pem = file_get_contents($file);
        } else {
            @mkdir(dirname($file), 0775, true);
            $pem = EC::createKey('Ed25519')->toString('PKCS8');
            file_put_contents($file, $pem);
        }
        $key = PublicKeyLoader::load($pem);

        return ['secret' => $key, 'public' => base64_encode($key->getPublicKey()->toString('PKCS8'))];
    }

    public static function permitFor(object $sat): string
    {
        $data = json_encode(['sid' => (int) $sat->id, 'cid' => (int) $sat->company_id, 'iat' => time(), 'exp' => time() + 86400 * (int) config('satellite.permit_days')]);

        return base64_encode($data).'.'.base64_encode(self::keyPair()['secret']->sign($data));
    }

    /** On the satellite: the stored permit's data when its signature is good, else null. */
    public static function permit(): ?array
    {
        $file = storage_path('app/satellite/permit.txt');
        if (! is_file($file) || ! config('satellite.public_key')) {
            return null;
        }
        [$b64, $sig] = array_pad(explode('.', trim(file_get_contents($file))), 2, '');
        $data = base64_decode($b64);
        try {
            $ok = PublicKeyLoader::load(base64_decode(config('satellite.public_key')))->verify($data, base64_decode($sig));
        } catch (\Throwable $e) {
            $ok = false;
        }
        $p = $ok ? json_decode($data, true) : null;

        return $p && (int) $p['sid'] === (int) config('satellite.id') && (int) $p['cid'] === (int) config('satellite.company_id') ? $p : null;
    }

    /** On the satellite: null = may work; else the reason it is stopped. */
    public static function blocked(): ?string
    {
        if (is_file(storage_path('app/satellite/revoked.txt'))) {
            return 'revoked';
        }
        // No stop for days without syncing (user, 2026-12-09): the central only emails an alert at 4 days
        // and the sync screen shows it in red. Only a revoke stops a satellite (a permit, once valid, stays).
        return self::permit() ? null : 'no_permit';
    }

    // ----------------------------------------------------------------- satellite side: triggers + journal

    /** Creates sat_changes / sat_state and the triggers on the synced tables (safe to run again). */
    public static function install(): array
    {
        $done = [];
        if (! Schema::hasTable('sat_changes')) {
            DB::statement('CREATE TABLE sat_changes (seq BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tbl VARCHAR(64) NOT NULL, pk BIGINT NOT NULL, op CHAR(1) NOT NULL, user_id BIGINT NULL, at DATETIME NOT NULL, hash CHAR(64) NULL, KEY sat_changes_tbl (tbl, pk)) ENGINE=InnoDB');
            $done[] = 'sat_changes';
        }
        if (! Schema::hasTable('sat_state')) {
            DB::statement('CREATE TABLE sat_state (k VARCHAR(40) PRIMARY KEY, v TEXT NULL) ENGINE=InnoDB');
            $done[] = 'sat_state';
        }
        foreach (array_keys(self::TABLES) as $t) {
            if (! Schema::hasTable($t)) {
                continue;
            }
            $pk = self::spec($t)['pk'];
            foreach (['i' => 'INSERT', 'u' => 'UPDATE', 'd' => 'DELETE'] as $op => $event) {
                $name = "sat_{$op}_{$t}";
                if (DB::selectOne('SELECT 1 x FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?', [$name])) {
                    continue;
                }
                $row = $op === 'd' ? 'OLD' : 'NEW';
                DB::unprepared("CREATE TRIGGER `$name` AFTER $event ON `$t` FOR EACH ROW INSERT INTO sat_changes (tbl, pk, op, user_id, at) VALUES ('$t', $row.`$pk`, '$op', @sat_user, NOW())");
                $done[] = $name;
            }
            // new rows from OFFSET up (rows copied from the central keep theirs)
            if ($pk === 'id') {
                $max = (int) DB::table($t)->max('id');
                if ($max < self::OFFSET) {
                    DB::statement("ALTER TABLE `$t` AUTO_INCREMENT = ".self::OFFSET);
                }
            }
        }

        return $done;
    }

    public static function state(string $k, ?string $set = null): ?string
    {
        if ($set !== null) {
            DB::table('sat_state')->updateOrInsert(['k' => $k], ['v' => $set]);

            return $set;
        }

        return DB::table('sat_state')->where('k', $k)->value('v');
    }

    /** Next batch of unsent changes, hash-chained, with the rows as they are now (null = deleted). */
    public static function batch(int $limit = 300): array
    {
        $last = (int) self::state('acked');
        $prev = (string) self::state('hash');
        $rows = DB::table('sat_changes')->where('seq', '>', $last)->orderBy('seq')->limit($limit)->get();
        $out = [];
        $cache = [];
        foreach ($rows as $c) {
            $spec = self::spec($c->tbl);
            $key = $c->tbl.'#'.$c->pk;
            if (! array_key_exists($key, $cache)) {
                $r = DB::table($c->tbl)->where($spec['pk'], $c->pk)->first();
                $cache[$key] = $r ? (array) $r : null;
            }
            $row = $c->op === 'd' ? null : $cache[$key];
            $hash = hash('sha256', $prev.'|'.$c->seq.'|'.$c->tbl.'|'.$c->pk.'|'.$c->op);
            $prev = $hash;
            $out[] = ['seq' => (int) $c->seq, 'tbl' => $c->tbl, 'pk' => (int) $c->pk, 'op' => $c->op, 'user' => $c->user_id ? (int) $c->user_id : null, 'at' => $c->at, 'hash' => $hash, 'row' => $row];
        }

        return $out;
    }

    // ----------------------------------------------------------------- central side: apply a batch

    /** Applies a satellite's changes in the central. Returns [applied, skipped, errors[]] and advances last_seq / last_hash. */
    public static function apply(object $sat, array $changes): array
    {
        $applied = 0;
        $skipped = 0;
        $errors = [];
        $cid = (int) $sat->company_id;
        $prev = (string) ($sat->last_hash ?? '');
        foreach ($changes as $c) {
            $seq = (int) ($c['seq'] ?? 0);
            $t = (string) ($c['tbl'] ?? '');
            if ($seq <= (int) $sat->last_seq) {
                $skipped++;
                continue;
            }
            $hash = hash('sha256', $prev.'|'.$seq.'|'.$t.'|'.(int) $c['pk'].'|'.$c['op']);
            if (! hash_equals($hash, (string) ($c['hash'] ?? ''))) {
                $errors[] = "#$seq: the journal chain does not match (a change was altered or removed on the satellite)";
            }
            try {
                if (! isset(self::TABLES[$t])) {
                    throw new \RuntimeException("table $t is not synced");
                }
                $centralPk = DB::transaction(fn () => self::applyOne($sat, $cid, $t, $c));
                DB::table('satellite_journal')->insertOrIgnore([
                    'satellite_id' => $sat->id, 'seq' => $seq, 'table_name' => $t, 'sat_pk' => (int) $c['pk'], 'central_pk' => $centralPk,
                    'op' => $c['op'], 'sat_user_id' => $c['user'] ?? null, 'changed_at' => $c['at'] ?? null, 'hash' => $c['hash'] ?? null, 'created_at' => now(),
                ]);
                $applied++;
            } catch (\Throwable $e) {
                // stop here: this change and the ones after it are sent again at the next sync (nothing is lost)
                $errors[] = "#$seq $t/{$c['pk']}: ".mb_substr($e->getMessage(), 0, 300);
                break;
            }
            $prev = (string) ($c['hash'] ?? $hash);
            $sat->last_seq = $seq;
            $sat->last_hash = $prev;
        }
        DB::table('satellites')->where('id', $sat->id)->update(['last_seq' => $sat->last_seq, 'last_hash' => $sat->last_hash]);

        return [$applied, $skipped, $errors];
    }

    private static function mapId(int $satId, string $table, $value, bool $create = false): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = (int) $value;
        if ($v < self::OFFSET) {
            return $v;
        }
        $m = DB::table('satellite_id_map')->where(['satellite_id' => $satId, 'table_name' => $table, 'sat_id' => $v])->value('central_id');
        if ($m === null && ! $create) {
            throw new \RuntimeException("$table #$v from the satellite is not in the central yet");
        }

        return $m === null ? null : (int) $m;
    }

    private static function owned(int $cid, string $table, ?array $row): bool
    {
        if (! $row) {
            return true;
        }
        if (array_key_exists('company_id', $row)) {
            return (int) $row['company_id'] === $cid;
        }
        $parent = self::spec($table)['parent'];
        if ($parent) {
            [$col, $pt] = $parent;

            return $row[$col] === null || (int) DB::table($pt)->where('id', $row[$col])->value('company_id') === $cid;
        }

        return true;
    }

    private static function applyOne(object $sat, int $cid, string $t, array $c): ?int
    {
        $spec = self::spec($t);
        $pk = $spec['pk'];
        $row = $c['row'] ?? null;

        if ($t === 'settings') {
            if ($row) {
                $upd = array_intersect_key($row, array_flip($spec['only']));
                DB::table('settings')->where('company_id', $cid)->whereNull('deleted_at')->update($upd + ['updated_at' => now()]);
            }

            return (int) DB::table('settings')->where('company_id', $cid)->value('id');
        }

        // the central's key for this row (pk = a foreign key on the info tables)
        $pkTarget = $pk === 'id' ? $t : (self::fks($t)[$pk] ?? $t);
        $centralPk = self::mapId($sat->id, $pkTarget, $c['pk'], true);
        $existing = $centralPk ? DB::table($t)->where($pk, $centralPk)->first() : null;
        if ($existing && ! self::owned($cid, $t, (array) $existing)) {
            throw new \RuntimeException("$t #$centralPk belongs to another company");
        }

        if ($c['op'] === 'd' || ! $row) {
            if ($existing) {
                DB::table($t)->where($pk, $centralPk)->delete();
            }

            return $centralPk;
        }

        // translate the row to the central's ids
        $cols = array_flip(Schema::getColumnListing($t));
        $data = array_intersect_key($row, $cols);
        foreach (self::fks($t) as $col => $target) {
            if (array_key_exists($col, $data) && $col !== $pk) {
                $data[$col] = self::mapId($sat->id, $target, $data[$col]);
            }
        }
        foreach ($spec['json'] as $col => $target) {
            if (! empty($data[$col]) && is_array($ids = json_decode($data[$col], true))) {
                $data[$col] = json_encode(array_map(fn ($id) => self::mapId($sat->id, $target, $id), $ids));
            }
        }
        if (array_key_exists('company_id', $data)) {
            $data['company_id'] = $cid;
        }
        if (! self::owned($cid, $t, $data)) {
            throw new \RuntimeException("$t row points to another company's record");
        }
        unset($data[$pk]);

        if ($centralPk) {
            if ($existing) {
                DB::table($t)->where($pk, $centralPk)->update($data);
            } else {
                DB::table($t)->insert($data + [$pk => $centralPk]);
            }

            return $centralPk;
        }
        if ($pk !== 'id') {
            throw new \RuntimeException("$t: its $pkTarget #{$c['pk']} is not in the central yet");
        }
        $newId = DB::table($t)->insertGetId($data);
        DB::table('satellite_id_map')->insert(['satellite_id' => $sat->id, 'table_name' => $t, 'sat_id' => (int) $c['pk'], 'central_id' => $newId]);

        return $newId;
    }

    // ----------------------------------------------------------------- central side: the company's database for the satellite

    /** Tables never sent to a client's PC (logs, tokens, other installs' secrets, sync bookkeeping). */
    private const NEVER = '/^(oauth_|kt_|sessions$|cache|jobs$|failed_jobs$|job_batches$|password_|personal_access|telescope|login_|audit|activity_log|webhook|backup|satellite|sat_|servers$)|(_logs?|_tokens?|_secrets?)$/';

    /** Tables without company that travel whole (shared catalogs); any other one goes as structure only. */
    private const SHARED = ['countries', 'currencies', 'languages', 'migrations', 'payment_methods', 'permissions', 'translations', 'pdf_templates', 'leave_types'];

    /** Child tables filtered through this column first (else the first *_id pointing to a company table). */
    private const PARENT_PRIORITY = ['sale_id', 'purchase_id', 'guide_id', 'receipt_id', 'product_id', 'client_id', 'provider_id', 'role_id', 'employee_id', 'project_id', 'warehouse_id', 'user_id'];

    /**
     * Writes a .sql.gz with the whole structure and only this company's rows (+ the shared catalogs), the satellite's
     * module switches, and every encrypted value re-encrypted with the satellite's APP_KEY.
     */
    public static function exportDatabase(int $cid, string $appKey, string $file): array
    {
        $enc = new Encrypter(base64_decode(Str::after($appKey, 'base64:')), config('app.cipher'));
        $tables = array_map(fn ($x) => array_values((array) $x)[0], DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'));
        $hasCompany = [];
        foreach ($tables as $t) {
            $hasCompany[$t] = Schema::hasColumn($t, 'company_id');
        }
        $gz = gzopen($file, 'wb6');
        gzwrite($gz, "-- Murano satellite database, company $cid, ".now()->toDateTimeString()."\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
        $stats = [];
        foreach ($tables as $t) {
            $create = (array) DB::selectOne("SHOW CREATE TABLE `$t`");
            gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n".preg_replace('/ AUTO_INCREMENT=\d+/', '', array_values($create)[1]).";\n");
            if (preg_match(self::NEVER, $t)) {
                continue;
            }
            $q = DB::table($t);
            if ($t === 'companies') {
                // + the template company (999, AdminSystem): Murano reads its settings row as the defaults
                $q->whereIn('id', [$cid, 999]);
            } elseif ($t === 'settings') {
                $q->where(fn ($w) => $w->whereIn('company_id', [$cid, 999])->orWhereNull('company_id'));
            } elseif ($t === 'users') {
                // only the company's logins (never the SuperAdmin's or anyone else's password hash)
                $q->where('company_id', $cid);
            } elseif ($hasCompany[$t]) {
                $q->where(fn ($w) => $w->where('company_id', $cid)->orWhereNull('company_id'));
            } else {
                $cols = Schema::getColumnListing($t);
                $parent = null;
                foreach (array_merge(self::PARENT_PRIORITY, $cols) as $col) {
                    if (in_array($col, $cols, true) && str_ends_with($col, '_id')) {
                        $pt = self::FK[$col] ?? Str::plural(substr($col, 0, -3));
                        if (($hasCompany[$pt] ?? false) && $pt !== $t) {
                            $parent = [$col, $pt];
                            break;
                        }
                    }
                }
                if ($parent) {
                    [$col, $pt] = $parent;
                    $q->whereIn($col, DB::table($pt)->where('company_id', $cid)->select('id'));
                } elseif (! in_array($t, self::SHARED, true)) {
                    continue;
                }
            }
            $n = 0;
            $buf = [];
            $order = Schema::hasColumn($t, 'id') ? 'id' : null;
            $flush = function () use (&$buf, $gz, $t) {
                if ($buf) {
                    gzwrite($gz, "INSERT INTO `$t` VALUES\n".implode(",\n", $buf).";\n");
                    $buf = [];
                }
            };
            $each = function ($r) use (&$buf, &$n, $flush, $enc, $t, $cid) {
                $r = (array) $r;
                if ($t === 'settings' && (int) ($r['company_id'] ?? 0) === $cid) {
                    $r['module_flags'] = json_encode(self::satelliteFlags());
                } elseif ($t === 'settings') {
                    // the template / install-wide rows: no passwords, keys or tokens of the central
                    foreach ($r as $k => $v) {
                        if (preg_match('/pass|secret|token|api_?key|private|client_id$|refresh/i', $k) && $v !== null && ! is_numeric($v)) {
                            $r[$k] = null;
                        }
                    }
                }
                $vals = [];
                foreach ($r as $v) {
                    if (is_string($v) && str_starts_with($v, 'eyJpdiI6')) {
                        try {
                            $v = $enc->encryptString(Crypt::decryptString($v));
                        } catch (\Throwable $e) {
                            // not one of ours: as it is
                        }
                    }
                    $vals[] = $v === null ? 'NULL' : (is_int($v) || is_float($v) ? $v : DB::getPdo()->quote((string) $v));
                }
                $buf[] = '('.implode(',', $vals).')';
                $n++;
                if (count($buf) >= 200) {
                    $flush();
                }
            };
            if ($order) {
                $q->orderBy($order)->chunk(1000, fn ($rows) => $rows->each($each));
            } else {
                $q->get()->each($each);
            }
            $flush();
            if ($n) {
                $stats[$t] = $n;
            }
        }
        gzwrite($gz, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);

        return $stats;
    }

    /** settings.module_flags on the satellite: only its modules on. */
    public static function satelliteFlags(): array
    {
        $keep = config('satellite.modules');
        $all = ['sales', 'pos', 'purchases', 'suppliers', 'products', 'customers', 'Store', 'realestate', 'website', 'gallery', 'intranet',
            'email_office', 'forms', 'portfolio', 'helpdesk', 'hrm', 'recruit', 'meeting', 'marketing', 'accounting', 'EWallet', 'commissions',
            'promotions', 'integrations', 'woocommerce_settings', 'shopify', 'salla', 'jumia', 'prestashop', 'quickbooks', 'xero',
            'google_sheets', 'mailchimp', 'slack', 'telegram', 'kitchen', 'paypal', 'zatca', 'documents', 'subscription_product',
            'manufacturing', 'assets', 'projects', 'bookings', 'service', 'fleet', 'transport', 'b2b', 'itadmin', 'callcenter', 'hospital', 'school'];

        return array_merge(array_fill_keys($all, false), array_fill_keys($keep, true));
    }
}
