<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\CompanyFiles;
use App\Support\ItAdmin\ItTable;
use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * IT Admin -> Knowledge Base, as HTD-IT's (2026-12-13, `KnowledgeBaseController`): procedures with rich content (sanitized HTML),
 * ordered steps (description + notes, basic HTML), private files and passwords.
 *
 *  - Picker page: main groups (categories with 5+ active procedures, "Other" = the rest), the category drop list, the
 *    search (every word in number / title / subtitle / category / text) and the procedure on the right.
 *  - Table Mode: every procedure in the IT Admin table (ItTable).
 *  - A file is placed inside the text / a step with `kb-file:ID` (img src or a href); a password with `[[kb-secret:ID]]`,
 *    shown as ****** -- the value is revealed only to whoever opens the passwords vault (itadmin_passwords), logged.
 *  - A procedure can be about several applications (it_kb_article_applications): it shows in each one's Procedures tab.
 *
 *  GET itadmin/kb (table)  GET itadmin/kb/picker  GET itadmin/kb/search  GET itadmin/kb/{id}  POST / PUT / DELETE itadmin/kb[/{id}]
 *  POST itadmin/kb/{id}/status  POST itadmin/kb/{id}/files  GET / DELETE itadmin/kb/files/{fid}  POST itadmin/kb/secrets/{sid}/reveal
 */
class ItKbController extends ItAdminController
{
    /** Main groups (picker's top bar): categories with at least this many active procedures; the rest are "Other". */
    private const MAIN_GROUP_MIN = 5;

    /** Icon of a main group (Font Awesome); unknown ones get a folder. */
    private const GROUP_ICONS = [
        'SERVERS' => 'fa-solid fa-server', 'MITEL' => 'fa-solid fa-phone', 'PCS' => 'fa-solid fa-desktop', 'PHONES' => 'fa-solid fa-phone',
        'FIREWALL' => 'fa-solid fa-shield-halved', 'AVAYA' => 'fa-solid fa-phone-volume', 'DIAGRAMS' => 'fa-solid fa-diagram-project',
        'BLOOMBERG' => 'fa-solid fa-chart-line', 'DATABASE' => 'fa-solid fa-database', 'APACHE' => 'fa-solid fa-feather',
        'CISCO' => 'fa-solid fa-network-wired', 'SQUIDGUARD' => 'fa-solid fa-filter', 'NAGIOS' => 'fa-solid fa-heart-pulse',
        'EQUIP' => 'fa-solid fa-toolbox', 'LINUX' => 'fa-brands fa-linux', 'QNAP' => 'fa-solid fa-hard-drive', 'PRINTERS' => 'fa-solid fa-print',
        'OUTLOOK' => 'fa-solid fa-envelope', 'FIREPOWER' => 'fa-solid fa-fire', 'APPRIVER' => 'fa-solid fa-envelope-open-text',
        'VPN' => 'fa-solid fa-key', 'NETWORK' => 'fa-solid fa-network-wired', 'BACKUP' => 'fa-solid fa-floppy-disk',
    ];

    private function article(Request $request, int $id): array
    {
        $cid = $this->company($request);
        $a = DB::table('it_kb_articles')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($a, 404);

        return [$cid, $a];
    }

    /** Table Mode (HTD-IT's list.blade.php columns): ItTable answer. */
    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $cnt = fn ($t) => "(select count(*) from $t x where x.article_id = a.id)";
        $q = DB::table('it_kb_articles as a')->where('a.company_id', $cid)
            ->leftJoin('users as cu', 'cu.id', '=', 'a.created_by')->leftJoin('users as uu', 'uu.id', '=', 'a.updated_by');

