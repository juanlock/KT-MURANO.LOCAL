<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\CompanyFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> Knowledge Base (2026-11-29, from HTD-IT): how-to articles -- text, ordered steps (each with its notes), private files
 * and secrets. A secret is encrypted and revealed only to whoever opens the passwords vault (itadmin_passwords), logged in the
 * vault's log. Plain text everywhere (shown as typed): no HTML is stored, so nothing typed can run in the page.
 *
 *  GET itadmin/kb?search&category   GET itadmin/kb/{id}   POST / PUT / DELETE itadmin/kb[/{id}]
 *  POST itadmin/kb/{id}/files   GET / DELETE itadmin/kb/files/{fid}   POST itadmin/kb/secrets/{sid}/reveal
 */
class ItKbController extends ItAdminController
{
    private function article(Request $request, int $id): array
    {
        $cid = $this->company($request);
        $a = DB::table('it_kb_articles')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($a, 404);

        return [$cid, $a];
    }

    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $s = trim((string) $request->query('search', ''));
        $q = DB::table('it_kb_articles as a')->leftJoin('it_applications as p', 'p.id', '=', 'a.application_id')->where('a.company_id', $cid)
            ->when($request->filled('category'), fn ($q) => $q->where('a.category', $request->category))
            ->when($request->filled('status'), fn ($q) => $q->where('a.status', $request->status))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('a.title', 'like', "%$s%")->orWhere('a.subtitle', 'like', "%$s%")->orWhere('a.content', 'like', "%$s%")
                ->orWhereExists(fn ($x) => $x->from('it_kb_steps as st')->whereColumn('st.article_id', 'a.id')->where(fn ($y) => $y->where('st.description', 'like', "%$s%")->orWhere('st.notes', 'like', "%$s%")))));
        $total = (clone $q)->count();
        $limit = (int) ($request->limit ?: 20);
        $rows = $q->orderByDesc('a.highlight')->orderBy('a.number')->orderBy('a.title')->offset(max(0, ((int) $request->page - 1) * $limit))->limit($limit > 0 ? $limit : 100000)
            ->get(['a.id', 'a.number', 'a.title', 'a.subtitle', 'a.category', 'a.frequency', 'a.highlight', 'a.last_reviewed', 'a.status', 'a.updated_at', 'p.name as application']);
        foreach ($rows as $r) {
            $r->steps = DB::table('it_kb_steps')->where('article_id', $r->id)->count();
            $r->files = DB::table('it_kb_files')->where('article_id', $r->id)->count();
        }

        return response()->json(['rows' => $rows, 'totalRows' => $total,
            'categories' => DB::table('it_kb_articles')->where('company_id', $cid)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')]);
    }

    public function show(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        [, $a] = $this->article($request, $id);
        $a->steps = DB::table('it_kb_steps')->where('article_id', $a->id)->orderBy('sort_order')->get(['id', 'description', 'notes']);
        $a->files = DB::table('it_kb_files')->where('article_id', $a->id)->orderBy('id')->get(['id', 'name', 'size', 'mime']);
        $a->secrets = DB::table('it_kb_secrets')->where('article_id', $a->id)->orderBy('id')->get(['id', 'label']);   // never the secret itself

        return response()->json(['row' => $a]);
    }

    public function save(Request $request, ?int $id = null)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['title' => 'required|string|max:255', 'subtitle' => 'nullable|string|max:255', 'content' => 'nullable|string|max:200000',
            'category' => 'nullable|string|max:80', 'frequency' => 'nullable|string|max:80', 'highlight' => 'boolean', 'last_reviewed' => 'nullable|date',
            'application_id' => 'nullable|integer', 'status' => 'nullable|in:Active,Inactive', 'number' => 'nullable|integer|min:0',
            'steps' => 'nullable|array|max:200', 'steps.*.description' => 'nullable|string|max:20000', 'steps.*.notes' => 'nullable|string|max:20000',
            'secrets' => 'nullable|array|max:30', 'secrets.*.id' => 'nullable|integer', 'secrets.*.label' => 'nullable|string|max:191', 'secrets.*.secret' => 'nullable|string|max:5000']);
        if (! empty($d['application_id']) && ! DB::table('it_applications')->where('company_id', $cid)->where('id', $d['application_id'])->exists()) {
            abort(422, __('Not found in this company.'));
        }
        if ($id) {
            $this->article($request, $id);
        }
        $uid = $request->user('api')->id;
        $row = collect($d)->only(['title', 'subtitle', 'content', 'category', 'frequency', 'last_reviewed', 'application_id', 'number'])->all()
            + ['highlight' => ! empty($d['highlight']), 'status' => $d['status'] ?? 'Active', 'updated_by' => $uid, 'updated_at' => now()];
        $canSecrets = $this->can($request, 'itadmin_passwords');

        $id = DB::transaction(function () use ($id, $row, $cid, $uid, $d, $canSecrets) {
            if ($id) {
                DB::table('it_kb_articles')->where('id', $id)->update($row);
            } else {
                $row['number'] ??= (int) DB::table('it_kb_articles')->where('company_id', $cid)->max('number') + 1;
                $id = DB::table('it_kb_articles')->insertGetId($row + ['company_id' => $cid, 'created_by' => $uid, 'created_at' => now()]);
            }
            if (array_key_exists('steps', $d)) {
                DB::table('it_kb_steps')->where('article_id', $id)->delete();
                foreach (array_values(array_filter((array) $d['steps'], fn ($s) => trim((string) ($s['description'] ?? '')) !== '' || trim((string) ($s['notes'] ?? '')) !== '')) as $i => $s) {
                    DB::table('it_kb_steps')->insert(['article_id' => $id, 'sort_order' => $i, 'description' => $s['description'] ?? null, 'notes' => $s['notes'] ?? null,
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
            // Secrets: only whoever opens the vault changes them; a kept row with an empty value keeps its stored secret.
            if ($canSecrets && array_key_exists('secrets', $d)) {
                $keep = [];
                foreach ((array) $d['secrets'] as $s) {
                    $label = trim((string) ($s['label'] ?? ''));
                    $value = (string) ($s['secret'] ?? '');
                    if (! empty($s['id']) && DB::table('it_kb_secrets')->where('article_id', $id)->where('id', $s['id'])->exists()) {
                        DB::table('it_kb_secrets')->where('id', $s['id'])->update(['label' => $label ?: null, 'updated_at' => now()] + ($value !== '' ? ['secret' => Crypt::encryptString($value)] : []));
                        $keep[] = (int) $s['id'];
                    } elseif ($value !== '') {
                        $keep[] = DB::table('it_kb_secrets')->insertGetId(['article_id' => $id, 'label' => $label ?: null, 'secret' => Crypt::encryptString($value), 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
                DB::table('it_kb_secrets')->where('article_id', $id)->whereNotIn('id', $keep ?: [0])->delete();
            }

            return $id;
        });

        return response()->json(['success' => true, 'id' => $id]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        [$cid, $a] = $this->article($request, $id);
        DB::transaction(function () use ($a, $cid) {
            foreach (DB::table('it_kb_files')->where('article_id', $a->id)->get() as $f) {
                if (CompanyFiles::owns($f->path, $cid, 'itadmin')) {
                    @unlink(public_path($f->path));
                }
            }
            foreach (['it_kb_files', 'it_kb_steps', 'it_kb_secrets'] as $t) {
                DB::table($t)->where('article_id', $a->id)->delete();
            }
            DB::table('it_kb_articles')->where('id', $a->id)->delete();
        });

        return response()->json(['success' => true]);
    }

    public function uploadFile(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        [$cid, $a] = $this->article($request, $id);
        $request->validate(['file' => 'required|file|max:30720']);
        $f = $request->file('file');
        $path = CompanyFiles::putUpload($cid, 'itadmin/kb', $f, true);
        CompanyFiles::protect(public_path(CompanyFiles::dir($cid, 'itadmin', true)));
        DB::table('it_kb_files')->insert(['article_id' => $a->id, 'name' => mb_substr($f->getClientOriginalName(), 0, 255), 'path' => $path, 'mime' => $f->getClientMimeType(),
            'size' => (int) filesize(public_path($path)), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    private function file(Request $request, int $fid): array
    {
        $cid = $this->company($request);
        $f = DB::table('it_kb_files as f')->join('it_kb_articles as a', 'a.id', '=', 'f.article_id')->where('a.company_id', $cid)->where('f.id', $fid)->first(['f.*']);
        abort_unless($f && CompanyFiles::owns($f->path, $cid, 'itadmin'), 404);

        return [$cid, $f];
    }

    public function downloadFile(Request $request, int $fid)
    {
        $this->allow($request, 'itadmin_view');
        [, $f] = $this->file($request, $fid);

        return CompanyFiles::download($f->path, $f->name);
    }

    public function deleteFile(Request $request, int $fid)
    {
        $this->allow($request, 'itadmin_manage');
        [, $f] = $this->file($request, $fid);
        @unlink(public_path($f->path));
        DB::table('it_kb_files')->where('id', $f->id)->delete();

        return response()->json(['success' => true]);
    }

    public function revealSecret(Request $request, int $sid)
    {
        $this->allow($request, 'itadmin_passwords');
        $cid = $this->company($request);
        $s = DB::table('it_kb_secrets as s')->join('it_kb_articles as a', 'a.id', '=', 's.article_id')->where('a.company_id', $cid)->where('s.id', $sid)
            ->first(['s.secret', 's.label', 'a.title']);
        abort_unless($s, 404);
        DB::table('it_credential_logs')->insert(['company_id' => $cid, 'credential_id' => null, 'credential_name' => 'KB: ' . mb_substr($s->title, 0, 180),
            'user_id' => $request->user('api')->id, 'action' => 'Revealed knowledge-base secret' . ($s->label ? ': ' . $s->label : ''), 'ip' => $request->ip(), 'created_at' => now()]);

        return response()->json(['secret' => rescue(fn () => Crypt::decryptString($s->secret), null, false)]);
    }
}
