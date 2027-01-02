<?php

use App\Http\Controllers\Api\CustomerDisplayController;
use App\Http\Controllers\Api\Store\BannersApiController;
use App\Http\Controllers\Api\Store\CollectionController;
use App\Http\Controllers\Api\Store\GalleryApiController;
use App\Http\Controllers\Api\Store\PortfolioApiController;
use App\Http\Controllers\Api\Intranet\IntranetEventsApiController;
use App\Http\Controllers\Api\Intranet\IntranetFilesApiController;
use App\Http\Controllers\Api\Intranet\IntranetGalleryApiController;
use App\Http\Controllers\Api\Intranet\IntranetPagesApiController;
use App\Http\Controllers\Api\Intranet\IntranetPostsApiController;
use App\Http\Controllers\Api\Intranet\IntranetViewApiController;
use App\Http\Controllers\Api\Store\InviteCodesController;
use App\Http\Controllers\Api\Store\MessageController;
use App\Http\Controllers\Api\Store\OnlineOrdersApiController;
use App\Http\Controllers\Api\Store\PagesApiController;
use App\Http\Controllers\Api\Store\PendingCustomersController;
use App\Http\Controllers\Api\Store\SettingsApiController;
use App\Http\Controllers\Api\Store\SitePagesApiController;
use App\Http\Controllers\Api\EmailOffice\EmailOfficeController;
use App\Http\Controllers\Api\Helpdesk\HelpdeskAdminController;
use App\Http\Controllers\Api\Helpdesk\MyTicketsController;
use App\Http\Controllers\Api\Store\FlashSalesController;
use App\Http\Controllers\Api\Store\ProductQuestionsController;
use App\Http\Controllers\Api\Store\ProductReviewsController;
use App\Http\Controllers\Api\Store\QuoteRequestsController;
use App\Http\Controllers\Api\Store\GiftCardController;
use App\Http\Controllers\Api\Store\StoreCouponsController;
use App\Http\Controllers\Api\Store\StorePopupsController;
use App\Http\Controllers\Api\Store\WalletController;
use App\Http\Controllers\Api\Store\WalletWithdrawalController;
use App\Http\Controllers\Api\Store\ReturnsController;
use App\Http\Controllers\Api\Store\PickupBranchesController;
use App\Http\Controllers\Api\Store\ShippingMethodsController;
use App\Http\Controllers\Api\Store\SubscriberController;
use App\Http\Controllers\Api\Store\TaxRatesController;
use App\Http\Controllers\KnowledgeBaseArticleController;
use App\Http\Controllers\KnowledgeBaseArticleGroupController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
 */

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

// Lightweight reachability probe for SPA/offline detection.
// Public by design: returns no sensitive data.
Route::get('/ping', function () {
    return response()->json([
        'ok' => true,
        'ts' => now()->timestamp,
    ]);
});

// Liveness probe used by the System Update post-update health check.
// Public by design (returns the literal "pong") and whitelisted from
// maintenance mode so it also answers during an update.
Route::get('/system-update/ping', 'SystemUpdateController@ping');

// Jelaf's allowed IPs (2026-12-01): production asks the standby copy (DreamHost) which IP it leaves with. Public; the
// 40-character key of settings.server_ips (999) -- the standby copy runs production's database -- is the key.
Route::get('/server-ip/{token}', function (string $token) {
    $want = \App\Support\ServerIps::state()['token'] ?? null;
    abort_unless($want && hash_equals($want, $token), 404);

    return ['server' => \App\Support\ServerRole::name(), 'ip' => \App\Support\ServerIps::outgoing(), 'at' => now()->toDateTimeString()];
})->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1');

// Call center (2026-11-17): the telephone exchange sends each call here. Public; the 40-character token is the key.
Route::match(['get', 'post'], '/cc-hook/{token}', [\App\Http\Controllers\CallCenter\CallCenterAdminController::class, 'hook'])
    ->where('token', '[A-Za-z0-9]{32,64}')->middleware('throttle:600,1');

// IT Admin (2026-11-28): the network-scan script's upload. Public; its one-use token (X-Scan-Token header) is the permission.
Route::post('/itadmin-scan/upload', [\App\Http\Controllers\ItAdmin\NetworkScanController::class, 'upload'])->middleware('throttle:20,1');
// Whole-location scans (2026-11-29): the one-use command / nightly task upload, and the task's batch download (token in a header).
Route::post('/itadmin-scan/location-upload', [\App\Http\Controllers\ItAdmin\NetworkScanController::class, 'locationUpload'])->middleware('throttle:20,1');
Route::get('/itadmin-scan/agent', [\App\Http\Controllers\ItAdmin\NetworkScanController::class, 'agentScript'])->middleware('throttle:20,1');
// IT Admin monitoring (2026-12-13): the local agent's script download and its results. Public; the agent token (X-Monitor-Token) is the permission.
Route::get('/itadmin-monitor/agent', [\App\Http\Controllers\ItAdmin\ItMonitorController::class, 'agentScript'])->middleware('throttle:60,1');
Route::post('/itadmin-monitor/results', [\App\Http\Controllers\ItAdmin\ItMonitorController::class, 'agentResults'])->middleware('throttle:60,1');

// --------------------------- Reset Password  ---------------------------

Route::group([
    'prefix' => 'password',
], function () {
    Route::post('create', 'PasswordResetController@create')->middleware('throttle:5,10');
    Route::post('reset', 'PasswordResetController@reset')->middleware('throttle:10,10');
});

Route::get('/products_clean_names', 'ProductsController@cleanNames');

// Old Murano token door (the SPA doesn't use it): throttled + LoginSecurity (2026-10-27).
Route::post('getAccessToken', 'AuthController@getAccessToken')->middleware('throttle:10,1');

Route::get('/get-logo-setting', function () {
    $setting = \App\Models\Setting::first();

    return response()->json([
        'logo' => $setting->logo ?? null,
    ]);
});

Route::get('/translations/{locale}', function ($locale) {
    // One column per locale now (2026_09_21_190000_pivot_translations_to_wide_table)
    // -- must be a real column, never a raw locale string, to stay safe as a
    // SQL identifier.
    if (! \Illuminate\Support\Facades\Schema::hasColumn('translations', $locale)) {
        return response()->json([]);
    }

    $translations = \DB::table('translations')
        ->whereNotNull($locale)
        ->pluck($locale, 'key');

    return response()->json($translations);
});

Route::get('/languages', 'LanguageController@load_language');

// Incoming webhooks (public, HMAC-signature verified per source).
// Namespaced under /webhooks/incoming/{source} — never collides with existing routes.
Route::post('/webhooks/incoming/{source}', [\App\Http\Controllers\Webhooks\IncomingWebhooksController::class, 'handle']);

// Salla webhooks (public endpoint; authenticated by the X-Salla-Signature HMAC)
Route::post('/salla/webhook', [\App\Http\Controllers\Integrations\SallaWebhookController::class, 'handle']);

// Online-store payment gateway webhooks (public; each request is
// signature-verified by the gateway service before anything is touched).
Route::post('/store/webhooks/paypal', [\App\Http\Controllers\Api\Store\WebhookController::class, 'paypal']);
Route::post('/store/webhooks/paystack', [\App\Http\Controllers\Api\Store\WebhookController::class, 'paystack']);
Route::post('/store/webhooks/flutterwave', [\App\Http\Controllers\Api\Store\WebhookController::class, 'flutterwave']);
Route::post('/store/webhooks/razorpay', [\App\Http\Controllers\Api\Store\WebhookController::class, 'razorpay']);
Route::post('/store/webhooks/sslcommerz', [\App\Http\Controllers\Api\Store\WebhookController::class, 'sslcommerz']);

// bKash / SSLCommerz browser callbacks. These live on the SESSIONLESS api
// stack on purpose: SSLCommerz posts the shopper's browser back cross-site,
// so the SameSite=Lax session cookie is not sent, and running StartSession
// would answer with a fresh session cookie that overwrites the customer's
// login mid-payment (they would land on the login page instead of thank-you).
// It also keeps them CSRF-free without an $except entry, and reachable even
// when the store is switched off — a payment already in flight must still be
// executed/validated (bKash has no IPN to recover it). Nothing here reads the
// session: the pending order is resolved by the unguessable gateway id, and
// paid is only ever written after a server-to-server execute/validate.
Route::get('/store/bkash/return', [\App\Http\Controllers\Api\Store\CheckoutController::class, 'bkashReturn'])->name('store.bkash.return');
Route::match(['get', 'post'], '/store/sslcommerz/return', [\App\Http\Controllers\Api\Store\CheckoutController::class, 'sslcommerzReturn'])->name('store.sslcommerz.return');
Route::match(['get', 'post'], '/store/sslcommerz/fail', [\App\Http\Controllers\Api\Store\CheckoutController::class, 'sslcommerzFail'])->name('store.sslcommerz.fail');
Route::match(['get', 'post'], '/store/sslcommerz/cancel', [\App\Http\Controllers\Api\Store\CheckoutController::class, 'sslcommerzCancel'])->name('store.sslcommerz.cancel');

// Satellites (2026-12-04): a company's local server sends its changes here, signed with its key.
Route::post('/satellite/sync', [\App\Http\Controllers\SatelliteSyncController::class, 'sync'])->middleware('throttle:120,1');
// Puente Jelaf (2026-12-16): Turismo's office PC asks what to download and sends each Jelaf file, signed with its key.
Route::post('/jelaf-bridge/plan', [\App\Http\Controllers\JelafBridgeController::class, 'plan'])->middleware('throttle:30,1');
Route::post('/jelaf-bridge/upload', [\App\Http\Controllers\JelafBridgeController::class, 'upload'])->middleware('throttle:60,1');

Route::middleware(['auth:api', 'Is_Active', 'request.safety', 'token.timeout', 'project.actor'])->group(function () {

    Route::get('/admin/store/settings', [SettingsApiController::class, 'show']);
    Route::post('/admin/store/settings', [SettingsApiController::class, 'update']);
    Route::post('/admin/store/front-page', [SettingsApiController::class, 'frontPage']);
    Route::post('/admin/store/front-page/upload', [SettingsApiController::class, 'frontPageUpload']); // from the computer: ZIP or folder (2026-12-09)
    // Website Management's own settings + menus (separate from the store's, 2026-10-06).
    Route::get('/admin/website/settings', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'show']);
    Route::post('/admin/website/settings', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'update']);
    Route::get('/admin/website/snapshots', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'snapshots']);
    Route::post('/admin/website/snapshots/{id}/use', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'useSnapshot'])->whereNumber('id');
    Route::delete('/admin/website/snapshots/{id}', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'deleteSnapshot'])->whereNumber('id');
    Route::get('/admin/website/menus', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'menus']);
    Route::post('/admin/website/menus', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'updateMenus']);
    Route::get('/admin/website/onepage', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'onePage']);
    Route::post('/admin/website/onepage', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'updateOnePage']);
    Route::post('/admin/website/onepage/template', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'onePageTemplate']);
    Route::post('/admin/website/onepage/image', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'onePageImage']);
    // Site content (2027-01-01, permission website_content): the lists of a ready-made website its company manages.
    Route::get('/admin/website/content', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'index']);
    Route::post('/admin/website/content/upload', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'upload']);
    Route::put('/admin/website/content/{list}', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'update'])->where('list', '[a-z]+');
    Route::get('/admin/website/structure/{file}', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'structure'])->where('file', '[A-Za-z0-9._-]+');
    Route::post('/admin/website/structure/{file}', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'changeStructure'])->where('file', '[A-Za-z0-9._-]+');
    Route::delete('/admin/website/structure/{file}', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'deletePage'])->where('file', '[A-Za-z0-9._-]+');
    Route::post('/admin/website/structure-pages', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'addPage']);
    Route::get('/admin/website/look', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'look']);
    Route::put('/admin/website/look', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'saveLook']);
    Route::get('/admin/website/contact-form', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'form']);
    Route::put('/admin/website/contact-form', [\App\Http\Controllers\Api\Store\SiteContentController::class, 'saveForm']);
    Route::get('/admin/website/templates', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'templates']);
    Route::post('/admin/website/templates/{key}/use', [\App\Http\Controllers\Api\Store\WebsiteSettingsController::class, 'useTemplate'])->where('key', '[a-z0-9-]+');
    Route::get('/admin/store/site-menu', [SettingsApiController::class, 'siteMenu']);
    Route::put('/admin/store/site-menu', [SettingsApiController::class, 'updateSiteMenu']);
    Route::post('/admin/store/site-menu/detect', [SettingsApiController::class, 'detectSiteMenu']);
    Route::get('/admin/store/site-pages', [SitePagesApiController::class, 'index']);
    Route::post('/admin/store/site-pages/upload', [SitePagesApiController::class, 'upload']);
    Route::get('/admin/store/site-pages/{file}', [SitePagesApiController::class, 'show'])->where('file', '[A-Za-z0-9._-]+');
    Route::put('/admin/store/site-pages/{file}', [SitePagesApiController::class, 'update'])->where('file', '[A-Za-z0-9._-]+');
    Route::put('/admin/store/site-pages/{file}/sections/{id}', [SitePagesApiController::class, 'updateSection'])->where('file', '[A-Za-z0-9._-]+')->whereNumber('id');
    Route::post('/admin/store/site-pages/{file}/restore', [SitePagesApiController::class, 'restore'])->where('file', '[A-Za-z0-9._-]+');

    // ---- Email Office (email_office_view / email_office_manage; per company) ----
    Route::get('/email-office/settings', [EmailOfficeController::class, 'settings']);
    Route::put('/email-office/settings', [EmailOfficeController::class, 'saveSettings']);
    Route::post('/email-office/settings/test', [EmailOfficeController::class, 'test']);
    Route::post('/email-office/settings/fetch', [EmailOfficeController::class, 'fetchNow']);
    Route::post('/email-office/auto-check', [EmailOfficeController::class, 'autoCheck']);
    Route::get('/email-office/folders', [EmailOfficeController::class, 'folders']);
    Route::post('/email-office/folders', [EmailOfficeController::class, 'createFolder']);
    Route::delete('/email-office/folders/{id}', [EmailOfficeController::class, 'deleteFolder'])->whereNumber('id');
    Route::get('/email-office/rules', [EmailOfficeController::class, 'rules']);
    Route::post('/email-office/rules', [EmailOfficeController::class, 'saveRule']);
    Route::put('/email-office/rules/{id}', [EmailOfficeController::class, 'saveRule'])->whereNumber('id');
    Route::delete('/email-office/rules/{id}', [EmailOfficeController::class, 'deleteRule'])->whereNumber('id');
    Route::post('/email-office/rules/run-all', [EmailOfficeController::class, 'runAllRules']);
    Route::post('/email-office/rules/{id}/run', [EmailOfficeController::class, 'runRule'])->whereNumber('id');
    Route::post('/email-office/import-all', [EmailOfficeController::class, 'importAll']);
    Route::get('/email-office/emails', [EmailOfficeController::class, 'index']);
    Route::post('/email-office/emails/bulk', [EmailOfficeController::class, 'bulk']);
    Route::get('/email-office/emails/{id}', [EmailOfficeController::class, 'show'])->whereNumber('id');
    Route::put('/email-office/emails/{id}', [EmailOfficeController::class, 'update'])->whereNumber('id');
    Route::get('/email-office/emails/{id}/similar', [EmailOfficeController::class, 'similar'])->whereNumber('id');
    Route::get('/email-office/emails/{id}/history', [EmailOfficeController::class, 'history'])->whereNumber('id');
    Route::get('/email-office/emails/{id}/pdf', [EmailOfficeController::class, 'pdf'])->whereNumber('id');
    Route::get('/email-office/emails/{id}/sale-draft', [EmailOfficeController::class, 'saleDraft'])->whereNumber('id');
    Route::post('/email-office/emails/{id}/sale-draft', [EmailOfficeController::class, 'confirmSaleDraft'])->whereNumber('id');
    Route::get('/email-office/emails/{id}/payment-draft', [EmailOfficeController::class, 'paymentDraft'])->whereNumber('id');
    Route::post('/email-office/emails/{id}/payment-draft', [EmailOfficeController::class, 'confirmPaymentDraft'])->whereNumber('id');
    Route::get('/email-office/emails/{id}/conversation', [EmailOfficeController::class, 'conversation'])->whereNumber('id');
    Route::post('/email-office/emails/{id}/history', [EmailOfficeController::class, 'attachHistory'])->whereNumber('id');
    Route::get('/email-office/linked', [EmailOfficeController::class, 'linked']);
    Route::get('/email-office/emails/{id}/attachments/{index}', [EmailOfficeController::class, 'attachment'])->whereNumber('id')->whereNumber('index');
    Route::post('/email-office/emails/{id}/ticket', [EmailOfficeController::class, 'ticket'])->whereNumber('id');
    Route::post('/email-office/compose', [EmailOfficeController::class, 'compose']);
    Route::get('/email-office/party', [EmailOfficeController::class, 'party']);
    Route::get('/email-office/link-options', [EmailOfficeController::class, 'linkOptions']);
    Route::get('/email-office/addresses', [EmailOfficeController::class, 'addresses']);
    Route::get('/email-office/subjects', [EmailOfficeController::class, 'subjects']);
    Route::get('/email-office/party-options', [EmailOfficeController::class, 'partyOptions']);
    Route::post('/email-office/assign-address', [EmailOfficeController::class, 'assignAddress']);
    Route::post('/email-office/assign-sender', [EmailOfficeController::class, 'assignSender']);

    // ---- Helpdesk (agents: helpdesk_view, managers: helpdesk_manage; per company) ----
    Route::get('/helpdesk/dashboard', [HelpdeskAdminController::class, 'dashboard']);
    Route::get('/helpdesk/tickets', [HelpdeskAdminController::class, 'index']);
    Route::post('/helpdesk/tickets', [HelpdeskAdminController::class, 'store']);
    Route::get('/helpdesk/tickets/{id}', [HelpdeskAdminController::class, 'show'])->whereNumber('id');
    Route::put('/helpdesk/tickets/{id}', [HelpdeskAdminController::class, 'update'])->whereNumber('id');
    Route::post('/helpdesk/tickets/{id}/reply', [HelpdeskAdminController::class, 'reply'])->whereNumber('id');
    Route::delete('/helpdesk/tickets/{id}', [HelpdeskAdminController::class, 'destroy'])->whereNumber('id');
    Route::get('/helpdesk/messages/{id}/attachments/{index}', [HelpdeskAdminController::class, 'attachment'])->whereNumber('id')->whereNumber('index');
    Route::get('/helpdesk/settings', [HelpdeskAdminController::class, 'settings']);
    Route::put('/helpdesk/settings', [HelpdeskAdminController::class, 'saveSettings']);
    Route::post('/helpdesk/settings/test', [HelpdeskAdminController::class, 'testMailbox']);
    Route::post('/helpdesk/settings/fetch', [HelpdeskAdminController::class, 'fetchNow']);
    // "My tickets" -- any staff user, own tickets only.
    Route::get('/helpdesk/my', [MyTicketsController::class, 'index']);
    Route::post('/helpdesk/my', [MyTicketsController::class, 'store']);
    Route::get('/helpdesk/my/{id}', [MyTicketsController::class, 'show'])->whereNumber('id');
    Route::post('/helpdesk/my/{id}/reply', [MyTicketsController::class, 'reply'])->whereNumber('id');
    Route::get('/helpdesk/my/messages/{id}/attachments/{index}', [MyTicketsController::class, 'attachment'])->whereNumber('id')->whereNumber('index');
    Route::get('/admin/store/menus', [SettingsApiController::class, 'menus']);
    Route::post('/admin/store/menus', [SettingsApiController::class, 'updateMenus']);
    Route::get('/settings/calendar', [SettingsApiController::class, 'showCalendar']);
    Route::patch('/settings/calendar', [SettingsApiController::class, 'updateCalendar']);

    Route::get('/store/orders', [OnlineOrdersApiController::class, 'index']);
    Route::get('/store/orders/{id}', [OnlineOrdersApiController::class, 'show']);
    Route::get('/store/orders/{id}/invoice', [OnlineOrdersApiController::class, 'invoice']);
    Route::get('/store/orders/{id}/confirm-options', [OnlineOrdersApiController::class, 'confirmOptions']);
    Route::patch('/store/orders/{id}', [OnlineOrdersApiController::class, 'update']);
    Route::post('/store/orders/{id}/payment-proofs/{proofId}/review', [OnlineOrdersApiController::class, 'reviewProof']);

    // Kitchen display
    Route::get('/kitchen/orders', 'KitchenOrderController@index');
    Route::get('/kitchen/orders/poll', 'KitchenOrderController@poll');
    Route::get('/kitchen/warehouses', 'KitchenOrderController@warehouses');
    Route::get('/kitchen/stations', 'KitchenOrderController@stations');
    Route::get('/kitchen/report', 'KitchenOrderController@report');
    Route::post('/kitchen/ready-screen/generate', 'KitchenOrderController@generateReadyScreen');
    Route::put('/kitchen/stations', 'KitchenOrderController@saveStations');
    Route::get('/kitchen/orders/{id}', 'KitchenOrderController@show');
    Route::post('/kitchen/orders', 'KitchenOrderController@store');
    Route::patch('/kitchen/orders/{id}/status', 'KitchenOrderController@updateStatus');
    Route::patch('/kitchen/orders/{id}/item', 'KitchenOrderController@updateItem');
    Route::patch('/kitchen/orders/{id}/assign', 'KitchenOrderController@assign');
    Route::patch('/kitchen/orders/{id}/dispatch', 'KitchenOrderController@dispatchOrder');

    Route::get('/store/pages', [PagesApiController::class, 'index']);
    Route::post('/store/pages', [PagesApiController::class, 'store']);
    Route::get('/store/pages/{id}', [PagesApiController::class, 'show']);
    Route::put('/store/pages/{id}', [PagesApiController::class, 'update']);
    Route::delete('/store/pages/{id}', [PagesApiController::class, 'destroy']);

    Route::get('/store/banners', [BannersApiController::class, 'index']);
    Route::post('/store/banners', [BannersApiController::class, 'store']);
    Route::get('/store/banners/{id}', [BannersApiController::class, 'show']);
    Route::put('/store/banners/{id}', [BannersApiController::class, 'update']);
    Route::delete('/store/banners/{id}', [BannersApiController::class, 'destroy']);

    // Intranet (staff only, per company): employee view (intranet_view) +
    // Intranet Management (intranet_manage) -- gates live in the controllers.
    Route::get('/intranet/home', [IntranetViewApiController::class, 'home']);
    Route::get('/intranet/news', [IntranetViewApiController::class, 'news']);
    Route::get('/intranet/news/{id}', [IntranetViewApiController::class, 'newsShow'])->whereNumber('id');
    Route::get('/intranet/pages', [IntranetViewApiController::class, 'pages']);
    Route::get('/intranet/pages/{slug}', [IntranetViewApiController::class, 'pageShow'])->where('slug', '[a-z0-9-]+');
    Route::get('/intranet/files', [IntranetViewApiController::class, 'files']);
    Route::get('/intranet/files/{id}/download', [IntranetViewApiController::class, 'download'])->whereNumber('id');
    Route::get('/intranet/albums', [IntranetViewApiController::class, 'albums']);
    Route::get('/intranet/albums/{id}', [IntranetViewApiController::class, 'albumShow'])->whereNumber('id');
    Route::get('/intranet/calendar', [IntranetViewApiController::class, 'calendar']);
    Route::get('/intranet/birthdays', [IntranetViewApiController::class, 'birthdays']);
    Route::get('/intranet-admin/posts', [IntranetPostsApiController::class, 'index']);
    Route::post('/intranet-admin/posts', [IntranetPostsApiController::class, 'store']);
    Route::get('/intranet-admin/posts/{id}', [IntranetPostsApiController::class, 'show'])->whereNumber('id');
    Route::put('/intranet-admin/posts/{id}', [IntranetPostsApiController::class, 'update'])->whereNumber('id');
    Route::delete('/intranet-admin/posts/{id}', [IntranetPostsApiController::class, 'destroy'])->whereNumber('id');
    Route::post('/intranet-admin/posts/{id}/cover', [IntranetPostsApiController::class, 'uploadCover'])->whereNumber('id');
    Route::delete('/intranet-admin/posts/{id}/cover', [IntranetPostsApiController::class, 'removeCover'])->whereNumber('id');
    Route::get('/intranet-admin/files', [IntranetFilesApiController::class, 'index']);
    Route::post('/intranet-admin/files', [IntranetFilesApiController::class, 'store']);
    Route::put('/intranet-admin/files/{id}', [IntranetFilesApiController::class, 'update'])->whereNumber('id');
    Route::delete('/intranet-admin/files/{id}', [IntranetFilesApiController::class, 'destroy'])->whereNumber('id');
    Route::get('/intranet-admin/albums', [IntranetGalleryApiController::class, 'index']);
    Route::post('/intranet-admin/albums', [IntranetGalleryApiController::class, 'store']);
    Route::post('/intranet-admin/albums/reorder', [IntranetGalleryApiController::class, 'reorder']);
    Route::get('/intranet-admin/albums/{id}', [IntranetGalleryApiController::class, 'show'])->whereNumber('id');
    Route::put('/intranet-admin/albums/{id}', [IntranetGalleryApiController::class, 'update'])->whereNumber('id');
    Route::delete('/intranet-admin/albums/{id}', [IntranetGalleryApiController::class, 'destroy'])->whereNumber('id');
    Route::post('/intranet-admin/albums/{id}/photos', [IntranetGalleryApiController::class, 'storePhotos'])->whereNumber('id');
    Route::post('/intranet-admin/albums/{id}/photos/reorder', [IntranetGalleryApiController::class, 'reorderPhotos'])->whereNumber('id');
    Route::put('/intranet-admin/photos/{id}', [IntranetGalleryApiController::class, 'updatePhoto'])->whereNumber('id');
    Route::delete('/intranet-admin/photos/{id}', [IntranetGalleryApiController::class, 'destroyPhoto'])->whereNumber('id');
    Route::get('/intranet-admin/events', [IntranetEventsApiController::class, 'index']);
    Route::post('/intranet-admin/events', [IntranetEventsApiController::class, 'store']);
    Route::put('/intranet-admin/events/{id}', [IntranetEventsApiController::class, 'update'])->whereNumber('id');
    Route::delete('/intranet-admin/events/{id}', [IntranetEventsApiController::class, 'destroy'])->whereNumber('id');
    Route::get('/intranet-admin/pages', [IntranetPagesApiController::class, 'index']);
    Route::post('/intranet-admin/pages', [IntranetPagesApiController::class, 'store']);
    Route::post('/intranet-admin/pages/reorder', [IntranetPagesApiController::class, 'reorder']);
    Route::get('/intranet-admin/pages/{id}', [IntranetPagesApiController::class, 'show'])->whereNumber('id');
    Route::put('/intranet-admin/pages/{id}', [IntranetPagesApiController::class, 'update'])->whereNumber('id');
    Route::delete('/intranet-admin/pages/{id}', [IntranetPagesApiController::class, 'destroy'])->whereNumber('id');

    // Front-page Portfolio section (its pictures = the Portfolio module's works since 2026-10-06;
    // the old store groups / items endpoints are gone -- manage them in Portfolio -> Works / Categories).
    Route::get('/store/portfolio', [PortfolioApiController::class, 'index']);
    Route::post('/store/portfolio/import-site', [PortfolioApiController::class, 'importSite']);
    Route::put('/store/portfolio/section', [PortfolioApiController::class, 'updateSection']);

    Route::get('/store/gallery', [GalleryApiController::class, 'index']);
    Route::post('/store/gallery', [GalleryApiController::class, 'store']);
    Route::post('/store/gallery/reorder', [GalleryApiController::class, 'reorder']);
    Route::post('/store/gallery/import-site', [GalleryApiController::class, 'importSite']);
    Route::put('/store/gallery/{id}', [GalleryApiController::class, 'update'])->whereNumber('id');
    Route::delete('/store/gallery/{id}', [GalleryApiController::class, 'destroy'])->whereNumber('id');

    Route::get('/store/subscribers', [SubscriberController::class, 'index']);
    Route::delete('/store/subscribers/{id}', [SubscriberController::class, 'destroy']);

    // Invite Codes
    Route::get('/store/invite-codes', [InviteCodesController::class, 'index']);
    Route::post('/store/invite-codes', [InviteCodesController::class, 'store']);
    Route::get('/store/invite-codes/{id}', [InviteCodesController::class, 'show']);
    Route::put('/store/invite-codes/{id}', [InviteCodesController::class, 'update']);
    Route::delete('/store/invite-codes/{id}', [InviteCodesController::class, 'destroy']);
    Route::post('/store/invite-codes/batch', [InviteCodesController::class, 'generateBatch']);

    // Pending Customers (admin approval)
    Route::get('/store/pending-customers', [PendingCustomersController::class, 'index']);
    Route::post('/store/pending-customers/{id}/approve', [PendingCustomersController::class, 'approve']);
    Route::post('/store/pending-customers/{id}/reject', [PendingCustomersController::class, 'reject']);
    Route::post('/store/pending-customers/approve-all', [PendingCustomersController::class, 'approveAll']);

    // Shipping Methods
    // Shipping zones + their rate rules (supersede the flat method list
    // once any zone exists).
    Route::get('/store/shipping-zones', [\App\Http\Controllers\Api\Store\ShippingZonesController::class, 'index']);
    Route::post('/store/shipping-zones', [\App\Http\Controllers\Api\Store\ShippingZonesController::class, 'store']);
    Route::put('/store/shipping-zones/{id}', [\App\Http\Controllers\Api\Store\ShippingZonesController::class, 'update']);
    Route::delete('/store/shipping-zones/{id}', [\App\Http\Controllers\Api\Store\ShippingZonesController::class, 'destroy']);
    Route::post('/store/shipping-zones/{zone}/rates', [\App\Http\Controllers\Api\Store\ShippingZonesController::class, 'storeRate']);
    Route::put('/store/shipping-zones/{zone}/rates/{rate}', [\App\Http\Controllers\Api\Store\ShippingZonesController::class, 'updateRate']);
    Route::delete('/store/shipping-zones/{zone}/rates/{rate}', [\App\Http\Controllers\Api\Store\ShippingZonesController::class, 'destroyRate']);

    Route::get('/store/pickup-branches', [PickupBranchesController::class, 'index']);
    Route::post('/store/pickup-branches', [PickupBranchesController::class, 'save']);

    Route::get('/store/shipping-methods', [ShippingMethodsController::class, 'index']);
    Route::post('/store/shipping-methods', [ShippingMethodsController::class, 'store']);
    Route::put('/store/shipping-methods/{id}', [ShippingMethodsController::class, 'update']);
    Route::delete('/store/shipping-methods/{id}', [ShippingMethodsController::class, 'destroy']);

    // Tax Rates
    Route::get('/store/tax-rates', [TaxRatesController::class, 'index']);
    Route::post('/store/tax-rates', [TaxRatesController::class, 'store']);
    Route::put('/store/tax-rates/{id}', [TaxRatesController::class, 'update']);
    Route::delete('/store/tax-rates/{id}', [TaxRatesController::class, 'destroy']);

    // Returns / cancellations (admin review + refund approval)
    Route::get('/store/returns', [ReturnsController::class, 'index']);
    Route::post('/store/returns/{id}/approve', [ReturnsController::class, 'approve']);
    Route::post('/store/returns/{id}/reject', [ReturnsController::class, 'reject']);

    // E-Wallet (admin dashboard + wallets)
    Route::get('/store/wallet/settings', [WalletController::class, 'settings']);
    Route::post('/store/wallet/settings', [WalletController::class, 'updateSettings']);
    Route::get('/store/wallet/dashboard', [WalletController::class, 'index']);
    Route::get('/store/wallets', [WalletController::class, 'wallets']);
    Route::get('/store/wallets/{id}', [WalletController::class, 'show']);
    Route::post('/store/wallets/{id}/adjust', [WalletController::class, 'adjust']);
    Route::post('/store/wallets/{id}/status', [WalletController::class, 'setStatus']);

    // E-Wallet withdrawals
    Route::get('/store/wallet-withdrawals', [WalletWithdrawalController::class, 'index']);
    Route::post('/store/wallet-withdrawals/{id}/approve', [WalletWithdrawalController::class, 'approve']);
    Route::post('/store/wallet-withdrawals/{id}/paid', [WalletWithdrawalController::class, 'markPaid']);
    Route::post('/store/wallet-withdrawals/{id}/reject', [WalletWithdrawalController::class, 'reject']);

    // Wallet items / Gift cards
    Route::get('/store/gift-cards', [GiftCardController::class, 'index']);
    Route::post('/store/gift-cards', [GiftCardController::class, 'store']);
    Route::put('/store/gift-cards/{id}', [GiftCardController::class, 'update']);
    Route::delete('/store/gift-cards/{id}', [GiftCardController::class, 'destroy']);

    // Coupons
    Route::get('/store/coupons', [StoreCouponsController::class, 'index']);
    Route::post('/store/coupons', [StoreCouponsController::class, 'store']);
    Route::put('/store/coupons/{id}', [StoreCouponsController::class, 'update']);
    Route::delete('/store/coupons/{id}', [StoreCouponsController::class, 'destroy']);

    // Quotation Requests (service / classified-ad inquiries)
    Route::get('/store/quote-requests', [QuoteRequestsController::class, 'index']);
    Route::post('/store/quote-requests/{id}/status', [QuoteRequestsController::class, 'setStatus']);
    Route::delete('/store/quote-requests/{id}', [QuoteRequestsController::class, 'destroy']);

    // Popup Messages
    Route::get('/store/popups', [StorePopupsController::class, 'index']);
    Route::post('/store/popups', [StorePopupsController::class, 'store']);
    Route::post('/store/popups/{id}', [StorePopupsController::class, 'update']); // POST for multipart update
    Route::delete('/store/popups/{id}', [StorePopupsController::class, 'destroy']);

    // Everything awaiting staff action: the bell list + sidebar badges.
    Route::get('pending-work', [\App\Http\Controllers\Api\PendingWorkController::class, 'index']);
    // The company's alerts (System Settings -> General, 2026-11-10): which ones the bell shows.
    Route::get('pending-work/types', [\App\Http\Controllers\Api\PendingWorkController::class, 'types']);
    Route::post('pending-work/settings', [\App\Http\Controllers\Api\PendingWorkController::class, 'saveTypes']);
