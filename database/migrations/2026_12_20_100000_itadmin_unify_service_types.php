<?php

use App\Support\ItAdmin\ItDroplists;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * IT Admin as HTD-IT on 2026-12-18 (2026-12-20): the provider's "Service type" (+ "Also provides") and the service's "Type"
 * become ONE droplist `service_types`. Per company: the records are remapped to the unified names, and the options of the
 * two old lists (provider_types, service_categories) are merged into the new one (active / area kept), then removed.
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_droplist_options')) {
            return;
        }
        $map = ItDroplists::SERVICE_TYPE_MAP;
        DB::transaction(function () use ($map) {
            foreach ($map as $old => $new) {
                DB::table('it_services')->where('category', $old)->update(['category' => $new]);
                DB::table('it_providers')->where('service_type', $old)->update(['service_type' => $new]);
            }
            foreach (DB::table('it_providers')->whereNotNull('other_service_types')->where('other_service_types', '<>', '')->get(['id', 'other_service_types']) as $p) {
                $types = ItDroplists::splitTypes($p->other_service_types);
                $newTypes = array_values(array_unique(array_map(fn ($v) => $map[$v] ?? $v, $types)));
                $text = implode(', ', $newTypes);
                if ($text !== $p->other_service_types) {
                    DB::table('it_providers')->where('id', $p->id)->update(['other_service_types' => $text]);
                }
            }

            $companies = DB::table('it_droplist_options')->whereIn('list', ['provider_types', 'service_categories'])->distinct()->pluck('company_id');
            foreach ($companies as $cid) {
                $have = DB::table('it_droplist_options')->where('company_id', $cid)->where('list', 'service_types')->pluck('value')->map(fn ($v) => mb_strtolower($v))->all();
                $order = (int) DB::table('it_droplist_options')->where('company_id', $cid)->where('list', 'service_types')->max('sort_order');
                if (! $have) { // the unified defaults first, in HTD-IT's order
                    foreach (ItDroplists::SERVICE_TYPES as $v => $area) {
                        DB::table('it_droplist_options')->insertOrIgnore(['company_id' => $cid, 'list' => 'service_types', 'value' => $v, 'area' => $area,
                            'active' => 1, 'sort_order' => ++$order, 'created_at' => now(), 'updated_at' => now()]);
                        $have[] = mb_strtolower($v);
                    }
                }
                $old = DB::table('it_droplist_options')->where('company_id', $cid)->whereIn('list', ['provider_types', 'service_categories'])->orderBy('sort_order')->get();
                foreach ($old as $o) { // a company's own types (added / renamed by hand) are kept
                    $v = $map[$o->value] ?? $o->value;
                    if (! in_array(mb_strtolower($v), $have, true)) {
                        DB::table('it_droplist_options')->insertOrIgnore(['company_id' => $cid, 'list' => 'service_types', 'value' => $v, 'area' => $o->area ?: 'building',
                            'active' => $o->active, 'sort_order' => ++$order, 'created_at' => now(), 'updated_at' => now()]);
                        $have[] = mb_strtolower($v);
                    }
                }
                DB::table('it_droplist_options')->where('company_id', $cid)->whereIn('list', ['provider_types', 'service_categories'])->delete();
            }
            // The device's "Provider / Vendor" text (details.provider_vendor) becomes its linked provider (it_assets.provider_id) when a
            // provider of the company has that name; the text is removed either way (it is no longer a field), kept in the notes if unmatched.
            foreach (DB::table('it_assets')->where('details', 'like', '%provider_vendor%')->get(['id', 'company_id', 'details', 'provider_id', 'notes']) as $a) {
                $det = (array) json_decode((string) $a->details, true);
                if (! array_key_exists('provider_vendor', $det)) {
                    continue;
                }
                $txt = trim((string) $det['provider_vendor']);
                unset($det['provider_vendor']);
                $upd = ['details' => $det ? json_encode($det, JSON_UNESCAPED_UNICODE) : null];
                if ($txt !== '') {
                    $pid = DB::table('it_providers')->where('company_id', $a->company_id)->where('name', $txt)->value('id')
                        ?? DB::table('it_providers')->where('company_id', $a->company_id)->where('name', 'like', $txt . '%')->orderBy('id')->value('id');
                    if ($pid && ! $a->provider_id) {
                        $upd['provider_id'] = $pid;
                    } elseif (! $pid) {
                        $upd['notes'] = trim(($a->notes ? $a->notes . "\n" : '') . 'Provider / Vendor: ' . $txt);
                    }
                }
                DB::table('it_assets')->where('id', $a->id)->update($upd);
            }
        });
        ItDroplists::forget();
    }

    public function down(): void
    {
        // One-way merge (the two vocabularies cannot be split back reliably): restore from the backup.
    }
};
