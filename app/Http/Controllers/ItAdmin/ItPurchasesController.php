<?php

namespace App\Http\Controllers\ItAdmin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * IT Admin -> Purchases, HTD-IT's row work (2026-12-13, `PurchasesController`): the list itself is ItCatalog's kind
 * `purchases`; here the buttons of each line and the Amazon Business order report import.
 *
 *  POST itadmin/purchases/{id}/state {state: pending|non_inventory}       Non-inventory / back to pending
 *  GET  itadmin/purchases/{id}/search?q=                                 devices to link (suggested by model tokens when q is empty)
 *  POST itadmin/purchases/{id}/link {asset_id}   DELETE itadmin/purchases/{id}/assets/{asset}
 *  POST itadmin/purchases/import/check (file)  ->  {token, new, updated, skipped}     POST itadmin/purchases/import/run {token}
 */
class ItPurchasesController extends ItAdminController
{
    /** Amazon's Class values that are devices (HTD-IT's PurchaseItem::DEVICE_CLASS). */
    private const DEVICE_CLASS = '/computer|laptop|notebook|desktop|monitor|display|printer|scanner|phone|tablet|router|switch|firewall|access point|network|server|storage|nas|ups|camera|projector/i';

    private function line(Request $request, int $id): array
    {
        $cid = $this->company($request);
        $p = DB::table('it_purchases')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($p, 404);

        return [$cid, $p];
    }

    private function who(Request $request): string
    {
        $u = $request->user('api');

        return trim($u->firstname.' '.$u->lastname) ?: (string) $u->username;
    }

    private function restate(Request $request, object $p): void
    {
        $n = DB::table('it_purchase_assets')->where('purchase_id', $p->id)->count();
        DB::table('it_purchases')->where('id', $p->id)->update(['state' => $n >= max(1, (int) $p->quantity) ? 'assets' : 'pending',
            'handled_by' => $this->who($request), 'handled_at' => now(), 'updated_at' => now()]);
    }