// Header "Logins" list: the company's logins, roles and standard passwords (admins, 2026-10-25).
Route::get('company-logins', [\App\Http\Controllers\CompanyLoginsController::class, 'index']);
Route::post('company-logins/{id}/password', [\App\Http\Controllers\CompanyLoginsController::class, 'setPassword'])->whereNumber('id')->middleware('throttle:30,1');
// Sign-in link by WhatsApp (2026-11-12): make a new one / remove it.
Route::post('company-logins/{id}/link', [\App\Http\Controllers\CompanyLoginsController::class, 'makeLink'])->whereNumber('id')->middleware('throttle:30,1');
Route::delete('company-logins/{id}/link', [\App\Http\Controllers\CompanyLoginsController::class, 'removeLink'])->whereNumber('id')->middleware('throttle:30,1');
Route::post('company-logins/{id}/link-note', [\App\Http\Controllers\CompanyLoginsController::class, 'linkNote'])->whereNumber('id')->middleware('throttle:30,1');
Route::post('company-logins/{id}/link-email', [\App\Http\Controllers\CompanyLoginsController::class, 'emailLink'])->whereNumber('id')->middleware('throttle:20,1');
Route::post('company-logins/{id}/email-login', [\App\Http\Controllers\CompanyLoginsController::class, 'setEmailLogin'])->whereNumber('id')->middleware('throttle:30,1');
Route::post('company-logins/{id}/username', [\App\Http\Controllers\CompanyLoginsController::class, 'setUsername'])->whereNumber('id')->middleware('throttle:30,1');
Route::get('session-user', [\App\Http\Controllers\CompanyLoginsController::class, 'whoami']);

    // Product Q&A ("Ask About This Item") — admin answers
    Route::get('/store/questions', [ProductQuestionsController::class, 'index']);
    Route::post('/store/questions/{id}/answer', [ProductQuestionsController::class, 'answer']);
    Route::post('/store/questions/{id}/status', [ProductQuestionsController::class, 'setStatus']);
    Route::delete('/store/questions/{id}', [ProductQuestionsController::class, 'destroy']);

    // Product Reviews (admin moderation)
    Route::get('/store/reviews', [ProductReviewsController::class, 'index']);
    Route::post('/store/reviews/{id}/status', [ProductReviewsController::class, 'setStatus']);
    Route::delete('/store/reviews/{id}', [ProductReviewsController::class, 'destroy']);

    // Flash Sales
    Route::get('/store/flash-sales', [FlashSalesController::class, 'index']);
    Route::get('/store/flash-sales/search-products', [FlashSalesController::class, 'searchProducts']);
    Route::get('/store/flash-sales/{id}', [FlashSalesController::class, 'show']);
    Route::post('/store/flash-sales', [FlashSalesController::class, 'store']);
    Route::put('/store/flash-sales/{id}', [FlashSalesController::class, 'update']);
    Route::delete('/store/flash-sales/{id}', [FlashSalesController::class, 'destroy']);

    Route::get('/store/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/store/messages/{id}', [MessageController::class, 'show'])->name('messages.show');
    Route::patch('/store/messages/{id}/toggle-read', [MessageController::class, 'toggleRead']); // optional
    Route::delete('/store/messages/{id}', [MessageController::class, 'destroy'])->name('messages.destroy');

    // Collections (manual)
    Route::get('/admin/store/collections', [CollectionController::class, 'index']);
    Route::post('/admin/store/collections', [CollectionController::class, 'store']);
    Route::get('/admin/store/collections/{collection}', [CollectionController::class, 'show']);
    Route::put('/admin/store/collections/{collection}', [CollectionController::class, 'update']);
    Route::delete('/admin/store/collections/{collection}', [CollectionController::class, 'destroy']);
    Route::post('/admin/store/collections/{collection}/products', [CollectionController::class, 'syncProducts']);

    Route::get('/admin/store/products', [CollectionController::class, 'searchProducts']);
    Route::get('/admin/products', [CollectionController::class, 'searchProducts']);

    // Knowledge Base
    Route::get('/knowledge-base/groups/for-filter', [KnowledgeBaseArticleGroupController::class, 'forFilter']);
    Route::get('/knowledge-base/groups', [KnowledgeBaseArticleGroupController::class, 'index']);
    Route::post('/knowledge-base/groups', [KnowledgeBaseArticleGroupController::class, 'store']);
    Route::get('/knowledge-base/groups/{knowledge_base_article_group}', [KnowledgeBaseArticleGroupController::class, 'show']);
    Route::put('/knowledge-base/groups/{knowledge_base_article_group}', [KnowledgeBaseArticleGroupController::class, 'update']);
    Route::delete('/knowledge-base/groups/{knowledge_base_article_group}', [KnowledgeBaseArticleGroupController::class, 'destroy']);

    Route::get('/knowledge-base/articles', [KnowledgeBaseArticleController::class, 'index']);
    Route::post('/knowledge-base/articles', [KnowledgeBaseArticleController::class, 'store']);
    Route::get('/knowledge-base/articles/{knowledge_base_article}', [KnowledgeBaseArticleController::class, 'show']);
    Route::put('/knowledge-base/articles/{knowledge_base_article}', [KnowledgeBaseArticleController::class, 'update']);
    Route::delete('/knowledge-base/articles/{knowledge_base_article}', [KnowledgeBaseArticleController::class, 'destroy']);
    Route::post('/knowledge-base/articles/{knowledge_base_article}/feedback', [KnowledgeBaseArticleController::class, 'submitFeedback']);

    Route::get('dashboard_data', 'DashboardController@dashboard_data');
    Route::get('today_summary', 'TodaySummaryController@index');
    // Profit analysis by dimension: product|category|unit|customer|date|warehouse
    Route::get('report/profit/{dimension}', 'ProfitReportController@index');
    Route::get('real_time_sales_counter_data', 'DashboardController@real_time_sales_counter_data');
    Route::get('sales_3d_dashboard_data', 'Sales3DDashboardController@data');

    Route::get('/retrieve-customer', 'StripeController@retrieveCustomer');
    Route::post('/update-customer-stripe', 'StripeController@updateCustomer');

    Route::get('/languages_setting', 'LanguageController@index');
    Route::post('/languages_setting', 'LanguageController@store');
    Route::put('/languages_setting/{language}', 'LanguageController@update');
    Route::delete('/languages_setting/{language}', 'LanguageController@destroy');
    Route::post('/languages_setting/{id}/set-default', 'LanguageController@setDefault');
    Route::post('/languages_setting/{id}/set-active', 'LanguageController@setLocaleActive');
    Route::post('/languages_setting/set-default/{locale}', 'LanguageController@setDefaultByLocale');

    // Sync Vue i18n locale to Laravel session for Blade PDFs (no translations_settings permission required)
    Route::post('/sync-locale', 'LocaleSyncController@sync');
    
    Route::get('/translations_setting/{locale}', 'LanguageController@get_translate');
    // Was registered twice (this one targeting a nonexistent update_translate
    // method) before 2026_09_21_190000_pivot_translations_to_wide_table --
    // dead route removed, updateOrInsert is the real handler.
    Route::put('/translations_setting/{locale}', 'LanguageController@updateOrInsert');
    Route::delete('/translations_setting/{locale}/{key}', 'LanguageController@delete_translate');

    // -------------------------- Clear Cache ---------------------------

    Route::get('clear_cache', 'SettingsController@Clear_Cache');

    // ------------------------------- subscriptions ------------------------\\

    Route::resource('subscriptions', 'SubscriptionController')->except(['edit']);
    Route::put('/subscriptions/{id}/status', 'SubscriptionController@updateStatus');

    // ------------------------------- error_logs ------------------------\\

    Route::get('/error-logs', 'ErrorLogController@index')->name('error_logs.index');

    // -------------------------- Reports ---------------------------

    Route::get('report/client', 'ReportController@Client_Report');
    Route::get('report/client/{id}', 'ReportController@Client_Report_detail');
    Route::get('report/client_sales', 'ReportController@Sales_Client');
    Route::get('report/client_payments', 'ReportController@Payments_Client');
    Route::get('report/client_quotations', 'ReportController@Quotations_Client');
    Route::get('report/client_returns', 'ReportController@Returns_Client');
    Route::get('report/provider', 'ReportController@Providers_Report');
    Route::get('report/provider/{id}', 'ReportController@Provider_Report_detail');
    Route::get('report/provider_purchases', 'ReportController@Purchases_Provider');
    Route::get('report/provider_payments', 'ReportController@Payments_Provider');
    Route::get('report/provider_returns', 'ReportController@Returns_Provider');
    Route::get('report/sales', 'ReportController@Report_Sales');
    Route::get('report/purchases', 'ReportController@Report_Purchases');
    Route::get('report/get_last_sales', 'ReportController@Get_last_Sales');
    Route::get('report/warehouse_report', 'ReportController@Warehouse_Report');
    Route::get('report/internal_location_report', 'ReportController@Internal_Location_Report');
    Route::get('report/sales_warehouse', 'ReportController@Sales_Warehouse');
    Route::get('report/purchases_warehouse', 'ReportController@Purchases_Warehouse');
    Route::get('report/quotations_warehouse', 'ReportController@Quotations_Warehouse');
    Route::get('report/returns_sale_warehouse', 'ReportController@Returns_Sale_Warehouse');
    Route::get('report/returns_purchase_warehouse', 'ReportController@Returns_Purchase_Warehouse');
    Route::get('report/expenses_warehouse', 'ReportController@Expenses_Warehouse');
    Route::get('report/warhouse_count_stock', 'ReportController@Warhouse_Count_Stock');
    Route::get('report/count_quantity_alert', 'ReportController@count_quantity_alert');
    Route::get('report/profit_and_loss', 'ReportController@ProfitAndLoss');
    Route::get('report/top_products', 'ReportController@report_top_products');
    Route::get('report/top_customers', 'ReportController@report_top_customers');
    Route::get('report/product_report', 'ReportController@product_report');
    Route::get('report/sale_products_details', 'ReportController@sale_products_details');
    Route::get('report/product_sales_report', 'ReportController@product_sales_report');
    Route::get('report/products_sold_summary', 'ReportController@products_sold_summary');
    Route::get('report/product_purchases_report', 'ReportController@product_purchases_report');

    Route::get('report/users', 'ReportController@users_Report');
    Route::get('report/stock', 'ReportController@stock_Report');
    Route::get('report/get_sales_by_user', 'ReportController@get_sales_by_user');
    Route::get('report/get_quotations_by_user', 'ReportController@get_quotations_by_user');
    Route::get('report/get_sales_return_by_user', 'ReportController@get_sales_return_by_user');
    Route::get('report/get_purchases_by_user', 'ReportController@get_purchases_by_user');
    Route::get('report/get_purchase_return_by_user', 'ReportController@get_purchase_return_by_user');
    Route::get('report/get_transfer_by_user', 'ReportController@get_transfer_by_user');
    Route::get('report/get_adjustment_by_user', 'ReportController@get_adjustment_by_user');

    Route::get('report/get_sales_by_product', 'ReportController@get_sales_by_product');
    Route::get('report/get_quotations_by_product', 'ReportController@get_quotations_by_product');

    Route::get('report/get_sales_return_by_product', 'ReportController@get_sales_return_by_product');
    Route::get('report/get_purchases_by_product', 'ReportController@get_purchases_by_product');
    Route::get('report/get_purchase_return_by_product', 'ReportController@get_purchase_return_by_product');
    Route::get('report/get_transfer_by_product', 'ReportController@get_transfer_by_product');
    Route::get('report/get_adjustment_by_product', 'ReportController@get_adjustment_by_product');
    Route::get('report/client_pdf/{id}', 'ReportController@download_report_client_pdf');
    Route::get('report/provider_pdf/{id}', 'ReportController@download_report_provider_pdf');
    Route::get('report/analytics_summary', 'ReportController@analyticsSummary');

    Route::get('report/inventory_valuation_summary', 'ReportController@inventory_valuation_summary');
    Route::get('report/stock_inventory_valuation', 'ReportController@stock_inventory_valuation');
    Route::get('report/expenses_report', 'ReportController@expenses_report');
    Route::get('report/deposits_report', 'ReportController@deposits_report');
    Route::get('report/report_transactions', 'ReportController@report_transactions');
    Route::get('report/sales_by_category_report', 'ReportController@sales_by_category_report');
    Route::get('report/sales_by_brand_report', 'ReportController@sales_by_brand_report');
    Route::get('report/seller_report', 'ReportController@seller_report');
    Route::get('report/attendance_summary', 'ReportController@attendance_summary');
    Route::get('report/inactive_customers', 'ReportController@inactiveCustomers');
    Route::get('report/zero_sales_products', 'ReportController@zeroSalesProducts');
    Route::get('report/dead_stock', 'ReportController@deadStock');
    Route::get('report/expiry', 'ReportController@expiryReport');
    // Pharmacy batch reports — register (cross-batch list) + history (per-batch movement log).
    Route::get('report/batches/register', 'BatchReportController@register');
    Route::get('report/batches/{id}/history', 'BatchReportController@history');
    Route::get('report/draft_invoices', 'ReportController@draftInvoices');
    Route::get('report/discount_summary', 'ReportController@discountSummary');
    Route::get('report/tax_summary', 'ReportController@taxSummary');
    Route::get('report/stock_aging', 'ReportController@stockAging');
    Route::get('report/stock_aging/filters', 'ReportController@stockAgingFilters');
    Route::get('report/cash_flow_report', 'ReportController@cash_flow_report');
    Route::get('report/return_ratio_report', 'ReportController@return_ratio_report');
    Route::get('report/stock_transfer', 'ReportController@stockTransferReport');
    Route::get('report/stock_adjustment', 'ReportController@stockAdjustmentReport');
    Route::get('report/top_suppliers', 'ReportController@topSuppliersReport');
    Route::get('report/customer_loyalty_points', 'ReportController@customerLoyaltyPoints');

    // Loyalty Rewards ("loyalty items") — admin catalog + redemptions + adjustments
    Route::get('loyalty/rewards', 'LoyaltyRewardController@index');
    Route::post('loyalty/rewards', 'LoyaltyRewardController@store');
    Route::put('loyalty/rewards/{id}', 'LoyaltyRewardController@update');
    Route::delete('loyalty/rewards/{id}', 'LoyaltyRewardController@destroy');
    Route::get('loyalty/redemptions', 'LoyaltyRewardController@redemptions');
    Route::post('loyalty/redemptions/{id}/fulfill', 'LoyaltyRewardController@fulfill');
    Route::post('loyalty/redemptions/{id}/cancel', 'LoyaltyRewardController@cancel');
    Route::post('loyalty/adjust', 'LoyaltyRewardController@adjust');
    Route::get('loyalty/clients', 'LoyaltyRewardController@searchClients');
    // POS reward redemption
    Route::get('loyalty/pos/rewards', 'LoyaltyRewardController@posRewards');
    Route::post('loyalty/pos/redeem', 'LoyaltyRewardController@posRedeem');
    Route::get('get_product_detail/{id}', 'ProductsController@Get_Products_Details');

    // Negative Stock
    Route::get('report/negative_stock', 'ReportController@negative_stock_report');

    // AI Reports
    Route::get('report-questions', 'ReportQuestionController@index');
    Route::post('report-questions/run', 'ReportQuestionController@run');

    // ------------------------------- Service & Maintenance ------------------------\\
    // Purely additive module: manages service jobs and dynamic checklists
    Route::get('service_jobs/client_invoices/{client}', 'ServiceJobController@clientInvoices');
    Route::post('service_jobs/{id}/assign', 'ServiceJobController@assign');
    // Daily Tasks (service jobs of the day): daily_tasks / _all / _assign permissions.
    Route::get('daily_tasks', 'DailyTasksController@index');
    Route::post('daily_tasks/{id}/status', 'DailyTasksController@status');
    Route::post('daily_tasks/{id}/assign', 'DailyTasksController@assign');
    Route::resource('service_jobs', 'ServiceJobController')->except(['edit']);
    Route::resource('service_technicians', 'ServiceTechnicianController')->only(['index', 'store', 'update', 'destroy']);

    // Repair workflow actions
    Route::post('service_jobs/{id}/approve_quote', 'ServiceJobController@approveQuote');
    Route::post('service_jobs/{id}/decline_quote', 'ServiceJobController@declineQuote');
    Route::post('service_jobs/{id}/mark_delivered', 'ServiceJobController@markDelivered');
    Route::post('service_jobs/{id}/create_quotation', 'ServiceJobController@createQuotation');

    // Service job payments
    Route::get('service_jobs/{service_job}/payments', 'ServiceJobPaymentController@index');
    Route::post('service_jobs/{service_job}/payments', 'ServiceJobPaymentController@store');
    Route::put('service_jobs/{service_job}/payments/{id}', 'ServiceJobPaymentController@update');
    Route::delete('service_jobs/{service_job}/payments/{id}', 'ServiceJobPaymentController@destroy');

    // Service job photos
    Route::get('service_jobs/{service_job}/photos', 'ServiceJobPhotoController@index');
    Route::post('service_jobs/{service_job}/photos', 'ServiceJobPhotoController@store');
    Route::delete('service_jobs/{service_job}/photos/{id}', 'ServiceJobPhotoController@destroy');

    Route::get('service_checklist/categories', 'ServiceChecklistController@categoriesIndex');
    Route::post('service_checklist/categories', 'ServiceChecklistController@categoriesStore');
    Route::put('service_checklist/categories/{id}', 'ServiceChecklistController@categoriesUpdate');
    Route::delete('service_checklist/categories/{id}', 'ServiceChecklistController@categoriesDestroy');

    Route::get('service_checklist/items', 'ServiceChecklistController@itemsIndex');
    Route::post('service_checklist/items', 'ServiceChecklistController@itemsStore');
    Route::put('service_checklist/items/{id}', 'ServiceChecklistController@itemsUpdate');
    Route::delete('service_checklist/items/{id}', 'ServiceChecklistController@itemsDestroy');

    Route::get('service_checklist/options', 'ServiceChecklistController@options');

    Route::get('report/service_jobs', 'ServiceReportController@serviceJobs');
    Route::get('report/service_checklist_completion', 'ServiceReportController@checklistCompletion');
    Route::get('report/customer_maintenance_history', 'ServiceReportController@customerMaintenanceHistory');

    // ------------------------------- Serial / IMEI tracking ------------------------\\
    // Purely additive module: opt-in per product (is_imei) + global show_serial_tracking.
    Route::get('serial_numbers/available', 'SerialNumberController@available');
    Route::get('serial_numbers/for_sale', 'SerialNumberController@forSale');
    Route::get('serial_numbers/for_purchase', 'SerialNumberController@forPurchase');
    Route::post('serial_numbers/{id}/status', 'SerialNumberController@changeStatus');
    Route::resource('serial_numbers', 'SerialNumberController')->only(['index', 'show']);

    // Serial / IMEI reports
    Route::get('report/serials/available', 'SerialNumberReportController@available');
    Route::get('report/serials/sold', 'SerialNumberReportController@sold');
    Route::get('report/serials/movements', 'SerialNumberReportController@movements');
    Route::get('report/serials/inventory', 'SerialNumberReportController@inventory');

    // ------------------------------- payment_methods ------------------------\\
    // ------------------------------------------------------------------\\
    Route::put('payment_methods/{id}/active', 'PaymentMethodController@setActive');
    Route::resource('payment_methods', 'PaymentMethodController')->except(['create', 'edit']);

    // ------------------------------Employee------------------------------------\\

    // Portfolio -> tablet catalogs (2026-10-25): menu / models, many per company.
    Route::prefix('portfolio/catalogs')->controller(\App\Http\Controllers\Api\Portfolio\CatalogsController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/launch', 'launch');
        Route::post('/', 'store');
        Route::put('/groups/{gid}', 'updateGroup')->whereNumber('gid');
        Route::delete('/groups/{gid}', 'destroyGroup')->whereNumber('gid');
        Route::post('/groups/{gid}/items', 'addItems')->whereNumber('gid');
        Route::post('/groups/{gid}/items/reorder', 'reorderItems')->whereNumber('gid');
        Route::put('/items/{iid}', 'updateItem')->whereNumber('iid');
        Route::delete('/items/{iid}', 'destroyItem')->whereNumber('iid');
        Route::post('/items/{iid}/photos', 'uploadPhotos')->whereNumber('iid');
        Route::put('/items/{iid}/photos', 'savePhotos')->whereNumber('iid');
        Route::post('/items/{iid}/photos/url', 'photoFromUrl')->whereNumber('iid');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
        Route::post('/{id}/image', 'image')->whereNumber('id');
        Route::post('/{id}/groups', 'storeGroup')->whereNumber('id');
        Route::post('/{id}/groups/reorder', 'reorderGroups')->whereNumber('id');
        Route::get('/{id}/products', 'products')->whereNumber('id');
        Route::get('/{id}/orders', 'orders')->whereNumber('id');
    });
    // Portfolio module (back office of the public /portfolio/{slug} website).
    Route::prefix('portfolio')->controller(\App\Http\Controllers\Api\Portfolio\PortfolioController::class)->group(function () {
        Route::get('/', 'index');
        Route::put('/site', 'updateSite');
        Route::match(['post', 'delete'], '/site/image', 'siteImage');
        Route::post('/sections', 'storeSection');
        Route::post('/sections/reorder', 'reorderSections');
        Route::put('/sections/{id}', 'updateSection')->whereNumber('id');
        Route::delete('/sections/{id}', 'destroySection')->whereNumber('id');
        Route::match(['post', 'delete'], '/sections/{id}/image', 'sectionImage')->whereNumber('id');
        Route::post('/categories', 'storeCategory');
        Route::post('/categories/reorder', 'reorderCategories');
        Route::put('/categories/{id}', 'updateCategory')->whereNumber('id');
        Route::delete('/categories/{id}', 'destroyCategory')->whereNumber('id');
        Route::post('/projects', 'storeProject');
        Route::post('/projects/reorder', 'reorderProjects');
        Route::put('/projects/{id}', 'updateProject')->whereNumber('id');
        Route::delete('/projects/{id}', 'destroyProject')->whereNumber('id');
        Route::post('/projects/{id}/cover', 'projectCover')->whereNumber('id');
        Route::post('/projects/{id}/media', 'addMedia')->whereNumber('id');
        Route::post('/projects/{id}/media/reorder', 'reorderMedia')->whereNumber('id');
        Route::delete('/media/{id}', 'destroyMedia')->whereNumber('id');
        Route::get('/messages', 'messages');
        Route::put('/messages/{id}', 'updateMessage')->whereNumber('id');
        Route::delete('/messages/{id}', 'destroyMessage')->whereNumber('id');
    });
    // Forms module (2026-10-24): forms embedded on websites / the store (public side: /f/{key}).
    Route::prefix('forms')->controller(\App\Http\Controllers\Api\Forms\FormsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('/dashboard', 'dashboard');
        Route::get('/contacts', 'contacts'); // website contact forms as a first contact (2026-11-23)
        Route::get('/report', 'report');
        Route::get('/submissions/{id}', 'showSubmission')->whereNumber('id');
        Route::put('/submissions/{id}', 'updateSubmission')->whereNumber('id');
        Route::delete('/submissions/{id}', 'destroySubmission')->whereNumber('id');
        Route::get('/submissions/{id}/pdf', 'submissionPdf')->whereNumber('id');
        Route::post('/submissions/{id}/resend', 'resendSubmission')->whereNumber('id');
        Route::post('/submissions/{id}/reply', 'replySubmission')->whereNumber('id');
        Route::get('/submissions/{id}/file/{key}', 'file')->whereNumber('id')->where('key', '[a-z0-9_]+');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::post('/{id}/duplicate', 'duplicate')->whereNumber('id');
        Route::post('/{id}/share-email', 'shareEmail')->whereNumber('id');
        Route::post('/{id}/logo', 'uploadLogo')->whereNumber('id');
        Route::get('/{id}/topic-replies', 'topicReplies')->whereNumber('id');
        Route::put('/{id}/topic-replies', 'saveTopicReply')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
        Route::get('/{id}/submissions', 'submissions')->whereNumber('id');
        Route::get('/{id}/group', 'group')->whereNumber('id');
        Route::get('/{id}/hotspots', 'hotspots')->whereNumber('id');
    });
    // Settings -> Company manuals (superadmin/AdminSystem, 2026-11-01).
    Route::get('company-manuals', [\App\Http\Controllers\CompanyManualsController::class, 'index']);
    // The acting company's own manual PDF, when it has one (book icon, 2026-11-09).
    Route::get('company-manual', [\App\Http\Controllers\CompanyManualsController::class, 'mine']);
    Route::get('roles-matrix', [\App\Http\Controllers\RolesMatrixController::class, 'index']);
    // SuperAdmin -> Company status (2026-11-23): every company, its status and how much it holds.
    Route::get('company-status', [\App\Http\Controllers\CompanyStatusController::class, 'index']);
    // SuperAdmin -> Satellite sync (2026-12-09): one tab per satellite, its state and its syncs.
    Route::get('satellite-syncs', [\App\Http\Controllers\SatelliteSyncsController::class, 'index']);
    Route::get('satellite-syncs/{id}', [\App\Http\Controllers\SatelliteSyncsController::class, 'syncs'])->whereNumber('id');
    Route::get('satellite-syncs/bridge/{id}', [\App\Http\Controllers\SatelliteSyncsController::class, 'bridgeRuns'])->whereNumber('id');
    // SuperAdmin -> Logins Empresas (2026-12-11): every company's access logins, password and role.
    Route::get('company-access-logins', [\App\Http\Controllers\CompanyAccessLoginsController::class, 'index']);
    Route::post('company-access-logins/{id}/password', [\App\Http\Controllers\CompanyAccessLoginsController::class, 'setPassword'])->whereNumber('id');
    Route::post('company-access-logins/{id}/role', [\App\Http\Controllers\CompanyAccessLoginsController::class, 'setRole'])->whereNumber('id');
    Route::post('company-access-logins/{id}/portal', [\App\Http\Controllers\CompanyAccessLoginsController::class, 'setPortal'])->whereNumber('id');
    Route::post('company-access-logins/{id}/active', [\App\Http\Controllers\CompanyAccessLoginsController::class, 'setActive'])->whereNumber('id');
    // Transport (2026-11-01): locations, routes, trips with their crew, active staff.
    Route::prefix('transport')->controller(\App\Http\Controllers\TransportController::class)->group(function () {
        Route::get('/meta', 'meta');
        Route::get('/board', 'board');
        // Pilots' fatigue alerts (2026-11-13).
        Route::get('/pilot-fatigue', 'pilotFatigue');
        Route::put('/pilot-fatigue/rules', 'pilotFatigueRules');
        Route::get('/owner', 'owner');
        Route::get('/pos-tickets', 'posTickets');
        Route::get('/seats', 'seats');
        Route::get('/passenger', 'passenger');
        Route::get('/departures', 'departures');
        Route::get('/locations', 'locations');
        Route::post('/locations', 'saveLocation');
        Route::put('/locations/{id}', 'saveLocation')->whereNumber('id');
        Route::delete('/locations/{id}', 'deleteLocation')->whereNumber('id');
        Route::post('/locations/{id}/image', 'locationImage')->whereNumber('id');
        Route::get('/routes', 'routes');
        Route::post('/routes', 'saveRoute');
        Route::put('/routes/{id}', 'saveRoute')->whereNumber('id');
        Route::delete('/routes/{id}', 'deleteRoute')->whereNumber('id');
        Route::get('/trips', 'trips');
        Route::post('/trips', 'saveTrip');
        Route::put('/trips/{id}', 'saveTrip')->whereNumber('id');
        Route::delete('/trips/{id}', 'deleteTrip')->whereNumber('id');
        Route::get('/staff', 'staff');
    });
    // Transport's daily work (2026-11-04): departures, parcels, tolls, each trip's profit.
    Route::prefix('transport')->controller(\App\Http\Controllers\TransportOperationsController::class)->group(function () {
        Route::get('/today', 'today');
        Route::post('/trips/{id}/decision', 'decision')->whereNumber('id');
        Route::get('/trips/{id}/manifest', 'manifest')->whereNumber('id');
        Route::get('/parcels/meta', 'parcelMeta');
        Route::get('/parcels/{id}/print', 'parcelPrint')->whereNumber('id');
        Route::get('/tickets', 'tickets');
        Route::get('/boarding', 'boarding');
        Route::post('/boarding', 'board');
        Route::get('/parcels', 'parcels');
        Route::post('/parcels', 'saveParcel');
        Route::put('/parcels/{id}', 'saveParcel')->whereNumber('id');
        Route::post('/parcels/{id}/status', 'parcelStatus')->whereNumber('id');
        Route::get('/tolls/trips', 'tollTrips');
        Route::get('/tolls', 'tolls');
        Route::post('/tolls', 'saveToll');
        Route::delete('/tolls/{id}', 'deleteToll')->whereNumber('id');
        Route::get('/profit', 'profit')->middleware('dashtab:transport_profit');
        Route::get('/indicators', 'indicators')->middleware('dashtab:transport_indicators,transport_risks');
        Route::get('/risks', 'risks')->middleware('dashtab:transport_risks');
        Route::get('/cost-gaps', 'costGaps');
        Route::get('/expenses/detail', 'expensesDetail')->middleware('dashtab:transport_expenses');
        Route::get('/bus-values', 'busValuesIndex');
        Route::put('/bus-values/{id}', 'busValuesSave')->whereNumber('id');
        Route::get('/claims', 'claims')->middleware('dashtab:transport_claims');
        Route::get('/contacts', 'contacts')->middleware('dashtab:transport_contacts');
        Route::get('/parcels/board', 'parcelsBoard');
        Route::get('/expenses', 'expenses')->middleware('dashtab:transport_expenses');
        Route::get('/departures', 'departures');
        Route::get('/production', 'production')->middleware('dashtab:transport_production');
        Route::post('/production/fuel', 'productionFuel');
        Route::get('/production/pending', 'productionPending');
        Route::get('/production/export', 'productionExport');
        Route::get('/day-sales', 'daySales')->middleware('dashtab:transport_daysales');
        Route::get('/day-sales/period', 'daySalesPeriod')->middleware('dashtab:transport_daysales');
        Route::get('/day-sales/passengers', 'daySalesPassengers')->middleware('dashtab:transport_daysales');
        Route::get('/point-sales', 'pointSales')->middleware('dashtab:transport_pointsales');
        Route::get('/cashbook', 'cashbook')->middleware('dashtab:transport_cashbook');
        Route::get('/jelaf-board/{board}', 'jelafBoard')->whereIn('board', ['channels', 'refunds', 'detail', 'cash-extras', 'units', 'roster'])->middleware('dashtab:transport_channels,transport_refunds,transport_cashbook,transport_units,transport_roster');
        Route::get('/aura-parcels', 'auraParcels')->middleware('dashtab:transport_aura_parcels');
        Route::get('/report-sources', 'reportSources');
        Route::get('/jelaf-freshness', 'jelafFreshness');
        Route::get('/customers-board', 'customers')->middleware('dashtab:transport_customers');
        Route::get('/passengers', 'passengers');
        Route::get('/passengers/verify', 'passengersVerify');
    });
    // "Mando operativo" (2026-11-18): the coming departures, projected sales and whether they cover their costs.
    Route::get('transport/outlook', [\App\Http\Controllers\TransportOutlookController::class, 'index'])->middleware('dashtab:transport_outlook');
    // Daily departures (2026-11-10): the agency's day planned, completed and closed (PDF + email + history).
    Route::prefix('transport/daily')->controller(\App\Http\Controllers\TransportDailyController::class)->group(function () {
        Route::get('/', 'show');
        Route::post('/trips', 'save');
        Route::put('/trips/{id}', 'save')->whereNumber('id');
        Route::delete('/trips/{id}', 'destroy')->whereNumber('id');
        Route::post('/copy', 'copy');
        Route::post('/price', 'price');
        Route::post('/emails', 'emails');
        Route::post('/close', 'close');
        Route::post('/reopen', 'reopen');
        Route::get('/history', 'history');
        Route::get('/pdf/{id}', 'pdf')->whereNumber('id');
    });
    // Dashboard board "Programación" (2026-11-26): the week with the seats sold, forecast and the date's changes.
    Route::prefix('transport/programming')->controller(\App\Http\Controllers\TransportProgrammingController::class)->group(function () {
        Route::get('/', 'week')->middleware('dashtab:transport_programming,transport_fleet');
        Route::get('/export', 'export');
        Route::get('/outlook', 'outlook')->middleware('dashtab:transport_outlook');
        Route::post('/changes', 'change');
        Route::delete('/changes/{id}', 'undo')->whereNumber('id');
    });
    // Programación de buses (2026-11-25): the base timetable and the season plans Operaciones made in Excel.
    Route::prefix('transport/schedule')->controller(\App\Http\Controllers\TransportScheduleController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::post('/import', 'import');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
        Route::get('/{id}/export', 'export')->whereNumber('id');
        Route::post('/{id}/slots', 'saveSlot')->whereNumber('id');
        Route::put('/{id}/slots/{slot}', 'saveSlot')->whereNumber(['id', 'slot']);
        Route::delete('/{id}/slots/{slot}', 'deleteSlot')->whereNumber(['id', 'slot']);
        Route::put('/{id}/day/{day}', 'saveDay')->whereNumber('id')->where('day', 'weekday|sunday|\d{4}-\d{2}-\d{2}');
    });
    // Integración -> Jelaf automático (2026-11-26): the nightly Jelaf imports, their history and "Importar ahora".
    Route::prefix('transport/jelaf')->controller(\App\Http\Controllers\TransportJelafController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/runs', 'runs');
        Route::get('/runs/{id}/download', 'download')->whereNumber('id');
        Route::get('/stats', 'stats');
        Route::get('/stats/{day}', 'statsDay');
        Route::post('/run', 'run');
        Route::post('/ips/check', 'checkIps');
        Route::put('/ips', 'saveIps');
    });
    // Integración -> Combustible Repsol (2026-11-30): the fleet card files, their loads and the board "Combustible".
    Route::prefix('transport/fuel')->controller(\App\Http\Controllers\TransportFuelController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('/loads', 'loads');
        Route::post('/allocate', 'allocate');
        Route::get('/board', 'board')->middleware('dashtab:transport_fuel');
        Route::get('/fleet', 'fleet');
        Route::get('/fleet-board', 'fleetBoard');
        Route::post('/fleet-alerts/attend', 'attendFleetAlert');
        Route::get('/vehicle/{id}', 'vehicle')->whereNumber('id');
        Route::get('/vehicle/{id}/maintenances', 'vehicleMaintenances')->whereNumber('id');
        Route::get('/{id}/file', 'file')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
    });
    // RRHH contracts + the "Personal" board (2026-12-02, Turismo's November payroll).
    Route::controller(\App\Http\Controllers\HrContractsController::class)->group(function () {
        Route::get('hr/board', 'board');
        Route::get('hr/contract-templates', 'templates');
        Route::get('hr/contracts-list', 'list');
        Route::get('hr/contract-templates/manage', 'manageTemplates');
        Route::post('hr/contract-templates/preview', 'previewTemplate');
        Route::post('hr/contract-templates', 'saveTemplate');
        Route::put('hr/contract-templates/{key}', 'saveTemplate')->where('key', '[a-z0-9_]+');
        Route::delete('hr/contract-templates/{key}', 'deleteTemplate')->where('key', '[a-z0-9_]+');
        Route::post('hr/contracts/create', 'create');
        Route::post('hr/contracts/print', 'print');
        Route::post('hr/contracts/preview', 'preview');
        Route::get('hr/salary-scales', 'scales');
        Route::post('hr/salary-scales', 'saveScale');
        Route::put('hr/salary-scales/{id}', 'saveScale')->whereNumber('id');
        Route::delete('hr/contracts/{id}', 'destroy')->whereNumber('id');
        Route::post('hr/contracts/{id}/file', 'upload')->whereNumber('id');
        Route::get('hr/contracts/{id}/file', 'file')->whereNumber('id');
        Route::get('employees/{id}/hr', 'show')->whereNumber('id');
        Route::put('employees/{id}/hr', 'update')->whereNumber('id');
        Route::post('employees/{id}/contracts', 'store')->whereNumber('id');
        Route::post('employees/{id}/badge', 'badge')->whereNumber('id');
        Route::post('employees/{id}/whatsapp-link', 'whatsappLink')->whereNumber('id')->middleware('throttle:30,1');
    });
    // Facturas de proveedores (2026-12-02, task #225): invoices, payments and the week's payment schedule (soles / dollars).
    // Proveedores (2026-12-02): the basic supplier form -- list, one supplier with its invoices, merge and its undo (IT Admin).
    Route::prefix('transport/suppliers')->controller(\App\Http\Controllers\TransportSuppliersController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/merges', 'merges');
        Route::post('/merge', 'merge');
        Route::post('/merges/{id}/revert', 'revert')->whereNumber('id');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::post('/{id}/logo', 'logo')->whereNumber('id');
    });
    Route::prefix('transport/payables')->controller(\App\Http\Controllers\TransportPayablesController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/meta', 'meta');
        Route::get('/schedule', 'schedule');
        Route::get('/sheets', 'sheets');
        Route::get('/sheet', 'sheet');
        Route::get('/suppliers-board', 'suppliersBoard');
        Route::post('/import', 'import');
        Route::post('/pay-many', 'payMany');
        Route::post('/', 'store');
        Route::delete('/payments/{pid}', 'unpay')->whereNumber('pid');
        Route::get('/board', 'board');
        Route::get('/ruc/{ruc}', 'ruc')->where('ruc', '\d{11}');
        Route::get('/files/{fid}', 'file')->whereNumber('fid');
        Route::delete('/files/{fid}', 'removeFile')->whereNumber('fid');
        Route::post('/{id}/files', 'addFile')->whereNumber('id');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
        Route::post('/{id}/payments', 'pay')->whereNumber('id');
    });
    // Integración -> Producción AuraSoft (2026-11-23): the AuraSoft (ex Jelaf) "Reporte producción por bus" files and their rows.
    Route::prefix('transport/aurasoft')->controller(\App\Http\Controllers\TransportAuraSoftController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::get('/{id}/rows', 'rows')->whereNumber('id');
        Route::get('/{id}/file', 'file')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
    });
    // Call center (2026-11-17): leads (+ import), campaigns, the agent's screen, call log, quality, shifts, indicators,
    // billing to the clients and the telephone exchange.
    // Distribución B2B (2026-11-20, Hordex): guides, invoicing guides, collections, board, kardex history, setup.
    Route::prefix('b2b')->controller(\App\Http\Controllers\B2bController::class)->group(function () {
        Route::get('/options', 'options');
        Route::put('/settings', 'saveSettings');
        Route::get('/dashboard', 'dashboard');
        Route::get('/kardex', 'kardex');
        Route::get('/reports/{type}', 'report')->where('type', '[a-z]+');
        Route::get('/purchases', 'purchases');
        Route::get('/purchases/{id}', 'purchase')->whereNumber('id');
        Route::post('/purchases', 'storePurchase');
        Route::get('/purchases/pending-guides', 'purchasePendingGuides');
        Route::get('/purchases/next-number', 'purchaseNextNumber');
        Route::post('/purchases/{id}/pay', 'payPurchase')->whereNumber('id');
        Route::post('/purchases/{id}/void', 'voidPurchase')->whereNumber('id');
        // 2026-11-23: edit, change the state, read a supplier's XML invoice.
        Route::put('/purchases/{id}', 'updatePurchase')->whereNumber('id');
        Route::post('/purchases/{id}/status', 'purchaseStatus')->whereNumber('id');
        Route::post('/purchases/xml', 'purchaseFromXml');
        Route::delete('/purchases/{id}', 'deletePurchase')->whereNumber('id');
        Route::get('/masters/{type}', 'masters')->where('type', '[a-z]+');
        Route::post('/masters/{type}', 'saveMaster')->where('type', '[a-z]+');
        Route::put('/masters/{type}/{id}', 'saveMaster')->where('type', '[a-z]+')->whereNumber('id');
        Route::get('/ruc/{ruc}', 'rucLookup')->where('ruc', '[0-9]{11}');
        Route::post('/guides/stock-check', 'guideStockCheck');
        Route::get('/receipts', 'receipts');
        Route::get('/receipts/next-guide', 'receiptNextGuide');
        Route::get('/receipts/{id}', 'receipt')->whereNumber('id');
        Route::post('/receipts', 'storeReceipt');
        Route::delete('/receipts/{id}', 'deleteReceipt')->whereNumber('id');
        Route::get('/products/{id}/card', 'productCard')->whereNumber('id');
        Route::post('/products/{id}/adjust', 'adjustProduct')->whereNumber('id');
        Route::get('/clients/{id}/contacts', 'clientContacts')->whereNumber('id');
        Route::post('/clients/{id}/contacts', 'saveClientContact')->whereNumber('id');
        Route::put('/clients/{id}/contacts/{kid}', 'saveClientContact')->whereNumber('id')->whereNumber('kid');
        Route::delete('/clients/{id}/contacts/{kid}', 'deleteClientContact')->whereNumber('id')->whereNumber('kid');
        Route::get('/clients/{id}/addresses', 'clientAddresses')->whereNumber('id');
        Route::post('/clients/{id}/addresses', 'saveClientAddress')->whereNumber('id');
        Route::put('/clients/{id}/addresses/{aid}', 'saveClientAddress')->whereNumber('id')->whereNumber('aid');
        Route::delete('/clients/{id}/addresses/{aid}', 'deleteClientAddress')->whereNumber('id')->whereNumber('aid');
        Route::get('/guides', 'guides');
        Route::post('/guides', 'storeGuide');
        Route::post('/guides/xml', 'guideFromXml');
        Route::get('/guides/{id}', 'guide')->whereNumber('id');
        Route::post('/guides/{id}/cancel', 'cancelGuide')->whereNumber('id');
        Route::post('/invoice', 'invoice');
        Route::get('/invoices', 'invoices');
        Route::post('/invoices', 'storeInvoice');
        Route::get('/invoices/guides', 'invoiceGuides');
        Route::put('/invoices/{id}', 'updateInvoice')->whereNumber('id');
        Route::post('/invoices/{id}/cancel', 'cancelInvoice')->whereNumber('id');
        Route::post('/invoices/{id}/revert-cancel', 'revertCancelInvoice')->whereNumber('id');
        // "Marcar cancelada" (2026-11-23): the balance as one collection line.
        Route::post('/invoices/{id}/settle', 'settleInvoice')->whereNumber('id');
        // "¿Actualizar el precio para las próximas facturas?" (2026-11-23).
        Route::post('/products/prices', 'updateProductPrices');
        Route::get('/invoices/{id}/pdf', 'invoicePdf')->whereNumber('id');
        Route::get('/invoices/{id}', 'invoiceDetail')->whereNumber('id');
        Route::post('/invoices/{id}/payments', 'addPayments')->whereNumber('id');
        Route::delete('/payments/{id}', 'deletePayment')->whereNumber('id');
        Route::get('/setup', 'setup');
        Route::post('/setup/{type}', 'saveSetup')->where('type', '[a-z]+');
        Route::put('/setup/{type}/{id}', 'saveSetup')->where('type', '[a-z]+')->whereNumber('id');
        Route::delete('/setup/{type}/{id}', 'deleteSetup')->where('type', '[a-z]+')->whereNumber('id');
    });
    Route::prefix('callcenter')->group(function () {
        Route::controller(\App\Http\Controllers\CallCenter\CallCenterLeadsController::class)->group(function () {
            Route::get('/leads', 'index');
            Route::get('/leads/options', 'options');
            Route::get('/leads/template', 'template');
            Route::get('/leads/imports', 'imports');
            Route::post('/leads/import/preview', 'preview');
            Route::post('/leads/import/{id}/run', 'run')->whereNumber('id');
            Route::post('/leads', 'store');
            Route::put('/leads/{id}', 'update')->whereNumber('id');
            Route::delete('/leads/{id}', 'destroy')->whereNumber('id');
        });
        Route::controller(\App\Http\Controllers\CallCenter\CallCenterCampaignsController::class)->group(function () {
            Route::get('/campaigns', 'index');
            Route::get('/campaigns/options', 'options');
            Route::post('/campaigns/count', 'count');
            Route::post('/campaigns', 'store');
            Route::put('/campaigns/{id}', 'update')->whereNumber('id');
            Route::delete('/campaigns/{id}', 'destroy')->whereNumber('id');
            Route::post('/campaigns/{id}/load', 'load')->whereNumber('id');
            Route::post('/campaigns/{id}/status', 'status')->whereNumber('id');
        });
        Route::controller(\App\Http\Controllers\CallCenter\CallCenterWorkController::class)->group(function () {
            Route::get('/work', 'show');
            Route::post('/work/session', 'session');
            Route::post('/work/heartbeat', 'heartbeat');
            Route::post('/work/next', 'next');
            Route::post('/work/save', 'save');
            Route::post('/work/release', 'release');
            Route::post('/work/dial', 'dial');
        });
        Route::controller(\App\Http\Controllers\CallCenter\CallCenterCallsController::class)->group(function () {
            Route::get('/calls', 'index');
            Route::get('/quality/criteria', 'criteria');
            Route::post('/quality/criteria', 'saveCriteria');
            Route::get('/quality/reviews', 'reviews');
            Route::post('/quality/reviews', 'saveReview');
            Route::delete('/quality/reviews/{id}', 'deleteReview')->whereNumber('id');
        });
        Route::controller(\App\Http\Controllers\CallCenter\CallCenterAdminController::class)->group(function () {
            Route::get('/shifts', 'shifts');
            Route::post('/shifts', 'saveShifts');
            Route::post('/shifts/copy', 'copyShifts');
            Route::delete('/shifts/{id}', 'deleteShift')->whereNumber('id');
            Route::get('/dashboard', 'dashboard');
            Route::get('/billing', 'billing');
            Route::post('/billing/preview', 'billingPreview');
            Route::post('/billing', 'bill');
            Route::get('/telephony', 'telephony');
            Route::post('/telephony', 'saveTelephony');
            Route::post('/telephony/token', 'newToken');
        });
    });
    // "Mi agencia" (2026-11-11): the supervisor's agency -- summary, complaints, incidents (parcels: transport/parcels/board).
    Route::prefix('transport/agency')->controller(\App\Http\Controllers\TransportAgencyController::class)->group(function () {
        Route::get('/summary', 'summary');
        Route::get('/claims', 'claims')->middleware('dashtab:transport_claims');
        Route::get('/incidents', 'incidents');
        Route::get('/incident-trips', 'incidentTrips');
    });
    // "Mi parada" (2026-11-18): the pass-through agency's buses -- passengers off / on, last-minute sales, parcels, dispatch.
    Route::prefix('transport/stop')->controller(\App\Http\Controllers\TransportStopController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/trips/{id}', 'trip')->whereNumber('id');
        Route::post('/trips/{id}/arrive', 'arrive')->whereNumber('id');
        Route::post('/trips/{id}/depart', 'depart')->whereNumber('id');
        Route::post('/trips/{id}/sell', 'sell')->whereNumber('id');
        Route::post('/tickets/{id}', 'ticket')->whereNumber('id');
        Route::post('/parcels/{id}', 'parcel')->whereNumber('id');
    });
    // Vehicle monitoring (2026-11-06): the crew's reports from the phone, the bus's position, punctuality.
    Route::prefix('transport/control')->controller(\App\Http\Controllers\TransportControlController::class)->group(function () {
        Route::get('/mine', 'mine');
        Route::get('/monitor', 'monitor');
        Route::get('/punctuality', 'punctuality');
        Route::get('/trips/{id}', 'show')->whereNumber('id');
        Route::post('/trips/{id}/position', 'position')->whereNumber('id');
        Route::post('/trips/{id}/arrive', 'arrive')->whereNumber('id');
        Route::post('/trips/{id}/depart', 'depart')->whereNumber('id');
        Route::post('/trips/{id}/skip', 'skip')->whereNumber('id');
        Route::post('/trips/{id}/photo', 'addPhoto')->whereNumber('id');
        Route::post('/trips/{id}/report', 'report')->whereNumber('id');
        Route::post('/trips/{id}/swap', 'swap')->whereNumber('id');
        Route::get('/photo/{kind}/{id}', 'photoFile')->whereIn('kind', ['checkpoint', 'report'])->whereNumber('id');
    });
    Route::get('employees/{id}/production', 'hrm\EmployeesController@production')->whereNumber('id');
    Route::get('employees/{id}/assets', 'hrm\EmployeesController@assets')->whereNumber('id');
    Route::get('employees/{id}/print', 'hrm\EmployeesController@printProfile')->whereNumber('id');
    Route::match(['post', 'delete'], 'employees/{id}/photo', 'hrm\EmployeesController@photo')->whereNumber('id');
    Route::resource('employees', 'hrm\EmployeesController');
    Route::post('employees/delete/by_selection', 'hrm\EmployeesController@delete_by_selection');
    Route::get('get_employees_by_department', "hrm\EmployeesController@Get_employees_by_department");
    Route::put('update_social_profile/{id}', "hrm\EmployeesController@update_social_profile");
    Route::get('get_experiences_by_employee', "hrm\EmployeesController@get_experiences_by_employee");
    Route::get('get_accounts_by_employee', "hrm\EmployeesController@get_accounts_by_employee");
    Route::get('Get_employees_by_company', "hrm\EmployeesController@Get_employees_by_company");

    // ------------------------------- Employee Experience ----------------\\
    // --------------------------------------------------------------------\\

    Route::resource('work_experience', 'hrm\EmployeeExperienceController')->except(['create', 'edit']);

    // ------------------------------- Employee Accounts bank ----------------\\
    // --------------------------------------------------------------------\\

    Route::resource('employee_account', 'hrm\EmployeeAccountController')->except(['create', 'edit']);

    // ------------------------------- company --------------------------\\
    // --------------------------------------------------------------------\\
    Route::resource('company', 'hrm\CompanyController')->except(['create', 'edit']);
    Route::get('get_all_company', "hrm\CompanyController@Get_all_Company");
    Route::post('company/delete/by_selection', "hrm\CompanyController@delete_by_selection");
    Route::post('company/{id}/clear-demo', "hrm\CompanyController@clearDemo");
