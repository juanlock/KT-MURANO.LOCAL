<?php

namespace App\Http\Middleware;

use App\Support\Satellite;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satellites (2026-12-04), on every API request:
 * - On a satellite: stops it when its permit is missing, expired past the grace days or revoked; and tells MySQL who
 *   is working (@sat_user) so the change journal (triggers) records it.
 * - On the central: a company with an ACTIVE satellite writes only there -- its people's changes here are refused
 *   (reading stays open). The SuperAdmin is never stopped.
 */
class SatelliteGuard
{
    public function handle(Request $request, Closure $next)
    {
        if (Satellite::on()) {
            if ($why = Satellite::blocked()) {
                $msg = [
                    'revoked' => __('This local server was disabled by KcolTech. Contact support.'),
                    'expired' => __('This local server has not synced with the central for too long. Connect it to the internet and run the sync.'),
                    'no_permit' => __('This local server has no valid permit. Run the sync with internet.'),
                ][$why];

                return response()->json(['message' => $msg, 'satellite' => $why], 423);
            }
            $user = $request->user('api');
            if ($user) {
                DB::statement('SET @sat_user = ?', [$user->id]);
            }

            return $next($request);
        }

        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) && ! $request->is('api/satellite/*')) {
            $user = $request->user('api');
            if ($user && $user->type !== 'SuperAdmin' && in_array((int) $user->company_id, self::locked(), true)) {
                return response()->json(['message' => __('This company works on its local server: make the changes there. They reach this system with the hourly sync.')], 423);
            }
        }

        return $next($request);
    }

    /** Companies with an active satellite (cached 1 minute). */
    public static function locked(): array
    {
        return Cache::remember('satellite_locked_companies', 60, fn () => Schema::hasTable('satellites')
            ? DB::table('satellites')->where('status', 'active')->pluck('company_id')->map(fn ($v) => (int) $v)->all() : []);
    }
}
