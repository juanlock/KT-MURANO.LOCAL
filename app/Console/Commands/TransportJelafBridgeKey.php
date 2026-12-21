<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Puente Jelaf (2026-12-16): makes the key of an office PC (shown ONCE, to paste in instalar.ps1 on that PC) or revokes it.
 *   php artisan transport:jelaf-bridge-key --name="PC Dennis"          new key for Turismo (1025)
 *   php artisan transport:jelaf-bridge-key --revoke=3                  that PC can no longer send
 */
class TransportJelafBridgeKey extends Command
{
    protected $signature = 'transport:jelaf-bridge-key {--company=1025} {--name=PC Turismo} {--revoke=} {--file= : where to write llave.txt} {--url= : the Murano address the PC calls (default: app.url)}';

    protected $description = 'Puente Jelaf: create (or revoke) the key of an office PC that sends Jelaf reports';

    public function handle(): int
    {
        if ($id = $this->option('revoke')) {
            $n = DB::table('transport_jelaf_bridges')->where('id', (int) $id)->update(['revoked_at' => now()]);
            $this->info($n ? "Puente $id revocado." : "No existe el puente $id.");

            return 0;
        }
        $key = Str::random(48);
        $id = DB::table('transport_jelaf_bridges')->insertGetId(['company_id' => (int) $this->option('company'), 'name' => (string) $this->option('name'),
            'key_enc' => Crypt::encryptString($key), 'created_at' => now(), 'updated_at' => now()]);
        // Never printed (Jarvis reads this console): written to llave.txt, which goes into C:\MuranoPuente with the scripts;
        // instalar.ps1 stores it encrypted for that Windows user and deletes the file.
        $file = $this->option('file') ?: base_path('KT-TOOLS/files/Turismo Cautivo (1025)/puente/llave.txt');
        @mkdir(dirname($file), 0775, true);
        file_put_contents($file, json_encode(['bridge' => $id, 'key' => $key, 'murano' => rtrim((string) ($this->option('url') ?: config('app.url')), '/')]));
        $this->info("Puente $id creado. Llave escrita en $file (cópiala a C:\\MuranoPuente de la PC; instalar.ps1 la guarda cifrada y la borra).");

        return 0;
    }
}