Route::post('company/{id}/live', "hrm\CompanyController@setLive")->whereNumber('id');
// "Menú propio" (2026-11-23): left out of AdminSystem's Manage Menu saves.
Route::post('company/{id}/menu-own', "hrm\CompanyController@setMenuOwn")->whereNumber('id');
    Route::get('company/{id}/rename', "hrm\CompanyController@renamePreview")->whereNumber('id');
    Route::post('company/{id}/rename', "hrm\CompanyController@rename")->whereNumber('id');
    Route::post('company/{id}/website', "hrm\CompanyController@website");
    // Company profile -> Local server (satellite), SuperAdmin only (2026-12-04)
    Route::get('company/{id}/satellite', [\App\Http\Controllers\SatelliteController::class, 'show'])->whereNumber('id');
    Route::post('company/{id}/satellite', [\App\Http\Controllers\SatelliteController::class, 'save'])->whereNumber('id');
    Route::post('company/{id}/satellite/status', [\App\Http\Controllers\SatelliteController::class, 'status'])->whereNumber('id');
    Route::get('company/{id}/satellite/package', [\App\Http\Controllers\SatelliteController::class, 'package'])->whereNumber('id');
    Route::get('company/{id}/satellite/database', [\App\Http\Controllers\SatelliteController::class, 'database'])->whereNumber('id');
    Route::post('company/{id}/satellite/hash', [\App\Http\Controllers\SatelliteController::class, 'hash'])->whereNumber('id'); // rescue SQL, 2026-12-09

    // ------------------------------- departments --------------------------\\
    // --------------------------------------------------------------------\\
    Route::resource('departments', 'hrm\DepartmentsController');
    Route::get('get_all_departments', "hrm\DepartmentsController@Get_all_Departments");
    Route::post('departments/delete/by_selection', "hrm\DepartmentsController@delete_by_selection");

    // ------------------------------- designations --------------------------\\
    // --------------------------------------------------------------------\\
    Route::resource('designations', 'hrm\DesignationsController');
    Route::get('get_designations_by_department', "hrm\DesignationsController@Get_designations_by_department");
    Route::post('designations/delete/by_selection', "hrm\DesignationsController@delete_by_selection");

    // ------------------------------- office_shift ------------------\\
    // ----------------------------------------------------------------\\

    Route::resource('office_shift', 'hrm\OfficeShiftController');
    Route::post('office_shift/delete/by_selection', "hrm\OfficeShiftController@delete_by_selection");

    // ------------------------------- Attendances ------------------------\\
    // --------------------------------------------------------------------\\
    // Header -> Clock in / Clock out: own attendance (permission attendance_self).
    Route::get('attendance_self', 'hrm\AttendanceSelfController@status');
    Route::post('attendance_self/clock', 'hrm\AttendanceSelfController@clock');
    Route::resource('attendances', 'hrm\AttendancesController');
    Route::post('attendances/delete/by_selection', "hrm\AttendancesController@delete_by_selection");
    // IT Admin (2026-11-28, from HTD-IT): locations, IP networks, IT assets, network scans.
    Route::prefix('itadmin')->group(function () {
        $it = \App\Http\Controllers\ItAdmin\ItAdminController::class;
        $sc = \App\Http\Controllers\ItAdmin\NetworkScanController::class;
        Route::get('options', [$it, 'options']);
        Route::get('droplists', [\App\Http\Controllers\ItAdmin\ItDroplistsController::class, 'index']);
        Route::post('droplists/{list}', [\App\Http\Controllers\ItAdmin\ItDroplistsController::class, 'save']);
        Route::get('locations', [$it, 'locations']);
        Route::post('locations', [$it, 'saveLocation']);
        Route::put('locations/{id}', [$it, 'saveLocation'])->whereNumber('id');
        Route::delete('locations/{id}', [$it, 'deleteLocation'])->whereNumber('id');
        Route::post('locations/{id}/status', [$it, 'locationStatus'])->whereNumber('id');
        Route::get('locations/{id}/close', [\App\Http\Controllers\ItAdmin\ItLocationCloseController::class, 'show'])->whereNumber('id');
        Route::post('locations/{id}/close', [\App\Http\Controllers\ItAdmin\ItLocationCloseController::class, 'apply'])->whereNumber('id');
        Route::post('locations/{id}/inline', [$it, 'locationInline'])->whereNumber('id');
        Route::get('networks', [$it, 'networks']);
        Route::get('networks-calc', [$it, 'calc']);
        Route::get('networks/{id}', [$it, 'network'])->whereNumber('id');
        Route::post('networks', [$it, 'saveNetwork']);
        Route::put('networks/{id}', [$it, 'saveNetwork'])->whereNumber('id');
        Route::post('networks/{id}/inline', [$it, 'networkInline'])->whereNumber('id');
        Route::get('search', [$it, 'globalSearch']);
        Route::get('merge/{kind}/{id}/search', [$it, 'mergeSearch'])->whereNumber('id');
        Route::get('merge/{kind}/{id}/{other}', [$it, 'mergePreview'])->whereNumber('id')->whereNumber('other');
        Route::post('merge/{kind}/{id}/{other}', [$it, 'mergeRun'])->whereNumber('id')->whereNumber('other');
        Route::get('locations/{id}/chain', [$it, 'locationChain'])->whereNumber('id');
        Route::get('netflow/{type}/{id}', [$it, 'netFlow'])->whereIn('type', ['isp', 'firewall', 'network', 'device'])->whereNumber('id');
        Route::delete('networks/{id}', [$it, 'deleteNetwork'])->whereNumber('id');
        Route::put('networks/{id}/status', [$it, 'networkStatus'])->whereNumber('id');
        Route::get('networks/{id}/ips', [$it, 'ips'])->whereNumber('id');
        Route::get('networks/{id}/ips/history', [$it, 'ipHistory'])->whereNumber('id');
        Route::post('networks/{id}/ips/assign', [$it, 'assignIp'])->whereNumber('id');
        Route::post('networks/{id}/ips/unassign', [$it, 'unassignIp'])->whereNumber('id');
        Route::post('networks/{id}/scan', [$sc, 'start'])->whereNumber('id');
        Route::get('assets', [$it, 'assets']);
        Route::get('assets/{id}', [$it, 'asset'])->whereNumber('id');
        Route::post('assets', [$it, 'saveAsset']);
        Route::put('assets/{id}', [$it, 'saveAsset'])->whereNumber('id');
        Route::post('assets/{id}/inline', [$it, 'assetInline'])->whereNumber('id');
        Route::post('assets/{id}/condition', [$it, 'assetCondition'])->whereNumber('id');
        Route::post('endpoint-import/{tool}/check', [$it, 'endpointCheck'])->whereIn('tool', ['sep', 'goto']);
        Route::post('endpoint-import/{tool}/run', [$it, 'endpointRun'])->whereIn('tool', ['sep', 'goto']);
        Route::delete('assets/{id}', [$it, 'deleteAsset'])->whereNumber('id');
        Route::post('assets/{id}/status', [$it, 'assetStatus'])->whereNumber('id');
        Route::get('scans', [$sc, 'index']);
        Route::get('scans/{id}', [$sc, 'show'])->whereNumber('id');
        Route::get('scans/{id}/script', [$sc, 'script'])->whereNumber('id');
        Route::get('scans/{id}/status', [$sc, 'status'])->whereNumber('id');
        Route::post('scans/{id}/upload-file', [$sc, 'uploadFile'])->whereNumber('id');
        Route::post('scans/{id}/{action}', [$sc, 'act'])->whereNumber('id')->whereIn('action', ['apply', 'use-new', 'ignore']);
        Route::post('scans/{id}/close/{action}', [$sc, 'close'])->whereNumber('id')->whereIn('action', ['reviewed', 'discard']);
        // Phase 2 (2026-11-29): providers, rooms, ISP, VPN tunnels / users, IT services; gallery; network map.
        $ct = \App\Http\Controllers\ItAdmin\ItCatalogController::class;
        $kinds = 'providers|rooms|isp|vpn|vpn-users|services|licenses|purchases|applications';
        Route::get('c/{kind}', [$ct, 'index'])->where('kind', $kinds);
        Route::get('c/{kind}/{id}', [$ct, 'show'])->where('kind', $kinds)->whereNumber('id');
        Route::post('c/{kind}', [$ct, 'save'])->where('kind', $kinds);
        Route::put('c/{kind}/{id}', [$ct, 'save'])->where('kind', $kinds)->whereNumber('id');
        Route::post('c/{kind}/{id}/status', [$ct, 'status'])->where('kind', $kinds)->whereNumber('id');
        Route::post('c/{kind}/{id}/inline', [$ct, 'inline'])->where('kind', $kinds)->whereNumber('id');
        Route::delete('c/{kind}/{id}', [$ct, 'destroy'])->where('kind', $kinds)->whereNumber('id');
        // Home Networks as HTD-IT (2026-12-13): the list and the Home office form.
        $ho = \App\Http\Controllers\ItAdmin\ItHomeOfficeController::class;
        Route::get('home-offices', [$ho, 'index']);
        Route::get('home-offices/{id}', [$ho, 'show'])->whereNumber('id');
        Route::post('home-offices', [$ho, 'save']);
        Route::put('home-offices/{id}', [$ho, 'save'])->whereNumber('id');
        Route::delete('home-offices/{id}', [$ho, 'destroy'])->whereNumber('id');
        Route::get('applications/{id}/info', [$ct, 'appInfo'])->whereNumber('id');
        Route::post('applications/{id}/category', [$ct, 'appCategory'])->whereNumber('id'); // HTD-IT v325 (2026-12-22)
        Route::get('providers/{id}/summary', [$ct, 'providerSummary'])->whereNumber('id'); // HTD-IT v317/v321/v322
        Route::post('providers/quick', [$ct, 'providerQuick']); // HTD-IT v328: quick-add from a Provider field
        Route::get('photos', [$ct, 'photos']);
        Route::post('photos', [$ct, 'uploadPhotos']);
        Route::post('assets/{id}/model-photo/{photo}', [$ct, 'setModelPhoto'])->whereNumber('id')->whereNumber('photo');
        Route::get('assets/{id}/model-photo', [$ct, 'modelPhoto'])->whereNumber('id');
        Route::put('photos/{id}', [$ct, 'updatePhoto'])->whereNumber('id');
        Route::delete('photos/{id}', [$ct, 'deletePhoto'])->whereNumber('id');
        Route::get('photos/{id}/file', [$ct, 'photoFile'])->whereNumber('id');
        $em = \App\Http\Controllers\ItAdmin\ItEmployeeController::class;
        Route::get('employees-list', [$em, 'index']);
        Route::post('employees-list/{id}/inline', [$em, 'inline'])->whereNumber('id');
        Route::get('employees-quick', [$em, 'quickOptions']); // HTD-IT v359: quick New employee (Home office form)
        Route::post('employees-quick', [$em, 'quickStore']);
        Route::get('phone-directory', [$em, 'phoneDirectory']); // HTD-IT 2026-12-29
        Route::get('employees/{id}/summary', [$em, 'show'])->whereNumber('id');
        Route::post('employees/{id}/summary/{section}', [$em, 'save'])->whereNumber('id');
        $fm = \App\Http\Controllers\ItAdmin\ItFloorMapController::class;
        Route::get('floor-maps', [$fm, 'index']);
        Route::post('floor-maps', [$fm, 'store']);
        Route::post('floor-maps/{id}', [$fm, 'update'])->whereNumber('id');
        Route::delete('floor-maps/{id}', [$fm, 'destroy'])->whereNumber('id');
        Route::post('floor-maps/{id}/background', [$fm, 'background'])->whereNumber('id');
        Route::post('floor-maps/{id}/background/remove', [$fm, 'backgroundRemove'])->whereNumber('id');
        Route::get('floor-maps/{id}/background', [$fm, 'backgroundFile'])->whereNumber('id');
        Route::get('floor-maps/{id}/catalog', [$fm, 'catalog'])->whereNumber('id');
        Route::get('gallery', [$ct, 'galleryLocations']);
        Route::get('gallery/assets', [$ct, 'galleryAssets']);
        Route::post('photos/assign', [$ct, 'assignPhotos']);
        Route::post('photos/{id}/rotate', [$ct, 'rotatePhoto'])->whereNumber('id');
        Route::post('photos/{id}/kind', [$ct, 'setPhotoKind'])->whereNumber('id');
        Route::post('locations/{id}/photo/{kind}', [$ct, 'replaceLocationPhoto'])->whereNumber('id')->whereIn('kind', ['main', 'front']);
        Route::get('network-map', [$ct, 'networkMap']);
        Route::get('locations/{id}/summary', [$ct, 'locationSummary'])->whereNumber('id');
        Route::post('locations/{id}/link-provider', [$ct, 'linkProvider'])->whereNumber('id');
        // Providers & Services tree and the MultiBranch switch (HTD-IT 2026-12-17).
        Route::get('provider-services', [$ct, 'providerServices']);
        Route::post('providers/{id}/multibranch', [$ct, 'providerMultiBranch'])->whereNumber('id');
        Route::get('providers/{id}/services', [$ct, 'servicesOfProvider'])->whereNumber('id'); // new service: the ones it already has (HTD-IT 2026-12-18)
        // Phase 3 (2026-11-29): the passwords vault (its own permission itadmin_passwords).
        $vt = \App\Http\Controllers\ItAdmin\ItVaultController::class;
        Route::get('vault', [$vt, 'index']);
        Route::get('vault-log', [$vt, 'log_']);
        Route::get('locations/{id}/wifi', [$vt, 'wifi'])->whereNumber('id');
        Route::get('vault/{id}', [$vt, 'show'])->whereNumber('id');
        Route::post('vault', [$vt, 'save']);
        Route::put('vault/{id}', [$vt, 'save'])->whereNumber('id');
        Route::delete('vault/{id}', [$vt, 'destroy'])->whereNumber('id');
        Route::post('vault/{id}/reveal', [$vt, 'reveal'])->whereNumber('id');
        Route::post('vault/{id}/status', [$vt, 'status'])->whereNumber('id');
        Route::post('vault/{id}/inline', [$vt, 'inline'])->whereNumber('id');
        Route::get('vault/{id}/history', [$vt, 'history'])->whereNumber('id');
        Route::post('vault/{id}/files', [$vt, 'uploadFile'])->whereNumber('id');
        Route::get('vault/files/{fid}', [$vt, 'downloadFile'])->whereNumber('fid');
        Route::delete('vault/files/{fid}', [$vt, 'deleteFile'])->whereNumber('fid');
        // Phase 4 (2026-11-29): knowledge base, application logo, IT dashboard.
        $pur = \App\Http\Controllers\ItAdmin\ItPurchasesController::class;
        Route::post('purchases/import/check', [$pur, 'importCheck']);
        Route::post('purchases/import/run', [$pur, 'importRun']);
        Route::post('purchases/{id}/state', [$pur, 'state'])->whereNumber('id');
        Route::get('purchases/{id}/search', [$pur, 'search'])->whereNumber('id');
        Route::post('purchases/{id}/link', [$pur, 'link'])->whereNumber('id');
        Route::delete('purchases/{id}/assets/{asset}', [$pur, 'unlink'])->whereNumber('id')->whereNumber('asset');
        $kb = \App\Http\Controllers\ItAdmin\ItKbController::class;
        Route::get('kb', [$kb, 'index']);
        Route::get('kb/{id}', [$kb, 'show'])->whereNumber('id');
        Route::get('kb/picker', [$kb, 'picker']);
        Route::get('kb/search', [$kb, 'search']);
        Route::post('kb/{id}/status', [$kb, 'status'])->whereNumber('id');
        Route::post('kb', [$kb, 'save']);
        Route::put('kb/{id}', [$kb, 'save'])->whereNumber('id');
        Route::post('kb/{id}/inline', [$kb, 'inline'])->whereNumber('id');
        Route::delete('kb/{id}', [$kb, 'destroy'])->whereNumber('id');
        Route::post('kb/{id}/files', [$kb, 'uploadFile'])->whereNumber('id');
        Route::get('kb/files/{fid}', [$kb, 'downloadFile'])->whereNumber('fid');
        Route::delete('kb/files/{fid}', [$kb, 'deleteFile'])->whereNumber('fid');
        Route::post('kb/secrets/{sid}/reveal', [$kb, 'revealSecret'])->whereNumber('sid');
        Route::post('c/applications/{id}/logo', [$ct, 'appLogo'])->whereNumber('id');
        Route::get('dashboard', [\App\Http\Controllers\ItAdmin\ItDashboardController::class, 'index']);
        Route::get('dashboard/alerts', [\App\Http\Controllers\ItAdmin\ItDashboardController::class, 'alerts']);
        Route::post('dashboard/ping', [\App\Http\Controllers\ItAdmin\ItDashboardController::class, 'ping']);
        Route::get('dashboard/alert-events', [\App\Http\Controllers\ItAdmin\ItDashboardController::class, 'alertEvents']);
        // Monitoring (2026-12-13): Murano's own Nagios-like monitor.
        $mo = \App\Http\Controllers\ItAdmin\ItMonitorController::class;
        Route::get('monitoring', [$mo, 'index']);
        Route::get('monitoring/events', [$mo, 'events']);
        Route::get('monitoring/poll', [$mo, 'poll']);
        Route::get('monitoring/assets', [$mo, 'assets']);
        Route::post('monitoring/seed', [$mo, 'seed']);
        Route::post('monitoring/checks', [$mo, 'store']);
        Route::get('monitoring/checks/{id}/chart', [$mo, 'chart'])->whereNumber('id');
        Route::post('monitoring/checks/{id}', [$mo, 'update'])->whereNumber('id');
        Route::delete('monitoring/checks/{id}', [$mo, 'destroy'])->whereNumber('id');
        Route::post('monitoring/checks/{id}/{action}', [$mo, 'act'])->whereNumber('id')->whereIn('action', ['ack', 'unack', 'downtime', 'run']);
        Route::post('monitoring/agents/{locationId}/install', [$mo, 'agentInstall'])->whereNumber('locationId');
        Route::post('monitoring/agents/{locationId}/revoke', [$mo, 'agentRevoke'])->whereNumber('locationId');
        // 2026-12-20: HTD-IT's monitor merged in -- settings + mode switch, Nagios servers, import, live Nagios state.
        Route::get('monitoring/settings', [$mo, 'settings']);
        Route::post('monitoring/settings', [$mo, 'saveSettings']);
        Route::post('monitoring/nagios', [$mo, 'saveNagios']);
        Route::post('monitoring/nagios/{id}', [$mo, 'saveNagios'])->whereNumber('id');
        Route::delete('monitoring/nagios/{id}', [$mo, 'deleteNagios'])->whereNumber('id');
        Route::post('monitoring/nagios/{id}/import', [$mo, 'importNagios'])->whereNumber('id');
        Route::get('monitoring/nagios-status', [$mo, 'nagiosStatus']);
        // 2026-12-24 (HTD-IT v340): a host's Branch / Type on all its checks, "Copy an existing device", the NSClient++ installer ZIP.
        Route::post('monitoring/hosts/set', [$mo, 'hostSet']);
        Route::post('monitoring/hosts/clone', [$mo, 'hostClone']);
        Route::get('monitoring/hosts/panel', [$mo, 'hostPanel']);
        Route::post('monitoring/hosts/from-ips', [$mo, 'hostsFromIps']);
        Route::get('monitoring/installer', [$mo, 'installerInfo']);
        Route::get('monitoring/installer-zip', [$mo, 'installerZip']);
        Route::get('locations/{id}/scan', [$sc, 'locationInfo'])->whereNumber('id');
        Route::post('locations/{id}/scan', [$sc, 'locationStart'])->whereNumber('id');
        Route::get('location-scans/{id}/status', [$sc, 'locationStatus'])->whereNumber('id');
        Route::post('locations/{id}/agent', [$sc, 'agentInstall'])->whereNumber('id');
        Route::post('locations/{id}/agent-revoke', [$sc, 'agentRevoke'])->whereNumber('id');
    });
    // Daily attendance sheet + absence calendar (2026-11-28, from HTD-IT).
    Route::get('hrm/attendance-sheet', 'hrm\AttendanceSheetController@show');
    Route::post('hrm/attendance-sheet', 'hrm\AttendanceSheetController@save');
    Route::post('hrm/attendance-sheet/present', 'hrm\AttendanceSheetController@present');
    Route::get('hrm/attendance-sheet/pdf', 'hrm\AttendanceSheetController@pdf');
    Route::get('hrm/absence-calendar', 'hrm\AttendanceSheetController@calendar');

    // ------------------------------- Request leave  -----------------------\\
    // ----------------------------------------------------------------\\

    Route::resource('leave', 'hrm\LeaveController');
    Route::resource('leave_type', 'hrm\LeaveTypeController')->except(['create', 'edit']);
    Route::post('leave/delete/by_selection', "hrm\LeaveController@delete_by_selection");
    Route::post('leave_type/delete/by_selection', "hrm\LeaveTypeController@delete_by_selection");

    // ------------------------------- holiday ----------------------\\
    // ----------------------------------------------------------------\\

    Route::resource('holiday', 'hrm\HolidayController');
    Route::post('holiday/delete/by_selection', "hrm\HolidayController@delete_by_selection");

    // ------------------------------- payroll ----------------------\\
    // ----------------------------------------------------------------\\

    // Weekly payroll run (hours on completed service jobs x rate / commission on sales).
    Route::get('payroll_weekly/preview', 'hrm\PayrollController@weeklyPreview');
    Route::post('payroll_weekly/create', 'hrm\PayrollController@weeklyCreate');
    Route::resource('payroll', 'hrm\PayrollController');

    // ------------------------------- core --------------------------\\
    // --------------------------------------------------------------------\\

    Route::prefix('core')->group(function () {

        Route::get('get_departments_by_company', "hrm\CoreController@Get_departments_by_company");
        Route::get('get_designations_by_department', "hrm\CoreController@Get_designations_by_department");
        Route::get('get_office_shift_by_company', "hrm\CoreController@Get_office_shift_by_company");
        Route::get('get_employees_by_company', "hrm\CoreController@Get_employees_by_company");

    });

    // ------------------------------- CLIENTS --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('clients', 'ClientController')->except(['create', 'edit']);
    Route::post('customers/import', 'ClientController@import');
    Route::get('get_clients_without_paginate', 'ClientController@Get_Clients_Without_Paginate');
    Route::post('clients/delete/by_selection', 'ClientController@delete_by_selection');
    Route::post('clients_pay_due', 'ClientController@clients_pay_due');
    Route::post('clients_pay_return_due', 'ClientController@pay_sale_return_due');
    Route::get('get_client_store_data/{id}', 'ClientController@get_client_store_data');
    Route::get('get_points_client/{id}', 'ClientController@getPoints');
    Route::post('customers/{id}/update-points', 'ClientController@updatePoints');
    Route::post('customers/{id}/adjust-opening-balance', 'ClientController@adjustOpeningBalance');

    // ------------------------------- GEO DATA --------------------------\\
    // Country/City reference data (see App\Console\Commands\ImportGeoData) --
    // used by Quick Add Customer's Country/City dropdowns.
    Route::get('countries', 'GeoDataController@countries');
    Route::get('uscities/search', 'GeoDataController@searchUsCities');

    // Customer Ledger (separate endpoints)
    Route::get('/sales_client', 'ClientController@salesByClient');
    Route::get('/payments_client', 'ClientController@paymentsByClient');
    Route::get('/service_jobs_client', 'ClientController@serviceJobsByClient');
    Route::get('/quotations_client', 'ClientController@quotationsByClient');
    Route::get('/returns_client', 'ClientController@returnsByClient');
    Route::get('/payment_returns_client', 'ClientController@paymentReturnsByClient');

    // Basic client info for header (optional but recommended)
    Route::get('clients/{id}/brief', 'ClientController@clientBrief');

    // Client Portal admin controls (enable/disable)
    Route::get('clients/{id}/portal-status', [\App\Http\Controllers\Api\Portal\PortalAdminController::class, 'getStatus']);
    Route::post('clients/{id}/portal-enable', [\App\Http\Controllers\Api\Portal\PortalAdminController::class, 'enable']);
    Route::post('clients/{id}/portal-disable', [\App\Http\Controllers\Api\Portal\PortalAdminController::class, 'disable']);
    Route::get('/client_ledger_pdf', 'ClientController@export');

    // ------------------------------- CLIENTS Ecommerce--------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('clients_without_ecommerce', 'ClientsEcommerceController')->except(['create', 'edit']);
    Route::get('ecommerce_clients', 'ClientsEcommerceController@accounts');
    Route::put('ecommerce_clients/{id}', 'ClientsEcommerceController@updateAccount');
    Route::delete('ecommerce_clients/{id}', 'ClientsEcommerceController@destroyAccount');
    // ------------------------------- Providers --------------------------\\
    // --------------------------------------------------------------------\\

    Route::resource('providers', 'ProvidersController')->except(['create', 'edit']);
    Route::post('suppliers/import', 'ProvidersController@import');
    Route::post('providers/{id}/adjust-opening-balance', 'ProvidersController@adjustOpeningBalance');
    // Supplier details (People scope) — gated by Suppliers_view, separate from reports.
    Route::get('provider_details/summary/{id}', 'ProvidersController@supplierDetailsSummary');
    Route::get('provider_details/purchases', 'ProvidersController@supplierPurchases');
    Route::get('provider_details/payments', 'ProvidersController@supplierPayments');
    Route::get('provider_details/returns', 'ProvidersController@supplierReturns');

    Route::post('providers/delete/by_selection', 'ProvidersController@delete_by_selection');
    Route::post('pay_supplier_due', 'ProvidersController@pay_supplier_due');
    Route::post('pay_purchase_return_due', 'ProvidersController@pay_purchase_return_due');

    // ------------------------------- Custom Fields --------------------------\\
    // --------------------------------------------------------------------\\

    // Specific routes must come before resource route to avoid conflicts
    Route::get('custom-field-values', 'CustomFieldController@getValues');
    Route::post('custom-field-values', 'CustomFieldController@saveValues');
    Route::resource('custom-fields', 'CustomFieldController')->except(['create', 'edit']);

    // ---------------------- POS (point of sales) ----------------------\\
    // ------------------------------------------------------------------\\

    Route::post('pos/create_pos', 'PosController@CreatePOS');
    Route::get('pos/wallet-balance/{client}', 'PosController@walletBalance');
    Route::get('pos/client-history/{client}', 'PosController@clientHistory');
    Route::get('pos/client-history/sale/{sale}', 'PosController@clientHistorySale');
    Route::get('pos/get_products_pos', 'PosController@GetProductsByParametre');
    Route::get('pos/get_products_pos_changes', 'PosController@GetProductsChanges');
    Route::get('pos/data_create_pos', 'PosController@GetELementPos');

    // ----------------------Draft -------------------------------------\\
    // ------------------------------------------------------------------\\
    Route::post('pos/create_draft', 'PosController@CreateDraft');
    Route::get('get_draft_sales', 'PosController@get_draft_sales');
    Route::delete('remove_draft_sale/{id}', 'PosController@remove_draft_sale');
    Route::get('pos/data_draft_convert_sale/{id}', 'PosController@data_draft_convert_sale');
    Route::post('pos/submit_sale_from_draft', 'PosController@submit_sale_from_draft');

    // ---------------------- Cash Registers (optional module) ----------------------\\
    // Fully additive; no changes to existing tables or logic
    Route::post('cash-registers/open', 'CashRegisterController@openRegister');
    Route::post('cash-registers/close', 'CashRegisterController@closeRegister');
    Route::get('cash-registers/current/{user_id}', 'CashRegisterController@getCurrentRegister');
    Route::get('cash-registers/{id}/summary', 'CashRegisterController@summary')->whereNumber('id');    Route::post('cash-registers/cash-move', 'CashRegisterController@cashInOut');
    Route::get('report/cash_registers', 'CashRegisterController@report');
    Route::get('report/warranty_guarantee', 'ReportController@warrantyGuaranteeReport');

    // ------------------------------- Contracts -----------------------\\
    // Sales > Sales Contracts (customer contracts + recurring invoices).
    Route::get('sales_contracts/create', 'SalesContractController@create');
    Route::post('sales_contracts/schedule', 'SalesContractController@schedulePreview');
    Route::get('sales_contracts/{id}/edit', 'SalesContractController@edit');
    Route::post('sales_contracts/{id}/invoice', 'SalesContractController@invoice');
    Route::resource('sales_contracts', 'SalesContractController')->only(['index', 'store', 'show', 'update', 'destroy']);

    Route::get('contracts/dashboard', 'ContractController@dashboard');
    Route::get('contracts/merge-fields', 'ContractController@mergeFields');
    Route::get('contracts/{id}/pdf', 'ContractController@pdf');
    Route::get('contracts/{id}/attachments', 'ContractController@attachmentsIndex');
    Route::post('contracts/{id}/attachments', 'ContractController@attachmentsStore');
    Route::delete('contracts/{contractId}/attachments/{attachmentId}', 'ContractController@attachmentsDestroy');
    Route::get('contracts/{contractId}/attachments/{attachmentId}/download', 'ContractController@attachmentsDownload');
    Route::get('contracts/{id}/comments', 'ContractController@commentsIndex');
    Route::post('contracts/{id}/comments', 'ContractController@commentsStore');
    Route::delete('contracts/{contractId}/comments/{commentId}', 'ContractController@commentsDestroy');
    Route::get('contracts/{id}/renewals', 'ContractController@renewalsIndex');
    Route::post('contracts/{id}/renewals', 'ContractController@renewalsStore');
    Route::get('contracts/{id}/tasks', 'ContractController@tasksIndex');
    Route::post('contracts/{id}/tasks', 'ContractController@tasksStore');
    Route::put('contracts/{contractId}/tasks/{taskId}', 'ContractController@tasksUpdate');
    Route::delete('contracts/{contractId}/tasks/{taskId}', 'ContractController@tasksDestroy');
    Route::get('contracts/{id}/notes', 'ContractController@notesIndex');
    Route::post('contracts/{id}/notes', 'ContractController@notesStore');
    Route::delete('contracts/{contractId}/notes/{noteId}', 'ContractController@notesDestroy');
    Route::get('contracts-templates', 'ContractController@templatesIndex');
    Route::post('contracts-templates', 'ContractController@templatesStore');
    Route::get('contracts-templates/{templateId}', 'ContractController@templatesShow');
    Route::put('contracts-templates/{templateId}', 'ContractController@templatesUpdate');
    Route::delete('contracts-templates/{templateId}', 'ContractController@templatesDestroy');
    Route::get('contracts/{contractId}/templates/{templateId}/render', 'ContractController@templateRender');
    Route::get('contracts/{contractId}/templates/{templateId}/pdf', 'ContractController@templatePdf');
    Route::post('contracts/delete/by_selection', 'ContractController@delete_by_selection');
    Route::resource('contracts', 'ContractController');

    // ------------------------------- PROMOTIONS --------------------------\\
    Route::post('promotions/preview_warehouses', 'PromotionsController@previewWarehouses');
    Route::post('promotions/applicable', 'PromotionsController@applicable');
    Route::post('promotions/validate_code', 'PromotionsController@validateCode');
    Route::get('promotions/usages', 'PromotionsController@usages');
    Route::get('promotions/usages_summary', 'PromotionsController@usageSummary');
    Route::post('promotions/{id}/toggle', 'PromotionsController@toggle');
    Route::resource('promotions', 'PromotionsController')->except(['create', 'edit']);

    // --------------------------- DOCUMENT ARCHIVE ------------------------\\
    // Literal segments come first: `documents/stats` would otherwise be eaten
    // by the resource route's {document} wildcard.
    Route::get('documents/stats', 'DocumentArchiveController@stats');
    Route::get('documents/folders', 'DocumentArchiveController@folders');
    Route::post('documents/folders', 'DocumentArchiveController@storeFolder');
    Route::put('documents/folders/{id}', 'DocumentArchiveController@updateFolder');
    Route::delete('documents/folders/{id}', 'DocumentArchiveController@destroyFolder');
    Route::post('documents/delete/by_selection', 'DocumentArchiveController@deleteBySelection');
    Route::post('documents/move/by_selection', 'DocumentArchiveController@moveBySelection');
    // Transfers (2026-12-23): sends (files by link) and requests (an upload link) -- DocumentShareController.
    Route::get('documents/shares', 'DocumentShareController@index');
    Route::get('documents/shares/rules', 'DocumentShareController@rules');
    Route::put('documents/shares/rules', 'DocumentShareController@saveRules');
    Route::post('documents/shares/send', 'DocumentShareController@storeSend');
    Route::post('documents/shares/request', 'DocumentShareController@storeRequest');
    Route::get('documents/shares/{id}', 'DocumentShareController@show')->whereNumber('id');
    Route::post('documents/shares/{id}/revoke', 'DocumentShareController@revoke')->whereNumber('id');
    Route::post('documents/shares/{id}/extend', 'DocumentShareController@extend')->whereNumber('id');
    Route::post('documents/shares/{id}/resend', 'DocumentShareController@resend')->whereNumber('id');
    // No preview route: files are served directly from public/images/documents,
    // so the UI reads `url` off the row. download() only forces the attachment.
    Route::get('documents/{id}/download', 'DocumentArchiveController@download');
    Route::post('documents/{id}/star', 'DocumentArchiveController@toggleStar');
    Route::post('documents/{id}/versions', 'DocumentArchiveController@storeVersion');
    Route::get('documents/{id}/versions/{versionId}/download', 'DocumentArchiveController@downloadVersion');
    Route::post('documents/{id}/versions/{versionId}/restore', 'DocumentArchiveController@restoreVersion');
    // Metadata updates arrive as PUT/JSON; new files always go through POST
    // (multipart), which PHP cannot parse on a PUT body.
    Route::get('documents', 'DocumentArchiveController@index');
    Route::post('documents', 'DocumentArchiveController@store');
    Route::get('documents/{id}', 'DocumentArchiveController@show');
    Route::put('documents/{id}', 'DocumentArchiveController@update');
    Route::delete('documents/{id}', 'DocumentArchiveController@destroy');

    // ----------------------- VEHICLE & FLEET MANAGEMENT ------------------\\
    // Literal segments first — the {id} routes would otherwise swallow them.
    Route::get('fleet/dashboard', 'FleetVehicleController@dashboard');
    Route::get('fleet/meta', 'FleetVehicleController@meta');

    Route::get('fleet/reports/costs', 'FleetReportController@costs');
    Route::get('fleet/reports/fuel', 'FleetReportController@fuel');
    Route::get('fleet/reports/maintenance', 'FleetReportController@maintenance');
    Route::get('fleet/reports/drivers', 'FleetReportController@drivers');

    Route::post('fleet/maintenances/delete/by_selection', 'FleetMaintenanceController@deleteBySelection');
    // The workshop (2026-11-04): spare parts and the maintenance plan.
    Route::get('fleet/parts', 'FleetWorkshopController@parts');
    Route::post('fleet/parts', 'FleetWorkshopController@savePart');
    Route::put('fleet/parts/{id}', 'FleetWorkshopController@savePart')->whereNumber('id');
    Route::delete('fleet/parts/{id}', 'FleetWorkshopController@deletePart')->whereNumber('id');
    Route::post('fleet/parts/{id}/move', 'FleetWorkshopController@movePart')->whereNumber('id');
    Route::get('fleet/parts/{id}/moves', 'FleetWorkshopController@partMoves')->whereNumber('id');
    Route::get('fleet/plans', 'FleetWorkshopController@plans');
    Route::post('fleet/plans', 'FleetWorkshopController@savePlan');
    Route::put('fleet/plans/{id}', 'FleetWorkshopController@savePlan')->whereNumber('id');
    Route::delete('fleet/plans/{id}', 'FleetWorkshopController@deletePlan')->whereNumber('id');
    Route::get('fleet/maintenances', 'FleetMaintenanceController@index');
    Route::post('fleet/maintenances', 'FleetMaintenanceController@store');
    Route::put('fleet/maintenances/{id}', 'FleetMaintenanceController@update');
    Route::delete('fleet/maintenances/{id}', 'FleetMaintenanceController@destroy');

    Route::post('fleet/fuel-logs/delete/by_selection', 'FleetFuelLogController@deleteBySelection');
    Route::get('fleet/fuel-logs', 'FleetFuelLogController@index');
    Route::post('fleet/fuel-logs', 'FleetFuelLogController@store');
    Route::put('fleet/fuel-logs/{id}', 'FleetFuelLogController@update');
    Route::delete('fleet/fuel-logs/{id}', 'FleetFuelLogController@destroy');

    Route::post('fleet/assignments/delete/by_selection', 'FleetAssignmentController@deleteBySelection');
    Route::post('fleet/assignments/{id}/close', 'FleetAssignmentController@close');
    Route::get('fleet/assignments', 'FleetAssignmentController@index');
    Route::post('fleet/assignments', 'FleetAssignmentController@store');
    Route::put('fleet/assignments/{id}', 'FleetAssignmentController@update');
    Route::delete('fleet/assignments/{id}', 'FleetAssignmentController@destroy');

    // Photos arrive as multipart, which PHP cannot parse from a PUT body — the
    // edit form therefore POSTs with _method spoofing handled below.
    Route::post('fleet/vehicles/delete/by_selection', 'FleetVehicleController@deleteBySelection');
    Route::get('fleet/vehicles/{id}/edit', 'FleetVehicleController@edit');
    Route::get('fleet/vehicles/{id}/trip-fuel', 'FleetVehicleController@tripFuel');
    Route::post('fleet/vehicles/{id}/update', 'FleetVehicleController@update');
    Route::get('fleet/vehicles', 'FleetVehicleController@index');
    Route::post('fleet/vehicles', 'FleetVehicleController@store');
    Route::get('fleet/vehicles/{id}', 'FleetVehicleController@show');
    Route::delete('fleet/vehicles/{id}', 'FleetVehicleController@destroy');

    // ---------------------- HOSPITAL MANAGEMENT (HMS) --------------------\\
    // Literal segments are declared before every {id} route in each group,
    // otherwise the wildcard swallows them.
    Route::get('hospital/dashboard', 'HospitalDashboardController@dashboard');
    Route::get('hospital/meta', 'HospitalDashboardController@meta');
    Route::get('hospital/available-beds', 'HospitalDashboardController@availableBeds');
    Route::get('hospital/search/patients', 'HospitalDashboardController@searchPatients');
    Route::get('hospital/search/medicines', 'HospitalDashboardController@searchMedicines');

    Route::get('hospital/reports/doctors', 'HospitalReportController@doctors');
    Route::get('hospital/reports/revenue', 'HospitalReportController@revenue');
    Route::get('hospital/reports/occupancy', 'HospitalReportController@occupancy');
    Route::get('hospital/reports/patients', 'HospitalReportController@patients');
    Route::get('hospital/reports/collections', 'HospitalReportController@collections');

    Route::post('hospital/departments/delete/by_selection', 'HospitalDepartmentController@deleteBySelection');
    Route::get('hospital/departments', 'HospitalDepartmentController@index');
    Route::post('hospital/departments', 'HospitalDepartmentController@store');
    Route::put('hospital/departments/{id}', 'HospitalDepartmentController@update');
    Route::delete('hospital/departments/{id}', 'HospitalDepartmentController@destroy');

    // Doctor photos arrive as multipart, which PHP cannot parse off a PUT body.
    Route::post('hospital/doctors/delete/by_selection', 'HospitalDoctorController@deleteBySelection');
    Route::get('hospital/doctors/{id}/schedule', 'HospitalDoctorController@schedule');
    Route::post('hospital/doctors/{id}/update', 'HospitalDoctorController@update');
    Route::get('hospital/doctors', 'HospitalDoctorController@index');
    Route::post('hospital/doctors', 'HospitalDoctorController@store');
    Route::get('hospital/doctors/{id}', 'HospitalDoctorController@show');
    Route::delete('hospital/doctors/{id}', 'HospitalDoctorController@destroy');

    Route::post('hospital/patients/delete/by_selection', 'HospitalPatientController@deleteBySelection');
    Route::get('hospital/patients/{id}/timeline', 'HospitalPatientController@timeline');
    Route::get('hospital/patients/{id}/edit', 'HospitalPatientController@edit');
    Route::post('hospital/patients/{id}/update', 'HospitalPatientController@update');
    Route::get('hospital/patients', 'HospitalPatientController@index');
    Route::post('hospital/patients', 'HospitalPatientController@store');
    Route::get('hospital/patients/{id}', 'HospitalPatientController@show');
    Route::delete('hospital/patients/{id}', 'HospitalPatientController@destroy');

    Route::get('hospital/appointments/board', 'HospitalAppointmentController@board');
    Route::post('hospital/appointments/delete/by_selection', 'HospitalAppointmentController@deleteBySelection');
    Route::post('hospital/appointments/{id}/status', 'HospitalAppointmentController@setStatus');
    Route::get('hospital/appointments', 'HospitalAppointmentController@index');
    Route::post('hospital/appointments', 'HospitalAppointmentController@store');
    Route::put('hospital/appointments/{id}', 'HospitalAppointmentController@update');
    Route::delete('hospital/appointments/{id}', 'HospitalAppointmentController@destroy');

    Route::post('hospital/visits/delete/by_selection', 'HospitalVisitController@deleteBySelection');
    Route::get('hospital/visits/from-appointment/{appointmentId}', 'HospitalVisitController@fromAppointment');
    Route::get('hospital/visits', 'HospitalVisitController@index');
    Route::post('hospital/visits', 'HospitalVisitController@store');
    Route::get('hospital/visits/{id}', 'HospitalVisitController@show');
    Route::put('hospital/visits/{id}', 'HospitalVisitController@update');
    Route::delete('hospital/visits/{id}', 'HospitalVisitController@destroy');

    // Hospital -> Configuration (2026-10-25): shifts, floors, rooms, beds, floor maps.
