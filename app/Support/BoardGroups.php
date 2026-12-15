<?php

namespace App\Support;

/**
 * The transport dashboard's board groups (user, 2026-12-05): a role's tab list (roles.dashboard_tabs) may name a whole
 * group -- "group:ops", "group:admin", "group:mgmt" -- so the role sees every board of that group, the current ones and
 * those added later; "group:all" = every board. Keep in step with TAB_GROUPS in resources/src/pages/Dashboard.vue.
 */
class BoardGroups
{
    public const GROUPS = [
        'mgmt' => ['transport_owner', 'transport_profit', 'transport_indicators', 'transport_risks', 'transport_outlook'],
        'admin' => ['transport_production', 'transport_units', 'transport_daysales', 'transport_pointsales', 'transport_cashbook', 'transport_channels', 'transport_refunds', 'transport_customers', 'transport_expenses',
            'transport_payables', 'transport_suppliers', 'transport_fuel', 'transport_hr'],
        'ops' => ['transport_programming', 'transport_roster', 'transport_fleet', 'transport_departures', 'transport', 'transport_aura_parcels', 'transport_parcels',
            'transport_claims', 'transport_contacts', 'transport_monitor'],
    ];

    /** The role's list with its groups expanded; null = no restriction (no list, or "group:all"). */
    public static function expand($raw): ?array
    {
        $list = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (! is_array($list) || ! $list || in_array('group:all', $list, true)) {
            return null;
        }
        $out = [];
        foreach ($list as $t) {
            if (is_string($t) && str_starts_with($t, 'group:')) {
                array_push($out, ...(self::GROUPS[substr($t, 6)] ?? []));
            } else {
                $out[] = $t;
            }
        }

        return array_values(array_unique($out));
    }

    /** The user's boards (null = every board its permissions allow; the SuperAdmin always null). */
    public static function forUser($user): ?array
    {
        if (! $user || $user->type === 'SuperAdmin') {
            return null;
        }

        return self::expand($user->roles()->first()?->dashboard_tabs);
    }
}
