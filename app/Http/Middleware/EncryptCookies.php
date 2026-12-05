<?php

namespace App\Http\Middleware;

use App\Http\Controllers\LocaleSyncController;
use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array
     */
    protected $except = [
        // Written by LocaleSyncController on an 'api' route, which has no
        // EncryptCookies — so a 'web' request would fail to decrypt it and
        // drop it, and SetLocale would never see the language the user picked.
        // A locale code is not sensitive.
        LocaleSyncController::COOKIE_NAME,
        // Its companion (2026-12-04): the id of the user who picked that locale,
        // read by SetLocale on 'web' so another admin on the same device isn't
        // stuck with it. Written on an 'api' route too; not sensitive.
        LocaleSyncController::UID_COOKIE,
        // Approved-computer key (Network security): read on both 'web' and
        // 'api' routes, so it can't be encrypted by one and read by the other.
        // It is a random key, HttpOnly; only its hash is stored.
        \App\Support\NetworkAccess::COOKIE,
        // Language the customer picked on the PayPal "Pay now" page (en / es),
        // set by the page's own EN / ES switch in the browser.
        'pay_lang',
        // SuperAdmin working as a company admin (2026-10-20): read on 'web' and
        // 'api'; HMAC-signed with the app key instead (App\Support\SuperAdminSwitch).
        \App\Support\SuperAdminSwitch::COOKIE,
        // Company admin working as one of its logins (2026-10-25, App\Support\AdminSwitch).
        \App\Support\AdminSwitch::COOKIE,
    ];
}