Route::get('hospital/setup', 'HospitalSetupController@index');
Route::put('hospital/setup/shifts', 'HospitalSetupController@saveShifts');
Route::post('hospital/setup/floors', 'HospitalSetupController@storeFloor');
Route::put('hospital/setup/floors/{id}', 'HospitalSetupController@updateFloor')->whereNumber('id');
Route::delete('hospital/setup/floors/{id}', 'HospitalSetupController@destroyFloor')->whereNumber('id');
Route::put('hospital/setup/floors/{id}/map', 'HospitalSetupController@saveMap')->whereNumber('id');
Route::post('hospital/setup/floors/{id}/auto', 'HospitalSetupController@autoLayout')->whereNumber('id');
Route::post('hospital/setup/rooms', 'HospitalSetupController@storeRoom');
Route::put('hospital/setup/rooms/{id}', 'HospitalSetupController@updateRoom')->whereNumber('id');
Route::delete('hospital/setup/rooms/{id}', 'HospitalSetupController@destroyRoom')->whereNumber('id');
Route::post('hospital/setup/rooms/{id}/beds', 'HospitalSetupController@storeBeds')->whereNumber('id');
Route::get('hospital/bed-map', 'HospitalSetupController@bedMap');
Route::post('hospital/beds/{id}/clean', 'HospitalSetupController@cleanBed')->whereNumber('id');
Route::get('hospital/beds', 'HospitalWardController@beds');
    Route::post('hospital/beds', 'HospitalWardController@storeBed');
    Route::put('hospital/beds/{id}', 'HospitalWardController@updateBed');
    Route::delete('hospital/beds/{id}', 'HospitalWardController@destroyBed');
    Route::get('hospital/wards', 'HospitalWardController@index');
    Route::post('hospital/wards', 'HospitalWardController@store');
    Route::put('hospital/wards/{id}', 'HospitalWardController@update');
    Route::delete('hospital/wards/{id}', 'HospitalWardController@destroy');

    Route::post('hospital/admissions/{id}/discharge', 'HospitalAdmissionController@discharge');
    Route::post('hospital/admissions/{id}/transfer', 'HospitalAdmissionController@transfer');
    Route::get('hospital/admissions', 'HospitalAdmissionController@index');
    Route::post('hospital/admissions', 'HospitalAdmissionController@store');
    Route::put('hospital/admissions/{id}', 'HospitalAdmissionController@update');
    Route::delete('hospital/admissions/{id}', 'HospitalAdmissionController@destroy');

    Route::get('hospital/lab-tests', 'HospitalLabController@tests');
    Route::post('hospital/lab-tests', 'HospitalLabController@storeTest');
    Route::put('hospital/lab-tests/{id}', 'HospitalLabController@updateTest');
    Route::delete('hospital/lab-tests/{id}', 'HospitalLabController@destroyTest');
    Route::post('hospital/lab-orders/delete/by_selection', 'HospitalLabController@deleteBySelection');
    Route::post('hospital/lab-orders/{id}/results', 'HospitalLabController@saveResults');
    Route::get('hospital/lab-orders', 'HospitalLabController@orders');
    Route::post('hospital/lab-orders', 'HospitalLabController@storeOrder');
    Route::get('hospital/lab-orders/{id}', 'HospitalLabController@showOrder');
    Route::put('hospital/lab-orders/{id}', 'HospitalLabController@updateOrder');
    Route::delete('hospital/lab-orders/{id}', 'HospitalLabController@destroyOrder');

    // Emergency Room + Pharmacy (2026-10-21)
    Route::get('hospital/er/board', 'HospitalErController@board');
    Route::get('hospital/er/history', 'HospitalErController@history');
    Route::get('hospital/er/patients', 'HospitalErController@searchPatients');
    Route::post('hospital/er/{id}/status', 'HospitalErController@setStatus');
    Route::post('hospital/er/{id}/close', 'HospitalErController@close');
    Route::post('hospital/er', 'HospitalErController@store');
    Route::put('hospital/er/{id}', 'HospitalErController@update');
    Route::delete('hospital/er/{id}', 'HospitalErController@destroy');
    // Specialist clinic flow (2026-10-26)
    Route::get('hospital/clinic/agenda', 'HospitalClinicController@agenda');
    Route::post('hospital/clinic/appointments', 'HospitalClinicController@store');
    Route::put('hospital/clinic/appointments/{id}/move', 'HospitalClinicController@move');
    Route::post('hospital/clinic/appointments/{id}/status', 'HospitalClinicController@setStatus');
    Route::post('hospital/clinic/appointments/{id}/check-in', 'HospitalClinicController@checkIn');
    Route::get('hospital/clinic/nursing', 'HospitalClinicController@nursingQueue');
    Route::post('hospital/clinic/appointments/{id}/vitals', 'HospitalClinicController@saveVitals');
    Route::get('hospital/clinic/my-queue', 'HospitalClinicController@myQueue');
    Route::get('hospital/clinic/consult/{id}', 'HospitalClinicController@consult');
    Route::post('hospital/clinic/consult/{id}/start', 'HospitalClinicController@start');
    Route::put('hospital/clinic/consult/{id}', 'HospitalClinicController@save');
    Route::post('hospital/clinic/consult/{id}/finish', 'HospitalClinicController@finish');
    // Patient scans: insurance card / ID, front and back (2026-10-26).
    Route::get('hospital/patients/{id}/scans', 'HospitalPatientScanController@index')->whereNumber('id');
    Route::post('hospital/patient-scans', 'HospitalPatientScanController@store');
    Route::delete('hospital/patient-scans/{id}', 'HospitalPatientScanController@destroy')->whereNumber('id');
    Route::get('hospital/clinic/requests', 'HospitalClinicController@requests');
    Route::post('hospital/clinic/requests/{id}/cancel', 'HospitalClinicController@cancelRequest');
    Route::get('hospital/clinic/reports', 'HospitalClinicController@reports');

    // Staff shifts, admission desk, treatments, operating room (2026-10-21)
    Route::get('hospital/shifts', 'HospitalStaffController@index');
    Route::post('hospital/shifts', 'HospitalStaffController@store');
    Route::post('hospital/shifts/copy-day', 'HospitalStaffController@copyDay');
    Route::post('hospital/shifts/{id}/patients', 'HospitalStaffController@setPatients');
    Route::delete('hospital/shifts/{id}', 'HospitalStaffController@destroy');
    Route::get('hospital/my-patients', 'HospitalStaffController@myPatients');
    Route::post('hospital/my-patients/{id}/visited', 'HospitalStaffController@markVisited');
    Route::get('hospital/desk', 'HospitalDeskController@overview');
    Route::post('hospital/desk/intake', 'HospitalDeskController@intake');
    Route::post('hospital/desk/waiting/{id}/call', 'HospitalDeskController@callIn');
    Route::get('hospital/visitors', 'HospitalDeskController@visitors');
    Route::post('hospital/visitors', 'HospitalDeskController@checkIn');
    Route::post('hospital/visitors/{id}/checkout', 'HospitalDeskController@checkOut');
