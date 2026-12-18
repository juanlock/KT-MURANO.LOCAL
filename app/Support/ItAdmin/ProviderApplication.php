<?php

namespace App\Support\ItAdmin;

use App\Support\CompanyFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A MultiBranch provider (it_providers.all_locations) gets its application in Applications (HTD-IT, 2026-12-17): logo +
 * details, linked by it_applications.provider_id. Called when a provider is saved / switched to MultiBranch. Re-runnable:
 * a provider that already has an application is left alone; an application of the same name not linked yet gets linked.
 */
class ProviderApplication
{
    public static function sync(int $cid, int $providerId): ?int
    {
        $p = DB::table('it_providers')->where('company_id', $cid)->where('id', $providerId)->first();
        if (! $p || ! $p->all_locations || strcasecmp((string) $p->status, 'Inactive') === 0) {
            return null;
        }
        if ($id = DB::table('it_applications')->where('company_id', $cid)->where('provider_id', $p->id)->value('id')) {
            return (int) $id;
        }
        $name = trim(preg_replace('/\s*\(.*?\)\s*/', ' ', explode(' / ', (string) $p->name)[0]));
        if ($name === '') {
            return null;
        }
        $domain = self::domainOf($p, $name);
        if ($same = DB::table('it_applications')->where('company_id', $cid)->where('name', $name)->whereNull('provider_id')->first()) {
            DB::table('it_applications')->where('id', $same->id)->update(['provider_id' => $p->id, 'updated_at' => now()]);
            if (! $same->logo && $domain) {
                self::fetchLogo($cid, (int) $same->id, $name, $domain);
            }

            return (int) $same->id;
        }
        $id = DB::table('it_applications')->insertGetId([
            'company_id' => $cid, 'name' => $name, 'category' => 'Provider', 'used_by' => 'Both', 'provider_id' => $p->id, 'status' => 'Active',
            'url' => $p->website ?: ($domain ? 'https://' . $domain : null),
            'description' => $p->service_type ? $p->service_type . ' — provider of several locations.' : 'Provider of several locations.',
            'support_phone' => $p->support_phone, 'support_email' => $p->support_email ? trim(explode(',', $p->support_email)[0]) : null,
            'support_url' => $p->portal_url ? trim(explode(' / ', $p->portal_url)[0]) : null,
            'source_note' => 'Created from provider #' . $p->id . ' (' . $p->name . ') — MultiBranch, ' . now()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($domain) {
            self::fetchLogo($cid, $id, $name, $domain);
        }

        return $id;
    }

    /** Its web domain: website, portal, support e-mail, else "{name}.com". */
    public static function domainOf(object $p, string $name): ?string
    {
        foreach ([$p->website, explode(' / ', (string) $p->portal_url)[0]] as $u) {
            $u = trim((string) $u);
            if ($u !== '' && ($h = parse_url(preg_match('#^https?://#i', $u) ? $u : 'https://' . $u, PHP_URL_HOST))) {
                return self::registrable($h);
            }
        }
        if ($p->support_email && preg_match('/@([a-z0-9.-]+\.[a-z]{2,})/i', (string) $p->support_email, $m)) {
            return self::registrable($m[1]);
        }
        $slug = Str::slug(str_replace('&', '', $name), '');

        return $slug !== '' ? $slug . '.com' : null;
    }

    private static function registrable(string $host): string
    {
        $parts = explode('.', strtolower($host));

        return count($parts) > 2 && ! in_array($parts[count($parts) - 2], ['co', 'com'], true) ? implode('.', array_slice($parts, -2)) : implode('.', $parts);
    }

    /** The provider's favicon as the application's logo (Google's favicon service). Never fatal; a dev PC skips it. */
    private static function fetchLogo(int $cid, int $appId, string $name, string $domain): void
    {
        try {
            $res = Http::timeout(10)->get('https://www.google.com/s2/favicons', ['domain' => $domain, 'sz' => 128]);
            if (! $res->successful() || strlen($res->body()) < 100) {
                return;
            }
            $path = CompanyFiles::putPhoto($cid, 'itadmin/apps', $res->body(), $name . '.png');
            if ($path) {
                DB::table('it_applications')->where('id', $appId)->update(['logo' => $path, 'updated_at' => now()]);
            }
        } catch (\Throwable $e) {
            // left without a logo
        }
    }
}
