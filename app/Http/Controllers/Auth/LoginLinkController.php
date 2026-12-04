<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\LoginLinks;
use App\Support\LoginSecurity;
use App\Support\WebLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /acceso/{code} (2026-11-12): a sign-in link sent by WhatsApp (App\Support\LoginLinks). The first device that
 * opens it is the only one it works on; then the person lands on their role's home page without a password.
 */
class LoginLinkController extends Controller
{
    public function enter(Request $request, string $code)
    {
        // A link nobody has claimed yet is claimed only by a POST (2026-11-14): WhatsApp's link preview on the iPhone opened
        // the link before the person did (user agent "Safari on Mac") and took it. A plain GET never claims; it shows a
        // confirmation page and the device is registered only when the person taps "Aceptar" (the POST). So merely opening
        // the link -- a preview, a tablet that first makes you set up its browser -- does NOT burn it (user, 2026-12-04).
        if ($request->isMethod('get')) {
            $link = DB::table('login_links')->where('token_hash', hash('sha256', $code))->first(['company_id', 'user_id', 'kind', 'device_hash', 'revoked_at']);
            if ($link && ! $link->device_hash && ! $link->revoked_at) {
                $lang = (string) DB::table('settings')->where('company_id', $link->company_id)->whereNull('deleted_at')->value('default_language');
                $first = (string) DB::table('users')->where('id', $link->user_id)->value('firstname');

                return response()->view('auth.login_link_open', [
                    'code' => $code,
                    'es' => $lang === '' || str_starts_with($lang, 'es'),
                    'name' => trim($first),
                    'kind' => in_array($link->kind ?? 'phone', ['phone', 'tablet'], true) ? ($link->kind ?: 'phone') : 'phone',
                ])->header('Cache-Control', 'no-store');
            }
        }
        [$user, $reason] = LoginLinks::check($code, $request);
        if ($reason === null) {
            LoginSecurity::event($user, $user->email, 'web', 'link_login', $request);
            $done = WebLogin::complete($request, $user, true);
            // Fresh registration from the confirmation page (the POST): on a phone / tablet, welcome the person and offer
            // the home-screen icon before sending them in (user, 2026-12-04). The web session is already set by complete().
            if ($request->isMethod('post')) {
                $lang = (string) DB::table('settings')->where('company_id', $user->company_id)->whereNull('deleted_at')->value('default_language');

                return response()->view('auth.login_link_welcome', [
                    'es' => $lang === '' || str_starts_with($lang, 'es'),
                    'name' => trim((string) $user->firstname),
                    'home' => method_exists($done, 'getTargetUrl') ? $done->getTargetUrl() : \App\Providers\RouteServiceProvider::HOME,
                ])->header('Cache-Control', 'no-store');
            }

            return $done;
        }
        // An email scanner opened the link (not a real device): leave it pending and show a neutral page, so the person's
        // own phone / tablet can still claim it (user, 2026-12-04). Never a 403, never signed in.
        if ($reason === 'preview') {
            $lang = (string) DB::table('settings')->where('company_id', $user->company_id)->whereNull('deleted_at')->value('default_language');

            return response()->view('auth.login_link_preview', ['es' => $lang === '' || str_starts_with($lang, 'es')])
                ->header('Cache-Control', 'no-store');
        }
        if ($user) {
            LoginSecurity::event($user, $user->email, 'web', 'link_refused', $request, $reason);
        }
        $lang = $user ? (string) DB::table('settings')->where('company_id', $user->company_id)->whereNull('deleted_at')->value('default_language') : '';
        $es = $lang === '' || str_starts_with($lang, 'es');

        return response()->view('auth.login_link_refused', ['reason' => $reason, 'es' => $es], $reason === 'unknown' ? 404 : 403);
    }
}
