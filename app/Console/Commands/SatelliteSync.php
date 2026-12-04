<?php

namespace App\Console\Commands;

use App\Support\Satellite;
use App\Support\SatellitePackage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * On a satellite (sincronizar.bat, every hour from the Windows Task Scheduler): sends the journal's pending changes to
 * the central in batches and renews the permit. Without internet it just ends; the changes wait for the next run.
 */
class SatelliteSync extends Command
{
    protected $signature = 'satellite:sync {--batch=300}';

    protected $description = 'Local server (satellite): send the pending changes to the central and renew the permit';

    public function handle(): int
    {
        if (! Satellite::on()) {
            $this->error('This is not a local server (SATELLITE_MODE).');

            return 1;
        }
        $lock = storage_path('app/satellite/sync.lock');
        @mkdir(dirname($lock), 0775, true);
        $fh = fopen($lock, 'c');
        if (! flock($fh, LOCK_EX | LOCK_NB)) {
            $this->line('Another sync is running.');

            return 0;
        }
        Satellite::install();
        $sent = 0;
        $rounds = 0;
        do {
            $batch = Satellite::batch((int) $this->option('batch'));
            $pending = (int) DB::table('sat_changes')->where('seq', '>', (int) Satellite::state('acked'))->count();
            $body = json_encode(['version' => config('satellite.version') ?: SatellitePackage::version(), 'pending' => $pending, 'changes' => $batch], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $ts = time();
            try {
                $res = Http::timeout(120)->withHeaders([
                    'X-Satellite' => (string) config('satellite.id'), 'X-Timestamp' => (string) $ts,
                    'X-Signature' => hash_hmac('sha256', $ts.'.'.$body, config('satellite.key')),
                    'Accept' => 'application/json',
                ])->withBody($body, 'application/json')->post(config('satellite.central').'/api/satellite/sync');
            } catch (\Throwable $e) {
                $this->warn(now().' No connection with the central: '.$e->getMessage());

                return 0;
            }
            $j = $res->json() ?: [];
            if (($j['status'] ?? null) === 'revoked') {
                file_put_contents(storage_path('app/satellite/revoked.txt'), now()->toDateTimeString());
                $this->error(now().' This local server was revoked by the central.');

                return 1;
            }
            if (! $res->successful() || empty($j['ok'])) {
                $this->warn(now().' The central answered '.$res->status().': '.mb_substr($res->body(), 0, 300));

                return 1;
            }
            @unlink(storage_path('app/satellite/revoked.txt'));
            if (! empty($j['permit'])) {
                file_put_contents(storage_path('app/satellite/permit.txt'), $j['permit']);
            }
            $acked = (int) $j['acked'];
            $before = (int) Satellite::state('acked');
            foreach ($batch as $c) {
                if ($c['seq'] <= $acked) {
                    Satellite::state('hash', $c['hash']);
                }
            }
            Satellite::state('acked', (string) $acked);
            $sent += max(0, $acked - $before);
            foreach ((array) ($j['errors'] ?? []) as $e) {
                $this->warn($e);
            }
            $rounds++;
        } while ($batch && $acked > $before && $rounds < 200);

        $this->info(now()." Sync done: $sent changes accepted by the central.");
        flock($fh, LOCK_UN);

        return 0;
    }
}
