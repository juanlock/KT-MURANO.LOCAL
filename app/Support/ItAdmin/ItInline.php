<?php

namespace App\Support\ItAdmin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HTD-IT's inline editing of a list (htd-table.js openEditor -> <controller>::inlineUpdate): ONE field of one record,
 * validated with the record's own rule, references checked against the company. Only simple fields: anything that the
 * full save derives other data from (IPs, MACs, steps, passwords) stays in the form.
 *
 *   ItInline::apply($request, $cid, 'it_assets', $id, ['model' => 'nullable|string|max:191', ...], ['employee_id' => 'employees'], $extra);
 *
 * Answers [field, old value, new value]; $extra($field, $value) may throw a ValidationException for its own checks.
 */
class ItInline
{
    public static function apply(Request $request, int $cid, string $table, int $id, array $rules, array $refs = [], ?callable $extra = null): array
    {
        $field = (string) $request->input('field');
        abort_unless(isset($rules[$field]), 422, __('This field cannot be edited here.'));
        $row = DB::table($table)->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($row, 404);
        $value = $request->input('value');
        $value = is_string($value) ? trim($value) : $value;
        $value = $value === '' ? null : $value;
        validator(['value' => $value], ['value' => $rules[$field]], [], ['value' => str_replace('_', ' ', preg_replace('/_id$/', '', $field))])->validate();
        if ($value !== null && isset($refs[$field]) && ! DB::table($refs[$field])->where('company_id', $cid)->where('id', $value)->exists()) {
            throw ValidationException::withMessages(['value' => __('Not found in this company.')]);
        }
        $extra && $extra($field, $value);
        $upd = [$field => $value, 'updated_at' => now()];
        if (in_array('updated_by', \Illuminate\Support\Facades\Schema::getColumnListing($table), true)) {
            $upd['updated_by'] = $request->user('api')?->id;
        }
        DB::table($table)->where('id', $id)->update($upd);

        return [$field, $row->$field ?? null, $value];
    }
}