Route::get('hospital/visitors/{id}/pass', 'HospitalDeskController@visitorPass')->whereNumber('id');
// Administrative admission + account (2026-10-25, phase 2).
Route::get('hospital/admissions/{id}/account', 'HospitalAccountController@show')->whereNumber('id');
// Clinical stay (2026-10-25, phase 3): chart, progress notes, vitals, care orders, consults, discharge plan, epicrisis.
Route::post('hospital/admissions/{id}/left', 'HospitalAdmissionController@left')->whereNumber('id');
Route::get('hospital/admissions/{id}/chart', 'HospitalClinicalController@chart')->whereNumber('id');
Route::post('hospital/admissions/{id}/notes', 'HospitalClinicalController@addNote')->whereNumber('id');
Route::post('hospital/admissions/{id}/vitals', 'HospitalClinicalController@addVitals')->whereNumber('id');
Route::post('hospital/admissions/{id}/care-orders', 'HospitalClinicalController@addCareOrder')->whereNumber('id');
Route::post('hospital/care-orders/{id}/stop', 'HospitalClinicalController@stopCareOrder')->whereNumber('id');
Route::post('hospital/care-orders/{id}/done', 'HospitalClinicalController@careDone')->whereNumber('id');
Route::post('hospital/admissions/{id}/consults', 'HospitalClinicalController@addConsult')->whereNumber('id');
Route::get('hospital/consults', 'HospitalClinicalController@consults');
Route::post('hospital/consults/{id}/answer', 'HospitalClinicalController@answerConsult')->whereNumber('id');
Route::put('hospital/admissions/{id}/discharge-plan', 'HospitalClinicalController@savePlan')->whereNumber('id');
Route::get('hospital/admissions/{id}/epicrisis', 'HospitalClinicalController@epicrisis')->whereNumber('id');
Route::put('hospital/admissions/{id}/epicrisis', 'HospitalClinicalController@saveEpicrisis')->whereNumber('id');
Route::get('hospital/control-tower', 'HospitalClinicalController@tower');
// Phase 4 (2026-10-25): lab critical values + files, shift planning, patient portal.
Route::put('hospital/admissions/{id}/portal-status', 'HospitalClinicalController@portalStatus')->whereNumber('id');
// My round: patients as cards on the floor maps with the route (2026-10-25).
Route::get('hospital/rounds', 'HospitalRoundsController@index');
// Admission window + triage (2026-10-25).
Route::post('hospital/desk/arrivals/{id}/registration', 'HospitalDeskController@registration')->whereNumber('id');
Route::get('hospital/triage', 'HospitalTriageController@index');
Route::post('hospital/triage/{id}/call', 'HospitalTriageController@call')->whereNumber('id');
Route::post('hospital/triage/{id}', 'HospitalTriageController@save')->whereNumber('id');
Route::post('hospital/admissions/{id}/nursing-note', 'HospitalRoundsController@nursingNote')->whereNumber('id');
Route::get('hospital/lab-critical', 'HospitalLabController@critical');
Route::post('hospital/lab-orders/{id}/critical-seen', 'HospitalLabController@criticalSeen')->whereNumber('id');
Route::post('hospital/lab-orders/{id}/files', 'HospitalLabController@uploadFile')->whereNumber('id');
Route::get('hospital/lab-files/{id}', 'HospitalLabController@downloadFile')->whereNumber('id');
Route::delete('hospital/lab-files/{id}', 'HospitalLabController@deleteFile')->whereNumber('id');
Route::get('hospital/shifts/coverage', 'HospitalStaffController@coverage');
Route::post('hospital/shifts/plan', 'HospitalStaffController@plan');
Route::delete('hospital/shifts/plans/{id}', 'HospitalStaffController@destroyPlan')->whereNumber('id');
Route::put('hospital/setup/visit-hours', 'HospitalSetupController@saveVisitHours');
Route::post('hospital/setup/care-videos', 'HospitalSetupController@saveVideo');
Route::put('hospital/setup/care-videos/{id}', 'HospitalSetupController@saveVideo')->whereNumber('id');
Route::delete('hospital/setup/care-videos/{id}', 'HospitalSetupController@destroyVideo')->whereNumber('id');
Route::put('hospital/admissions/{id}/account', 'HospitalAccountController@update')->whereNumber('id');
Route::post('hospital/admissions/{id}/consents', 'HospitalAccountController@sign')->whereNumber('id');
Route::delete('hospital/admissions/{id}/consents/{type}', 'HospitalAccountController@unsign')->whereNumber('id');
Route::post('hospital/admissions/{id}/deposit', 'HospitalAccountController@deposit')->whereNumber('id');
Route::post('hospital/admissions/{id}/close-account', 'HospitalAccountController@close')->whereNumber('id');
Route::post('hospital/invoices/{id}/plan', 'HospitalAccountController@plan')->whereNumber('id');
Route::get('hospital/drg', 'HospitalAccountController@drgIndex');
Route::post('hospital/drg', 'HospitalAccountController@drgSave');
Route::put('hospital/drg/{id}', 'HospitalAccountController@drgSave')->whereNumber('id');
Route::delete('hospital/drg/{id}', 'HospitalAccountController@drgDelete')->whereNumber('id');
Route::get('hospital/patients/{patientId}/wristband', 'HospitalDeskController@wristband')->whereNumber('patientId');
    Route::get('hospital/treatments/meta', 'HospitalTreatmentController@meta');
    Route::get('hospital/treatments', 'HospitalTreatmentController@index');
    Route::post('hospital/treatments', 'HospitalTreatmentController@store');
    Route::get('hospital/treatments/{id}', 'HospitalTreatmentController@show');
    Route::put('hospital/treatments/{id}', 'HospitalTreatmentController@update');
    Route::post('hospital/treatments/{id}/orders', 'HospitalTreatmentController@storeOrder');
    Route::post('hospital/medication-orders/{id}/stop', 'HospitalTreatmentController@stopOrder');
    Route::post('hospital/doses/{id}', 'HospitalTreatmentController@recordDose');
    Route::get('hospital/pharmacy/dispense-queue', 'HospitalTreatmentController@dispenseQueue');
    Route::post('hospital/pharmacy/dispense/{id}', 'HospitalTreatmentController@dispense');
    Route::get('hospital/surgeries', 'HospitalSurgeryController@index');
    Route::post('hospital/surgeries', 'HospitalSurgeryController@store');
    Route::get('hospital/surgeries/{id}', 'HospitalSurgeryController@show');
    Route::put('hospital/surgeries/{id}', 'HospitalSurgeryController@update');
    Route::post('hospital/surgeries/{id}/move', 'HospitalSurgeryController@move');
    Route::post('hospital/surgeries/{id}/bill', 'HospitalSurgeryController@bill');
    Route::delete('hospital/surgeries/{id}', 'HospitalSurgeryController@destroy');
    Route::post('hospital/operating-rooms', 'HospitalSurgeryController@saveRoom');
    Route::put('hospital/operating-rooms/{id}', 'HospitalSurgeryController@saveRoom');
    Route::delete('hospital/operating-rooms/{id}', 'HospitalSurgeryController@destroyRoom');

    Route::get('hospital/pharmacy', 'HospitalPharmacyController@index');
    Route::get('hospital/pharmacy/{id}', 'HospitalPharmacyController@show');

    Route::get('hospital/payments', 'HospitalBillingController@payments');
    Route::post('hospital/invoices/draft-from', 'HospitalBillingController@draftFrom');
    Route::post('hospital/invoices/{id}/payments', 'HospitalBillingController@storePayment');
    Route::delete('hospital/invoices/{invoiceId}/payments/{paymentId}', 'HospitalBillingController@destroyPayment');
    Route::get('hospital/invoices', 'HospitalBillingController@index');
    Route::post('hospital/invoices', 'HospitalBillingController@store');
    Route::get('hospital/invoices/{id}', 'HospitalBillingController@show');
    Route::put('hospital/invoices/{id}', 'HospitalBillingController@update');
    Route::delete('hospital/invoices/{id}', 'HospitalBillingController@destroy');

    // ------------------------ SCHOOL MANAGEMENT (SMS) --------------------\\
    // Literal segments are declared before every {id} route in each group,
    // otherwise the wildcard swallows them.
    Route::get('school/dashboard', 'SchoolDashboardController@dashboard');
    Route::get('school/meta', 'SchoolDashboardController@meta');
    Route::get('school/search/students', 'SchoolDashboardController@searchStudents');

    Route::get('school/reports/enrollment', 'SchoolReportController@enrollment');
    Route::get('school/reports/attendance', 'SchoolReportController@attendance');
    Route::get('school/reports/absentees', 'SchoolReportController@absentees');
    Route::get('school/reports/performance', 'SchoolReportController@performance');
    Route::get('school/reports/fees', 'SchoolReportController@fees');
    Route::get('school/reports/defaulters', 'SchoolReportController@defaulters');
    Route::get('school/reports/teachers', 'SchoolReportController@teachers');

    // Academic structure
    Route::get('school/years', 'SchoolAcademicController@years');
    Route::post('school/years', 'SchoolAcademicController@storeYear');
    Route::put('school/years/{id}', 'SchoolAcademicController@updateYear');
    Route::delete('school/years/{id}', 'SchoolAcademicController@destroyYear');
    Route::get('school/classes', 'SchoolAcademicController@classes');
    Route::post('school/classes', 'SchoolAcademicController@storeClass');
    Route::put('school/classes/{id}', 'SchoolAcademicController@updateClass');
    Route::delete('school/classes/{id}', 'SchoolAcademicController@destroyClass');
    Route::get('school/sections', 'SchoolAcademicController@sections');
    Route::post('school/sections', 'SchoolAcademicController@storeSection');
    Route::put('school/sections/{id}', 'SchoolAcademicController@updateSection');
    Route::delete('school/sections/{id}', 'SchoolAcademicController@destroySection');
    Route::get('school/subjects', 'SchoolAcademicController@subjects');
    Route::post('school/subjects', 'SchoolAcademicController@storeSubject');
    Route::put('school/subjects/{id}', 'SchoolAcademicController@updateSubject');
    Route::delete('school/subjects/{id}', 'SchoolAcademicController@destroySubject');

    // Teachers — photos are multipart, which PHP cannot parse off a PUT body.
    Route::post('school/teachers/delete/by_selection', 'SchoolTeacherController@deleteBySelection');
    Route::get('school/teachers/{id}/timetable', 'SchoolTeacherController@timetable');
    Route::post('school/teachers/{id}/update', 'SchoolTeacherController@update');
    Route::get('school/teachers', 'SchoolTeacherController@index');
    Route::post('school/teachers', 'SchoolTeacherController@store');
    Route::delete('school/teachers/{id}', 'SchoolTeacherController@destroy');

    // Students + enrolment
    Route::post('school/students/delete/by_selection', 'SchoolStudentController@deleteBySelection');
    Route::get('school/students/{id}/timeline', 'SchoolStudentController@timeline');
    Route::get('school/students/{id}/report-card', 'SchoolStudentController@reportCard');
    Route::get('school/students-highlights', 'SchoolStudentController@highlights');
    Route::get('school/students/{id}/edit', 'SchoolStudentController@edit');
    Route::post('school/students/{id}/update', 'SchoolStudentController@update');
    Route::get('school/students', 'SchoolStudentController@index');
    Route::post('school/students', 'SchoolStudentController@store');
    Route::get('school/students/{id}', 'SchoolStudentController@show');
    Route::delete('school/students/{id}', 'SchoolStudentController@destroy');
    Route::post('school/enrollments/promote', 'SchoolStudentController@promote');
    Route::get('school/enrollments', 'SchoolStudentController@enrollments');
    Route::post('school/enrollments', 'SchoolStudentController@storeEnrollment');
    Route::put('school/enrollments/{id}', 'SchoolStudentController@updateEnrollment');
    Route::delete('school/enrollments/{id}', 'SchoolStudentController@destroyEnrollment');

    // Attendance
    Route::get('school/attendance/register', 'SchoolAttendanceController@register');
    Route::post('school/attendance/register', 'SchoolAttendanceController@save');
    Route::get('school/attendance/summary', 'SchoolAttendanceController@summary');
    Route::get('school/attendance/overview', 'SchoolAttendanceController@overview');

    // Timetable
    Route::get('school/timetable', 'SchoolTimetableController@index');
    Route::post('school/timetable', 'SchoolTimetableController@store');
    Route::put('school/timetable/{id}', 'SchoolTimetableController@update');
    Route::delete('school/timetable/{id}', 'SchoolTimetableController@destroy');

    // Exams, papers and results
    Route::get('school/exams/{examId}/report-card', 'SchoolExamController@reportCard');
    Route::post('school/exams/{examId}/papers/generate', 'SchoolExamController@generatePapers');
    Route::get('school/exams/{examId}/papers/{paperId}/sheet', 'SchoolExamController@sheet');
    Route::post('school/exams/{examId}/papers/{paperId}/results', 'SchoolExamController@saveResults');
    Route::get('school/exams/{examId}/papers', 'SchoolExamController@papers');
    Route::post('school/exams/{examId}/papers', 'SchoolExamController@storePaper');
    Route::put('school/exams/{examId}/papers/{paperId}', 'SchoolExamController@updatePaper');
    Route::delete('school/exams/{examId}/papers/{paperId}', 'SchoolExamController@destroyPaper');
    Route::get('school/exams', 'SchoolExamController@index');
    Route::post('school/exams', 'SchoolExamController@store');
    Route::put('school/exams/{id}', 'SchoolExamController@update');
    Route::delete('school/exams/{id}', 'SchoolExamController@destroy');

    // Fees
    Route::get('school/fee-structures', 'SchoolFeeController@structures');
    Route::post('school/fee-structures', 'SchoolFeeController@storeStructure');
    Route::put('school/fee-structures/{id}', 'SchoolFeeController@updateStructure');
    Route::delete('school/fee-structures/{id}', 'SchoolFeeController@destroyStructure');
    Route::get('school/fee-payments', 'SchoolFeeController@payments');
    Route::post('school/fee-invoices/generate', 'SchoolFeeController@generateInvoices');
    Route::post('school/fee-invoices/{id}/payments', 'SchoolFeeController@storePayment');
    Route::delete('school/fee-invoices/{invoiceId}/payments/{paymentId}', 'SchoolFeeController@destroyPayment');
    Route::get('school/fee-invoices', 'SchoolFeeController@invoices');
    Route::post('school/fee-invoices', 'SchoolFeeController@storeInvoice');
    Route::get('school/fee-invoices/{id}', 'SchoolFeeController@showInvoice');
    Route::put('school/fee-invoices/{id}', 'SchoolFeeController@updateInvoice');
    Route::delete('school/fee-invoices/{id}', 'SchoolFeeController@destroyInvoice');

    // ------------------------------- Project -----------------------\\
    // ----------------------------------------------------------------\\

    // --------------------- PROJECTS MANAGEMENT (workspace) ---------------\\
    // Declared BEFORE Route::resource('projects') — the resource's {project}
    // wildcard would otherwise swallow these literal segments.
    Route::get('projects/dashboard', 'ProjectWorkspaceController@dashboard');
    Route::get('projects/meta', 'ProjectWorkspaceController@meta');
    Route::get('projects/reports/delivery', 'ProjectWorkspaceController@projectReport');
    Route::get('projects/reports/workload', 'ProjectWorkspaceController@workloadReport');
    Route::get('projects/reports/milestones', 'ProjectWorkspaceController@milestoneReport');

    Route::post('project_milestones/delete/by_selection', 'ProjectMilestoneController@deleteBySelection');
    Route::post('project_milestones/{id}/status', 'ProjectMilestoneController@setStatus');
    Route::get('project_milestones', 'ProjectMilestoneController@index');
    Route::post('project_milestones', 'ProjectMilestoneController@store');
    Route::put('project_milestones/{id}', 'ProjectMilestoneController@update');
    Route::delete('project_milestones/{id}', 'ProjectMilestoneController@destroy');

    Route::post('project_time_logs/delete/by_selection', 'ProjectTimeLogController@deleteBySelection');
    Route::get('project_time_logs', 'ProjectTimeLogController@index');
    Route::post('project_time_logs', 'ProjectTimeLogController@store');
    Route::put('project_time_logs/{id}', 'ProjectTimeLogController@update');
    Route::delete('project_time_logs/{id}', 'ProjectTimeLogController@destroy');

    // A project's members, documents and templates (2026-11-21).
    Route::get('projects/{id}/members', 'ProjectTeamController@index')->whereNumber('id');
    Route::post('projects/{id}/members', 'ProjectTeamController@store')->whereNumber('id');
    Route::put('projects/{id}/members/{employee}', 'ProjectTeamController@update')->whereNumber('id');
    Route::delete('projects/{id}/members/{employee}', 'ProjectTeamController@destroy')->whereNumber('id');
    Route::post('projects/{id}/client-company', 'ProjectTeamController@clientCompany')->whereNumber('id');
    Route::get('projects/{id}/task-meta', 'ProjectTeamController@taskMeta')->whereNumber('id');
    Route::get('projects/{id}/documents', 'ProjectTeamController@documents')->whereNumber('id');
    Route::post('projects/{id}/documents', 'ProjectTeamController@upload')->whereNumber('id');
    Route::get('projects/{id}/link-preview', 'ProjectTeamController@linkPreview')->whereNumber('id')->middleware('throttle:60,1');
    Route::get('project_files/{doc}', 'ProjectTeamController@file')->whereNumber('doc');
    // The agenda's drill-down (2026-11-30): rows of a differences workbook, a piece of a workbook around a cell.
    Route::get('project_files/{doc}/diffs', 'ProjectTeamController@fileDiffs')->whereNumber('doc');
    Route::get('project_files/{doc}/window', 'ProjectTeamController@fileWindow')->whereNumber('doc');
    Route::delete('project_files/{doc}', 'ProjectTeamController@deleteFile')->whereNumber('doc');
    Route::get('project_templates', 'ProjectTeamController@templates');
    Route::delete('project_templates/{id}', 'ProjectTeamController@deleteTemplate')->whereNumber('id');
    Route::post('projects/{id}/apply-template', 'ProjectTeamController@applyTemplate')->whereNumber('id');
    Route::post('projects/{id}/save-template', 'ProjectTeamController@saveTemplate')->whereNumber('id');
    Route::get('projects/{id}/objectives', 'ProjectTeamController@objectives')->whereNumber('id');
    Route::get('projects/{id}/hours', 'ProjectTeamController@hours')->whereNumber('id');
    // The member's own screen and the project's configuration / credentials (2026-11-22).
    Route::get('my/projects', 'ProjectTeamController@myProjects');
    Route::get('my/projects/{id}', 'ProjectTeamController@myProject')->whereNumber('id');
    Route::get('my/tasks/{id}', 'ProjectTeamController@myTask')->whereNumber('id');
    // Project questions (2026-11-23): the PREGUNTAS window, and the project team's list.
    Route::get('my/questions', 'ProjectQuestionController@mine');
    Route::post('my/questions/later', 'ProjectQuestionController@later');
    Route::post('my/questions/{id}/answer', 'ProjectQuestionController@answer')->whereNumber('id');
    Route::get('projects/{id}/questions', 'ProjectQuestionController@index')->whereNumber('id');
    Route::post('projects/{id}/questions', 'ProjectQuestionController@store')->whereNumber('id');
    Route::put('project-questions/{id}', 'ProjectQuestionController@update')->whereNumber('id');
    Route::post('project-questions/{id}/answer', 'ProjectQuestionController@teamAnswer')->whereNumber('id');
    Route::post('tasks/{id}/meeting-points/{index}', 'ProjectQuestionController@meetingAnswer')->whereNumber('id')->whereNumber('index');
    Route::delete('project-questions/{id}', 'ProjectQuestionController@destroy')->whereNumber('id');
    Route::get('projects/{id}/config', 'ProjectTeamController@config')->whereNumber('id');
    Route::put('projects/{id}/config', 'ProjectTeamController@saveConfig')->whereNumber('id');
    Route::post('projects/{id}/members/{employee}/send-credentials', 'ProjectTeamController@sendCredentials')->whereNumber('id')->middleware('throttle:20,1');
    Route::post('projects/{id}/members/{employee}/access-link', 'ProjectTeamController@accessLink')->whereNumber('id')->middleware('throttle:20,1');
    Route::get('tasks/{id}/activities', 'ProjectTeamController@activities')->whereNumber('id');
    Route::post('tasks/{id}/activities', 'ProjectTeamController@addActivity')->whereNumber('id');
    Route::delete('task_activities/{id}', 'ProjectTeamController@deleteActivity')->whereNumber('id');
    Route::post('projects/{id}/entities', 'ProjectTeamController@storeEntity')->whereNumber('id');
    Route::put('projects/{id}/entities/{eid}', 'ProjectTeamController@updateEntity')->whereNumber('id')->whereNumber('eid');
    Route::delete('projects/{id}/entities/{eid}', 'ProjectTeamController@deleteEntity')->whereNumber('id')->whereNumber('eid');
    Route::put('projects/{id}/description', 'ProjectTeamController@saveDescription')->whereNumber('id');
    Route::post('projects/{id}/objectives', 'ProjectTeamController@storeObjective')->whereNumber('id');
    Route::put('projects/{id}/objectives/{oid}', 'ProjectTeamController@updateObjective')->whereNumber('id')->whereNumber('oid');
    Route::delete('projects/{id}/objectives/{oid}', 'ProjectTeamController@deleteObjective')->whereNumber('id')->whereNumber('oid');
    Route::post('projects/{id}/objectives/{oid}/tasks', 'ProjectTeamController@linkObjectiveTask')->whereNumber('id')->whereNumber('oid');
    Route::put('projects/{id}/objectives/{oid}/order', 'ProjectTeamController@reorderObjectiveTasks')->whereNumber('id')->whereNumber('oid');
    Route::put('projects/{id}/tasks/{tid}/quick', 'ProjectTeamController@quickTask')->whereNumber('id')->whereNumber('tid');
    Route::put('projects/{id}/objectives-order', 'ProjectTeamController@reorderObjectives')->whereNumber('id');

    Route::resource('projects', 'ProjectController');




    // ------------------------------- Task -----------------------\\
    // ----------------------------------------------------------------\\

    Route::resource('tasks', 'TaskController');
    Route::put('update_task_status/{id}', 'TaskController@update_task_status');

    Route::get('tasks_kanban', 'TaskController@tasks_kanban')->name('tasks_kanban');
    Route::post('task_change_status', 'TaskController@task_change_status')->name('task_change_status');



    // ------------------------------- Bookings (simple) -----------------------\\
    // ------------------------------------------------------------------------\\
    Route::get('bookings', 'BookingController@index');
    Route::post('bookings', 'BookingController@store');
    Route::get('bookings/create', 'BookingController@create');
    Route::get('bookings/{id}', 'BookingController@show');
    Route::get('bookings/{id}/edit', 'BookingController@edit');
    Route::put('bookings/{id}', 'BookingController@update');
    Route::delete('bookings/{id}', 'BookingController@destroy');
    Route::put('bookings/{id}/status', 'BookingController@changeStatus');    Route::post('bookings_send_email', 'BookingController@Send_Email');
    Route::get('bookings_public_link', 'BookingController@publicLink');
    Route::put('bookings_public_look', 'BookingController@publicLook');
    Route::put('bookings_public_websites', 'BookingController@publicWebsites');
    Route::get('bookings_availability', 'BookingController@availability');

    // ------------------------------- Trays --------------------------\\
    // ------------------------------------------------------------------\\
    Route::post('trays/delete/by_selection', 'TraysController@delete_by_selection');
    Route::resource('trays', 'TraysController')->except(['create', 'edit']);

    // ------------------------------- Assets --------------------------\\
    // ------------------------------------------------------------------\\

    Route::get('assets/due', 'AssetController@due');
    Route::get('assets/schedule-info', 'AssetController@scheduleInfo');
    Route::post('assets/run-validation-due', 'AssetController@runValidationDue');
    Route::resource('assets', 'AssetController');
    Route::post('assets/delete/by_selection', 'AssetController@delete_by_selection');
    Route::get('assets_warehouses', 'AssetController@warehouses');

    // ------------------------------- Asset Management --------------------------\

    // Literal segments before the resource routes, or `assets/dashboard` is
    // read as `assets/{id}`.
    Route::get('assets/workspace/dashboard', 'AssetWorkspaceController@dashboard');
    Route::get('assets/workspace/meta', 'AssetWorkspaceController@meta');
    Route::get('assets/workspace/details/{id}', 'AssetWorkspaceController@details');
    Route::post('assets/workspace/dispose/{id}', 'AssetWorkspaceController@dispose');
    Route::get('assets/workspace/report/register', 'AssetWorkspaceController@registerReport');
    Route::get('assets/workspace/report/maintenance', 'AssetWorkspaceController@maintenanceReport');
    Route::get('assets/workspace/report/custody', 'AssetWorkspaceController@custodyReport');

    Route::post('asset_assignments/delete/by_selection', 'AssetAssignmentController@deleteBySelection');
    Route::post('asset_assignments/{id}/checkin', 'AssetAssignmentController@checkin');
    Route::get('asset_assignments', 'AssetAssignmentController@index');
    Route::post('asset_assignments', 'AssetAssignmentController@store');
    Route::put('asset_assignments/{id}', 'AssetAssignmentController@update');
    Route::delete('asset_assignments/{id}', 'AssetAssignmentController@destroy');

    Route::post('asset_maintenances/delete/by_selection', 'AssetMaintenanceController@deleteBySelection');
    Route::post('asset_maintenances/{id}/status', 'AssetMaintenanceController@setStatus');
    Route::get('asset_maintenances', 'AssetMaintenanceController@index');
    Route::post('asset_maintenances', 'AssetMaintenanceController@store');
    Route::put('asset_maintenances/{id}', 'AssetMaintenanceController@update');
    Route::delete('asset_maintenances/{id}', 'AssetMaintenanceController@destroy');

    Route::post('asset_transfers/delete/by_selection', 'AssetTransferController@deleteBySelection');
    Route::get('asset_transfers', 'AssetTransferController@index');
    Route::post('asset_transfers', 'AssetTransferController@store');
    Route::delete('asset_transfers/{id}', 'AssetTransferController@destroy');

    // ------------------------------- Assets Category --------------------------\\
    // ------------------------------------------------------------------\\
    Route::resource('assets_category', 'CategoryAssetController')->except(['create', 'show', 'edit']);

    // ------------------------------- PRODUCTS --------------------------\\
    // ------------------------------------------------------------------\\

    // Defaults -> Product: next auto-generated product Code (own path so it
    // isn't swallowed by the resource's products/{product} show route).
    Route::get('product_next_code', 'ProductsController@nextProductCode');
    // DataTable "Customize Columns" (admins/SuperAdmin, per company per table)
    Route::put('datatable_columns', 'SettingsController@updateDatatableColumns');
    // "Customize Filters" -- same idea, for the filter row instead of the table's columns
    Route::put('datatable_filters', 'SettingsController@updateDatatableFilters');
    Route::resource('products', 'ProductsController');
    Route::post('products/{id}/duplicate', 'ProductsController@duplicate');

    // Vehicle Fitment (catalog, per-product fitments, POS lookup)
    Route::get('vehicles/catalog', 'VehicleFitmentController@catalog');
    Route::get('vehicles/lookup', 'VehicleFitmentController@lookup');
    Route::post('vehicles/makes', 'VehicleFitmentController@storeMake');
    Route::put('vehicles/makes/{id}', 'VehicleFitmentController@updateMake');
    Route::delete('vehicles/makes/{id}', 'VehicleFitmentController@destroyMake');
    Route::post('vehicles/models', 'VehicleFitmentController@storeModel');
    Route::put('vehicles/models/{id}', 'VehicleFitmentController@updateModel');
    Route::delete('vehicles/models/{id}', 'VehicleFitmentController@destroyModel');
    Route::post('vehicles/incompatible_ids', 'VehicleFitmentController@incompatibleIds');
    Route::get('products/{id}/fitments', 'VehicleFitmentController@productFitments');
    Route::put('products/{id}/fitments', 'VehicleFitmentController@saveProductFitments');
    Route::post('products/warehouse_locations', 'ProductsController@storeWarehouseLocation');
    Route::post('products/import/single', 'ProductsController@import_single_products')->middleware('auth:api');
    Route::post('products/import/variants', 'ProductsController@import_variant_products')->middleware('auth:api');
    Route::post('products/import/service', 'ProductsController@import_service_products')->middleware('auth:api');
    Route::post('products/import/update-only', 'ProductsController@import_update_only')->middleware('auth:api');

    Route::get('get_Products_by_warehouse/{id}', 'ProductsController@Products_by_Warehouse');
    Route::get('get_product_detail_api/{id}', 'ProductsController@Get_Products_Details');
    Route::get('get_products_stock_alerts', 'ProductsController@Products_Alert');
    Route::get('barcode_create_page', 'ProductsController@Get_element_barcode');
    Route::post('products/delete/by_selection', 'ProductsController@delete_by_selection');
    Route::get('show_product_data/{id}/{variant_id}', 'ProductsController@show_product_data');
    Route::get('show_product_data/{id}/{variant_id}/{warehouse_id}', 'ProductsController@show_product_data');
    // Typeahead for the Related products picker (any visible product).
    Route::get('products/search-basic', 'ProductsController@search_products_basic');
