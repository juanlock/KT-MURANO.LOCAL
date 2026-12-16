<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Sign-in links (user's request, 2026-11-12): for staff who use WhatsApp but not passwords (Turismo's pilots and
 * hostesses). The company's admin makes a link in Company logins and sends it by WhatsApp; the person taps it and is in.
 *
 * Safety:
 *  - the link works on ONE device only: the first device whose owner taps "Aceptar" on the confirmation page claims it
 *    (its device key, the HttpOnly cookie LoginSecurity::DEVICE_COOKIE, is bound to the link); any other device is refused
 *    and the attempt is logged. Merely opening the link (a preview, a tablet still setting up its browser) does NOT claim
 *    it (2026-12-04): the bind happens on the POST from "Aceptar", so an unfinished open leaves the link valid;
 *  - a link nobody opened stops working after UNUSED_DAYS; the admin can make a new one (the old one dies) or remove it;
 *  - only staff logins (employee, sales agent, supplier), or an admin login whose role has ADMIN_PERMISSION (2026-12-01):
 *    never a SuperAdmin or a customer;
 *  - a disabled or deleted login, or a locked one, can't enter; everything goes to login_events;
 *  - no password and no two-step code are asked: the bound device is the second factor.
 */
class LoginLinks
{
    public const UNUSED_DAYS = 7;

    public const TYPES = ['employee', 'sales_agent', 'supplier'];

    /** The permission that lets an ADMIN login have a link too (user, 2026-12-01: Julio, Turismo's Director, enters from
     *  his phone with a WhatsApp link; an older person, no passwords). Given to a role on purpose, never by default. */
    public const ADMIN_PERMISSION = 'login_link_admin';