        return ItTable::respond($request, $q, [
            'number' => ['sql' => 'a.number', 'type' => 'num'],
            'title' => ['sql' => 'a.title'],
            'subtitle' => ['sql' => 'a.subtitle'],
            'category' => ['sql' => 'a.category'],
            'frequency' => ['sql' => 'a.frequency'],
            'last_reviewed' => ['sql' => 'a.last_reviewed', 'type' => 'date'],
            'steps_count' => ['sql' => $cnt('it_kb_steps'), 'type' => 'num'],
            'files_count' => ['sql' => $cnt('it_kb_files'), 'type' => 'num'],
            'secrets_count' => ['sql' => $cnt('it_kb_secrets'), 'type' => 'num'],
            'applications' => ['sql' => "(select group_concat(p.name order by p.name separator ', ') from it_kb_article_applications aa join it_applications p on p.id = aa.application_id where aa.article_id = a.id)"],
            'highlight' => ['sql' => 'a.highlight'],
            'source' => ['sql' => 'a.source'],
            'created_by_name' => ['sql' => "trim(concat(coalesce(cu.firstname, ''), ' ', coalesce(cu.lastname, '')))"],
            'updated_by_name' => ['sql' => "trim(concat(coalesce(uu.firstname, ''), ' ', coalesce(uu.lastname, '')))"],
            'created_at' => ['sql' => 'a.created_at', 'type' => 'date'],
            'updated_at' => ['sql' => 'a.updated_at', 'type' => 'date'],
            'text' => ['sql' => 'a.content', 'noFilter' => true],
        ], [
            'status' => "a.status = 'Active'", 'countKey' => 'a.id', 'defaultSort' => ['category', 'asc'],
            'select' => ['a.id', 'a.number', 'a.title', 'a.subtitle', 'a.category', 'a.frequency', 'a.last_reviewed', 'a.highlight', 'a.status', 'a.source',
                'a.created_at', 'a.updated_at', DB::raw($cnt('it_kb_steps').' as steps_count'), DB::raw($cnt('it_kb_files').' as files_count'),
                DB::raw($cnt('it_kb_secrets').' as secrets_count'),
                DB::raw("(select group_concat(p.name order by p.name separator ', ') from it_kb_article_applications aa join it_applications p on p.id = aa.application_id where aa.article_id = a.id) as applications"),
                DB::raw("trim(concat(coalesce(cu.firstname, ''), ' ', coalesce(cu.lastname, ''))) as created_by_name"),
                DB::raw("trim(concat(coalesce(uu.firstname, ''), ' ', coalesce(uu.lastname, ''))) as updated_by_name")],
        ]);
    }

    /** The picker's frame: totals, main groups (with icon), "Other" count and every category for the drop list. */
    public function picker(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $counts = DB::table('it_kb_articles')->where('company_id', $cid)->where('status', 'Active')
            ->selectRaw("coalesce(nullif(category, ''), 'OTHER') as cat, count(*) as c")->groupBy('cat')->orderByDesc('c')->orderBy('cat')->pluck('c', 'cat');
        $main = $counts->filter(fn ($c, $cat) => $c >= self::MAIN_GROUP_MIN && $cat !== 'OTHER');

        return response()->json([
            'active' => (int) $counts->sum(),
            'groups' => $main->map(fn ($c, $cat) => ['key' => $cat, 'label' => Str::title(Str::lower($cat)), 'count' => $c,
                'icon' => self::GROUP_ICONS[$cat] ?? 'fa-solid fa-folder'])->values(),
            'other' => (int) $counts->except($main->keys()->all())->sum(),
            'categories' => $counts->except(['OTHER'])->sortKeys()->map(fn ($c, $cat) => ['value' => $cat, 'count' => $c])->values(),
            'can' => ['manage' => $this->can($request, 'itadmin_manage'), 'passwords' => $this->can($request, 'itadmin_passwords')],
        ]);
    }

    private function mainCategories(int $cid): array
    {
        return DB::table('it_kb_articles')->where('company_id', $cid)->where('status', 'Active')->whereNotNull('category')->where('category', '<>', '')
            ->groupBy('category')->havingRaw('count(*) >= ?', [self::MAIN_GROUP_MIN])->pluck('category')->all();
    }

    /** Picker list: every word must match the number, title, subtitle, category or the text (content + steps); grouped by category. */
    public function search(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $words = array_values(array_filter(preg_split('/\s+/', trim((string) $request->input('q')))));
        $q = DB::table('it_kb_articles as a')->where('a.company_id', $cid)
            ->when(! $request->boolean('inactive'), fn ($q) => $q->where('a.status', 'Active'))
            ->when($request->filled('category'), fn ($q) => $q->where('a.category', $request->input('category')))
            ->when($request->input('group') === 'OTHER', fn ($q) => $q->where(fn ($w) => $w->whereNull('a.category')
                ->orWhere('a.category', '')->orWhereNotIn('a.category', $this->mainCategories($cid) ?: ['~'])));
        foreach ($words as $word) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $word).'%';
            $q->where(fn ($w) => $w->where('a.title', 'like', $like)->orWhere('a.subtitle', 'like', $like)->orWhere('a.category', 'like', $like)
                ->orWhere('a.content', 'like', $like)->orWhere('a.number', ltrim($word, '#'))
                ->orWhereExists(fn ($x) => $x->from('it_kb_steps as st')->whereColumn('st.article_id', 'a.id')
                    ->where(fn ($y) => $y->where('st.description', 'like', $like)->orWhere('st.notes', 'like', $like))));
        }
        $rows = $q->orderBy('a.category')->orderBy('a.title')->limit(500)->get(['a.id', 'a.number', 'a.title', 'a.subtitle', 'a.category', 'a.status', 'a.highlight']);
        $titleHit = function ($r) use ($words) {
            $hay = mb_strtolower($r->number.' '.$r->title.' '.$r->subtitle.' '.$r->category);
            foreach ($words as $w) {
                if (! str_contains($hay, mb_strtolower(ltrim($w, '#')))) {
                    return false;
                }
            }

            return true;
        };

        return response()->json([
            'groups' => $rows->groupBy(fn ($r) => $r->category ?: 'OTHER')->map(fn ($items, $cat) => ['category' => $cat,
                'items' => $items->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'title' => $r->title, 'subtitle' => $r->subtitle,
                    'inactive' => $r->status !== 'Active', 'highlight' => $r->highlight, 'inText' => $words && ! $titleHit($r)])->values()])->values(),
            'count' => $rows->count(),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        [, $a] = $this->article($request, $id);
        $a->steps = DB::table('it_kb_steps')->where('article_id', $a->id)->orderBy('sort_order')->get(['id', 'description', 'notes']);
        $a->files = DB::table('it_kb_files')->where('article_id', $a->id)->orderBy('id')->get(['id', 'name', 'size', 'mime']);
        $a->secrets = DB::table('it_kb_secrets')->where('article_id', $a->id)->orderBy('id')->get(['id', 'label']);   // never the secret itself
        $a->application_ids = DB::table('it_kb_article_applications')->where('article_id', $a->id)->pluck('application_id');
        $a->applications = DB::table('it_applications')->whereIn('id', $a->application_ids)->orderBy('name')->get(['id', 'name']);

        return response()->json(['row' => $a]);
    }

    /** Rich text / step HTML -> safe HTML; `kb-file:ID` links survive (HTMLPurifier knows no such scheme: swapped around it). */
    private function purify(?string $html): ?string
    {
        if ($html === null || trim(strip_tags($html, '<img>')) === '') {
            return null;
        }
        static $purifier = null;
        if (! $purifier) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('Core.Encoding', 'UTF-8');
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.Allowed', 'p[style],br,hr,h1,h2,h3,h4,h5,h6,b,strong,i,em,u,s,strike,sub,sup,span[style],div[style],font[color],blockquote,pre,code,'
                .'ul,ol,li[data-list],a[href|target|rel|title],img[src|alt|title|width|height|style],table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan]');
            $config->set('CSS.AllowedProperties', 'color,background-color,text-align,font-weight,font-style,text-decoration,width,height,max-width');
            $config->set('Attr.AllowedFrameTargets', ['_blank']);
            $config->set('Attr.DefaultImageAlt', '');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
            $config->set('HTML.DefinitionID', 'itadmin-kb');
            $config->set('HTML.DefinitionRev', 1);
            if ($def = $config->maybeGetRawHTMLDefinition()) {
                $def->addAttribute('li', 'data-list', 'Enum#bullet,ordered,checked,unchecked');
            }
            $purifier = new HTMLPurifier($config);
        }
        $html = preg_replace('/(["\'])kb-file:(\d+)\1/', '$1https://kb-file.invalid/$2$1', $html);
        $html = $purifier->purify($html);

        return preg_replace('#https://kb-file\.invalid/(\d+)#', 'kb-file:$1', $html);
    }

    /** HTD-IT's inline editing of the procedures list. POST itadmin/kb/{id}/inline */
    public function inline(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        \App\Support\ItAdmin\ItInline::apply($request, $this->company($request), 'it_kb_articles', $id, [
            'number' => 'nullable|integer|min:1', 'title' => 'required|string|max:255', 'subtitle' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:80', 'frequency' => 'nullable|string|max:80', 'last_reviewed' => 'nullable|date',
        ]);

        return response()->json(['success' => true, 'message' => __('Saved')]);
    }

    public function save(Request $request, ?int $id = null)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['title' => 'required|string|max:255', 'subtitle' => 'nullable|string|max:255', 'content' => 'nullable|string|max:500000',
            'category' => 'nullable|string|max:80', 'frequency' => 'nullable|string|max:80', 'highlight' => 'nullable|in:red,green', 'last_reviewed' => 'nullable|date',
            'application_ids' => 'nullable|array|max:100', 'application_ids.*' => 'integer', 'status' => 'nullable|in:Active,Inactive',
            'number' => 'nullable|integer|min:1',
            'steps' => 'nullable|array|max:300', 'steps.*.description' => 'nullable|string|max:50000', 'steps.*.notes' => 'nullable|string|max:20000',
            'secrets' => 'nullable|array|max:30', 'secrets.*.id' => 'nullable|integer', 'secrets.*.label' => 'nullable|string|max:191', 'secrets.*.secret' => 'nullable|string|max:5000'],
            ['title.required' => __('Give the procedure a title.')]);
        if ($id) {
            $this->article($request, $id);
        }
        if (! empty($d['number']) && DB::table('it_kb_articles')->where('company_id', $cid)->where('number', $d['number'])->when($id, fn ($q) => $q->where('id', '<>', $id))->exists()) {
            abort(422, __('Another procedure already has that number.'));
        }
        $appIds = array_key_exists('application_ids', $d)
            ? DB::table('it_applications')->where('company_id', $cid)->whereIn('id', array_map('intval', (array) $d['application_ids']))->pluck('id')->all() : null;
        $uid = $request->user('api')->id;
        $row = ['title' => trim($d['title']), 'subtitle' => $d['subtitle'] ?? null, 'content' => $this->purify($d['content'] ?? null),
            'category' => isset($d['category']) && trim($d['category']) !== '' ? mb_strtoupper(trim($d['category'])) : null,   // HTD-IT: groups in capitals
            'frequency' => $d['frequency'] ?? null, 'last_reviewed' => $d['last_reviewed'] ?? null, 'number' => $d['number'] ?? null,
            'highlight' => $d['highlight'] ?? null, 'status' => $d['status'] ?? 'Active', 'updated_by' => $uid, 'updated_at' => now()]
            + ($appIds !== null ? ['application_id' => $appIds[0] ?? null] : []);
        $canSecrets = $this->can($request, 'itadmin_passwords');

        $id = DB::transaction(function () use ($id, $row, $cid, $uid, $d, $canSecrets, $appIds) {
            if ($id) {
                DB::table('it_kb_articles')->where('id', $id)->update($row);
            } else {
                $row['number'] ??= (int) DB::table('it_kb_articles')->where('company_id', $cid)->max('number') + 1;
                $id = DB::table('it_kb_articles')->insertGetId($row + ['company_id' => $cid, 'created_by' => $uid, 'created_at' => now()]);
            }
            if ($appIds !== null) {
                DB::table('it_kb_article_applications')->where('article_id', $id)->delete();
                foreach ($appIds as $a) {
                    DB::table('it_kb_article_applications')->insert(['article_id' => $id, 'application_id' => $a]);
                }
            }
            if (array_key_exists('steps', $d)) {
                DB::table('it_kb_steps')->where('article_id', $id)->delete();
                $i = 0;
                foreach ((array) $d['steps'] as $s) {
                    $desc = $this->purify($s['description'] ?? null);
                    $notes = $this->purify($s['notes'] ?? null);
                    if ($desc !== null || $notes !== null) {
                        DB::table('it_kb_steps')->insert(['article_id' => $id, 'sort_order' => $i++, 'description' => $desc, 'notes' => $notes, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
            // Passwords: only whoever opens the vault changes them; a kept row with an empty value keeps its stored secret.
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

    /** Table Mode's Status switch (HTD-IT: no row delete there -- retire it). */
    public function status(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $this->article($request, $id);
        DB::table('it_kb_articles')->where('id', $id)->update(['status' => $request->boolean('active') ? 'Active' : 'Inactive',
            'updated_by' => $request->user('api')->id, 'updated_at' => now()]);

        return response()->json(['success' => true]);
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
            foreach (['it_kb_files', 'it_kb_steps', 'it_kb_secrets', 'it_kb_article_applications'] as $t) {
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
        $fid = DB::table('it_kb_files')->insertGetId(['article_id' => $a->id, 'name' => mb_substr($f->getClientOriginalName(), 0, 255), 'path' => $path, 'mime' => $f->getClientMimeType(),
            'size' => (int) filesize(public_path($path)), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['success' => true, 'id' => $fid]);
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
        DB::table('it_credential_logs')->insert(['company_id' => $cid, 'credential_id' => null, 'credential_name' => 'KB: '.mb_substr($s->title, 0, 180),
            'user_id' => $request->user('api')->id, 'action' => 'Revealed knowledge-base secret'.($s->label ? ': '.$s->label : ''), 'ip' => $request->ip(), 'created_at' => now()]);

        return response()->json(['secret' => rescue(fn () => Crypt::decryptString($s->secret), null, false)]);
    }
}
