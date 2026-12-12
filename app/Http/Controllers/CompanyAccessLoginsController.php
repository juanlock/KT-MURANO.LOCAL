<?php

namespace App\Http\Controllers;

use App\Support\CompanyLogins;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * SuperAdmin -> Logins Empresas (user, 2026-12-11: "un form llamado Logins Empresas, que te muestre esta tabla y la opción
 * de cambiar el pwd y rol; solo debe ser visto por superadmin"). The access logins of EVERY company -- type admin, roles
 * that sign in with the email (roles.is_system_user) and Helpdesk -- with their role, what the role reaches, whether
 * they sign in with the email and their password when it is still a standard one (hashes can't be read back). Every
 * company always (companyFilter).
 */
class CompanyAccessLoginsController extends Controller
{
    private const SORTABLE = ['company', 'email', 'username', 'role', 'active', 'type', 'portal'];

    private function superAdmin(Request $request): object
    {
        $user = $request->user('api');
        abort_unless($user && $user->type === 'SuperAdmin', 403);

        return $user;
    }

    /**
     * ALWAYS every company, whatever is picked in the top bar (user, 2026-12-11: "¿por qué no veo los logins de todas
     * las compañías?" -- as Satellite sync); the Company filter of the screen narrows it.
     */
    private function companyFilter(Request $request): ?int
    {
        return null;
    }

    public function index(Request $request)
    {
        $this->superAdmin($request);
        $cid = $this->companyFilter($request);
        $search = trim((string) $request->input('search'));

        $rows = DB::table('users as u')
            ->join('companies as c', 'c.id', '=', 'u.company_id')
            ->leftJoin('roles as r', 'r.id', '=', 'u.role_id')
            ->whereNull('u.deleted_at')->whereNull('c.deleted_at')->where('u.company_id', '!=', 999)
            ->where('u.type', '!=', 'SuperAdmin')
            // scope=access: only the access logins; anything else (default) = EVERY login of Murano (user, 2026-12-11: "debe
            // mostrar todos los logins (pilotos, clientes...) y permitir habilitar el portal de cliente").
            ->when($request->input('scope') === 'access', fn ($q) => $q->where(fn ($w) => $w->where('u.type', 'admin')->orWhere('r.is_system_user', 1)->orWhere('r.name', 'Helpdesk')))
            ->when($request->filled('type'), fn ($q) => $q->whereRaw('LOWER(u.type) = ?', [strtolower((string) $request->input('type'))]))
            ->when($cid, fn ($q) => $q->where('u.company_id', $cid))
            // "only_company", not company_id: the app adds company_id (the company picked in the top bar) to every request.
            ->when($request->filled('only_company'), fn ($q) => $q->where('u.company_id', (int) $request->input('only_company')))
            ->when($request->filled('role'), fn ($q) => $q->where('r.name', (string) $request->input('role')))
            ->when($request->input('status') === 'disabled', fn ($q) => $q->where('u.statut', '!=', 1),
                fn ($q) => $q->when($request->input('status') !== 'all', fn ($s) => $s->where('u.statut', 1)))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('u.email', 'like', "%$search%")->orWhere('u.username', 'like', "%$search%")
                ->orWhere('u.firstname', 'like', "%$search%")->orWhere('u.lastname', 'like', "%$search%")->orWhere('c.name', 'like', "%$search%")))
            ->get(['u.id', 'u.company_id', 'c.name as company', 'c.is_live', 'c.domains', 'u.firstname', 'u.lastname', 'u.username', 'u.email',
                'u.type', 'u.statut', 'u.password', 'u.must_change_password', 'u.role_id', 'r.name as role', 'r.description as role_description',
                'r.is_system_user', 'u.portal_enabled']);

        $out = $rows->map(function ($u) {
            return [
                'portal' => strtolower((string) $u->type) === 'customer' ? (int) $u->portal_enabled === 1 : null,
                'hash' => $u->password,
                'id' => $u->id, 'company_id' => $u->company_id, 'company' => $u->company, 'is_live' => (bool) $u->is_live,
                'name' => trim($u->firstname.' '.$u->lastname), 'username' => $u->username, 'email' => $u->email, 'type' => $u->type,
                'active' => (int) $u->statut === 1, 'must_change' => (bool) $u->must_change_password,
                'role_id' => $u->role_id, 'role' => $u->role, 'role_description' => $u->role_description,
                'email_login' => (int) $u->is_system_user === 1,
            ];
        });

        $field = in_array($request->input('SortField'), self::SORTABLE, true) ? $request->input('SortField') : 'company';
        $desc = strtolower((string) $request->input('SortType', 'asc')) === 'desc';
        // Inside a company: IT Admin, Manager, Helpdesk, then the rest.
        $rank = fn ($r) => ['IT Admin' => 0, 'Manager' => 1, 'Helpdesk' => 2][$r['role']] ?? 3;
        $key = fn ($r) => is_bool($r[$field] ?? null) ? (int) $r[$field] : mb_strtolower((string) ($r[$field] ?? ''));
        $out = $out->sort(function ($a, $b) use ($key, $rank, $desc) {
            $c = $key($a) <=> $key($b);

            return ($desc ? -$c : $c) ?: ($rank($a) <=> $rank($b)) ?: strcmp((string) $a['email'], (string) $b['email']);
        })->values();

        $limit = max(1, (int) $request->input('limit', 50));
        $page = max(1, (int) $request->input('page', 1));

        // The standard-password check (bcrypt) only for the page shown: every login of Murano is hundreds of hashes.
        $pageRows = $out->slice(($page - 1) * $limit, $limit)->values()->map(function ($r) {
            $r['password'] = collect($this->standardPasswords((object) $r))->first(fn ($pw) => $this->matches($r['hash'], $pw));
            unset($r['hash']);

            return $r;
        });

        return response()->json([
            'logins' => $pageRows,
            'totalRows' => $out->count(),
            'companies' => DB::table('companies')->whereNull('deleted_at')->where('id', '!=', 999)->when($cid, fn ($q) => $q->where('id', $cid))
                ->orderBy('name')->get(['id', 'name']),
            'roles' => DB::table('roles')->whereNull('deleted_at')->where('company_id', '!=', 999)
                ->whereNotIn('name', \App\Support\CompanyRoles::SUPERADMIN_NAMES)
                ->when($cid, fn ($q) => $q->where('company_id', $cid))
                ->orderBy('name')->get(['id', 'company_id', 'name', 'description', 'is_system_user']),
        ]);
    }

    /** POST company-access-logins/{id}/password {password, must_change}: a new password (no change asked by default). */
    public function setPassword(Request $request, $id)
    {
        $me = $this->superAdmin($request);
        $data = $request->validate(['password' => 'required|string|min:8|max:100', 'must_change' => 'boolean']);
        $target = $this->target((int) $id);
        DB::table('users')->where('id', $target->id)->update([
            'password' => Hash::make($data['password']),
            'must_change_password' => (bool) ($data['must_change'] ?? false),
            'failed_logins' => 0, 'last_failed_at' => null, 'locked_until' => null,
            'updated_at' => now(),
        ]);
        \App\Support\LoginSecurity::event($target, $target->email, 'web', 'password_set', $request,
            'by '.trim($me->firstname.' '.$me->lastname).' (Logins Empresas)');

        return response()->json(['ok' => true]);
    }

    /** POST company-access-logins/{id}/role {role_id}: another role of the login's own company. */
    public function setRole(Request $request, $id)
    {
        $me = $this->superAdmin($request);
        $target = $this->target((int) $id);
        $roleId = (int) $request->input('role_id');
        $role = DB::table('roles')->where('id', $roleId)->where('company_id', $target->company_id)->whereNull('deleted_at')->first();
        abort_unless($role, 422, __('That role does not belong to this company.'));
        abort_if(in_array($role->name, \App\Support\CompanyRoles::SUPERADMIN_NAMES, true), 403);
        DB::transaction(function () use ($target, $roleId) {
            DB::table('role_user')->where('user_id', $target->id)->delete();
            DB::table('role_user')->insert(['user_id' => $target->id, 'role_id' => $roleId]);
            DB::table('users')->where('id', $target->id)->update(['role_id' => $roleId, 'updated_at' => now()]);
        });
        \App\Support\LoginSecurity::event($target, $target->email, 'web', 'role_changed', $request,
            "-> {$role->name} by ".trim($me->firstname.' '.$me->lastname).' (Logins Empresas)');

        return response()->json(['ok' => true, 'role' => $role->name, 'email_login' => (int) $role->is_system_user === 1]);
    }

    /** POST company-access-logins/{id}/portal {enabled}: turn a customer's portal on / off. */
    public function setPortal(Request $request, $id)
    {
        $me = $this->superAdmin($request);
        $target = $this->target((int) $id);
        abort_unless(strtolower((string) $target->type) === 'customer', 422, __('Only a customer has a portal.'));
        $on = $request->boolean('enabled');
        DB::table('users')->where('id', $target->id)->update(['portal_enabled' => $on ? 1 : 0, 'updated_at' => now()]);
        \App\Support\LoginSecurity::event($target, $target->email, 'web', $on ? 'portal_on' : 'portal_off', $request,
            'by '.trim($me->firstname.' '.$me->lastname).' (Logins Empresas)');

        return response()->json(['ok' => true]);
    }

    /** POST company-access-logins/{id}/active {active}: enable / disable a login (users.statut). */
    public function setActive(Request $request, $id)
    {
        $me = $this->superAdmin($request);
        $target = $this->target((int) $id);
        $on = $request->boolean('active');
        DB::table('users')->where('id', $target->id)->update(['statut' => $on ? 1 : 0, 'updated_at' => now()]);
        \App\Support\LoginSecurity::event($target, $target->email, 'web', $on ? 'enabled' : 'disabled', $request,
            'by '.trim($me->firstname.' '.$me->lastname).' (Logins Empresas)');

        return response()->json(['ok' => true]);
    }

    private function target(int $id): object
    {
        $t = DB::table('users')->where('id', $id)->whereNull('deleted_at')->first();
        abort_unless($t, 404);
        abort_if(strtolower((string) $t->type) === 'superadmin' || (int) $t->company_id === 999, 403);

        return $t;
    }

    /**
     * The passwords a login may still have from its setup: the access one, the people one and the company's own
     * C0ntr0l123$ + the first 4 letters of its domain (user, 2026-12-11) -- from its domain, else its login's prefix.
     */
    private function standardPasswords(object $u): array
    {
        static $byCompany = [];
        if (! isset($byCompany[$u->company_id])) {
            // From its domain (CompanyLogins::domain), from the company email's domain and from its slug (the IT Admin's prefix).
            $stems = array_filter([
                CompanyLogins::domain((int) $u->company_id),
                \Illuminate\Support\Str::after((string) DB::table('companies')->where('id', $u->company_id)->value('email'), '@'),
                CompanyLogins::slug((int) $u->company_id),
            ]);
            $byCompany[$u->company_id] = array_values(array_unique(array_filter(array_merge(
                [CompanyLogins::ACCESS_PASSWORD], array_values(CompanyLogins::PASSWORDS),
                array_map(fn ($s) => ($f = strtolower(substr(preg_replace('/[^A-Za-z]/', '', $s), 0, 4))) !== '' ? 'C0ntr0l123$'.$f : null, $stems)
            ))));
        }

        return $byCompany[$u->company_id];
    }

    /** bcrypt check, remembered per hash (as CompanyLoginsController). */
    private function matches(?string $hash, string $plain): bool
    {
        if (! $hash) {
            return false;
        }

        return Cache::rememberForever('login_std:'.sha1($hash.'|'.$plain), fn () => Hash::check($plain, $hash) ? 1 : 0) === 1;
    }
}
