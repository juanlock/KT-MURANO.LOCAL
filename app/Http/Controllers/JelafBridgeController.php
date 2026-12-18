<?php

namespace App\Http\Controllers;

use App\Services\JelafBridge;
use Illuminate\Http\Request;

/**
 * Puente Jelaf (2026-12-16): the office PC's two calls, both signed with its key (no Murano login on that PC).
 *  POST /api/jelaf-bridge/plan    {pc}                                   -> what to download now
 *  POST /api/jelaf-bridge/upload  {pc, code, day, status, message, data} -> one day of one report (data = Jelaf's JSON answer, base64)
 */
class JelafBridgeController extends Controller
{
    private function bridge(Request $request): object
    {
        $b = JelafBridge::verify($request->header('X-Bridge'), $request->header('X-Timestamp'), $request->header('X-Signature'), $request->getContent());
        abort_unless($b, 401, 'Firma del puente no válida (¿llave revocada o la hora de la PC desfasada?).');

        return $b;
    }

    public function plan(Request $request)
    {
        $b = $this->bridge($request);
        \Illuminate\Support\Facades\DB::table('transport_jelaf_bridges')->where('id', $b->id)
            ->update(['last_seen_at' => now(), 'last_pc' => mb_substr((string) $request->input('pc'), 0, 60) ?: null]
                // the version of puente.ps1 (2026-12-18), shown in SuperAdmin -> Satellite sync
                + ($request->filled('version') ? ['version' => mb_substr((string) $request->input('version'), 0, 40)] : []));

        return JelafBridge::plan($b);
    }

    public function upload(Request $request)
    {
        $b = $this->bridge($request);
        $d = $request->validate(['code' => 'required|string|in:'.implode(',', array_keys(JelafBridge::ITEMS)), 'day' => 'required|date',
            'status' => 'required|in:ok,error', 'message' => 'nullable|string|max:2000', 'data' => 'nullable|string|max:40000000', 'pc' => 'nullable|string|max:60']);

        return ['run' => JelafBridge::store($b, $d['code'], $d['day'], $d['status'], $d['message'] ?? null, $d['data'] ?? null, $d['pc'] ?? null)];
    }
}