    public static function allowedFor(object $user): bool
    {
        if (in_array((string) $user->type, self::TYPES, true)) {
            return true;
        }
        if ((string) $user->type !== 'admin') {
            return false;   // never a SuperAdmin or a customer
        }

        return DB::table('role_user')->join('permission_role', 'permission_role.role_id', '=', 'role_user.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('role_user.user_id', $user->id)->where('permissions.name', self::ADMIN_PERMISSION)->exists();
    }

    /** The kinds of device a link can be for (2026-12-04): a phone or a tablet. */
    public const KINDS = ['phone', 'tablet'];

    /**
     * A new link for this login (user, 2026-12-04: a person may have several phones / a tablet, so a login can hold more
     * than one live link). $kind = phone | tablet. $replaceId revokes that one link first ("link nuevo" on a single row);
     * without it the new link is added next to the others. Returns the link's address.
     */
    public static function create(object $user, ?object $by, string $kind = 'phone', ?int $replaceId = null, ?string $note = null): string
    {
        $kind = in_array($kind, self::KINDS, true) ? $kind : 'phone';
        $code = Str::random(32);
        DB::transaction(function () use ($user, $by, $code, $kind, $replaceId, $note) {
            if ($replaceId) {
                DB::table('login_links')->where('id', $replaceId)->where('user_id', $user->id)->whereNull('revoked_at')
                    ->update(['revoked_at' => now(), 'updated_at' => now()]);
            }
            DB::table('login_links')->insert([
                'company_id' => $user->company_id, 'user_id' => $user->id, 'kind' => $kind,
                ...(Schema::hasColumn('login_links', 'note') ? ['note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 80) : null] : []),
                'token_hash' => hash('sha256', $code), 'token_enc' => Crypt::encryptString($code),
                'expires_at' => now()->addDays(self::UNUSED_DAYS), 'created_by' => $by->id ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return self::url((int) $user->company_id, $code);
    }

    /** Revoke every live link of a login (when it is disabled / removed). */
    public static function revoke(int $userId): int
    {
        return DB::table('login_links')->where('user_id', $userId)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /** Revoke ONE link of a login (the X on a single device row). */
    public static function revokeLink(int $linkId, int $userId): int
    {
        return DB::table('login_links')->where('id', $linkId)->where('user_id', $userId)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    public static function url(int $companyId, string $code): string
    {
        return rtrim(PublicUrl::base($companyId), '/').'/acceso/'.$code;
    }

    /** user id => its live links (a LIST, 2026-12-04: several per login, each with its device), for Company logins. */
    public static function states(array $userIds): array
    {
        $hasKind = \Illuminate\Support\Facades\Schema::hasColumn('login_links', 'kind');
        $out = [];
        foreach (DB::table('login_links')->whereIn('user_id', $userIds ?: [0])->whereNull('revoked_at')->orderBy('id')->get() as $l) {
            try {
                $url = self::url((int) $l->company_id, Crypt::decryptString($l->token_enc));
            } catch (\Throwable $e) {
                $url = null;   // APP_KEY changed: the admin makes a new one
            }
            $expired = ! $l->device_hash && $l->expires_at && now()->greaterThan($l->expires_at);
            $out[$l->user_id][] = [
                'id' => (int) $l->id, 'kind' => $hasKind ? ($l->kind ?: 'phone') : 'phone', 'url' => $url, 'note' => $l->note ?? null,
                'state' => $l->device_hash ? 'bound' : ($expired ? 'expired' : 'pending'),
                'device' => $l->device_name, 'claimed_ip' => $l->claimed_ip, 'claimed_at' => $l->claimed_at, 'last_used_at' => $l->last_used_at,
                'uses' => (int) $l->uses, 'expires_at' => $l->expires_at, 'created_at' => $l->created_at,
                'info' => isset($l->device_info) && $l->device_info ? json_decode($l->device_info, true) : null, 'last_ip' => $l->last_ip ?? null,
            ];
        }

        return $out;
    }

    /**
     * What can be known of the device that claims a link (user, 2026-12-16): the system and its version, the browser, the
     * model when the browser tells it (Android; an iPad / iPhone never gives its own name), and what the confirmation
     * page's script read (screen, language, time zone). A web page can never read the name given to the device.
     */
    private static function deviceInfo(Request $request): array
    {
        $ua = mb_substr((string) $request->userAgent(), 0, 400);
        $c = json_decode((string) $request->input('dev', ''), true);
        $c = is_array($c) ? $c : [];
        $clean = fn ($k, $n = 60) => isset($c[$k]) && is_scalar($c[$k]) ? mb_substr(strip_tags((string) $c[$k]), 0, $n) : null;
        $touch = (int) ($c['touch'] ?? 0);
        $os = match (true) {
            (bool) preg_match('/iPad.*OS ([\d_]+)/', $ua, $m) => 'iPadOS '.str_replace('_', '.', $m[1]),
            (bool) preg_match('/iPhone OS ([\d_]+)/', $ua, $m) => 'iOS '.str_replace('_', '.', $m[1]),
            str_contains($ua, 'Macintosh') && $touch > 1 => 'iPadOS'.(preg_match('/Version\/([\d.]+)/', $ua, $m) ? ' '.$m[1] : ''),
            (bool) preg_match('/Android ([\d.]+)/', $ua, $m) => 'Android '.$m[1],
            (bool) preg_match('/Windows NT ([\d.]+)/', $ua, $m) => 'Windows'.($m[1] === '10.0' ? ' 10/11' : ' '.$m[1]),
            (bool) preg_match('/Mac OS X ([\d_]+)/', $ua, $m) => 'macOS '.str_replace('_', '.', $m[1]),
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };
        $type = match (true) {
            str_contains($ua, 'iPad') || (str_contains($ua, 'Macintosh') && $touch > 1) => 'iPad',
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'Android') && ! str_contains($ua, 'Mobile') => 'Android tablet',
            str_contains($ua, 'Android') => 'Android phone',
            default => 'PC',
        };
        $browser = match (true) {
            (bool) preg_match('/Edg[A-Za-z]*\/([\d.]+)/', $ua, $m) => 'Edge '.$m[1],
            (bool) preg_match('/CriOS\/([\d.]+)/', $ua, $m) => 'Chrome '.$m[1],
            (bool) preg_match('/FxiOS\/([\d.]+)/', $ua, $m) => 'Firefox '.$m[1],
            (bool) preg_match('/Chrome\/([\d.]+)/', $ua, $m) => 'Chrome '.$m[1],
            (bool) preg_match('/Firefox\/([\d.]+)/', $ua, $m) => 'Firefox '.$m[1],
            (bool) preg_match('/Version\/([\d.]+).*Safari/', $ua, $m) => 'Safari '.$m[1],
            default => null,
        };
        $model = $clean('model', 60);
        if (! $model && preg_match('/Android [\d.]+; ([^;)]+?)(?: Build|\))/', $ua, $m) && trim($m[1]) !== 'K') {
            $model = trim($m[1]);
        }

        return array_filter([
            'type' => $type, 'model' => $model, 'os' => $os, 'browser' => $browser,
            'screen' => $clean('screen', 30), 'lang' => $clean('lang', 20), 'tz' => $clean('tz', 50),
            'ua' => $ua,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Known mail-scanner / datacenter IP prefixes that detonate links (Microsoft Safe Links lives on 2a01:111::/32). */
    private const SCANNER_IP_PREFIXES = ['2a01:111:'];

    /**
     * Does this request look like an email link scanner / bot rather than a real phone or computer? Such a request may
     * open the link (a preview) but must never claim the device. Signals: no / bot-ish user agent, an operating system
     * our parser cannot name (scanners use generic agents), or a known mail-scanner IP range.
     */
    private static function looksAutomated(Request $request): bool
    {
        $ua = trim((string) $request->userAgent());
        if ($ua === '' || preg_match('/bot|crawl|spider|preview|scan|fetch|monitor|slurp|headless|phantom|python|curl|wget|go-http|okhttp|java\/|libwww|facebookexternalhit|whatsapp|telegram|skype|bing|google/i', $ua)) {
            return true;
        }
        if (str_contains(NetworkAccess::deviceName($ua), 'unknown system')) {
            return true;   // iPhone / iPad / Android / Windows / Mac / Linux are all named; "unknown" is bot-ish
        }
        $ip = (string) $request->ip();
        foreach (self::SCANNER_IP_PREFIXES as $p) {
            if (str_starts_with($ip, $p)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Opening /acceso/{code}: [user, null] to sign in, [user, 'preview'] when an email scanner opened it (do not claim,
     * do not refuse -- the link stays pending), or [null|user, reason] to refuse
     * (unknown, revoked, expired, other_device, not_allowed, disabled, locked).
     */
    public static function check(string $code, Request $request): array
    {
        if (! preg_match('/^[A-Za-z0-9]{32}$/', $code)) {
            return [null, 'unknown'];
        }
        $link = DB::table('login_links')->where('token_hash', hash('sha256', $code))->first();
        if (! $link) {
            return [null, 'unknown'];
        }
        $user = \App\Models\User::whereKey($link->user_id)->where('company_id', $link->company_id)->whereNull('deleted_at')->first();
        if (! $user) {
            return [null, 'unknown'];
        }
        if ($link->revoked_at) {
            return [$user, 'revoked'];
        }
        if (! self::allowedFor($user)) {
            return [$user, 'not_allowed'];
        }
        if ((int) $user->statut !== 1) {
            return [$user, 'disabled'];
        }
        if (! empty($user->locked_until) && now()->lessThan($user->locked_until)) {
            return [$user, 'locked'];
        }

        $key = (string) $request->cookie(LoginSecurity::DEVICE_COOKIE, '');
        if ($link->device_hash) {
            if (strlen($key) < 40 || ! hash_equals($link->device_hash, hash('sha256', $key))) {
                return [$user, 'other_device'];
            }
            DB::table('login_links')->where('id', $link->id)->update(['last_used_at' => now(), 'uses' => $link->uses + 1, 'updated_at' => now(),
                ...(Schema::hasColumn('login_links', 'last_ip') ? ['last_ip' => $request->ip()] : [])]);

            return [$user, null];
        }

        // First opening: this device claims the link (only if nobody else did in between).
        if ($link->expires_at && now()->greaterThan($link->expires_at)) {
            return [$user, 'expired'];
        }
        // Email link scanners (Microsoft Safe Links / Outlook, Google, Proofpoint...) "detonate" the link from their own
        // servers and would claim it before the person does (user, 2026-12-04: Hotmail opened the tablet link as
        // "Browser on unknown system" from a Microsoft IP and burned it; the real tablet then got "no funciona aquí").
        // A bot-looking request never binds the device: the link stays pending so the real phone / tablet can claim it.
        if (self::looksAutomated($request)) {
            return [$user, 'preview'];
        }
        if (strlen($key) < 40) {
            $key = Str::random(64);
            Cookie::queue(Cookie::make(LoginSecurity::DEVICE_COOKIE, $key, 60 * 24 * 365 * 5, '/', null, $request->isSecure(), true, false, 'lax'));
            // LoginSecurity::signedIn() runs next and reads this cookie from the request: give it the same key,
            // or it would make (and send) another one and the link would no longer match this device.
            $request->cookies->set(LoginSecurity::DEVICE_COOKIE, $key);
        }
        $claimed = DB::table('login_links')->where('id', $link->id)->whereNull('device_hash')->update([
            'device_hash' => hash('sha256', $key), 'device_name' => mb_substr(NetworkAccess::deviceName((string) $request->userAgent()), 0, 120),
            'claimed_ip' => $request->ip(), 'claimed_at' => now(), 'last_used_at' => now(), 'uses' => 1, 'updated_at' => now(),
            ...(Schema::hasColumn('login_links', 'device_info') ? ['device_info' => json_encode(self::deviceInfo($request)), 'last_ip' => $request->ip()] : []),
        ]);

        return $claimed ? [$user, null] : [$user, 'other_device'];
    }
}