Route::get('product-groups', 'ProductsController@listProductGroups');
    Route::get('get_products_materiels', 'ProductsController@get_products_materiels')->name('get_products_materiels');

    Route::get('opening-stock/import/meta', 'ProductsController@opening_stock_meta');
    Route::post('opening-stock/import/single', 'ProductsController@opening_stock_import_single');
    Route::post('opening-stock/import/variants', 'ProductsController@opening_stock_import_variants');

    // ---- count stock ----------
    Route::get('count_stock', 'ProductsController@count_stock_list');
    Route::post('store_count_stock', 'ProductsController@store_count_stock');

    // ------------------------------- Category --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('categories', 'CategorieController')->except(['create', 'edit']);
    Route::post('categories/delete/by_selection', 'CategorieController@delete_by_selection');

    // Product Subcategories
    Route::resource('subcategories', 'SubCategoryController')->except(['create', 'edit']);
    Route::post('subcategories/delete/by_selection', 'SubCategoryController@delete_by_selection');
    Route::get('subcategories/by-category/{category_id}', 'SubCategoryController@getByCategory');

    // ------------------------------- Units --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('units', 'UnitsController')->except(['create', 'show', 'edit']);
    Route::post('units/delete/by_selection', 'UnitsController@delete_by_selection');
    Route::get('get_sub_units_by_base', 'UnitsController@Get_Units_SubBase');
    Route::get('get_units', 'UnitsController@Get_sales_units');

    // ------------------------------- Brands--------------------------\\
    // ------------------------------------------------------------------\\
    Route::resource('brands', 'BrandsController')->except(['create', 'edit']);
    Route::post('brands/delete/by_selection', 'BrandsController@delete_by_selection');

    // ------------------------------- Product Size Guides --------------------------\\
    Route::get('size_guides/list', 'SizeGuideController@list');
    Route::resource('size_guides', 'SizeGuideController')->except(['create', 'show', 'edit']);
    Route::post('size_guides/delete/by_selection', 'SizeGuideController@delete_by_selection');

    // ------------------------------- Currencies --------------------------\\
    // ------------------------------------------------------------------\\

    // Lightweight list for the Multi-Currency document pickers (no `currency`
    // permission — cashiers and salespeople need it too).
    Route::get('currencies_list', 'CurrencyController@Get_Currencies');
    Route::resource('currencies', 'CurrencyController')->except(['create', 'edit']);
    Route::post('currencies/delete/by_selection', 'CurrencyController@delete_by_selection');
    Route::post('currencies/{id}/set-default', 'CurrencyController@setDefault');

    // ------------------------------- WAREHOUSES --------------------------\\

    Route::resource('warehouses', 'WarehouseController')->except(['create', 'edit']);
    Route::post('warehouses/delete/by_selection', 'WarehouseController@delete_by_selection');

    // ------------------------------- WAREHOUSE LOCATIONS (Rack/Location) --------------------------\\
    Route::resource('warehouse_locations', 'WarehouseLocationController')->except(['create', 'show', 'edit']);
    Route::get('warehouse_locations/by_warehouse/{id}', 'WarehouseLocationController@by_warehouse');

    // ------------------------------- PRODUCT BATCHES (Pharmacy mode) --------------------------\\
    Route::get('product_batches', 'ProductBatchController@index');
    Route::put('product_batches/{id}', 'ProductBatchController@update');
    Route::post('product_batches/{id}/writeoff', 'ProductBatchController@writeOff');
    Route::delete('product_batches/{id}', 'ProductBatchController@destroy');
    // Opening Batch & Expiry: label pre-tracking stock with batches (no stock movement)
    Route::get('products/{id}/opening_batches', 'ProductBatchController@openingMeta');
    Route::post('products/{id}/opening_batches', 'ProductBatchController@storeOpening');

    // ------------------------------- PURCHASES --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('purchases', 'PurchasesController');
    Route::get('purchases/{id}/barcodes', 'PurchasesController@get_barcode_products');
    Route::get('get_payments_by_purchase/{id}', 'PurchasesController@Get_Payments');
    Route::post('purchase_send_email', 'PurchasesController@Send_Email');
    Route::post('purchase_send_sms', 'PurchasesController@Send_SMS');
    Route::post('purchases_delete_by_selection', 'PurchasesController@delete_by_selection');
    Route::get('get_Products_by_purchase/{id}', 'PurchasesController@get_Products_by_purchase');
    // Cancel: pending-only, non-destructive alternative to delete -- keeps the
    // invoice on record (statut -> cancelled) instead of removing it.
    Route::post('purchases/{id}/cancel', 'PurchasesController@cancel');
    Route::post('purchases/{id}/restore', 'PurchasesController@restore');
    Route::post('purchase_send_whatsapp', 'PurchasesController@purchase_send_whatsapp');

    Route::get('get_import_purchases', 'PurchasesController@get_import_purchases');
    Route::post('preview_import_purchases', 'PurchasesController@preview_import_purchases');
    Route::post('store_import_purchases', 'PurchasesController@store_import_purchases');
    
    // ------------------------------- Purchase Documents --------------------------\\
    Route::get('purchases/{id}/documents', 'PurchasesController@getDocuments');
    Route::post('purchases/{id}/documents', 'PurchasesController@uploadDocuments');
    Route::get('purchases/documents/{id}/download', 'PurchasesController@downloadDocument');
    Route::delete('purchases/documents/{id}', 'PurchasesController@deleteDocument');

    // ------------------------------- Payments  Purchases --------------------------\\
    // ------------------------------------------------------------------------------\\

    Route::resource('payment_purchase', 'PaymentPurchasesController')->except(['create', 'edit']);
    Route::get('payment_purchase_get_number', 'PaymentPurchasesController@getNumberOrder');
    Route::post('payment_purchase_send_email', 'PaymentPurchasesController@SendEmail');
    Route::post('payment_purchase_send_sms', 'PaymentPurchasesController@Send_SMS');

    // -------------------------------  Sales --------------------------\\
    // ------------------------------------------------------------------\\

    Route::get('sales_client_service_jobs/{client}', 'SalesController@clientServiceJobs');
    Route::resource('sales', 'SalesController');
    Route::get('get_import_sales', 'SalesController@get_import_sales');
    Route::post('store_import_sales', 'SalesController@store_import_sales');
    Route::post('preview_import_sales', 'SalesController@preview_import_sales');
    Route::get('batches_for_sale/{product_id}/{warehouse_id}/{variant_id?}', 'SalesController@batches_for_sale');
    Route::get('convert_to_sale_data/{id}', 'SalesController@Elemens_Change_To_Sale');
    Route::get('get_payments_by_sale/{id}', 'SalesController@Payments_Sale');
    Route::post('sales_send_email', 'SalesController@Send_Email');
    Route::post('sales_send_reminder', 'SalesController@Send_Reminder');
    Route::post('sales_send_sms', 'SalesController@Send_SMS');
    Route::post('sales_delete_by_selection', 'SalesController@delete_by_selection');
    Route::get('get_Products_by_sale/{id}', 'SalesController@get_Products_by_sale');
    // Cancel: pending-only, non-destructive alternative to delete -- keeps the
    // invoice on record (statut -> cancelled) instead of removing it.
    Route::post('sales/{id}/cancel', 'SalesController@cancel');
    // Restore: SuperAdmin-only inverse of cancel (cancelled -> pending).
    Route::post('sales/{id}/restore', 'SalesController@restore');
    // Quick status change from Pending (Status tag click popup).
    Route::post('sales/{id}/mark-ordered', 'SalesController@markOrdered');
    Route::post('sales/{id}/mark-completed', 'SalesController@markCompleted');

    // ------------------------------- Sales Documents --------------------------\\
    Route::get('sales/{id}/documents', 'SalesController@getDocuments');
    Route::get('sales/{id}/email-log', 'SalesController@emailLog')->whereNumber('id');
    Route::post('sales/{id}/documents', 'SalesController@uploadDocuments');
    Route::get('sales/documents/{id}/download', 'SalesController@downloadDocument');
    Route::delete('sales/documents/{id}', 'SalesController@deleteDocument');
    Route::post('sales_send_whatsapp', 'SalesController@sales_send_whatsapp');
    Route::get('get_today_sales', 'SalesController@get_today_sales');

    // -------------------------------  Shipments --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('shipments', 'ShipmentController')->except(['create', 'edit']);

    // ------------------------------- Payments  Sales --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('payment_sale', 'PaymentSalesController')->except(['create', 'edit']);
    Route::get('payment_sale_get_number', 'PaymentSalesController@getNumberOrder');
    Route::post('payment_sale_send_email', 'PaymentSalesController@SendEmail');
    Route::post('payment_sale_send_sms', 'PaymentSalesController@Send_SMS');

    // ------------------------------- Commission Program --------------------------\\
    Route::resource('commission_programs', 'Commission\CommissionProgramController')->except(['create', 'edit']);
    Route::resource('sales_agents', 'Commission\SalesAgentController')->except(['create', 'edit']);
    Route::get('sales_agents_list_for_select', 'Commission\SalesAgentController@listForSelect');
    Route::resource('commission_rules', 'Commission\CommissionRuleController')->except(['create', 'edit']);
    Route::get('commission_receipts', 'Commission\CommissionReceiptController@index');
    Route::post('commission_receipts', 'Commission\CommissionReceiptController@store');
    Route::get('commission_receipts/new_ref', 'Commission\CommissionReceiptController@getNewRef');
    Route::get('commission_receipts/{id}', 'Commission\CommissionReceiptController@show');
    Route::get('commission_report', 'Commission\CommissionReportController@index');
    Route::get('commission_report/summary', 'Commission\CommissionReportController@summary');
    Route::get('commission_report/by_agent', 'Commission\CommissionReportController@byAgent');
    Route::post('commissions/calculate_for_sale/{saleId}', 'Commission\CommissionController@calculateForSale');
    Route::post('commissions/approve', 'Commission\CommissionController@approve');
    Route::post('commissions/cancel', 'Commission\CommissionController@cancel');

    // ------------------------------- Expenses --------------------------\\
    // ------------------------------------------------------------------\\

    // Recurring expenses (before the resource: 'expenses/{expense}' would catch them).
    Route::get('expenses/recurring', 'ExpensesController@recurringIndex');
    Route::put('expenses/recurring/{id}', 'ExpensesController@recurringUpdate');
    Route::delete('expenses/recurring/{id}', 'ExpensesController@recurringDestroy');
    Route::post('expenses/defaults', 'ExpensesController@saveDefaults');
    Route::resource('expenses', 'ExpensesController');
    Route::post('expenses_delete_by_selection', 'ExpensesController@delete_by_selection');
    // ------------------------------- Expense Documents --------------------------\\
    Route::get('expenses/{id}/documents', 'ExpensesController@getDocuments');
    Route::post('expenses/{id}/documents', 'ExpensesController@uploadDocuments');
    Route::get('expenses/documents/{id}/download', 'ExpensesController@downloadDocument');
    Route::delete('expenses/documents/{id}', 'ExpensesController@deleteDocument');

    // ------------------------------- Expenses Category--------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('expenses_category', 'CategoryExpenseController')->except(['create', 'edit']);
    Route::post('expenses_category_delete_by_selection', 'CategoryExpenseController@delete_by_selection');

    // ------------------------------- Accounts --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('accounts', 'AccountController')->except(['create', 'edit']);
    Route::post('accounts_delete_by_selection', 'AccountController@delete_by_selection');

    // ------------------------------- TransferMoneyController --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('transfer_money', 'TransferMoneyController')->except(['create', 'edit']);

    // ------------------------------- Deposits --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('deposits', 'DepositsController');
    Route::post('deposits_delete_by_selection', 'DepositsController@delete_by_selection');

    // ------------------------------- deposits Category--------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('deposits_category', 'CategoryDepositController')->except(['create', 'edit']);
    Route::post('deposits_category_delete_by_selection', 'CategoryDepositController@delete_by_selection');

    // ------------------------------- Quotations --------------------------\\
    // ------------------------------------------------------------------\\
    Route::resource('quotations', 'QuotationsController');
    Route::post('quotations_send_email', 'QuotationsController@SendEmail');
    Route::post('quotations_send_sms', 'QuotationsController@Send_SMS');
    Route::post('quotations_delete_by_selection', 'QuotationsController@delete_by_selection');
    Route::post('quotation_send_whatsapp', 'QuotationsController@quotation_send_whatsapp');
    Route::get('batches_for_quotation/{product_id}/{warehouse_id}/{variant_id?}', 'QuotationsController@batches_for_quotation');

    // ------------------------------- Sales Return --------------------------\\
    // ------------------------------------------------------------------\\

    // Declared before the resource so this single-segment GET is not captured
    // by the resource's show route (returns/sale/{sale}).
    Route::get('returns/sale/pos_search_sales', 'SalesReturnController@pos_search_sales');
    Route::resource('returns/sale', 'SalesReturnController');
    Route::get('returns/sale/payment/{id}', 'SalesReturnController@Payment_Returns');
    Route::post('returns/sale/delete/by_selection', 'SalesReturnController@delete_by_selection');
    Route::get('returns/sale/create_sell_return/{id}', 'SalesReturnController@create_sell_return');
    Route::get('returns/sale/edit_sell_return/{id}/{sale_id}', 'SalesReturnController@edit_sell_return');

    // ------------------------------- Purchases Return --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('returns/purchase', 'PurchasesReturnController');
    Route::get('returns/purchase/payment/{id}', 'PurchasesReturnController@Payment_Returns');
    Route::post('returns/purchase/delete/by_selection', 'PurchasesReturnController@delete_by_selection');
    Route::get('returns/purchase/create_purchase_return/{id}', 'PurchasesReturnController@create_purchase_return');
    Route::get('returns/purchase/edit_purchase_return/{id}/{purchase_id}', 'PurchasesReturnController@edit_purchase_return');

    // ------------------------------- Payment Sale Returns --------------------------\\
    // --------------------------------------------------------------------------------\\

    Route::resource('payment/returns_sale', 'PaymentSaleReturnsController')->except(['create', 'edit']);
    Route::get('payment/returns_sale/Number/order', 'PaymentSaleReturnsController@getNumberOrder');
    Route::post('payment/returns_sale/send/email', 'PaymentSaleReturnsController@SendEmail');
    Route::post('payment/returns_sale/send/sms', 'PaymentSaleReturnsController@Send_SMS');

    // ------------------------------- Payments Purchase Returns --------------------------\\
    // ---------------------------------------------------------------------------------------\\

    Route::resource('payment/returns_purchase', 'PaymentPurchaseReturnsController')->except(['create', 'edit']);
    Route::get('payment/returns_purchase/Number/Order', 'PaymentPurchaseReturnsController@getNumberOrder');
    Route::post('payment/returns_purchase/send/email', 'PaymentPurchaseReturnsController@SendEmail');
    Route::post('payment/returns_purchase/send/sms', 'PaymentPurchaseReturnsController@Send_SMS');

    // ------------------------------- Adjustments --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('adjustments', 'AdjustmentController');
    Route::get('adjustments/detail/{id}', 'AdjustmentController@Adjustment_detail');
    Route::get('batches_for_adjustment/{product_id}/{warehouse_id}/{variant_id?}', 'AdjustmentController@batches_for_adjustment');

    // ------------------------------- Damages --------------------------\\
    // ------------------------------------------------------------------\\

    Route::resource('damages', 'DamageController');
    Route::get('damages/detail/{id}', 'DamageController@Damage_detail');
    Route::post('damages/delete/by_selection', 'DamageController@delete_by_selection');
    Route::get('batches_for_damage/{product_id}/{warehouse_id}/{variant_id?}', 'DamageController@batches_for_damage');

    // ------------------------------- Transfers --------------------------\\
    // --------------------------------------------------------------------\\
    Route::resource('transfers', 'TransferController');
    Route::post('transfers/delete/by_selection', 'TransferController@delete_by_selection');
    Route::post('transfers/{id}/approve', 'TransferController@approve');
    Route::post('transfers/{id}/reject', 'TransferController@reject');
    Route::get('batches_for_transfer/{product_id}/{warehouse_id}/{variant_id?}', 'TransferController@batches_for_transfer');

    // ------------------------------- Users --------------------------\\
    // ------------------------------------------------------------------\\

    Route::get('get_user_auth', 'UserController@GetUserAuth');
    // "Install the app on this computer": trust this browser (2026-11-20).
    Route::post('device/trust', 'DeviceTrustController@trust');
    Route::put('user_preferences', 'UserController@updateUiPreference');
    // Start page after login (own account): choice + "Last used" visit counter.
    Route::put('user_start_page', 'UserController@updateStartPage');
    Route::post('user_start_page/visit', 'UserController@recordStartPageVisit')->middleware('throttle:120,1');
    Route::get('users_list_for_select', 'UserController@listForSelect');
    Route::get('check_phone_duplicate', 'UserController@checkPhoneDuplicate');
    Route::resource('users', 'UserController')->except(['create']);
    Route::put('users_switch_activated/{id}', 'UserController@IsActivated');
    Route::get('Get_user_profile', 'UserController@GetInfoProfile');
    Route::put('update_user_profile/{id}', 'UserController@updateProfile');
    Route::put('my_header_icons', 'UserController@updateMyHeaderIcons');

    // ------------------------------- Permission Groups user -----------\\
    // ------------------------------------------------------------------\\

    Route::resource('roles', 'PermissionsController')->except(['create']);
    Route::post('roles/delete/by_selection', 'PermissionsController@delete_by_selection');

    // ------------------------------- Menu Positions -------------------\\
    // ------------------------------------------------------------------\\
    Route::get('menu-positions', 'MenuPositionController@index');
    Route::post('menu-positions', 'MenuPositionController@store');
    Route::post('menu-positions/visibility', 'MenuPositionController@visibility');
    // "Solo SuperAdmin" per menu item (2026-11-23): what restricting it would take away, and the switch itself.
    Route::get('menu-positions/superadmin-impact', 'MenuPositionController@superAdminImpact');
    Route::post('menu-positions/superadmin-only', 'MenuPositionController@superAdminOnly');
    // Companies with their own menu, left out of AdminSystem's saves (2026-11-23).
    Route::get('menu-positions/own-menu', 'MenuPositionController@ownMenu');
    Route::post('menu-positions/default', 'MenuPositionController@copyDefault');
    Route::delete('menu-positions', 'MenuPositionController@reset');

    // ------------------------------- Settings ------------------------\\
    // ------------------------------------------------------------------\\
    Route::get('settings/dark-mode', 'SettingsController@getDarkMode');
    Route::put('settings/dark-mode', 'SettingsController@updateDarkMode');
    // Multipart FormData can't be sent as PUT (PHP won't parse it), so the SPA
    // posts settings updates; route POST to the same update action.
    Route::post('settings/{id}', 'SettingsController@update')->where('id', '[0-9]+');
    Route::resource('settings', 'SettingsController')->except(['index', 'create', 'store', 'show', 'edit', 'destroy']);
    Route::get('get_Settings_data_api', 'SettingsController@get_Settings_data_api');
    Route::get('get_Settings_data', 'SettingsController@getSettings');
    Route::put('settings/dashboard-grid-layout', 'SettingsController@updateDashboardGridLayout');
    // Sidebar menu order (drag-and-drop manager in System Settings)
    Route::get('sidebar_menu_order', 'SettingsController@getSidebarMenuOrder');
    Route::put('sidebar_menu_order', 'SettingsController@updateSidebarMenuOrder');
    Route::delete('sidebar_menu_order', 'SettingsController@resetSidebarMenuOrder');

    // Module toggles (System Settings → Modules)
    Route::get('module_flags', 'SettingsController@getModuleFlags');
    Route::put('module_flags', 'SettingsController@updateModuleFlags');
    Route::delete('module_flags', 'SettingsController@resetModuleFlags');
    Route::post('settings/copy_company_layout', 'SettingsController@copyCompanyLayout');

    // Feature toggles (Settings → Modules → Features tab)
    Route::get('feature_settings', 'SettingsController@getFeatureSettings');
    Route::put('feature_settings', 'SettingsController@updateFeatureSettings');

    // Barcode label print defaults (Print Barcode page)
    Route::get('barcode_label_settings', 'SettingsController@getBarcodeLabelSettings');
    Route::put('barcode_label_settings', 'SettingsController@updateBarcodeLabelSettings');

    // Direct label printing (raw TSPL to the label printer)
    Route::post('print_labels_direct', 'ProductsController@Print_Labels_Direct');
    Route::post('label_printer_test', 'SettingsController@testLabelPrinter');
    Route::get('label_printer_test_design', 'SettingsController@labelPrinterTestDesign');
    Route::post('label_printer_calibrate', 'SettingsController@calibrateLabelPrinter');
    Route::post('label_printer_dpi_test', 'SettingsController@dpiTestLabelPrinter');
    // QZ Tray request signing (silent client-side printing)
    Route::get('qz/certificate', 'SettingsController@qzCertificate');
    Route::post('qz/sign', 'SettingsController@qzSign');

    // Demo data generator (System Settings)
    Route::get('demo_data/status', 'DemoDataController@status');
    Route::post('demo_data/generate', 'DemoDataController@generate');
    Route::put('demo_data/business-type', 'DemoDataController@saveBusinessType');
    Route::put('demo_data/daily', 'DemoDataController@saveDaily');
    Route::delete('demo_data', 'DemoDataController@reset');
    Route::post('demo_data/wipe', 'DemoDataController@wipe');
    // Dedicated Dark Mode endpoints (independent from other settings APIs)
    Route::put('pos_settings/{id}', 'SettingsController@update_pos_settings');
    Route::get('get_pos_Settings', 'SettingsController@get_pos_Settings');
    Route::get('get_pos_Settings_api', 'SettingsController@get_pos_Settings_api');

    // ------------------------------- Security Settings (additive) ------------------------\\
    // Active login sessions (Passport tokens) + logout endpoints
    Route::get('security/sessions', 'SecuritySettingsController@sessions');
    Route::delete('security/sessions/{tokenId}', 'SecuritySettingsController@logoutSession');
    Route::post('security/sessions/logout-other', 'SecuritySettingsController@logoutAllOtherDevices');
    Route::get('security/login-activity-report', 'SecuritySettingsController@loginActivityReport');

    // ------------------------------- appearance_settings ------------------------\\
    // ------------------------------------------------------------------\\

    Route::get('get_appearance_settings', 'SettingsController@get_appearance_settings');
    Route::put('update_appearance_settings/{id}', 'SettingsController@update_appearance_settings');

    // Separate from appearance_settings above and SuperAdmin-only -- the
    // login screen has no company to resolve pre-authentication, so it's one
    // shared install-wide look, not a per-company setting.
    Route::get('login_page_settings', 'SettingsController@get_login_page_settings');
    Route::put('update_login_page_settings', 'SettingsController@update_login_page_settings');

    // ------------------------------- PWA Settings ------------------------\\

    Route::get('get_pwa_settings', 'SettingsController@get_pwa_settings');
    Route::post('update_pwa_settings', 'SettingsController@update_pwa_settings');

    // ------------------------------- Profile Password ------------------------\\
    Route::post('update_user_password', 'UserController@updatePassword');

    // ------------------------------- Mail Settings ------------------------\\

    Route::put('update_config_mail/{id}', 'MailSettingsController@update_config_mail');
    Route::get('get_config_mail', 'MailSettingsController@get_config_mail');
    Route::post('test_config_mail', 'MailSettingsController@test_config_mail');
    Route::post('deploy_config_mail', 'MailSettingsController@deploy_config_mail');

    // ------------------------------- SMS Settings ------------------------\\

    Route::get('get_sms_config', 'Sms_SettingsController@get_sms_config');
    Route::post('update_twilio_config', 'Sms_SettingsController@update_twilio_config');
    Route::post('update_infobip_config', 'Sms_SettingsController@update_infobip_config');
    Route::post('update_termi_config', 'Sms_SettingsController@update_termi_config');
    Route::post('update_custom_config', 'Sms_SettingsController@update_custom_config');

    Route::put('update_Default_SMS', 'Sms_SettingsController@update_Default_SMS');

    // notifications_template
    Route::get('get_sms_template', 'Notifications_Template@get_sms_template');
    Route::put('update_sms_body', 'Notifications_Template@update_sms_body');

    Route::get('get_emails_template', 'Notifications_Template@get_emails_template');
    Route::put('update_custom_email', 'Notifications_Template@update_custom_email');

    // ------------------------------- Payment_gateway Settings ------------------------\\

    // Invoice PDF customization (System Settings > Invoice PDF)
    Route::get('pdf_templates/{type}', 'PdfTemplateController@show');
    Route::post('pdf_templates/{type}', 'PdfTemplateController@update');
    // Invoice PDF: real-PDF live preview (unsaved settings) + the company "Default" tab.
    Route::post('pdf_templates/{type}/preview', 'PdfTemplateController@preview');
    Route::get('pdf_company_settings', 'PdfTemplateController@companyShow');
    Route::put('pdf_company_settings', 'PdfTemplateController@companyUpdate');
    Route::post('payment_gateway', 'Payment_gateway_SettingsController@Update_payment_gateway');
    Route::get('get_payment_gateway', 'Payment_gateway_SettingsController@Get_payment_gateway');
    Route::get('get_payment_gateway_ws', 'Payment_gateway_SettingsController@get_payment_gateway_ws');

    // ------------------------------- Update Settings ------------------------\\

    Route::get('get_version_info', 'UpdateController@get_version_info');
    Route::post('one_click_update', 'AutoUpdateController@oneClickUpdate');
    Route::get('update/preflight', 'AutoUpdateController@preflight');
    Route::get('update/progress', 'AutoUpdateController@progress');

    // --------------------- System Update (upload-based, resumable) ----------\\
    // Whitelisted in CheckForMaintenanceMode so the flow keeps working while
    // the application is down for updating.
    Route::get('system-update/status', 'SystemUpdateController@status');
    Route::post('system-update/upload', 'SystemUpdateController@uploadChunk');
    Route::post('system-update/validate', 'SystemUpdateController@validatePackage');
    Route::post('system-update/start', 'SystemUpdateController@start');
    Route::post('system-update/step', 'SystemUpdateController@step');
    Route::post('system-update/resume', 'SystemUpdateController@resume');
    Route::post('system-update/rollback', 'SystemUpdateController@rollback');
    Route::post('system-update/discard', 'SystemUpdateController@discard');
    Route::delete('system-update/package', 'SystemUpdateController@deletePackage');
    Route::post('system-update/restore-backup', 'SystemUpdateController@restoreBackup');
    Route::delete('system-update/backups/{id}', 'SystemUpdateController@deleteBackup');
    Route::post('system-update/retention', 'SystemUpdateController@saveRetention');

    // ------------------------------- Backup --------------------------\\
    // ------------------------------------------------------------------\\

    Route::get('get_backup', 'BackupController@Get_Backup');
    Route::get('generate_new_backup', 'BackupController@Generate_Backup');
    Route::delete('delete_backup/{name}', 'BackupController@Delete_Backup');

    // ------------------------------- System Health --------------------------\\
    Route::get('system_health', 'SystemHealthController@index');
    Route::get('system_health/pdf', 'SystemHealthController@pdf');

    // KT-Log (2026-10-26): the kt_logs history -- SuperAdmin on AdminSystem only.
    Route::get('kt_logs', 'KtLogController@index');
    Route::get('kt_logs/feed', 'KtLogController@feed');
    // Change history (2026-11-12): SuperAdmin only (AuditLogController::scope).
    Route::get('audit-logs', 'AuditLogController@index');
    Route::get('kt_logs/{id}', 'KtLogController@show')->whereNumber('id');
    Route::get('kt_logs/{id}/attachments/{n}', 'KtLogController@attachment')->whereNumber('id')->whereNumber('n');

    // ------------------------------- Module Settings ------------------------\\

    Route::get('get_modules_info', 'ModuleSettingsController@get_modules_info');
    Route::post('update_status_module', 'ModuleSettingsController@update_status_module');
    Route::post('upload_module', 'ModuleSettingsController@upload_module');

    // ---------------- Advanced Manufacturing MRP ----------------
    // Shared lookups.
    Route::get('mrp/meta', 'MrpBomController@meta');
    Route::get('mrp/products', 'MrpBomController@products');
    Route::get('mrp/dashboard', 'MrpPlanningController@dashboard');

    // Work centres.
    Route::get('mrp/work-centers', 'MrpBomController@workCenters');
    Route::post('mrp/work-centers', 'MrpBomController@storeWorkCenter');
    Route::put('mrp/work-centers/{id}', 'MrpBomController@updateWorkCenter');
    Route::delete('mrp/work-centers/{id}', 'MrpBomController@destroyWorkCenter');

    // Bills of materials. Literal segments before {id}.
    Route::post('mrp/boms/{id}/duplicate', 'MrpBomController@duplicate');
    Route::get('mrp/boms/{id}/explode', 'MrpBomController@explode');
    Route::get('mrp/boms', 'MrpBomController@index');
    Route::post('mrp/boms', 'MrpBomController@store');
    Route::get('mrp/boms/{id}', 'MrpBomController@show');
    Route::put('mrp/boms/{id}', 'MrpBomController@update');
    Route::delete('mrp/boms/{id}', 'MrpBomController@destroy');

    // Shop floor.
    Route::get('mrp/work-orders', 'MrpProductionController@workOrders');
    Route::post('mrp/work-orders/{id}/start', 'MrpProductionController@startWorkOrder');
    Route::post('mrp/work-orders/{id}/finish', 'MrpProductionController@finishWorkOrder');

    // Quality control.
    Route::get('mrp/quality-checks', 'MrpProductionController@qualityChecks');
    Route::post('mrp/quality-checks', 'MrpProductionController@storeQualityCheck');
    Route::delete('mrp/quality-checks/{id}', 'MrpProductionController@destroyQualityCheck');

    // Planning.
    Route::post('mrp/planning/run', 'MrpPlanningController@run');
    Route::get('mrp/planning/runs', 'MrpPlanningController@runs');
    Route::get('mrp/planning/suggestions', 'MrpPlanningController@suggestions');
    Route::post('mrp/planning/suggestions/accept-all', 'MrpPlanningController@acceptAll');
    Route::post('mrp/planning/suggestions/{id}/accept', 'MrpPlanningController@acceptSuggestion');
    Route::post('mrp/planning/suggestions/{id}/dismiss', 'MrpPlanningController@dismissSuggestion');

    // Reports.
    Route::get('mrp/reports/cost', 'MrpPlanningController@costReport');
    Route::get('mrp/reports/efficiency', 'MrpPlanningController@efficiencyReport');
    Route::get('mrp/reports/material', 'MrpPlanningController@materialReport');
    Route::get('mrp/reports/quality', 'MrpPlanningController@qualityReport');

    // Production orders. Literal segments before {id}.
    Route::post('mrp/production-orders/{id}/release', 'MrpProductionController@release');
    Route::post('mrp/production-orders/{id}/complete', 'MrpProductionController@complete');
    Route::post('mrp/production-orders/{id}/cancel', 'MrpProductionController@cancel');
    Route::get('mrp/production-orders', 'MrpProductionController@index');
    Route::post('mrp/production-orders', 'MrpProductionController@store');
    Route::get('mrp/production-orders/{id}', 'MrpProductionController@show');
    Route::put('mrp/production-orders/{id}', 'MrpProductionController@update');
    Route::delete('mrp/production-orders/{id}', 'MrpProductionController@destroy');

    // ---------------- Shopify Integration ----------------
    // Literal segments before the {id} routes.
    Route::get('shopify/meta', 'ShopifyStoreController@meta');
    Route::get('shopify/dashboard', 'ShopifySyncController@dashboard');

    Route::get('shopify/sync/runs', 'ShopifySyncController@runs');
    Route::get('shopify/sync/latest', 'ShopifySyncController@latest');
    Route::post('shopify/sync/start', 'ShopifySyncController@start');
    Route::get('shopify/sync/status/{id}', 'ShopifySyncController@status');
    Route::post('shopify/sync/cancel/{id}', 'ShopifySyncController@cancel');

    Route::get('shopify/mappings', 'ShopifySyncController@mappings');
    Route::post('shopify/mappings', 'ShopifySyncController@link');
    Route::delete('shopify/mappings/{id}', 'ShopifySyncController@unlink');

    Route::get('shopify/logs', 'ShopifySyncController@logs');
    Route::delete('shopify/logs', 'ShopifySyncController@clearLogs');

    Route::get('shopify/webhook-events', 'ShopifyWebhookController@events');
    Route::post('shopify/webhook-events/{id}/replay', 'ShopifyWebhookController@replay');

    Route::get('shopify/stores/{id}/overview', 'ShopifyStoreController@overview');
    Route::get('shopify/stores/{id}/locations', 'ShopifyStoreController@locations');
    Route::post('shopify/stores/{id}/test', 'ShopifyStoreController@testConnection');
    Route::get('shopify/stores', 'ShopifyStoreController@index');
    Route::post('shopify/stores', 'ShopifyStoreController@store');
    Route::get('shopify/stores/{id}', 'ShopifyStoreController@show');
    Route::put('shopify/stores/{id}', 'ShopifyStoreController@update');
    Route::delete('shopify/stores/{id}', 'ShopifyStoreController@destroy');

    // ---------------- WooCommerce Sync (optional module) ----------------
    Route::get('woocommerce/settings', 'WooCommerceSyncController@getSettings');
    Route::post('woocommerce/settings', 'WooCommerceSyncController@saveSettings');
    Route::post('woocommerce/test-connection', 'WooCommerceSyncController@connectStore');
    Route::post('woocommerce/sync/products', 'WooCommerceSyncController@syncProducts');
    Route::post('woocommerce/sync/stock', 'WooCommerceSyncController@syncStock');
    // Stop/cancel running sync jobs (UI calls this)
    Route::post('woocommerce/sync/products/stop', 'WooCommerceSyncController@stopProductsSync');
    Route::post('woocommerce/sync/stock/stop', 'WooCommerceSyncController@stopStockSync');
    // DB-based sync progress endpoints
    Route::get('sync/status/{id}', 'SyncJobController@status');
    Route::post('sync/{id}/cancel', 'SyncJobController@cancel');
    // Aliases (requested): /api/woo-sync/*
    Route::get('woo-sync/latest', 'SyncJobController@latest');
    Route::get('woo-sync/status/{id}', 'SyncJobController@status');
    Route::post('woo-sync/{id}/cancel', 'SyncJobController@cancel');
    // Aliases with hyphen for convenience
    Route::post('woocommerce/sync-stock', 'WooCommerceSyncController@syncStock');
    Route::get('woocommerce/sync/products/progress', 'WooCommerceSyncController@syncProductsProgress');
    Route::get('woocommerce/sync-products/progress', 'WooCommerceSyncController@syncProductsProgress');
    Route::get('woocommerce/sync/stock/progress', 'WooCommerceSyncController@syncStockProgress');
    Route::get('woocommerce/sync-stock/progress', 'WooCommerceSyncController@syncStockProgress');
    Route::get('woocommerce/stock-metrics', 'WooCommerceSyncController@stockMetrics');
    Route::post('woocommerce/sync/orders', 'WooCommerceSyncController@syncOrders');
    Route::get('woocommerce/orders', 'WooCommerceSyncController@getWooCommerceOrders');
    Route::get('woocommerce/orders/imported', 'WooCommerceSyncController@getImportedWooOrders');
    Route::get('woocommerce/orders/imported/stats', 'WooCommerceSyncController@getImportedWooOrdersStats');
    Route::post('woocommerce/sync/categories', 'WooCommerceSyncController@syncCategories');
    Route::post('woocommerce/sync/brands', 'WooCommerceSyncController@syncBrands');
    Route::get('woocommerce/brands/unsynced-count', 'WooCommerceSyncController@unsyncedBrandsCount');
    Route::post('woocommerce/reset-brands-sync', 'WooCommerceSyncController@resetBrandsSync');
    // Categories mapping (POS <-> Woo) and logs management
    Route::post('woocommerce/categories/map', 'WooCommerceSyncController@mapCategories');
    Route::delete('woocommerce/logs', 'WooCommerceSyncController@clearLogs');
    // Logs & metrics
    Route::get('woocommerce/logs', 'WooCommerceSyncController@logs');
    Route::get('woocommerce/unsynced-count', 'WooCommerceSyncController@unsyncedCount');
    Route::get('woocommerce/products/pull-stats', 'WooCommerceSyncController@getProductsPullStats');
    Route::get('woocommerce/categories/pull-stats', 'WooCommerceSyncController@getCategoriesPullStats');
    Route::get('woocommerce/brands/pull-stats', 'WooCommerceSyncController@getBrandsPullStats');
    Route::get('woocommerce/categories/unsynced-count', 'WooCommerceSyncController@unsyncedCategoriesCount');
    Route::get('woocommerce/customers/unsynced-count', 'WooCommerceSyncController@unsyncedCustomersCount');
    Route::get('woocommerce/customers/stats', 'WooCommerceSyncController@getCustomersStats');
    Route::get('woocommerce/customers', 'WooCommerceSyncController@getWooCommerceCustomers');
    Route::get('woocommerce/customers/sync-issues', 'WooCommerceSyncController@getCustomerSyncIssues');
    Route::post('woocommerce/customers/sync-issues/{id}/resolve', 'WooCommerceSyncController@resolveCustomerSyncIssue');
    Route::post('woocommerce/customers/sync-issues/{id}/link', 'WooCommerceSyncController@manualLinkCustomerSyncIssue');

    Route::post('woocommerce/sync/orders', 'WooCommerceSyncController@syncOrders');
    Route::post('woocommerce/sync/customers', 'WooCommerceSyncController@syncCustomers');
    Route::post('woocommerce/reset-customers-sync', 'WooCommerceSyncController@resetCustomersSync');
    Route::post('woocommerce/reset-sync', 'WooCommerceSyncController@resetSync');
    Route::post('woocommerce/reset-products-sync', 'WooCommerceSyncController@resetProductsSync');
    Route::post('woocommerce/reset-categories-sync', 'WooCommerceSyncController@resetCategoriesSync');
    Route::post('woocommerce/products/fix-categories', 'WooCommerceSyncController@fixProductCategories');
    Route::post('woocommerce/products/auto-link', 'WooCommerceSyncController@autoLinkProductsBySku');
    Route::get('woocommerce/products/unmapped-report', 'WooCommerceSyncController@getUnmappedItemsReport');
    Route::post('woocommerce/reset-stock-sync', 'WooCommerceSyncController@resetStockSync');

    // Customer Display: secure token generation
    Route::post('customer-display/generate', [CustomerDisplayController::class, 'generate']);

    // ------------------------------- QuickBooks Integration ------------------------\\
    // ------------------------------------------------------------------\\
    Route::get('quickbooks/status', 'QuickBooksController@status');
    Route::post('quickbooks/disconnect', 'QuickBooksController@disconnect');
    Route::get('quickbooks/settings', 'QuickBooksController@quickbookgetSettings');
    Route::post('quickbooks/settings', 'QuickBooksController@saveSettings');
    Route::get('quickbooks/audits', 'QuickBooksController@audits');
    Route::get('quickbooks/clients-stats', 'QuickBooksController@clientsStats');
    Route::get('quickbooks/clients-unsynced', 'QuickBooksController@clientsUnsynced');
    Route::post('quickbooks/sync-clients', 'QuickBooksController@syncClients');

    // ------------------------------- Webhooks (outgoing) ------------------------\\
    // Fully additive module: manages outgoing webhooks, logs, and delivery retries.
    Route::get('webhooks/available-events', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'availableEvents']);
    Route::get('webhooks/deliveries', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'deliveries']);
    Route::get('webhooks/deliveries/{id}', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'deliveryShow']);
    Route::get('webhooks/incoming-logs', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'incomingLogs']);
    Route::get('webhooks/incoming-logs/{id}', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'incomingLogShow']);
    Route::get('webhooks/{id}/deliveries', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'deliveries']);
    Route::post('webhooks/{id}/test', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'test']);
    Route::post('webhooks/{id}/regenerate-secret', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'regenerateSecret']);
    Route::post('webhooks/{id}/toggle', [\App\Http\Controllers\Webhooks\WebhooksController::class, 'toggle']);
    Route::apiResource('webhooks', \App\Http\Controllers\Webhooks\WebhooksController::class);

    // ------------------------------- Slack notifications ------------------------\\
    Route::get('slack/settings', [\App\Http\Controllers\Integrations\SlackSettingsController::class, 'show']);
    Route::put('slack/settings', [\App\Http\Controllers\Integrations\SlackSettingsController::class, 'update']);
    Route::post('slack/settings/test', [\App\Http\Controllers\Integrations\SlackSettingsController::class, 'test']);

    // ------------------------------- Telegram notifications ------------------------\\
    Route::get('telegram/settings', [\App\Http\Controllers\Integrations\TelegramSettingsController::class, 'show']);
    Route::put('telegram/settings', [\App\Http\Controllers\Integrations\TelegramSettingsController::class, 'update']);
    Route::post('telegram/settings/test', [\App\Http\Controllers\Integrations\TelegramSettingsController::class, 'test']);

    // ------------------------------- Salla (ecommerce sync) ------------------------\\
    Route::get('salla/settings', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'settings']);
    Route::post('salla/settings', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'saveSettings']);
    Route::post('salla/disconnect', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'disconnect']);
    Route::post('salla/test-connection', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'testConnection']);
    Route::get('salla/stats', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'stats']);
    Route::post('salla/reset-mappings', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'resetMappings']);
    Route::post('salla/sync/products', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'syncProducts']);
    Route::post('salla/sync/inventory', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'syncInventory']);
    Route::post('salla/sync/orders', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'syncOrders']);
    Route::get('salla/logs', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'logs']);
    Route::delete('salla/logs', [\App\Http\Controllers\Integrations\SallaSyncController::class, 'clearLogs']);

    // ------------------------------- Xero (accounting sync) ------------------------\\
    Route::get('xero/settings', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'settings']);
    Route::post('xero/settings', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'saveSettings']);
    Route::post('xero/disconnect', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'disconnect']);
    Route::post('xero/test-connection', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'testConnection']);
    Route::get('xero/stats', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'stats']);
    Route::post('xero/reset-mappings', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'resetMappings']);
    Route::post('xero/sync/contacts', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'syncContacts']);
    Route::post('xero/sync/invoices', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'syncInvoices']);
    Route::get('xero/logs', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'logs']);
    Route::delete('xero/logs', [\App\Http\Controllers\Integrations\XeroSyncController::class, 'clearLogs']);

    // ------------------------------- PrestaShop (ecommerce sync) ------------------------\\
    Route::get('prestashop/settings', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'settings']);
    Route::post('prestashop/settings', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'saveSettings']);
    Route::post('prestashop/test-connection', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'testConnection']);
    Route::get('prestashop/stats', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'stats']);
    Route::post('prestashop/reset-mappings', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'resetMappings']);
    Route::post('prestashop/sync/products', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'syncProducts']);
    Route::post('prestashop/sync/inventory', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'syncInventory']);
    Route::post('prestashop/sync/orders', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'syncOrders']);
    Route::get('prestashop/logs', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'logs']);
    Route::delete('prestashop/logs', [\App\Http\Controllers\Integrations\PrestashopSyncController::class, 'clearLogs']);

    // ------------------------------- Google Sheets (exports) ------------------------\\
    Route::get('google-sheets/settings', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'settings']);
    Route::post('google-sheets/settings', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'saveSettings']);
    Route::post('google-sheets/disconnect', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'disconnect']);
    Route::post('google-sheets/test-connection', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'testConnection']);
    Route::post('google-sheets/create-spreadsheet', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'createSpreadsheet']);
    Route::get('google-sheets/stats', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'stats']);
    Route::post('google-sheets/export/sales', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'exportSales']);
    Route::post('google-sheets/export/products', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'exportProducts']);
    Route::post('google-sheets/export/customers', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'exportCustomers']);
    Route::get('google-sheets/logs', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'logs']);
    Route::delete('google-sheets/logs', [\App\Http\Controllers\Integrations\GoogleSheetsSyncController::class, 'clearLogs']);

    // ------------------------------- Mailchimp (audience sync) ------------------------\\
    Route::get('mailchimp/settings', [\App\Http\Controllers\Integrations\MailchimpSettingsController::class, 'settings']);
    Route::post('mailchimp/settings', [\App\Http\Controllers\Integrations\MailchimpSettingsController::class, 'saveSettings']);
    Route::post('mailchimp/test-connection', [\App\Http\Controllers\Integrations\MailchimpSettingsController::class, 'testConnection']);
    Route::get('mailchimp/lists', [\App\Http\Controllers\Integrations\MailchimpSettingsController::class, 'lists']);
    Route::get('mailchimp/stats', [\App\Http\Controllers\Integrations\MailchimpSettingsController::class, 'stats']);
    Route::post('mailchimp/sync/customers', [\App\Http\Controllers\Integrations\MailchimpSettingsController::class, 'syncCustomers']);
    Route::get('mailchimp/logs', [\App\Http\Controllers\Integrations\MailchimpSettingsController::class, 'logs']);
    Route::delete('mailchimp/logs', [\App\Http\Controllers\Integrations\MailchimpSettingsController::class, 'clearLogs']);

    // ------------------------------- Jumia (marketplace sync) ------------------------\\
    Route::get('jumia/settings', [\App\Http\Controllers\Integrations\JumiaSyncController::class, 'settings']);
    Route::post('jumia/settings', [\App\Http\Controllers\Integrations\JumiaSyncController::class, 'saveSettings']);
    Route::post('jumia/test-connection', [\App\Http\Controllers\Integrations\JumiaSyncController::class, 'testConnection']);
    Route::get('jumia/stats', [\App\Http\Controllers\Integrations\JumiaSyncController::class, 'stats']);
    Route::post('jumia/sync/price-stock', [\App\Http\Controllers\Integrations\JumiaSyncController::class, 'syncPriceStock']);
    Route::post('jumia/sync/orders', [\App\Http\Controllers\Integrations\JumiaSyncController::class, 'syncOrders']);
    Route::get('jumia/logs', [\App\Http\Controllers\Integrations\JumiaSyncController::class, 'logs']);
    Route::delete('jumia/logs', [\App\Http\Controllers\Integrations\JumiaSyncController::class, 'clearLogs']);

    // ------------------------------- ZATCA Phase 2 e-invoicing ------------------------\\
    Route::get('zatca/settings', 'ZatcaController@settings');
    Route::post('zatca/settings', 'ZatcaController@saveSettings');
    Route::post('zatca/onboard', 'ZatcaController@onboard');
    Route::post('zatca/csr/regenerate', 'ZatcaController@regenerateCsr');
    Route::get('zatca/documents', 'ZatcaController@documents');
    Route::get('zatca/documents/{id}/xml', 'ZatcaController@downloadXml');
    Route::post('zatca/sales/{id}/submit', 'ZatcaController@submitSale');
    Route::post('zatca/sale_returns/{id}/submit', 'ZatcaController@submitSaleReturn');
    Route::get('zatca/logs', 'ZatcaController@logs');

});

