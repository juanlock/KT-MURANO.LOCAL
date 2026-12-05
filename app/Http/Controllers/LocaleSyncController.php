<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;

/**
 * Syncs the Vue i18n selected language to a cookie, so the server-rendered
 * pages (Blade PDFs, and every 'web' page through SetLocale) follow the
 * language picked in the app — including the logged-out /login page, which is
 * why the cookie outlives the session.
 *
 * Cookie, not session: adding session to the API group would break
 * Passport/auth. The cookie is listed in EncryptCookies::$except so 'web'
 * routes can read what this 'api' route writes.
 */
class LocaleSyncController extends Controller
{
    public const COOKIE_NAME = 'app_locale';

    // Who set app_locale (2026-12-04): a deliberate pick by a signed-in user is
    // stamped with their id, so SetLocale honors it only for THAT user and never
    // leaks to another admin on the same device (a Spanish company's admin must
    // not inherit the English a SuperAdmin picked here first). Empty = a device
    // pick (login page) that still applies to anyone on this device.
    public const UID_COOKIE = 'app_locale_uid';

    private function localeCookies(string $appLocale, ?int $uid): array
    {
        $years = 60 * 24 * 365; // 1 year in minutes

        return [
            cookie(self::COOKIE_NAME, $appLocale, $years, '/', null, false, false, false, 'lax'),
            cookie(self::UID_COOKIE, (string) ($uid ?? ''), $years, '/', null, false, false, false, 'lax'),
        ];
    }

    public function sync(Request $request)
    {
        $locale = $request->input('locale', $request->header('X-Locale'));

        if (! is_string($locale) || $locale === '') {
            $appLocale = $request->cookie(self::COOKIE_NAME, 'en');
            return response()->json(['ok' => true, 'locale' => $appLocale]);
        }

        // Any locale the app actually ships (en/fr/es/ar), not just ar vs en
        // — SetLocale validates against this same list.
        $locale = strtolower(substr($locale, 0, 5));
        $appLocale = isset(SetLocale::SUPPORTED[$locale]) ? $locale : 'en';

        $response = response()->json(['ok' => true, 'locale' => $appLocale]);
        foreach ($this->localeCookies($appLocale, optional($request->user('api'))->id) as $cookie) {
            $response->cookie($cookie);
        }

        return $response;
    }

    /**
     * Guest-accessible counterpart to sync() above -- that one lives under
     * the auth:api-protected group, so the logged-out /login page (which
     * needed its own selectable language per an explicit ask -- it was
     * silently defaulting to Spanish for every visitor, see the
     * 2026_09_24_140000 migration) has no way to reach it. Same cookie,
     * same 1-year lifetime; just a plain GET a login-page link can point at
     * with no auth/CSRF requirements, redirecting back to where it came from.
     */
    public function setGuestLocale(Request $request)
    {
        $locale = strtolower(substr((string) $request->query('locale', ''), 0, 5));
        $appLocale = isset(SetLocale::SUPPORTED[$locale]) ? $locale : 'en';

        // Only ever redirect back to a same-site path -- never follow an
        // absolute/external `redirect` value (open-redirect guard).
        $redirect = $request->query('redirect', '/login');
        if (! is_string($redirect) || ! str_starts_with($redirect, '/') || str_starts_with($redirect, '//')) {
            $redirect = '/login';
        }

        // A guest pick: no owner, so it applies to anyone on this device.
        $response = redirect($redirect);
        foreach ($this->localeCookies($appLocale, null) as $cookie) {
            $response->cookie($cookie);
        }

        return $response;
    }
}
