<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\DocumentShare;
use App\Models\DocumentShareItem;
use App\Models\Permission;
use App\Services\DocumentTransfers as T;
use App\Support\CompanyFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Document Archive -> Transfers, the screens' side (2026-12-23). Sends: documents of the archive to people by a secure
 * link. Requests: a link for people to upload files into a folder. Permission documents_share (+ documents_view to see
 * the list). The public pages are DocumentTransferController.
 */
class DocumentShareController extends Controller
{
    private const SORTABLE = ['id', 'title', 'kind', 'expires_at', 'download_count', 'upload_count', 'created_at', 'last_activity_at'];

    private function can(Request $request, string $perm): void
    {
        $user = $request->user('api');
        $p = Permission::where('name', $perm)->first();
        abort_unless($user && $p && $user->hasRole($p->roles), 403, __('You do not have permission'));
    }

    /** The company a new transfer / rule belongs to: AdminSystem (999) must pick one first. */
    private function company(Request $request): int
    {
        $user = $request->user('api');
        abort_if($user && $user->type === 'SuperAdmin' && (int) $request->input('company_id') === 999, 422, __('Pick a company first'));
        $cid = (int) CompanyFiles::actingCompanyId($request);
        abort_if($cid <= 0 || $cid === 999, 422, __('Pick a company first'));

        return $cid;
    }

    public function index(Request $request)
    {
        $this->can($request, 'documents_view');
        $perPage = (int) ($request->limit ?? 20);
        $page = max(1, (int) $request->get('page', 1));
        $order = in_array($request->SortField, self::SORTABLE, true) ? $request->SortField : 'created_at';
        $dir = strtolower((string) $request->SortType) === 'asc' ? 'asc' : 'desc';

        $q = DocumentShare::query();
        if (in_array($request->kind, ['send', 'request'], true)) {
            $q->where('kind', $request->kind);
        }
        if ($request->status === 'active') {
            $q->whereNull('revoked_at')->where('expires_at', '>', now());
        } elseif ($request->status === 'closed') {
            $q->where(fn ($w) => $w->whereNotNull('revoked_at')->orWhere('expires_at', '<=', now()));
        }
        if ($request->filled('start_date')) {
            $q->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $q->whereDate('created_at', '<=', $request->end_date);
        }
        if ($request->filled('search')) {
            $s = '%'.$request->search.'%';
            $q->where(fn ($w) => $w->where('title', 'like', $s)->orWhere('recipients', 'like', $s)->orWhere('message', 'like', $s));
        }
        $total = (clone $q)->count();
        if ($perPage === -1 || $perPage > 1000) {
            $perPage = max(1, min($total, 1000));
        }
        $rows = $q->withCount('items')->orderBy($order, $dir)->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $users = DB::table('users')->whereIn('id', $rows->pluck('created_by')->filter()->unique())->pluck('username', 'id');

        return response()->json([
            'totalRows' => $total,
            'shares' => $rows->map(fn ($s) => $this->present($s, $users))->values(),
            'rules' => T::rules((int) CompanyFiles::actingCompanyId($request)),
        ]);
    }

    private function present(DocumentShare $s, $users = []): array
    {
        return [
            'id' => $s->id,
            'kind' => $s->kind,
            'title' => $s->title,
            'message' => $s->message,
            'recipients' => $s->recipientList(),
            'require_verification' => $s->require_verification,
            'has_password' => (bool) $s->password_hash,
            'expires_at' => optional($s->expires_at)->format('Y-m-d H:i:s'),
            'max_downloads' => $s->max_downloads,
            'download_count' => (int) $s->download_count,
            'max_files' => $s->max_files,
            'upload_count' => (int) $s->upload_count,
            'files' => (int) ($s->items_count ?? 0),
            'notify_owner' => $s->notify_owner,
            'lang' => $s->lang,
            'status' => $s->status(),
            'revoked_at' => optional($s->revoked_at)->format('Y-m-d H:i:s'),
            'last_activity_at' => optional($s->last_activity_at)->format('Y-m-d H:i:s'),
            'created_by_name' => $users[$s->created_by] ?? '',
            'created_at' => optional($s->created_at)->format('Y-m-d H:i:s'),
            'company_id' => $s->company_id,
        ];
    }

