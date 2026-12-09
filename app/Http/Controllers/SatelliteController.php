<?php

namespace App\Http\Controllers;

use App\Support\Satellite;
use App\Support\SatellitePackage;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Company profile -> Satellite (SuperAdmin only, 2026-12-04): the company's local server data (its .env), status
 * (draft -> active -> revoked), the two downloads (zip, database) and the latest syncs.
 * Draft = prepared, nothing locked. Active = the company's people write ONLY on the satellite (the central refuses
 * their changes) and the central accepts its syncs. Revoked = the satellite stops at its next sync.
 */
class SatelliteController extends Controller
{
    private function superAdmin(Request $request): void
    {
        abort_unless(optional($request->user('api'))->type === 'SuperAdmin', 403, __('Only a SuperAdmin can manage local servers.'));
        abort_if(Satellite::on(), 403, __('This is a local server: satellites are managed in the central.'));
    }

    private function company(int $id): object
    {
        $c = DB::table('companies')->where('id', $id)->whereNull('deleted_at')->first(['id', 'name']);
        abort_unless($c && $id !== 999, 404);

        return $c;
    }

    private function row(int $cid): ?object
    {
        return DB::table('satellites')->where('company_id', $cid)->first();
    }

    public function show(Request $request, int $id)
    {
        $this->superAdmin($request);
        $c = $this->company($id);
        $s = $this->row($id);
        $syncs = $s ? DB::table('satellite_syncs')->where('satellite_id', $s->id)->orderByDesc('id')->limit(30)->get() : [];
        $journal = $s ? DB::table('satellite_journal')->where('satellite_id', $s->id)->count() : 0;

        return response()->json([
            'company' => $c,
            'satellite' => $s ? [
                'id' => $s->id, 'name' => $s->name, 'status' => $s->status, 'local_url' => $s->local_url,
                'db_host' => $s->db_host, 'db_port' => $s->db_port, 'db_name' => $s->db_name, 'db_user' => $s->db_user,
                'has_db_pass' => (bool) $s->db_pass_enc,
                // kept for support (user's rule, 2026-12-09): the SuperAdmin's wizard shows them and uses them in the commands
                'db_pass' => $s->db_pass_enc ? rescue(fn () => Crypt::decryptString($s->db_pass_enc), '', false) : '',
                'root_pass' => ($s->root_pass_enc ?? null) ? rescue(fn () => Crypt::decryptString($s->root_pass_enc), '', false) : '', 'last_sync_at' => $s->last_sync_at, 'last_ip' => $s->last_ip,
                'version' => $s->version, 'last_seq' => (int) $s->last_seq, 'permit_expires_at' => $s->permit_expires_at,
                'journal' => $journal,
                'setup' => json_decode((string) ($s->setup ?? ''), true) ?: (object) [],
            ] : null,
            // the module switches a satellite carries, for the rescue SQL of the installation wizard
            'satellite_flags' => Satellite::satelliteFlags(),
            // the installers live only in production (public/descargas/satelite), also when this screen runs on a dev PC
            'downloads' => 'https://murano.kcoltech.com/descargas/satelite',
            'syncs' => $syncs,
            'central' => rtrim(config('app.url'), '/'),
            'code_version' => SatellitePackage::version(),
            'modules' => config('satellite.modules'),
            // Remote support (2026-12-09, user: "no te amarres a Thundera"): the public key of EVERY dev PC, so Jarvis
            // can enter a satellite from any of them (config/satellite/support_keys.pub, one line per PC).
            'support_keys' => array_values(array_filter(array_map('trim', @file(config_path('satellite/support_keys.pub')) ?: []),
                fn ($l) => str_starts_with($l, 'ssh-'))),
        ]);
    }

