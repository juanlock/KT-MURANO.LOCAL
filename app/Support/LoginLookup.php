<?php

namespace App\Support;

use App\Models\User;

/**
 * Who is signing in (user's rule, 2026-11-22: "vamos a trabajar con usuario"). Companies never know each other, so an
 * email can repeat across companies (and inside one, staff vs customer); the USERNAME is the sign-in name and is unique in
 * the whole install. Since 2026-12-08 a login signs in with its email only when its ROLE is a system user
 * (roles.is_system_user: SuperAdmin, IT Admin, Manager, Director...) AND no other system user has that email in all of
 * Murano. Everyone else (employees, pilots, customers, suppliers...) uses the username; the email is for forgot password.
 *
 * $door: 'staff' (/login, api/getAccessToken -- every type but customer) or 'customer' (the customer portal).
 */
class LoginLookup
{
    public static function find(string $input, string $door = 'staff'): ?User
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        $base = fn () => User::query()->whereNull('deleted_at')
            ->where('type', $door === 'customer' ? '=' : '!=', 'customer');

        $byName = $base()->where('username', $input)->first();
        if ($byName) {
            return $byName;
        }
        if (! str_contains($input, '@')) {
            return null;
        }
        if ($door === 'customer') {
            return null; // customers: username only (2026-12-08); the email is for forgot password
        }
        // System users only (2026-12-08): the role marked "Usuario de sistema" (or the SuperAdmin) signs in with its email.
        $same = $base()->where('email', $input)->get()->filter(fn (User $u) => self::isSystemUser($u))->values();

        return $same->count() === 1 ? $same->first() : null; // repeated among system users: only the username tells which one
    }

    /** Does this login's role sign in with the email? (roles.is_system_user; the SuperAdmin always.) */
    public static function isSystemUser(User $user): bool
    {
        if ($user->type === 'SuperAdmin') {
            return true;
        }

        return \Illuminate\Support\Facades\DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('role_user.user_id', $user->id)->where('roles.is_system_user', 1)->exists();
    }

    /** May this login turn on "sign in with my email"? Its email must not repeat behind the same door in all of Murano. */
    public static function emailIsFree(User $user): bool
    {
        $email = trim((string) $user->email);
        if ($email === '' || str_ends_with($email, '@placeholder.murano.local')) {
            return false;
        }

        return ! User::query()->whereNull('deleted_at')->where('id', '!=', $user->id)->where('email', $email)
            ->where('type', $user->type === 'customer' ? '=' : '!=', 'customer')->exists();
    }
}