    public function show(Request $request, $id)
    {
        $this->can($request, 'documents_view');
        $s = DocumentShare::withCount('items')->findOrFail($id);
        $users = DB::table('users')->where('id', $s->created_by)->pluck('username', 'id');
        $data = $this->present($s, $users);
        $data['link'] = T::link($s);
        $data['folder_id'] = $s->folder_id;
        $data['folder_name'] = $s->folder_id ? DocumentFolder::withoutGlobalScopes()->where('id', $s->folder_id)->value('name') : null;
        $data['items'] = DocumentShareItem::where('share_id', $s->id)->get()->map(function ($it) {
            $d = Document::withoutGlobalScopes()->find($it->document_id);

            return ['id' => $it->id, 'document_id' => $it->document_id, 'title' => $d->title ?? '—', 'file_name' => $d->file_name ?? '',
                'size' => (int) ($d->size ?? 0), 'deleted' => ! $d || $d->deleted_at, 'download_count' => (int) $it->download_count];
        })->values();
        $docTitles = Document::withoutGlobalScopes()->whereIn('id', DB::table('document_share_events')->where('share_id', $s->id)
            ->whereNotNull('document_id')->pluck('document_id'))->pluck('title', 'id');
        $data['events'] = DB::table('document_share_events')->where('share_id', $s->id)->orderByDesc('id')->limit(500)->get()
            ->map(fn ($e) => ['id' => $e->id, 'event' => $e->event, 'email' => $e->email, 'name' => $e->name,
                'document_id' => $e->document_id, 'document' => $docTitles[$e->document_id] ?? null, 'detail' => $e->detail,
                'ip' => $e->ip, 'user_agent' => $e->user_agent, 'created_at' => $e->created_at])->values();

        return response()->json(['share' => $data]);
    }

    /** Validation shared by sends and requests; returns the columns to save. */
    private function common(Request $request, int $companyId): array
    {
        $rules = T::rules($companyId);
        $request->validate([
            'title' => 'required|string|max:191',
            'message' => 'nullable|string|max:5000',
            'expires_days' => 'required|integer|min:1|max:'.$rules['max_days'],
            'password' => 'nullable|string|min:6|max:100',
            'require_verification' => 'boolean',
            'notify_owner' => 'boolean',
            'lang' => 'nullable|in:es,en',
        ]);
        $emails = T::normaliseEmails($request->input('recipients', []));
        if ($request->boolean('require_verification') && ! $emails) {
            abort(422, __('Email verification needs at least one recipient'));
        }
        if ($blocked = T::blockedEmails($companyId, $emails)) {
            abort(422, __('These addresses are outside the domains allowed for transfers').': '.implode(', ', $blocked));
        }

        return [
            'company_id' => $companyId,
            'token' => T::newToken(),
            'title' => $request->title,
            'message' => $request->message,
            'recipients' => $emails ? json_encode($emails) : null,
            'require_verification' => $request->boolean('require_verification'),
            'password_hash' => $request->filled('password') ? Hash::make($request->password) : null,
            'expires_at' => now()->addDays((int) $request->expires_days),
            'notify_owner' => $request->boolean('notify_owner', true),
            'lang' => $request->input('lang') ?: 'es',
            'created_by' => optional($request->user('api'))->id,
        ];
    }

