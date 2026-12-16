<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Support\CompanyLogins;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * GET company-logins (user's rule, 2026-10-25): "Company logins" in the profile
 * menu, for the company's admin only (an admin login whose role has
 * company_logins_view; not the SuperAdmin) -- every login of the
 * acting company with its role, the role's accesses and its password when it
 * is still the standard one of its type (CompanyLogins). Passwords are stored
 * hashed: a changed one can't be read back and shows as "custom".
 */
class CompanyLoginsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user('api');
        abort_unless($this->allowed($user), 403, 'Your role cannot see the company logins.');
        $cid = \App\Support\CompanyFiles::actingCompanyId($request);

        // By group (user, 2026-11-21: "lo hace super pesado cargar"): the list opens on the logins that run the application
        // (access logins + staff with a working role); plain employees / suppliers / agents and the customers load only when
        // their tab is opened, the customers with a search and a limit. Disabled logins only on request.
        $group = in_array($request->group, ['access', 'staff', 'customers'], true) ? $request->group : 'access';
        $withDisabled = $request->boolean('disabled');
        $generic = ['Employee', 'Customer', 'Supplier', 'Sales Agent', 'Online Store'];
        $base = fn () => DB::table('users as u')->where('u.company_id', $cid)->whereNull('u.deleted_at')
            ->leftJoin('role_user as ru', 'ru.user_id', '=', 'u.id')->leftJoin('roles as r', 'r.id', '=', DB::raw('COALESCE(ru.role_id, u.role_id)'));
        $inGroup = function ($q, string $g) use ($generic) {
            if ($g === 'customers') {
                return $q->whereIn('u.type', ['customer', 'Online_store']);
            }
            if ($g === 'staff') {
                return $q->whereIn('u.type', ['employee', 'sales_agent', 'supplier'])
                    ->where(fn ($w) => $w->whereNull('r.name')->orWhereIn('r.name', $generic));
            }

            return $q->where(fn ($w) => $w->where('u.type', 'admin')->orWhere(fn ($s) => $s->whereIn('u.type', ['employee', 'sales_agent', 'supplier'])
                ->whereNotNull('r.name')->whereNotIn('r.name', $generic)));
        };
        $counts = [];
        foreach (['access', 'staff', 'customers'] as $g) {
            $counts[$g] = $inGroup($base(), $g)->when(! $withDisabled, fn ($q) => $q->where('u.statut', 1))->distinct()->count('u.id');
        }
        $disabledCount = $inGroup($base(), $group)->where('u.statut', '!=', 1)->distinct()->count('u.id');
        $limit = $group === 'customers' ? 150 : 2000;
        $search = trim((string) $request->search);
        $ids = $inGroup($base(), $group)->when(! $withDisabled, fn ($q) => $q->where('u.statut', 1))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('u.firstname', 'like', "%$search%")->orWhere('u.lastname', 'like', "%$search%")
                ->orWhere('u.email', 'like', "%$search%")->orWhere('u.username', 'like', "%$search%")))
            ->distinct()->limit($limit)->pluck('u.id');

        $users = DB::table('users')->whereIn('id', $ids)
            ->orderByRaw("FIELD(type, 'admin', 'employee', 'sales_agent', 'supplier', 'customer', 'Online_store')")->orderBy('firstname')
            ->get(['id', 'firstname', 'lastname', 'username', 'email', 'email_login', 'type', 'statut', 'password', 'role_id', 'portal_enabled']);
        $roleIds = DB::table('role_user')->whereIn('user_id', $users->pluck('id'))->pluck('role_id', 'user_id');
        $roles = DB::table('roles')->whereIn('id', $roleIds->values()->merge($users->pluck('role_id'))->filter()->unique())
            ->get(['id', 'name', 'label', 'description', 'is_system_user'])->keyBy('id');
        $perms = DB::table('permission_role as pr')->join('permissions as p', 'p.id', '=', 'pr.permission_id')
            ->whereIn('pr.role_id', $roles->keys())->where('p.name', 'not like', 'menu_hide:%')
            ->get(['pr.role_id', 'p.name'])->groupBy('role_id')->map(fn ($g) => $g->pluck('name')->values());

        $assigned = $this->assignedPatients($cid, $users->pluck('id')->all());
        // The job title of each employee login (HRM -> designation), for the Function column.
        $jobs = DB::table('employees as e')->leftJoin('designations as d', 'd.id', '=', 'e.designation_id')
            ->whereIn('e.user_id', $users->pluck('id'))->whereNull('e.deleted_at')->pluck('d.designation', 'e.user_id');
        $types = ['admin' => null, 'employee' => 'employee', 'customer' => 'customer', 'supplier' => 'supplier', 'sales_agent' => 'sales_agent', 'Online_store' => 'online_store'];
        // Sign-in links by WhatsApp (2026-11-12): the live link of each login, and who may have one.
        $links = \Illuminate\Support\Facades\Schema::hasTable('login_links') ? \App\Support\LoginLinks::states($users->pluck('id')->all()) : [];
        $phones = DB::table('employees')->whereIn('user_id', $users->pluck('id'))->whereNull('deleted_at')->pluck('phone', 'user_id');
        // Sign in with the username (2026-11-22); the email only where it's on and doesn't repeat behind the same door.
        $emailCounts = DB::table('users')->whereIn('email', $users->pluck('email')->filter())->whereNull('deleted_at')
            ->selectRaw("email, type = 'customer' as cust, COUNT(*) n")->groupBy('email', 'cust')->get()
            ->mapWithKeys(fn ($r) => [mb_strtolower($r->email).'|'.(int) $r->cust => (int) $r->n]);

        // The web link's address (2026-12-01): the company's public address, computed once.
        $webBase = rtrim(\App\Support\PublicUrl::base((int) $cid), '/').'/login?u=';

        return response()->json([
            'logins' => $users->map(function ($u) use ($roleIds, $roles, $types, $assigned, $jobs, $links, $phones, $emailCounts, $webBase) {
                $role = $roles[$roleIds[$u->id] ?? $u->role_id] ?? null;
                // Its type's standard password, else the access one (a helpdesk agent is an employee).
                $candidates = array_filter([$u->type === 'admin' ? null : (CompanyLogins::PASSWORDS[$types[$u->type] ?? ''] ?? null), CompanyLogins::ACCESS_PASSWORD]);
                $standard = collect($candidates)->first(fn ($pw) => $this->matches($u->password, $pw));

                return [
                    'id' => $u->id, 'name' => trim($u->firstname.' '.$u->lastname), 'username' => $u->username, 'email' => $u->email,
                    'type' => $u->type, 'active' => (int) $u->statut === 1,
                    'portal' => $u->type === 'customer' ? (int) $u->portal_enabled === 1 : null,
                    // Hospital staff: the patients they have today (null = not hospital staff).
                    'patients' => $assigned[$u->id] ?? null,
                    'role_id' => $role->id ?? null, 'role' => $role->name ?? null, 'role_description' => $role->description ?? null,
                    'role_label' => $role->label ?? null, 'job' => $jobs[$u->id] ?? null,
                    'password' => $standard,
                    'standard_password' => reset($candidates) ?: null,
                    'links' => $links[$u->id] ?? [],
                    'link_allowed' => \App\Support\LoginLinks::allowedFor($u),
                    // The web link (2026-12-01): the normal sign-in page with the username filled in (password asked).
                    'web_url' => $webBase.rawurlencode((string) $u->username),
                    'phone' => $phones[$u->id] ?? null,
                    // Signs in with the email = its role is a system user (2026-12-08), shown read-only.
                    'email_login' => $u->type === 'SuperAdmin' || (int) ($role->is_system_user ?? 0) === 1,
                    'email_unique' => ($emailCounts[mb_strtolower((string) $u->email).'|'.(int) ($u->type === 'customer')] ?? 0) === 1
                        && ! str_ends_with((string) $u->email, '@placeholder.murano.local'),
                ];
            })->values(),
            'role_permissions' => $perms,
            'can_email_login' => $this->isItAdminOrSuper($user),
            'group' => $group, 'counts' => $counts, 'disabled_count' => $disabledCount,
            'limited' => $group === 'customers' && $counts['customers'] > $limit && $search === '' ? $limit : null,
        ]);
    }

    /**
     * POST company-logins/{id}/password (2026-11-03): the company's admin sets a new
     * password for a login of the company, from the same table (a custom one can't be
     * shown). Never a SuperAdmin nor the admin's own login (that's Profile). Like any
     * password an admin sets for someone else it isn't checked against the rules; by
     * default the person must choose their own at the next sign-in. Unlocks the login.
     */
    public function setPassword(Request $request, $id)
    {
        $user = $request->user('api');
        abort_unless($this->allowed($user), 403, 'Your role cannot change the company logins.');
        $cid = \App\Support\CompanyFiles::actingCompanyId($request);
        $data = $request->validate(['password' => 'required|string|min:6|max:100', 'must_change' => 'boolean']);
        $target = DB::table('users')->where('id', (int) $id)->where('company_id', $cid)->whereNull('deleted_at')->first();
        abort_unless($target, 404);
        abort_if((int) $target->id === (int) $user->id, 422, 'That is your own login: change it in Profile.');
        abort_if(strtolower((string) $target->type) === 'superadmin', 403);

        DB::transaction(function () use ($target, $data) {
            DB::table('users')->where('id', $target->id)->update([
                'password' => Hash::make($data['password']),
                'must_change_password' => (bool) ($data['must_change'] ?? true),
                'failed_logins' => 0, 'last_failed_at' => null, 'locked_until' => null,
                'updated_at' => now(),
            ]);
        });
        \App\Support\LoginSecurity::event($target, $target->email, 'web', 'password_set', $request,
            'by '.trim($user->firstname.' '.$user->lastname).' (Company logins)');

        return response()->json(['ok' => true]);
    }

    /**
     * POST company-logins/{id}/link (2026-11-12): a new sign-in link for a staff login, to send by WhatsApp
     * (App\Support\LoginLinks: first device only). Any earlier link of that login stops working.
     */
    public function makeLink(Request $request, $id)
    {
        $user = $request->user('api');
        abort_unless($this->allowed($user), 403, 'Your role cannot change the company logins.');
        $target = $this->target($request, (int) $id, $user, true);
        abort_unless(\App\Support\LoginLinks::allowedFor($target), 422, 'Only staff logins (employees, sales agents, suppliers) can have a link.');
        abort_unless((int) $target->statut === 1, 422, 'That login is disabled.');
        // phone / tablet (2026-12-04); replace_id = make a new link in place of that one (its device stops working).
        $kind = in_array($request->input('kind'), \App\Support\LoginLinks::KINDS, true) ? $request->input('kind') : 'phone';
        $replaceId = $request->filled('replace_id') ? (int) $request->input('replace_id') : null;
        $url = \App\Support\LoginLinks::create($target, $user, $kind, $replaceId, $request->input('note'));
        \App\Support\LoginSecurity::event($target, $target->email, 'web', 'link_created', $request,
            'by '.trim($user->firstname.' '.$user->lastname).' (Company logins, '.$kind.')');

        return response()->json(['ok' => true, 'url' => $url]);
    }

    /** POST company-logins/{id}/link-note {link_id, note} (user, 2026-12-16): the reference text of a link (which phone / tablet). */
    public function linkNote(Request $request, $id)
    {
        $user = $request->user('api');
        abort_unless($this->allowed($user), 403, 'Your role cannot change the company logins.');
        $target = $this->target($request, (int) $id, $user, true);
        $note = trim((string) $request->input('note'));
        $n = \Illuminate\Support\Facades\DB::table('login_links')->where('id', (int) $request->input('link_id'))->where('user_id', $target->id)
            ->update(['note' => $note !== '' ? mb_substr($note, 0, 80) : null, 'updated_at' => now()]);
        abort_unless($n, 404);

        return response()->json(['ok' => true]);
    }

    /**
     * POST company-logins/{id}/email-login {on} (user's rule, 2026-11-22): this login may also sign in with its email.
     * Only the company's IT Admin or the SuperAdmin, and only when the email doesn't repeat behind the same door in all of
     * Murano (App\Support\LoginLookup).
     */
    public function setEmailLogin(Request $request, $id)
    {
        $user = $request->user('api');
        abort_unless($this->isItAdminOrSuper($user), 403, __('Only the IT Admin or the SuperAdmin can do this.'));
        $target = $this->target($request, (int) $id, $user);
        $on = $request->boolean('on');
        if ($on) {
            abort_unless(\App\Support\LoginLookup::emailIsFree(\App\Models\User::findOrFail($target->id)), 422,
                __('That email is used by another login in Murano: this login signs in with its username only.'));
        }
        DB::table('users')->where('id', $target->id)->update(['email_login' => $on ? 1 : 0, 'updated_at' => now()]);
        \App\Support\LoginSecurity::event($target, $target->email, 'web', $on ? 'email_login_on' : 'email_login_off', $request,
            'by '.trim($user->firstname.' '.$user->lastname).' (Company logins)');

        return response()->json(['ok' => true]);
    }

    /**
     * POST company-logins/{id}/username {username} (user, 2026-11-22): rename the login's username -- what it signs in
     * with. IT Admin / SuperAdmin; unique in all of Murano (whatever the case, deleted logins included: the column is
     * unique), no spaces or @.
     */
    public function setUsername(Request $request, $id)
    {
        $user = $request->user('api');
        abort_unless($this->isItAdminOrSuper($user), 403, __('Only the IT Admin or the SuperAdmin can do this.'));
        $target = $this->target($request, (int) $id, $user);
        $name = trim((string) $request->input('username'));
        abort_unless(preg_match('/^[A-Za-z0-9._\-]{3,60}$/', $name), 422,
            __('The username takes 3 to 60 letters, numbers, dot, dash or underscore (no spaces or @).'));
        abort_if(DB::table('users')->where('id', '!=', $target->id)->whereRaw('LOWER(username) = ?', [mb_strtolower($name)])->exists(), 422,
            __('That username is already used in Murano: choose another one.'));
        $old = $target->username;
        DB::table('users')->where('id', $target->id)->update(['username' => $name, 'updated_at' => now()]);
        \App\Support\LoginSecurity::event($target, $target->email, 'web', 'username_changed', $request,
            "$old -> $name by ".trim($user->firstname.' '.$user->lastname).' (Company logins)');

        return response()->json(['ok' => true, 'username' => $name]);
    }

    /** The company's IT Admin (role) or the SuperAdmin. */
    private function isItAdminOrSuper($user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->type === 'SuperAdmin') {
            return true;
        }

        return DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->where('ru.user_id', $user->id)
            ->whereIn('r.name', array_merge([\App\Support\CompanyRoles::ADMIN], \App\Support\CompanyRoles::OLD_ADMIN_NAMES))->exists();
    }

    /** DELETE company-logins/{id}/link {link_id?}: one link stops working (link_id), or every link of the login (none). */
    public function removeLink(Request $request, $id)
    {
        $user = $request->user('api');
        abort_unless($this->allowed($user), 403, 'Your role cannot change the company logins.');
        $target = $this->target($request, (int) $id, $user, true);
        $linkId = $request->filled('link_id') ? (int) $request->input('link_id') : null;
        $done = $linkId ? \App\Support\LoginLinks::revokeLink($linkId, (int) $target->id) : \App\Support\LoginLinks::revoke((int) $target->id);
        if ($done) {
            \App\Support\LoginSecurity::event($target, $target->email, 'web', 'link_removed', $request,
                'by '.trim($user->firstname.' '.$user->lastname).' (Company logins)');
        }

        return response()->json(['ok' => true]);
    }

    /**
     * POST company-logins/{id}/link-email {link_id, email} (user, 2026-12-04): Murano itself emails the sign-in link to
     * that address (for a tablet that only has email). A convenience next to "copy link"; the scanner guard in
     * App\Support\LoginLinks is what keeps the link from being burned, not the channel.
     */
    public function emailLink(Request $request, $id)
    {
        $user = $request->user('api');
        abort_unless($this->allowed($user), 403, 'Your role cannot change the company logins.');
        $target = $this->target($request, (int) $id, $user, true);
        $email = trim((string) $request->input('email'));
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL), 422, __('Enter a valid email.'));
        $linkId = (int) $request->input('link_id');
        $link = DB::table('login_links')->where('id', $linkId)->where('user_id', $target->id)->whereNull('revoked_at')->first();
        abort_unless($link, 404, __('That link no longer exists.'));
        try {
            $url = \App\Support\LoginLinks::url((int) $link->company_id, \Illuminate\Support\Facades\Crypt::decryptString($link->token_enc));
        } catch (\Throwable $e) {
            abort(422, __('This link cannot be sent; make a new one.'));
        }
        $cid = \App\Support\CompanyFiles::actingCompanyId($request);
        $lang = (string) DB::table('settings')->where('company_id', $cid)->whereNull('deleted_at')->value('default_language');
        $es = $lang === '' || str_starts_with($lang, 'es');
        [$mailer, , $companyName] = \App\Support\CompanyMail::mailer($cid);
        $name = trim((string) $target->firstname);
        $isTablet = ($link->kind ?? 'phone') === 'tablet';
        $dev = $es ? ($isTablet ? 'su tablet' : 'su celular') : ($isTablet ? 'your tablet' : 'your phone');
        $hi = ($es ? 'Hola' : 'Hello').($name ? ' '.e($name) : '').',';
        $line1 = $es ? 'Este es su enlace de acceso a Murano.' : 'This is your sign-in link to Murano.';
        $line2 = $es ? 'Ábralo en '.$dev.'. Quedará registrado y no necesitará ingresar de nuevo; el enlace no funcionará en otro equipo.'
                     : 'Open it on '.$dev.'. It will be registered and you will not need to sign in again; the link will not work on another device.';
        $btn = $es ? 'Entrar a Murano' : 'Open Murano';
        $alt = $es ? 'Si el botón no abre, copie y pegue este enlace:' : 'If the button does not open, copy and paste this link:';
        $u = e($url);
        $body = '<p>'.$hi.'</p><p>'.$line1.'</p><p>'.$line2.'</p>'
            .'<p style="margin:22px 0"><a href="'.$u.'" style="background:#1677ff;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;display:inline-block;font-size:16px">'.$btn.'</a></p>'
            .'<p style="font-size:13px;color:#666">'.$alt.'<br><a href="'.$u.'">'.$u.'</a></p>';
        $mailer->to($email)->send(new \App\Mail\CustomEmail([
            'subject' => ($es ? 'Su acceso a Murano' : 'Your access to Murano').' — '.$companyName,
            'body' => $body,
            'company_name' => $companyName,
        ]));
        \App\Support\LoginSecurity::event($target, $target->email, 'web', 'link_emailed', $request,
            'to '.$email.' by '.trim($user->firstname.' '.$user->lastname).' (Company logins, '.($link->kind ?? 'phone').')');

        return response()->json(['ok' => true]);
    }

    /** A login of the acting company, never a SuperAdmin nor the admin's own. */
    private function target(Request $request, int $id, object $admin, bool $ownOk = false): object
    {
        $cid = \App\Support\CompanyFiles::actingCompanyId($request);
        $target = DB::table('users')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->first();
        abort_unless($target, 404);
        // Own login allowed only for phone / tablet links (user, 2026-12-13: a SuperAdmin could not remove their own expired link).
        abort_if(! $ownOk && (int) $target->id === (int) $admin->id, 422, 'That is your own login.');
        abort_if(strtolower((string) $target->type) === 'superadmin' && ! ($ownOk && (int) $target->id === (int) $admin->id), 403);

        return $target;
    }

    /**
     * POST /login/as/{id} (web): "Enter" -- this browser works as that login
     * (user's rules, 2026-10-25: switch + back, same tab, any login of the
     * admin's own company whatever its password; logged). A customer opens
     * the customer portal, which has its own session, so the admin's stays.
     */
    public function open(Request $request, $id)
    {
        $admin = \Illuminate\Support\Facades\Auth::guard('web')->user();
        abort_unless($this->allowed($admin), 403, 'Only the company admin can open other logins.');
        $target = \App\Models\User::whereKey((int) $id)->where('company_id', $admin->company_id)->whereNull('deleted_at')->first();
        abort_unless($target, 404);
        abort_if((int) $target->id === (int) $admin->id, 422, 'That is your own login.');
        abort_unless((int) $target->statut === 1, 422, 'That login is disabled.');
        // Any login of the admin's own company (user's rule, 2026-10-25), whatever its password -- never a SuperAdmin.
        abort_if($target->type === 'SuperAdmin', 403);

        \Illuminate\Support\Facades\Log::info('Company admin opened a login', ['admin_id' => $admin->id, 'target_id' => $target->id, 'company_id' => $admin->company_id, 'ip' => $request->ip()]);

        if ($target->type === 'customer') {
            $portal = \App\Models\PortalClient::find($target->id);
            abort_unless($portal, 404);
            if ((int) $portal->status !== 1) {
                // The admin is asked first; on yes the portal is turned on (as People -> Customers does).
                if (! $request->boolean('enable_portal')) {
                    return response()->json(['needs_portal' => true, 'message' => __('This customer has no portal access yet.')], 409);
                }
                DB::table('users')->where('id', $portal->id)->update(['portal_enabled' => 1, 'invitation_token' => null, 'updated_at' => now()]);
                $portal = \App\Models\PortalClient::find($target->id);
            }
            \Illuminate\Support\Facades\Auth::guard('portal')->login($portal);

            return response()->json(['redirect' => url('/portal/dashboard')]);
        }
        abort_unless(in_array($target->type, ['admin', 'employee', 'sales_agent', 'supplier'], true), 422, 'This kind of login cannot be opened here.');

        \Illuminate\Support\Facades\Auth::guard('web')->login($target);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');
        \App\Support\AdminSwitch::start($admin, $target);

        return response()->json(['redirect' => url('/')]);
    }

    /** POST /login/as-back (web): back to the admin who opened this login. */
    public function back(Request $request)
    {
        $current = \Illuminate\Support\Facades\Auth::guard('web')->user();
        $admin = \App\Support\AdminSwitch::adminFor($current, $request);
        abort_unless($admin, 403, 'Not working as another login.');
        \Illuminate\Support\Facades\Auth::guard('web')->login($admin);
        $request->session()->regenerate();
        \App\Support\AdminSwitch::stop();

        return response()->json(['redirect' => url('/')]);
    }

    /** GET session-user (api): who this browser is now (another tab may have switched it). */
    public function whoami(Request $request)
    {
        return response()->json(['id' => optional($request->user('api'))->id]);
    }

    /**
     * Hospital (2026-10-25): for each nurse / doctor login, the patients they
     * have today -- the ones on their roster rows of today, plus (doctors) the
     * admitted patients they attend and today's appointments. user id => [names]. Empty when the company
     * has no hospital staff.
     */
    private function assignedPatients(int $cid, array $userIds): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('hms_staff_shifts')) {
            return [];
        }
        $employees = DB::table('employees')->where('company_id', $cid)->whereIn('user_id', $userIds ?: [0])->whereNull('deleted_at')->pluck('user_id', 'id');
        $doctors = DB::table('doctors')->where('company_id', $cid)->whereIn('employee_id', $employees->keys())->whereNull('deleted_at')->pluck('employee_id', 'id');
        if ($employees->isEmpty()) {
            return [];
        }
        $userOfDoctor = fn ($docId) => $employees[$doctors[$docId] ?? 0] ?? null;
        $out = [];
        $rows = DB::table('hms_staff_shifts as s')->join('hms_shift_patients as sp', 'sp.staff_shift_id', '=', 's.id')
            ->where('s.company_id', $cid)->whereNull('s.deleted_at')->whereDate('s.shift_date', now()->toDateString())
            ->get(['s.employee_id', 's.doctor_id', 'sp.patient_id']);
        foreach ($rows as $r) {
            $uid = $r->doctor_id ? $userOfDoctor($r->doctor_id) : ($employees[$r->employee_id] ?? null);
            if ($uid) {
                $out[$uid][$r->patient_id] = true;
            }
        }
        foreach (DB::table('admissions')->where('company_id', $cid)->where('status', 'admitted')->whereNull('deleted_at')
            ->whereIn('doctor_id', $doctors->keys())->get(['doctor_id', 'patient_id']) as $a) {
            if ($uid = $userOfDoctor($a->doctor_id)) {
                $out[$uid][$a->patient_id] = true;
            }
        }
        // A doctor's appointments of today (specialist clinic / outpatients, 2026-10-26):
        // a clinic doctor has no roster or inpatients, so the count showed 0.
        foreach (DB::table('appointments')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('doctor_id', $doctors->keys())
            ->whereDate('scheduled_at', now()->toDateString())->whereNotIn('status', ['cancelled', 'no_show'])->get(['doctor_id', 'patient_id']) as $a) {
            if ($uid = $userOfDoctor($a->doctor_id)) {
                $out[$uid][$a->patient_id] = true;
            }
        }
        // Every hospital staff login shows a count, 0 included.
        $staff = $employees->values()->all();
        $names = DB::table('patients')->whereIn('id', collect($out)->flatMap(fn ($p) => array_keys($p))->unique())->pluck('name', 'id');
        $result = [];
        foreach ($staff as $uid) {
            $result[$uid] = collect(array_keys($out[$uid] ?? []))->map(fn ($pid) => $names[$pid] ?? '')->filter()->sort()->values()->all();
        }
        // Only people with a hospital role or a roster row are "staff"; others get null.
        $rosterUsers = DB::table('hms_staff_shifts')->where('company_id', $cid)->whereNull('deleted_at')->get(['employee_id', 'doctor_id'])
            ->map(fn ($r) => $r->doctor_id ? $userOfDoctor($r->doctor_id) : ($employees[$r->employee_id] ?? null))->filter()->unique()->all();
        $doctorUsers = $doctors->map(fn ($e) => $employees[$e] ?? null)->filter()->all();

        return array_intersect_key($result, array_flip(array_merge($rosterUsers, $doctorUsers)));
    }

    private function allowed($user): bool
    {
        // The SuperAdmin too, on the company picked in the header (2026-12-01: Settings -> Logins de la compañía); never
        // AdminSystem (999), which has no logins of its own.
        if ($user && $user->type === 'SuperAdmin') {
            return (int) \App\Support\CompanyFiles::actingCompanyId(request()) !== 999;
        }
        // The company's admin only (user's rule, 2026-10-25): an admin login whose role has the permission.
        if (! $user || $user->type !== 'admin') {
            return false;
        }
        $perm = Permission::where('name', 'company_logins_view')->first();

        return $perm && $user->hasRole($perm->roles);
    }

    /** bcrypt check, remembered per hash (a new password = a new hash). */
    private function matches(?string $hash, string $plain): bool
    {
        if (! $hash) {
            return false;
        }

        return Cache::rememberForever('login_std:'.sha1($hash.'|'.$plain), fn () => Hash::check($plain, $hash) ? 1 : 0) === 1;
    }
}
