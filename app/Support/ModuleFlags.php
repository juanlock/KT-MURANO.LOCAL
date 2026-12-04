<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Server side of System Settings -> Business Modules: settings.module_flags
 * ({key: bool}, per company). A null map or a missing key = ENABLED, same
 * rule as resources/src/config/modules.js (isModuleEnabled).
 */
class ModuleFlags
{
    /** OFF until turned on for a company (Saudi e-invoicing; PayPal invoice payments). Same list as config/modules.js defaultOff. */
    public const DEFAULT_OFF = ['zatca', 'paypal',
        // Integrations hub / webhooks and every integration (2026-10-20): their
        // settings are install-wide, so they're off unless a SuperAdmin turns one on.
        'integrations', 'woocommerce_settings', 'shopify', 'salla', 'jumia', 'prestashop',
        'quickbooks', 'xero', 'google_sheets', 'mailchimp', 'slack', 'telegram',
        // Transport (2026-11-01): trips, routes and crew of a passenger transport / tour company.
        'transport',
        // Call center (2026-11-17): campaigns, leads and agents; on for the call center type.
        'callcenter',
        // Distribución B2B (2026-11-20, Hordex): remission guides, invoicing guides, collections with deductions.
        'b2b',
        // IT Admin (2026-11-28, from HTD-IT): locations, IP networks + scans, IT assets... for companies that run their own network.
        'itadmin'];

    private static array $memo = [];

    public static function enabled(?int $companyId, string $key): bool
    {
        // A local server (satellite, 2026-12-04) carries only its modules, whatever the database says.
        if (config('satellite.mode') && ! in_array($key, (array) config('satellite.modules'), true)) {
            return false;
        }
        if (! $companyId) {
            return ! in_array($key, self::DEFAULT_OFF, true);
        }
        if (! array_key_exists($companyId, self::$memo)) {
            $raw = Setting::where('company_id', $companyId)->whereNull('deleted_at')->value('module_flags');
            $flags = is_string($raw) ? json_decode($raw, true) : $raw;
            self::$memo[$companyId] = is_array($flags) ? $flags : [];
        }

        if (in_array($key, self::DEFAULT_OFF, true)) {
            return (self::$memo[$companyId][$key] ?? false) === true;
        }

        return (self::$memo[$companyId][$key] ?? true) !== false;
    }

    /**
     * Is the module on for ANY company? (2026-10-27) The install-wide integrations
     * (WooCommerce, QuickBooks, ZATCA...) don't schedule tasks or queue jobs while
     * no company uses them. Cached 10 minutes.
     */
    public static function anyCompany(string $key): bool
    {
        return \Illuminate\Support\Facades\Cache::remember('module_any:'.$key, 600, function () use ($key) {
            foreach (Setting::whereNull('deleted_at')->whereNotNull('company_id')->pluck('company_id') as $cid) {
                if (self::enabled((int) $cid, $key)) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * 403 (staff API) when the module is switched off for the company.
     * Never for the SuperAdmin (user's rule, 2026-10-19): the system's owner
     * sees and opens every module of every company. (Business logic that
     * follows a switch -- e.g. ZATCA reporting a sale -- uses enabled().)
     */
    public static function abortUnlessEnabled(?int $companyId, string $key, int $status = 403): void
    {
        if (optional(auth('api')->user() ?? auth()->user())->type === 'SuperAdmin') {
            return;
        }
        abort_unless(self::enabled($companyId, $key), $status, "The {$key} module is turned off for this company.");
    }
}