    public function save(Request $request, int $id)
    {
        $this->superAdmin($request);
        $c = $this->company($id);
        $data = $request->validate([
            'name' => 'nullable|string|max:120', 'local_url' => 'nullable|string|max:190',
            'db_host' => 'required|string|max:120', 'db_port' => 'required|integer|min:1|max:65535',
            'db_name' => 'required|string|max:64', 'db_user' => 'required|string|max:64', 'db_pass' => 'nullable|string|max:190',
        ]);
        $row = [
            'name' => $data['name'] ?: $c->name, 'local_url' => $data['local_url'] ?? null,
            'db_host' => $data['db_host'], 'db_port' => $data['db_port'], 'db_name' => $data['db_name'], 'db_user' => $data['db_user'],
            'updated_at' => now(),
        ];
        // the installation wizard's choices (web server, name, IP, folder, database server); never a password
        if (is_array($request->input('setup'))) {
            $row['setup'] = json_encode(\Illuminate\Support\Arr::except($request->input('setup'), ['db_pass', 'root_pass']));
        }
        if ($request->filled('root_pass') && \Illuminate\Support\Facades\Schema::hasColumn('satellites', 'root_pass_enc')) {
            $row['root_pass_enc'] = Crypt::encryptString((string) $request->input('root_pass'));
        }
        if ($request->filled('db_pass')) {
            $row['db_pass_enc'] = Crypt::encryptString($data['db_pass']);
        }
        if ($this->row($id)) {
            DB::table('satellites')->where('company_id', $id)->update($row);
        } else {
            DB::table('satellites')->insert($row + [
                'company_id' => $id, 'status' => 'draft',
                'key_enc' => Crypt::encryptString(Str::random(64)),
                'app_key_enc' => Crypt::encryptString('base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')))),
                'created_by' => $request->user('api')->id, 'created_at' => now(),
            ]);
        }

        return $this->show($request, $id);
    }

    public function status(Request $request, int $id)
    {
        $this->superAdmin($request);
        $this->company($id);
        $s = $this->row($id);
        abort_unless($s, 404);
        $status = $request->validate(['status' => 'required|in:draft,active,revoked'])['status'];
        DB::table('satellites')->where('id', $s->id)->update(['status' => $status, 'updated_at' => now()]);
        \Illuminate\Support\Facades\Cache::forget('satellite_locked_companies');

        return $this->show($request, $id);
    }

    public function package(Request $request, int $id)
    {
        $this->superAdmin($request);
        $c = $this->company($id);
        $s = $this->row($id);
        abort_unless($s && $s->db_name, 422, __('Save the local server data first.'));
        @set_time_limit(0);
        $file = storage_path('app/satellite/murano-'.Str::slug($c->name).'-'.date('Ymd-His').'.zip');
        SatellitePackage::build($s, $file);

        return response()->download($file, 'murano-local-'.Str::slug($c->name).'.zip')->deleteFileAfterSend();
    }

    public function database(Request $request, int $id)
    {
        $this->superAdmin($request);
        $c = $this->company($id);
        $s = $this->row($id);
        abort_unless($s, 422, __('Save the local server data first.'));
        @set_time_limit(0);
        @mkdir(storage_path('app/satellite'), 0775, true);
        $file = storage_path('app/satellite/db-'.$id.'-'.date('Ymd-His').'.sql.gz');
        Satellite::exportDatabase($id, Crypt::decryptString($s->app_key_enc), $file);
        // a new database = the satellite starts over: its journal counts from 1 again and its new rows from OFFSET again
        DB::table('satellites')->where('id', $s->id)->update(['last_seq' => 0, 'last_hash' => null, 'updated_at' => now()]);
        DB::table('satellite_id_map')->where('satellite_id', $s->id)->delete();

        return response()->download($file, ($s->db_name ?: 'murano').'-'.date('Ymd-Hi').'.sql.gz')->deleteFileAfterSend();
    }

    /** Rescue: the hash of a new password for an UPDATE run straight in the satellite's database (SuperAdmin). */
    public function hash(Request $request, int $id)
    {
        $this->superAdmin($request);
        $this->company($id);
        $p = $request->validate(['password' => 'required|string|min:8|max:100'])['password'];

        return response()->json(['hash' => password_hash($p, PASSWORD_BCRYPT, ['cost' => 10])]);
    }
}