    public function state(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        [, $p] = $this->line($request, $id);
        $state = $request->validate(['state' => 'required|in:pending,non_inventory'])['state'];
        DB::table('it_purchases')->where('id', $p->id)->update(['state' => $state, 'handled_by' => $this->who($request), 'handled_at' => now(), 'updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function search(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        [$cid, $p] = $this->line($request, $id);
        $taken = DB::table('it_purchase_assets')->where('purchase_id', $p->id)->pluck('asset_id')->all();
        $base = DB::table('it_assets')->where('company_id', $cid)->whereNotIn('id', $taken ?: [0])->where('status', '<>', 'Retired');
        $label = fn ($a) => ['id' => $a->id, 'label' => $a->asset_tag.' — '.$a->type.($a->model ? ' · '.trim($a->manufacturer.' '.$a->model) : '')
            .($a->purchase_date ? ' · '.__('bought').' '.$a->purchase_date : '')];
        $cols = ['id', 'asset_tag', 'type', 'manufacturer', 'model', 'purchase_date'];
        $term = trim((string) $request->input('q'));
        if ($term !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';
            $rows = (clone $base)->where(fn ($w) => $w->where('asset_tag', 'like', $like)->orWhere('model', 'like', $like)->orWhere('serial_number', 'like', $like)
                ->orWhere('manufacturer', 'like', $like)->orWhere('details', 'like', $like))->orderBy('asset_tag')->limit(25)->get($cols);

            return response()->json(['rows' => $rows->map($label)->values()]);
        }
        // Suggestions: model / part tokens with a digit (T125, AP1300, 7010...) found in the device's make + model.
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
        $tokens = collect(preg_split('/[\s,|()\/]+/', $p->model.' '.$p->part_number.' '.$p->title))->map($norm)
            ->filter(fn ($t) => strlen($t) >= 4 && preg_match('/\d/', $t))->unique()->values();
        $rows = $tokens->isEmpty() ? collect() : (clone $base)->get($cols)->filter(function ($a) use ($tokens, $norm) {
            $n = $norm($a->manufacturer.$a->model);

            return $n !== '' && $tokens->contains(fn ($t) => str_contains($n, $t) || (strlen($n) >= 5 && str_contains($t, $n)));
        })->take(15);

        return response()->json(['rows' => $rows->map($label)->values(), 'suggested' => true]);
    }

    /** Ties a device to the line: purchase date / provider when it has none, the order in its Source; "Assets" once all units are linked. */
    public function link(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        [$cid, $p] = $this->line($request, $id);
        $aid = (int) $request->validate(['asset_id' => 'required|integer'])['asset_id'];
        $a = DB::table('it_assets')->where('company_id', $cid)->where('id', $aid)->first();
        abort_unless($a, 422, __('Not found in this company.'));
        DB::transaction(function () use ($request, $p, $a) {
            DB::table('it_purchase_assets')->insertOrIgnore(['purchase_id' => $p->id, 'asset_id' => $a->id, 'created_at' => now(), 'updated_at' => now()]);
            $set = array_filter(['purchase_date' => $a->purchase_date ? null : $p->order_date, 'provider_id' => $a->provider_id ? null : $p->provider_id]);
            $note = 'Purchase '.($p->order_id ?: '#'.$p->id).($p->order_date ? " ({$p->order_date})" : '').': '.mb_substr($p->title, 0, 80);
            if (! str_contains((string) $a->source_note, (string) ($p->order_id ?: $note))) {
                $set['source_note'] = trim(trim((string) $a->source_note)."\n".$note);
            }
            if ($set) {
                DB::table('it_assets')->where('id', $a->id)->update($set + ['updated_at' => now()]);
            }
            $this->restate($request, $p);
        });

        return response()->json(['success' => true, 'message' => __(':tag linked to the purchase', ['tag' => $a->asset_tag])]);
    }

    public function unlink(Request $request, int $id, int $asset)
    {
        $this->allow($request, 'itadmin_manage');
        [, $p] = $this->line($request, $id);
        DB::table('it_purchase_assets')->where('purchase_id', $p->id)->where('asset_id', $asset)->delete();
        $this->restate($request, $p);

        return response()->json(['success' => true]);
    }

    // ---- Amazon Business order report (CSV): step 1 = check (dry run, kept private under storage/), step 2 = import

    private function importDir(int $cid): string
    {
        $dir = storage_path("app/itadmin-purchase-import/$cid");
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    public function importCheck(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:20480']);
        $token = (string) Str::uuid();
        $request->file('file')->move($this->importDir($cid), "$token.csv");
        $path = $this->importDir($cid)."/$token.csv";
        $r = $this->amazon($cid, $path, false);
        if ($r['error']) {
            @unlink($path);
            abort(422, $r['error']);
        }

        return response()->json(['token' => $token, 'name' => $request->file('file')->getClientOriginalName()] + $r);
    }

    public function importRun(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $token = $request->validate(['token' => 'required|uuid'])['token'];
        $path = $this->importDir($cid)."/$token.csv";
        abort_unless(is_file($path), 422, __('The file is gone — upload it again.'));
        $r = DB::transaction(fn () => $this->amazon($cid, $path, true));
        @unlink($path);

        return response()->json($r + ['success' => true]);
    }

    /** One report -> it_purchases, a row per order line; cancelled / free lines skipped; re-runnable (a line keeps its review decision). */
    private function amazon(int $cid, string $path, bool $write): array
    {
        $out = ['new' => 0, 'updated' => 0, 'skipped' => 0, 'error' => null];
        $h = @fopen($path, 'r');
        if (! $h) {
            return ['error' => __('The file cannot be read.')] + $out;
        }
        $head = array_map(fn ($c) => trim((string) $c, "\xEF\xBB\xBF \""), fgetcsv($h) ?: []);
        if (! in_array('Order ID', $head, true) || ! in_array('Title', $head, true)) {
            fclose($h);

            return ['error' => __('This is not an Amazon Business order report (no "Order ID" / "Title" columns).')] + $out;
        }
        $providerId = DB::table('it_providers')->where('company_id', $cid)->where('name', 'Amazon Business')->value('id');
        $seen = [];
        $clean = fn ($v) => ($v = trim(str_replace(['="', '"'], '', (string) $v))) === '' ? null : $v;
        $date = fn ($v) => ($v = $clean($v)) && ($t = strtotime($v)) ? date('Y-m-d', $t) : null;
        while (($cells = fgetcsv($h)) !== false) {
            if (count($cells) === 1 && trim((string) $cells[0]) === '') {
                continue;
            }
            $r = array_combine($head, array_slice(array_pad($cells, count($head), ''), 0, count($head)));
            if (($r['Order Status'] ?? '') === 'Cancelled' || ((float) ($r['Purchase PPU'] ?? 0) == 0 && (float) ($r['Item Net Total'] ?? 0) == 0)) {
                $out['skipped']++;
                continue;
            }
            $orderId = $clean($r['Order ID'] ?? null);
            $asin = $clean($r['ASIN'] ?? null);
            $base = $orderId.'|'.($asin ?: md5((string) ($r['Title'] ?? '')));   // same ASIN twice in one order (two shipments) = its own line
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $key = $base.($seen[$base] > 1 ? '|'.$seen[$base] : '');
            $class = $clean($r['Class'] ?? null);
            $data = ['provider_id' => $providerId, 'order_date' => $date($r['Order Date'] ?? null), 'order_id' => $orderId ? mb_substr($orderId, 0, 60) : null, 'asin' => $asin,
                'title' => $clean($r['Title'] ?? null) ?? '—', 'brand' => $clean($r['Brand'] ?? null), 'model' => $clean($r['Item model number'] ?? null),
                'part_number' => $clean($r['Part number'] ?? null), 'category' => $clean($r['Amazon-Internal Product Category'] ?? null), 'class' => $class,
                'is_device' => (bool) preg_match(self::DEVICE_CLASS, (string) $class), 'quantity' => max(1, (int) ($r['Item Quantity'] ?? 1)),
                'unit_price' => is_numeric($r['Purchase PPU'] ?? null) ? (float) $r['Purchase PPU'] : null,
                'total' => is_numeric($r['Item Net Total'] ?? null) ? (float) $r['Item Net Total'] : null,
                'buyer' => $clean($r['Account User'] ?? null), 'received_date' => $date($r['Received Date'] ?? null), 'updated_at' => now()];
            $existing = DB::table('it_purchases')->where('company_id', $cid)->where('source', 'amazon')->where('line_key', $key)->value('id');
            $existing ? $out['updated']++ : $out['new']++;
            if ($write) {
                $existing ? DB::table('it_purchases')->where('id', $existing)->update($data)
                    : DB::table('it_purchases')->insert($data + ['company_id' => $cid, 'source' => 'amazon', 'line_key' => $key, 'state' => 'pending', 'created_at' => now()]);
            }
        }
        fclose($h);

        return $out;
    }
}
