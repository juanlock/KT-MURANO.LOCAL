<?php

use App\Support\CompanyLogins;
use App\Support\CompanyRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * The access logins of EVERY company (user, 2026-12-11), by email -- people sign in with it:
 *  - IT Admin (the company's "SuperAdmin"): {slug}-admin@kcoltech.com, username {slug}-admin, password
 *    C0ntr0l123$ + the first 4 letters of its domain (else of its slug), never asked to change it. The only login at
 *    @kcoltech.com. The standard one is renamed when it exists (adminnewera -> newera-admin...), else made.
 *  - Manager (every module but the IT Admin's): info@{domain} (Hordex: hordex@qnet.com.pe; demos:
 *    {slug}-manager@kcoltech.com). A login that already has that email takes the Manager role (info@ that was IT Admin
 *    at KcolTech, Vanclem, Guimac); else the standard {slug}-manager@ gets that email; else one is made. The leftover
 *    standard {x}-manager@kcoltech.com is removed.
 *  - Helpdesk: helpdesk@{domain} (Hordex and demos: {slug}-helpdesk@kcoltech.com), the same way.
 *  - Info and Website: their logins and roles are removed.
 * Passwords of Manager / Helpdesk: only the demos (not is_live) get the fixed one; production keeps its own (a login made
 * here gets the IT Admin's). The people examples (customer, employee, supplier, sales agent, store) and the personal
 * logins (juanlock@, mayte@, julio@, edward@...) are left alone. Safe to run twice; a company missing here is skipped.
 */
return new class extends Migration
{
    /** company id => [slug, domain (null = none), manager email (null = by the rule above)]. */
    private const MAP = [
        1 => ['kcoltech', 'kcoltech.com', null],
        2 => ['ruba', 'rubagardenlandscape.com', null],
        3 => ['newera', 'neweraunisexsalon.com', null],
        1011 => ['vanclem', 'vanclem.com', null],
        1014 => ['aquaexpress', null, null],
        1015 => ['cargopack', null, null],
        1016 => ['alomundo', null, null],
        1017 => ['lasazondelock', null, null],
        1018 => ['urbancuts', null, null],
        1019 => ['apedidobuffet', null, null],
        1020 => ['quieroeseinmueble', null, null],
        1021 => ['bicentenario', null, null],
        1022 => ['vitalis', null, null],
        1023 => ['prime', null, null],
        1024 => ['mybodega', null, null],
        1025 => ['turismo', 'turismocautivo.com', null],
        1026 => ['chulucanas', 'chulucana.pe', null],
        1027 => ['hordex', null, 'hordex@qnet.com.pe'],
        1028 => ['kcoltechnet', 'kcoltech.net', null],
        1029 => ['guimacgarden', 'guimacgardenservices.com', null],
        1030 => ['guimactransporte', 'guimactransporte.com', null],
    ];

    public function up(): void
    {
        foreach (self::MAP as $cid => [$slug, $domain, $mgrEmail]) {
            $c = DB::table('companies')->where('id', $cid)->whereNull('deleted_at')->first(['id', 'name', 'is_live']);
            if (! $c) {
                continue;
            }
            $pwd = 'C0ntr0l123$'.substr(preg_replace('/[^a-z]/', '', strtolower($domain ?: $slug)), 0, 4);
            $demo = ! $c->is_live;

            // IT Admin
            $adminRole = CompanyLogins::role($cid, 'admin');
            $admin = $this->users($cid)->where('email', $slug.'-admin@kcoltech.com')->first()
                ?: $this->users($cid)->where('email', 'like', '%-admin@kcoltech.com')->where('role_id', $adminRole)->orderBy('id')->first()
                ?: $this->users($cid)->where('email', 'like', '%-admin@kcoltech.com')->orderBy('id')->first();
            $adminId = $this->put($cid, $admin, $slug.'-admin@kcoltech.com', $slug.'-admin', $adminRole, $pwd, true, 'IT Admin', $c->name);

            // Manager
            $mgrEmail = $mgrEmail ?: ($domain ? 'info@'.$domain : $slug.'-manager@kcoltech.com');
            $this->access($cid, 'manager', $mgrEmail, $slug, CompanyLogins::role($cid, 'manager'), $pwd, $demo, 'Manager', $c->name, $adminId);

            // Helpdesk
            $hdEmail = $domain ? 'helpdesk@'.$domain : $slug.'-helpdesk@kcoltech.com';
            $this->access($cid, 'helpdesk', $hdEmail, $slug, CompanyLogins::role($cid, 'helpdesk'), $pwd, $demo, 'Helpdesk', $c->name, $adminId);

            // Info and Website: logins and roles out.
            $roles = DB::table('roles')->where('company_id', $cid)->whereIn('name', [CompanyRoles::FORMS, CompanyRoles::WEBSITE])->whereNull('deleted_at')->pluck('id');
            if ($roles->isNotEmpty()) {
                $ids = DB::table('users')->where('company_id', $cid)->whereNull('deleted_at')
                    ->where(fn ($w) => $w->whereIn('role_id', $roles)->orWhereIn('id', DB::table('role_user')->whereIn('role_id', $roles)->pluck('user_id')))
                    ->pluck('id');
                DB::table('users')->whereIn('id', $ids)->update(['statut' => 0, 'deleted_at' => now(), 'updated_at' => now()]);
                DB::table('role_user')->whereIn('role_id', $roles)->delete();
                DB::table('roles')->whereIn('id', $roles)->update(['deleted_at' => now(), 'updated_at' => now()]);
            }
        }
        // The template (AdminSystem 999) keeps no Info / Website role to copy into new companies.
        $tpl = DB::table('roles')->where('company_id', 999)->whereIn('name', [CompanyRoles::FORMS, CompanyRoles::WEBSITE])->whereNull('deleted_at')->pluck('id');
        DB::table('role_user')->whereIn('role_id', $tpl)->delete();
        DB::table('roles')->whereIn('id', $tpl)->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    /** The company's users not removed. */
    private function users(int $cid)
    {
        return DB::table('users')->where('company_id', $cid)->whereNull('deleted_at');
    }

    /** Manager / Helpdesk: the login with that email takes the role; else the standard one gets the email; else a new one. */
    private function access(int $cid, string $key, string $email, string $slug, int $roleId, string $pwd, bool $demo, string $first, string $company, ?int $adminId): void
    {
        $user = $this->users($cid)->where('email', $email)->first()
            ?: $this->users($cid)->where('email', 'like', '%-'.$key.'@kcoltech.com')->where('id', '!=', (int) $adminId)->orderBy('id')->first();
        if (! $user) {
            // A removed login of this company with that email comes back (its email can't be reused by a new one).
            $old = DB::table('users')->where('company_id', $cid)->where('email', $email)->whereNotNull('deleted_at')->orderByDesc('id')->first();
            if ($old) {
                DB::table('users')->where('id', $old->id)->update(['deleted_at' => null]);
                $user = DB::table('users')->where('id', $old->id)->first();
                $demo = true; // its old password is unknown: give it the standard one
            }
        }
        $id = $this->put($cid, $user, $email, null, $roleId, $pwd, $demo, $first, $company, $slug.'-'.$key);
        if (! $id) {
            return;
        }
        // Any other standard {x}-{key}@kcoltech.com login of the company is a leftover now.
        $this->users($cid)->where('id', '!=', $id)->where('email', 'like', '%-'.$key.'@kcoltech.com')
            ->update(['statut' => 0, 'deleted_at' => now(), 'updated_at' => now()]);
    }

    /** Update (email, role, username, password) or make the login; its id. */
    private function put(int $cid, ?object $user, string $email, ?string $username, int $roleId, string $pwd, bool $setPassword, string $first, string $company, ?string $newUsername = null): int
    {
        // The email may be held by a login of another company / a removed one: never two logins with one email.
        $clash = DB::table('users')->where('email', $email)->when($user, fn ($q) => $q->where('id', '!=', $user->id))->exists();
        if ($user) {
            $set = ['role_id' => $roleId, 'statut' => 1, 'updated_at' => now()];
            if (! $clash) {
                $set['email'] = $email;
            }
            if ($username && $user->username !== $username && ! DB::table('users')->where('id', '!=', $user->id)->whereRaw('LOWER(username) = ?', [strtolower($username)])->exists()) {
                $set['username'] = $username;
            }
            if ($setPassword) {
                $set += ['password' => Hash::make($pwd), 'must_change_password' => 0, 'failed_logins' => 0, 'locked_until' => null];
            }
            DB::table('users')->where('id', $user->id)->update($set);
            $id = (int) $user->id;
        } else {
            if ($clash) {
                return 0;
            }
            $username = $username ?: $newUsername;
            if (DB::table('users')->whereRaw('LOWER(username) = ?', [strtolower($username)])->exists()) {
                $username .= '-'.$cid;
            }
            $id = (int) DB::table('users')->insertGetId([
                'company_id' => $cid, 'firstname' => $first, 'lastname' => $company, 'username' => $username, 'email' => $email,
                'password' => Hash::make($pwd), 'must_change_password' => 0, 'phone' => '', 'role_id' => $roleId, 'type' => 'admin',
                'statut' => 1, 'is_all_warehouses' => 1, 'record_view' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('role_user')->where('user_id', $id)->delete();
        DB::table('role_user')->insert(['user_id' => $id, 'role_id' => $roleId]);

        return $id;
    }

    public function down(): void
    {
    }
};