    public function storeSend(Request $request)
    {
        $this->can($request, 'documents_share');
        $companyId = $this->company($request);
        $request->validate(['document_ids' => 'required|array|min:1|max:100', 'max_downloads' => 'nullable|integer|min:1|max:100000']);
        $docs = Document::whereIn('id', $request->document_ids)->whereNull('deleted_at')->pluck('id');
        abort_if($docs->isEmpty(), 422, __('No documents selected'));
        $cols = $this->common($request, $companyId);

        $share = DB::transaction(function () use ($cols, $request, $docs) {
            $share = DocumentShare::create($cols + ['kind' => 'send', 'max_downloads' => $request->max_downloads ?: null]);
            foreach ($docs as $id) {
                DocumentShareItem::create(['share_id' => $share->id, 'document_id' => $id]);
            }

            return $share;
        });
        T::event($share, 'created', ['user_id' => $share->created_by, 'detail' => $docs->count().' file(s)']);
        $sent = $request->boolean('send_email', true) ? T::mailRecipients($share, optional($request->user('api'))->username) : 0;

        return response()->json(['success' => true, 'id' => $share->id, 'link' => T::link($share), 'emails' => $sent]);
    }

    public function storeRequest(Request $request)
    {
        $this->can($request, 'documents_share');
        $companyId = $this->company($request);
        $request->validate(['folder_id' => 'nullable|integer', 'max_files' => 'nullable|integer|min:1|max:1000']);
        $folder = $request->folder_id ? DocumentFolder::whereNull('deleted_at')->find($request->folder_id) : null;
        abort_if($request->folder_id && ! $folder, 422, __('Folder not found'));
        $cols = $this->common($request, $companyId);

        $share = DocumentShare::create($cols + ['kind' => 'request', 'folder_id' => $folder->id ?? null, 'max_files' => $request->max_files ?: null]);
        T::event($share, 'created', ['user_id' => $share->created_by]);
        $sent = $request->boolean('send_email', true) ? T::mailRecipients($share, optional($request->user('api'))->username) : 0;

        return response()->json(['success' => true, 'id' => $share->id, 'link' => T::link($share), 'emails' => $sent]);
    }

    public function revoke(Request $request, $id)
    {
        $this->can($request, 'documents_share');
        $s = DocumentShare::findOrFail($id);
        if (! $s->revoked_at) {
            $s->update(['revoked_at' => now()]);
            T::event($s, 'revoked', ['user_id' => optional($request->user('api'))->id]);
        }

        return response()->json(['success' => true]);
    }

    public function extend(Request $request, $id)
    {
        $this->can($request, 'documents_share');
        $s = DocumentShare::findOrFail($id);
        $max = T::rules((int) $s->company_id)['max_days'];
        $request->validate(['days' => 'required|integer|min:1|max:'.$max]);
        $s->update(['expires_at' => now()->addDays((int) $request->days), 'revoked_at' => null]);
        T::event($s, 'extended', ['user_id' => optional($request->user('api'))->id, 'detail' => $request->days.' d']);

        return response()->json(['success' => true, 'expires_at' => $s->expires_at->format('Y-m-d H:i:s')]);
    }

    public function resend(Request $request, $id)
    {
        $this->can($request, 'documents_share');
        $s = DocumentShare::findOrFail($id);
        abort_if($s->status() !== 'active', 422, __('This link is no longer active'));

        return response()->json(['success' => true, 'emails' => T::mailRecipients($s, optional($request->user('api'))->username)]);
    }

    public function rules(Request $request)
    {
        $this->can($request, 'documents_view');
        $cid = (int) CompanyFiles::actingCompanyId($request);
        $r = T::rules($cid);

        return response()->json(['max_days' => $r['max_days'], 'domains' => implode(', ', $r['domains'])]);
    }

    /** The company's rules: only an Admin of the company (documents_share + setting_system) or the SuperAdmin. */
    public function saveRules(Request $request)
    {
        $this->can($request, 'documents_share');
        $this->can($request, 'setting_system');
        $request->validate(['max_days' => 'required|integer|min:1|max:365', 'domains' => 'nullable|string|max:2000']);
        $cid = $this->company($request);
        DB::table('settings')->where('company_id', $cid)->whereNull('deleted_at')->update([
            'doc_share_max_days' => (int) $request->max_days,
            'doc_share_domains' => trim((string) $request->domains) ?: null,
        ]);

        return response()->json(['success' => true]);
    }
}