// NEW FEATURE - SAFE ADDITION: Accounting V2 (isolated routes)
Route::middleware(['auth:api', 'Is_Active', 'request.safety'])->group(function () {
    Route::prefix('accounting/v2')->group(function () {
        // Dashboard
        Route::get('dashboard', 'AccountingV2\\DashboardController@summary');
        // Chart of Accounts
        Route::get('coa', 'AccountingV2\\ChartOfAccountsController@index');
        Route::post('coa', 'AccountingV2\\ChartOfAccountsController@store');
        Route::put('coa/{id}', 'AccountingV2\\ChartOfAccountsController@update');
        Route::delete('coa/{id}', 'AccountingV2\\ChartOfAccountsController@destroy');

        // Journal Entries
        Route::get('journal-entries', 'AccountingV2\\JournalEntriesController@index');
        Route::get('journal-entries/{id}', 'AccountingV2\\JournalEntriesController@show');
        // "Source" modal: the document an entry comes from.
        Route::get('journal-entries/{id}/source', 'AccountingV2\\JournalEntriesController@source');
        Route::post('journal-entries', 'AccountingV2\\JournalEntriesController@store');
        Route::post('journal-entries/{id}/post', 'AccountingV2\\JournalEntriesController@post');
        Route::put('journal-entries/{id}', 'AccountingV2\\JournalEntriesController@update');
        Route::patch('journal-entries/{id}', 'AccountingV2\\JournalEntriesController@update');
        Route::delete('journal-entries/{id}', 'AccountingV2\\JournalEntriesController@destroy');

        // Reports
        Route::get('reports/trial-balance', 'AccountingV2\\ReportsController@trialBalance');
        Route::get('reports/profit-loss', 'AccountingV2\\ReportsController@profitAndLoss');
        Route::get('reports/balance-sheet', 'AccountingV2\\ReportsController@balanceSheet');
        Route::get('reports/tax-summary', 'AccountingV2\\ReportsController@taxSummary');
    });
});

