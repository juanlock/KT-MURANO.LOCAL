<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\ItAdmin\ItCatalog;
use App\Support\ItAdmin\ItDroplists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * IT Admin -> Settings -> Droplists as HTD-IT's DroplistsController (2026-12-14): the editable drop lists of the forms, grouped
 * by form. Each list: its options (name, IT area, on / off, order), add, rename (the records using it follow), delete (only when
 * nothing uses it -- else switch it off). Locked options (the code relies on them) are always on and keep their name.
 * Permission itadmin_lists; per acting company.
 */
class ItDroplistsController extends ItAdminController
{
    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_lists');
        $cid = $this->company($request);
        $lists = [];
        foreach (ItDroplists::lists() as $key => [$form, $label, $cols, $hasArea]) {
            $opts = [];
            foreach (ItDroplists::all($cid, $key) as $v => $o) {
                $opts[] = ['id' => $o['id'], 'value' => (string) $v, 'active' => $o['active'], 'area' => $o['area'], 'locked' => $o['locked'],
                    'used' => ItDroplists::usage($cid, $key, (string) $v)];
            }
            $lists[] = ['key' => $key, 'form' => $form, 'label' => $label, 'has_area' => $hasArea, 'suggestions' => ! $cols, 'options' => $opts];
        }

        return response()->json(['lists' => $lists, 'areas' => ItCatalog::AREAS]);
    }

    /** Save one list: rows[] = {id?, value, active, area, delete?} in the order shown. */
    public function save(Request $request, string $list)
    {
        $this->allow($request, 'itadmin_lists');
        $cid = $this->company($request);
        $def = ItDroplists::lists()[$list] ?? abort(404);
        [, , $cols, $hasArea, $locked] = $def;
        $rows = (array) $request->input('rows', []);
        $byId = collect(ItDroplists::all($cid, $list))->mapWithKeys(fn ($o, $v) => [$o['id'] => (string) $v]);
        $done = [];

        DB::transaction(function () use ($rows, $cid, $list, $cols, $hasArea, $locked, $byId, &$done) {
            $seen = [];
            $order = 0;
            foreach ($rows as $r) {
                $id = (int) ($r['id'] ?? 0);
                $old = $id ? ($byId[$id] ?? null) : null;
                $value = trim(preg_replace('/\s+/', ' ', (string) ($r['value'] ?? '')));
                $isLocked = $old !== null && in_array($old, $locked, true);
                $area = $hasArea && isset(ItCatalog::AREAS[$r['area'] ?? '']) ? $r['area'] : ($hasArea ? 'building' : null);

                if (! empty($r['delete'])) {
                    if ($old === null) {
                        continue;
                    }
                    if ($isLocked) {
                        throw ValidationException::withMessages(['rows' => __('":v" is used by the system -- it cannot be removed.', ['v' => $old])]);
                    }
                    if (($n = ItDroplists::usage($cid, $list, $old)) > 0) {
                        throw ValidationException::withMessages(['rows' => __('":v" is used by :n record(s) -- switch it off instead.', ['v' => $old, 'n' => $n])]);
                    }
                    DB::table('it_droplist_options')->where('id', $id)->where('company_id', $cid)->delete();
                    $done[] = __('removed :v', ['v' => $old]);
                    continue;
                }
                if ($value === '') {
                    throw ValidationException::withMessages(['rows' => __('Every option needs a name.')]);
                }
                if (isset($seen[mb_strtolower($value)])) {
                    throw ValidationException::withMessages(['rows' => __('":v" is twice in the list.', ['v' => $value])]);
                }
                $seen[mb_strtolower($value)] = true;
                $active = ! empty($r['active']) || $isLocked;
                $row = ['value' => $value, 'active' => $active ? 1 : 0, 'area' => $area, 'sort_order' => ++$order, 'updated_at' => now()];

                if ($old === null) {
                    DB::table('it_droplist_options')->insert($row + ['company_id' => $cid, 'list' => $list, 'created_at' => now()]);
                    $done[] = __('added :v', ['v' => $value]);
                    continue;
                }
                if ($isLocked && $value !== $old) {
                    throw ValidationException::withMessages(['rows' => __('":v" is used by the system -- it cannot be renamed.', ['v' => $old])]);
                }
                if ($value !== $old) {
                    $n = 0;
                    foreach ($cols as $col) { // a rename: the records using the old value follow it
                        [$t, $c] = explode('.', $col);
                        $n += DB::table($t)->where('company_id', $cid)->where($c, $old)->update([$c => $value]);
                    }
                    if ($list === 'service_types') { // the providers' "Also provides" follow it too
                        $n += ItDroplists::renameAlsoProvides($cid, $old, $value);
                    }
                    $done[] = __('renamed :a -> :b', ['a' => $old, 'b' => $value]) . ($n ? " ($n)" : '');
                }
                DB::table('it_droplist_options')->where('id', $id)->where('company_id', $cid)->update($row);
            }
        });
        ItDroplists::forget();

        return response()->json(['message' => __('Saved') . ($done ? ' -- ' . implode(', ', $done) : '')]);
    }
}
