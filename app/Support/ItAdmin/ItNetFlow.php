<?php

namespace App\Support\ItAdmin;

use Illuminate\Support\Facades\DB;

/**
 * HTD-IT's network flow (App\Support\NetFlow, <x-net-flow>): ISP connection -> Firewall -> IP network -> Network device.
 * What is linked to one object of the chain, anchored on the firewall:
 *  - a firewall: itself; its ISP lines (firewall_asset_id); the networks it serves (linked_asset_id); every device whose
 *    uplink chain reaches it;
 *  - a network device: the firewall at the top of its uplink chain (then as above);
 *  - an ISP line: its firewall (then as above; its own WAN networks too);
 *  - an IP network: its firewall (then as above; itself too).
 * Answers ['isp' => ids, 'firewall' => ids, 'network' => ids, 'device' => ids]; each step opens the list ?linked= those ids.
 */
class ItNetFlow
{
    public static function linked(int $cid, string $type, int $id): array
    {
        $table = ['firewall' => 'it_assets', 'device' => 'it_assets', 'isp' => 'it_isp_connections', 'network' => 'it_networks'][$type];
        $rec = DB::table($table)->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($rec, 404);
        $fw = match ($type) {
            'firewall' => $rec->id,
            'device' => self::topFirewall($cid, $rec->id),
            'isp' => $rec->firewall_asset_id,
            'network' => $rec->linked_asset_id,
        };
        $isp = $fw ? DB::table('it_isp_connections')->where('company_id', $cid)->where('firewall_asset_id', $fw)->pluck('id')->all() : [];
        $nets = $fw ? DB::table('it_networks')->where('company_id', $cid)->where('linked_asset_id', $fw)->pluck('id')->all() : [];
        if ($type === 'isp') {
            $isp = array_values(array_unique([...$isp, $rec->id]));
            $nets = array_values(array_unique([...$nets, ...DB::table('it_networks')->where('company_id', $cid)->where('isp_id', $rec->id)->pluck('id')->all()]));
        }
        if ($type === 'network') {
            $nets = array_values(array_unique([...$nets, $rec->id]));
        }

        return ['isp' => $isp, 'firewall' => $fw ? [(int) $fw] : [], 'network' => $nets,
            'device' => $fw ? self::descendants($cid, $fw) : ($type === 'device' ? self::descendants($cid, $rec->id) : [])];
    }

    /** The firewall at the top of a device's uplink chain (null when the chain doesn't reach one). */
    private static function topFirewall(int $cid, int $id): ?int
    {
        $seen = [];
        while ($id && ! isset($seen[$id])) {
            $seen[$id] = true;
            $a = DB::table('it_assets')->where('company_id', $cid)->where('id', $id)->first(['id', 'type', 'uplink_asset_id']);
            if (! $a) {
                return null;
            }
            if ($a->type === 'Firewall') {
                return $a->id;
            }
            $id = (int) $a->uplink_asset_id;
        }

        return null;
    }

    /** Every device plugged (directly or through others) into this one. */
    private static function descendants(int $cid, int $root): array
    {
        $all = [];
        $level = [$root];
        for ($d = 0; $level && $d < 10; $d++) {
            $level = DB::table('it_assets')->where('company_id', $cid)->whereIn('uplink_asset_id', $level)->whereNotIn('id', [...$all, $root])->pluck('id')->all();
            $all = [...$all, ...$level];
        }

        return $all;
    }
}
