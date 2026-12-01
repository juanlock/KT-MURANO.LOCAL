<?php
/*
 * Protocolo Preparación -- live part, step 1 (user, 2026-12-01): a web session on THIS PC's dev database for the login
 * the check runs as, written to %TEMP%/murano_check_sess.json for protocol_panel_check.cjs. DEV ONLY (refuses any database
 * but dbmurano). Before:  $checkLogin = 'mayte_turismo';   (username, email or id)
 *   php artisan tinker --execute="$checkLogin = 'mayte_turismo'; require '<repo>\database\scripts\protocol_panel_check.php';"
 */
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

if (DB::connection()->getDatabaseName() !== 'dbmurano') {
    echo "Only on a developer PC (dbmurano).\n";

    return;
}
$who = (string) ($checkLogin ?? '');
$u = ctype_digit($who) ? App\Models\User::find((int) $who)
    : App\Models\User::where('username', $who)->first() ?? App\Models\User::where('email', $who)->orderBy('id')->first();
if (! $u) {
    echo "Login not found: $who\n";

    return;
}
Auth::guard('web')->login($u);
session()->save();
$id = session()->getId();
$cols = Schema::getColumnListing('user_login_sessions');
DB::table('user_login_sessions')->insert(array_intersect_key(['user_id' => $u->id, 'session_id' => $id, 'access_token_id' => 'check-'.Str::random(40),
    'ip_address' => '127.0.0.1', 'user_agent' => 'murano-panel-check', 'last_activity' => now(), 'created_at' => now(), 'updated_at' => now(),
    'login_at' => now()], array_flip($cols)));
$name = 'web_session';
$val = rawurlencode(Crypt::encrypt(Illuminate\Cookie\CookieValuePrefix::create($name, Crypt::getKey()).$id, false));
file_put_contents(getenv('TEMP').'/murano_check_sess.json', json_encode(['name' => $name, 'value' => $val, 'user' => $u->username, 'company_id' => $u->company_id]));
echo "session ok: {$u->username} (company {$u->company_id})\n";