// Public minimal endpoints for customer display (no auth)
Route::post('pos/customer-display/broadcast', [CustomerDisplayController::class, 'broadcastCart']);
Route::get('pos/customer-display/last-cart', [CustomerDisplayController::class, 'lastCart']);
// Order Ready screen polling (no auth; token-guarded inside the controller)
Route::get('kitchen/ready-screen/data', [\App\Http\Controllers\KitchenOrderController::class, 'readyScreenData']);

// -------------------------------  Print & PDF ------------------------\\
// ------------------------------------------------------------------\\
// Previously registered here with NO middleware at all -- an unauthenticated
// request had no user to check company ownership against, so every
// controller-level `abort_unless($x->company_id === ...)` guard added during
// the 2026-09-21 company-boundary audit was unreachable for these 19 routes.
// Wrapped in the same auth stack the rest of the authenticated app uses so
// those guards actually apply. publicInvoiceView() (Sales) stays outside any
// group -- it's deliberately public, HMAC-signature-gated instead.
Route::middleware(['auth:api', 'Is_Active', 'request.safety', 'token.timeout'])->group(function () {
    Route::get('sale_pdf/{id}', 'SalesController@Sale_PDF');
    Route::get('sale_print_html/{id}', 'SalesController@Sale_PDF_Inline');
    Route::get('quote_pdf/{id}', 'QuotationsController@Quotation_pdf');
    Route::get('quote_print_html/{id}', 'QuotationsController@Quotation_PDF_Inline');
    Route::get('booking_pdf/{id}', 'BookingController@booking_pdf');
    Route::get('service_job_pdf/{id}', 'ServiceJobController@service_job_pdf');
    Route::get('service_quote_pdf/{id}', 'ServiceJobController@service_quote_pdf');
    Route::get('purchase_pdf/{id}', 'PurchasesController@Purchase_pdf');
    Route::get('purchase_print_html/{id}', 'PurchasesController@Purchase_PDF_Inline');
    Route::get('return_sale_pdf/{id}', 'SalesReturnController@Return_pdf');
    Route::get('return_purchase_pdf/{id}', 'PurchasesReturnController@Return_pdf');
    Route::get('payment_purchase_pdf/{id}', 'PaymentPurchasesController@Payment_purchase_pdf');
    Route::get('payment_return_sale_pdf/{id}', 'PaymentSaleReturnsController@payment_return');
    Route::get('payment_return_purchase_pdf/{id}', 'PaymentPurchaseReturnsController@payment_return');
    Route::get('payment_sale_pdf/{id}', 'PaymentSalesController@payment_sale');
    Route::get('sales_print_invoice/{id}', 'SalesController@Print_Invoice_POS');
    Route::post('direct_network_print/{id}', 'SalesController@Direct_Network_Print_POS');
    Route::get('transfer_pdf/{id}', 'TransferController@transfer_pdf');
    Route::get('adjustment_pdf/{id}', 'AdjustmentController@adjustment_pdf');
    Route::get('damage_pdf/{id}', 'DamageController@damage_pdf');
});

// Route::get('/available-modules', 'ModuleSettingsController@get_modules_enabled');

// ======================== RECRUIT ========================
Route::middleware(['auth:api', 'Is_Active'])->prefix('recruit')->group(function () {

    // Dashboard & Reports
    Route::get('dashboard', 'RecruitController@dashboard');
    Route::get('reports', 'RecruitController@reports');

    // Job Categories
    Route::get('categories', 'RecruitController@categories_index');
    Route::get('categories_all', 'RecruitController@categories_all');
    Route::post('categories', 'RecruitController@categories_store');
    Route::put('categories/{id}', 'RecruitController@categories_update');
    Route::delete('categories/{id}', 'RecruitController@categories_destroy');
    Route::post('categories/delete/by_selection', 'RecruitController@categories_delete_by_selection');

    // Jobs
    Route::get('jobs', 'RecruitController@jobs_index');
    Route::get('jobs_all', 'RecruitController@jobs_all');
    Route::post('jobs', 'RecruitController@jobs_store');
    Route::put('jobs/{id}', 'RecruitController@jobs_update');
    Route::delete('jobs/{id}', 'RecruitController@jobs_destroy');
    Route::post('jobs/delete/by_selection', 'RecruitController@jobs_delete_by_selection');

    // Candidates
    Route::get('candidates', 'RecruitController@candidates_index');
    Route::get('candidates_all', 'RecruitController@candidates_all');
    Route::post('candidates', 'RecruitController@candidates_store');
    Route::put('candidates/{id}', 'RecruitController@candidates_update');
    Route::delete('candidates/{id}', 'RecruitController@candidates_destroy');
    Route::post('candidates/delete/by_selection', 'RecruitController@candidates_delete_by_selection');

    // Applications
    Route::get('applications', 'RecruitController@applications_index');
    Route::get('applications_all', 'RecruitController@applications_all');
    Route::post('applications', 'RecruitController@applications_store');
    Route::put('applications/{id}', 'RecruitController@applications_update');
    Route::put('applications/{id}/stage', 'RecruitController@applications_update_stage');
    Route::delete('applications/{id}', 'RecruitController@applications_destroy');
    Route::post('applications/delete/by_selection', 'RecruitController@applications_delete_by_selection');

    // Interviews
    Route::get('interviews', 'RecruitController@interviews_index');
    Route::post('interviews', 'RecruitController@interviews_store');
    Route::put('interviews/{id}', 'RecruitController@interviews_update');
    Route::delete('interviews/{id}', 'RecruitController@interviews_destroy');
    Route::post('interviews/delete/by_selection', 'RecruitController@interviews_delete_by_selection');
});

// ======================== MEETING ========================
Route::middleware(['auth:api', 'Is_Active'])->prefix('meeting')->group(function () {

    // Dashboard, Calendar & Reports
    Route::get('dashboard', 'MeetingController@dashboard');
    Route::get('calendar', 'MeetingController@calendar');
    Route::get('reports', 'MeetingController@reports');

    // Meetings
    Route::get('meetings', 'MeetingController@meetings_index');
    Route::get('meetings_all', 'MeetingController@meetings_all');
    Route::get('meetings/{id}', 'MeetingController@meetings_show');
    Route::post('meetings', 'MeetingController@meetings_store');
    Route::put('meetings/{id}', 'MeetingController@meetings_update');
    Route::put('meetings/{id}/status', 'MeetingController@meetings_update_status');
    Route::delete('meetings/{id}', 'MeetingController@meetings_destroy');
    Route::post('meetings/delete/by_selection', 'MeetingController@meetings_delete_by_selection');

    // Invitations
    Route::post('meetings/{id}/invitations', 'MeetingController@meetings_send_invitations');

    // Attendance
    Route::post('meetings/{id}/attendance', 'MeetingController@attendance_update');

    // Notes / Minutes / Action items
    Route::post('notes', 'MeetingController@notes_store');
    Route::put('notes/{id}', 'MeetingController@notes_update');
    Route::delete('notes/{id}', 'MeetingController@notes_destroy');

    // Attachments
    Route::post('attachments', 'MeetingController@attachments_store');
    Route::delete('attachments/{id}', 'MeetingController@attachments_destroy');
});

// ======================== MARKETING ========================
Route::middleware(['auth:api', 'Is_Active'])->prefix('marketing')->group(function () {

    // Dashboard, Reports & Activity
    Route::get('dashboard', 'MarketingController@dashboard');
    Route::get('reports', 'MarketingController@reports');
    Route::get('activity_logs', 'MarketingController@activity_logs');

    // Campaigns
    Route::get('campaigns', 'MarketingController@campaigns_index');
    Route::get('campaigns/{id}', 'MarketingController@campaigns_show');
    Route::post('campaigns', 'MarketingController@campaigns_store');
    Route::post('campaigns/{id}', 'MarketingController@campaigns_update'); // POST for multipart (attachment) updates
    Route::put('campaigns/{id}', 'MarketingController@campaigns_update');
    Route::put('campaigns/{id}/status', 'MarketingController@campaigns_update_status');
    Route::post('campaigns/{id}/send', 'MarketingController@campaigns_send');
    Route::delete('campaigns/{id}', 'MarketingController@campaigns_destroy');
    Route::post('campaigns/delete/by_selection', 'MarketingController@campaigns_delete_by_selection');

    // Segments
    Route::get('segments', 'MarketingController@segments_index');
    Route::get('segments_all', 'MarketingController@segments_all');
    Route::post('segments', 'MarketingController@segments_store');
    Route::put('segments/{id}', 'MarketingController@segments_update');
    Route::delete('segments/{id}', 'MarketingController@segments_destroy');
    Route::post('segments/preview', 'MarketingController@segments_preview');

    // Templates
    Route::get('templates', 'MarketingController@templates_index');
    Route::get('templates_all', 'MarketingController@templates_all');
    Route::post('templates', 'MarketingController@templates_store');
    Route::put('templates/{id}', 'MarketingController@templates_update');
    Route::post('templates/{id}/duplicate', 'MarketingController@templates_duplicate');
    Route::delete('templates/{id}', 'MarketingController@templates_destroy');

    // Settings
    Route::get('settings', 'MarketingController@settings_show');
    Route::post('settings', 'MarketingController@settings_update');
});

// ======================== REAL ESTATE ========================
Route::middleware(['auth:api', 'Is_Active'])->prefix('realestate')->group(function () {

    // Dashboard
    Route::get('dashboard', 'RealEstateController@dashboard');

    // Properties
    Route::get('properties', 'RealEstateController@properties_index');
    Route::get('properties/{id}', 'RealEstateController@properties_show');
    Route::post('properties', 'RealEstateController@properties_store');
    Route::post('properties/{id}', 'RealEstateController@properties_update'); // POST for multipart (images) updates
    Route::put('properties/{id}', 'RealEstateController@properties_update');
    Route::delete('properties/{id}', 'RealEstateController@properties_destroy');
    Route::post('properties/delete/by_selection', 'RealEstateController@properties_delete_by_selection');

    // Categories
    Route::get('categories', 'RealEstateController@categories_index');
    Route::get('categories_all', 'RealEstateController@categories_all');
    Route::post('categories', 'RealEstateController@categories_store');
    Route::post('categories/{id}', 'RealEstateController@categories_update'); // POST for multipart (image) updates
    Route::put('categories/{id}', 'RealEstateController@categories_update');
    Route::delete('categories/{id}', 'RealEstateController@categories_destroy');

    // Inquiries
    Route::get('inquiries', 'RealEstateController@inquiries_index');
    Route::get('inquiries/{id}', 'RealEstateController@inquiries_show');
    Route::put('inquiries/{id}/status', 'RealEstateController@inquiries_update_status');
    Route::delete('inquiries/{id}', 'RealEstateController@inquiries_destroy');
    Route::post('inquiries/delete/by_selection', 'RealEstateController@inquiries_delete_by_selection');
});


// ---------------- Shopify webhooks (public) ----------------
// Deliberately outside the authenticated group: Shopify posts with no session
// and no CSRF token. The request proves itself with an HMAC signature over the
// raw body, verified in ShopifyWebhookController against the store's secret.
Route::post('shopify/webhook', 'ShopifyWebhookController@handle');

// Settings -> Network security (2026-10-16): allowed networks, approved computers,
// who is restricted -- permission network_security, acting company.
Route::middleware(['auth:api', 'Is_Active', 'request.safety', 'token.timeout'])->prefix('network_security')->group(function () {
    Route::get('/', [\App\Http\Controllers\NetworkSecurityController::class, 'show']);
    Route::put('/', [\App\Http\Controllers\NetworkSecurityController::class, 'update']);
    Route::put('users/{id}', [\App\Http\Controllers\NetworkSecurityController::class, 'userAccess']);
    Route::post('devices/{id}/approve', [\App\Http\Controllers\NetworkSecurityController::class, 'approve']);
    Route::delete('devices/{id}', [\App\Http\Controllers\NetworkSecurityController::class, 'remove']);
});

// Login security (2026-10-27): my own two-step verification (Profile), and Settings ->
// Login security for the acting company (permission login_security).
Route::middleware(['auth:api', 'Is_Active', 'request.safety', 'token.timeout'])->group(function () {
    $c = \App\Http\Controllers\LoginSecurityController::class;
    Route::get('my_2fa', [$c, 'my']);
    Route::post('my_2fa/email', [$c, 'myEmail']);
    Route::post('my_2fa/app/start', [$c, 'myAppStart']);
    Route::post('my_2fa/app/confirm', [$c, 'myAppConfirm'])->middleware('throttle:10,1');
    Route::post('my_2fa/app/disable', [$c, 'myAppDisable'])->middleware('throttle:10,1');
    Route::post('my_2fa/recovery', [$c, 'myRecovery'])->middleware('throttle:10,1');
    Route::post('my_2fa/forget-devices', [$c, 'myForgetDevices']);
    Route::get('login_security', [$c, 'show']);
    Route::put('login_security', [$c, 'update']);
    Route::post('login_security/unlock/{id}', [$c, 'unlock'])->whereNumber('id');
    Route::post('login_security/reset-app/{id}', [$c, 'resetApp'])->whereNumber('id');
});

// PayPal module (2026-10-19): the company's PayPal account (Settings -> PayPal,
// permission paypal_manage) and an invoice's "Pay now" link (Sales_view). The
// paypal/ prefix is switched off with the module (EnforceModuleFlags).
Route::middleware(['auth:api', 'Is_Active', 'request.safety', 'token.timeout'])->prefix('paypal')->group(function () {
    Route::get('settings', [\App\Http\Controllers\PayPalSettingsController::class, 'show']);
    Route::put('settings', [\App\Http\Controllers\PayPalSettingsController::class, 'update']);
    Route::post('settings/test', [\App\Http\Controllers\PayPalSettingsController::class, 'test']);
    Route::get('payments', [\App\Http\Controllers\PayPalSettingsController::class, 'payments']);
    Route::get('sales/{id}/link', [\App\Http\Controllers\PayPalSettingsController::class, 'saleLink'])->whereNumber('id');
});
