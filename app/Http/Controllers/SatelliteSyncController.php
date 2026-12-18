<?php

namespace App\Http\Controllers;

use App\Support\Satellite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/satellite/sync (2026-12-04): a satellite sends its changes (and, with none, just says it's alive).
 * Signed with its key: X-Satellite (id), X-Timestamp, X-Signature = HMAC-SHA256(key, timestamp + "." + body).
 * Answers the last change applied (acked) and a fresh signed permit; a revoked satellite gets status revoked.
 */
class SatelliteSyncController extends Controller
{
    public function sync(Request $request)
    {
        $t0 = microtime(true);
        abort_if(Satellite::on(), 404);
        $sat = DB::table('satellites')->where('id', (int) $request->header('X-Satellite'))->first();
        abort_unless($sat, 401);
        $ts = (int) $request->header('X-Timestamp');
        $sig = hash_hmac('sha256', $ts.'.'.$request->getContent(), Crypt::decryptString($sat->key_enc));
        abort_unless(abs(time() - $ts) < 900 && hash_equals($sig, (string) $request->header('X-Signature')), 401);

        $body = json_decode($request->getContent(), true) ?: [];
        $changes = (array) ($body['changes'] ?? []);
        $log = ['satellite_id' => $sat->id, 'received' => count($changes), 'ip' => $request->ip(),
            'version' => mb_substr((string) ($body['version'] ?? ''), 0, 40), 'pending' => (int) ($body['pending'] ?? 0), 'created_at' => now()];
        // What came, by kind and table (user, 2026-12-18: "cuántas tablas o registros se subieron, borraron o cambiaron").
        $ops = ['i' => 0, 'u' => 0, 'd' => 0];
        $perTable = [];
        foreach ($changes as $c) {
            $op = (string) ($c['op'] ?? '');
            if (isset($ops[$op])) {
                $ops[$op]++;
            }
            $tbl = (string) ($c['tbl'] ?? '?');
            $perTable[$tbl] = ($perTable[$tbl] ?? 0) + 1;
        }
        arsort($perTable);
        $detail = [];
        foreach ($perTable as $tbl => $n) {
            $detail[] = "$tbl $n";
        }
        $log += ['inserted' => $ops['i'], 'updated' => $ops['u'], 'deleted' => $ops['d'], 'tables' => count($perTable),
            'tables_detail' => $detail ? mb_substr(implode(', ', $detail), 0, 1000) : null];

        if ($sat->status !== 'active') {
            DB::table('satellite_syncs')->insert($log + ['status' => 'refused', 'message' => "status {$sat->status}", 'ms' => (int) ((microtime(true) - $t0) * 1000)]);
            DB::table('satellites')->where('id', $sat->id)->update(['last_ip' => $request->ip(), 'version' => $log['version']]);

            return response()->json(['ok' => false, 'status' => $sat->status, 'acked' => (int) $sat->last_seq], $sat->status === 'revoked' ? 403 : 409);
        }

        [$applied, $skipped, $errors] = Satellite::apply($sat, $changes);
        $permit = Satellite::permitFor($sat);
        DB::table('satellites')->where('id', $sat->id)->update([
            'last_sync_at' => now(), 'last_ip' => $request->ip(), 'version' => $log['version'],
            'permit_expires_at' => now()->addDays((int) config('satellite.permit_days')),
        ]);
        DB::table('satellite_syncs')->insert($log + [
            'status' => $errors ? ($applied ? 'warning' : 'error') : 'ok', 'applied' => $applied, 'skipped' => $skipped,
            'errors' => count($errors), 'message' => $errors ? mb_substr(implode("\n", $errors), 0, 4000) : null,
            'ms' => (int) ((microtime(true) - $t0) * 1000),
        ]);

        return response()->json(['ok' => true, 'status' => 'active', 'acked' => (int) $sat->last_seq, 'applied' => $applied, 'errors' => $errors, 'permit' => $permit]);
    }
}
