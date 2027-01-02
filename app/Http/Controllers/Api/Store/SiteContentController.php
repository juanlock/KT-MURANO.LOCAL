<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Services\SitePageEditor;
use App\Support\ModuleFlags;
use App\Support\SiteStructure;
use App\Support\WebsiteContent;
use Illuminate\Http\Request;

/**
 * Admin Website (2027-01-01): the company's own lists on its ready-made website (App\Support\WebsiteContent).
 * Permission website_content; always the acting company's site only.
 *
 *  GET  admin/website/content          -> {available, version, base_url, lists: [{key, pages, items}]}
 *  PUT  admin/website/content/{list}   {version, items} -> the same
 *  POST admin/website/content/upload   picture (image) -> {src}
 */
class SiteContentController extends Controller
{
    use ScopesToCompany;

    private function companyId(Request $request): int
    {
        $user = $request->user('api');
        $p = Permission::where('name', 'website_content')->first();
        abort_unless($user && $p && $user->hasRole($p->roles), 403, __('You do not have permission'));
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid <= 0 || $cid === 999, 422, __('Pick a company first'));
        abort_unless($user->type === 'SuperAdmin' || ModuleFlags::enabled($cid, 'website'), 403, __('You do not have permission'));

        return $cid;
    }

    public function index(Request $request)
    {
        return response()->json($this->payload($this->companyId($request)));
    }

    public function update(Request $request, string $list)
    {
        $cid = $this->companyId($request);
        $dir = SitePageEditor::dir($cid);
        abort_unless($dir && isset(WebsiteContent::LISTS[$list]) && isset(WebsiteContent::found($dir)[$list]), 404);
        $data = $request->validate([
            'version' => 'required|string|size:32',
            'items' => 'present|array|max:'.WebsiteContent::MAX_ITEMS,
            'items.*' => 'array',
        ]);
        abort_if($data['version'] !== WebsiteContent::version($dir), 409, __('Someone else changed this list. It was loaded again.'));
        WebsiteContent::save($dir, $list, $data['items']);

        return response()->json($this->payload($cid));
    }

    public function upload(Request $request)
    {
        $cid = $this->companyId($request);
        $request->validate(['image' => 'required|file|mimes:jpg,jpeg,png,webp,gif|max:8192']);

        return response()->json(['src' => SitePageEditor::storeUpload($cid, $request->file('image'))]);
    }

    /* Structure, appearance and contact form (App\Support\SiteStructure). */

    /** The company, when it has an imported website. */
    private function siteCompany(Request $request): int
    {
        $cid = $this->companyId($request);
        abort_unless(SitePageEditor::dir($cid), 404);

        return $cid;
    }

    public function structure(Request $request, string $file)
    {
        return response()->json(SiteStructure::load($this->siteCompany($request), $file));
    }

    public function changeStructure(Request $request, string $file)
    {
        $cid = $this->siteCompany($request);
        $d = $request->validate([
            'version' => 'required|string|size:32', 'action' => 'required|in:move,hide,show,delete,add',
            'id' => 'nullable|integer|min:0', 'to' => 'nullable|integer|min:0', 'type' => 'required_if:action,add|nullable|in:'.implode(',', SiteStructure::TYPES),
            'title' => 'nullable|string|max:200', 'text' => 'nullable|string|max:8000', 'image' => 'nullable|string|max:500',
            'button' => 'nullable|string|max:60', 'url' => 'nullable|string|max:500',
        ]);

        return response()->json(SiteStructure::change($cid, $file, $d['version'], $d['action'], $d));
    }

    public function addPage(Request $request)
    {
        $cid = $this->siteCompany($request);

        return response()->json(SiteStructure::addPage($cid, $request->validate(['title' => 'required|string|max:120'])['title']));
    }

    public function deletePage(Request $request, string $file)
    {
        SiteStructure::deletePage($this->siteCompany($request), $file);

        return response()->json(['success' => true]);
    }

    public function look(Request $request)
    {
        abort_unless($request->user('api')?->type === 'SuperAdmin', 403, __('You do not have permission'));

        return response()->json(SiteStructure::look($this->siteCompany($request)));
    }

    public function saveLook(Request $request)
    {
        abort_unless($request->user('api')?->type === 'SuperAdmin', 403, __('You do not have permission'));
        $cid = $this->siteCompany($request);
        $hex = ['nullable', 'regex:/^#[0-9a-f]{6}$/i'];

        return response()->json(SiteStructure::saveLook($cid, $request->validate(
            ['notice' => 'nullable|string|max:200', 'search' => 'required|boolean', 'color' => $hex, 'color_dark' => $hex])));
    }

    public function form(Request $request)
    {
        return response()->json(['form' => SiteStructure::formOut($this->siteCompany($request))]);
    }

    public function saveForm(Request $request)
    {
        $cid = $this->siteCompany($request);
        $d = $request->validate([
            'version' => 'required|string|size:32', 'fields' => 'required|array|max:40', 'fields.*' => 'array', 'settings' => 'required|array',
            'settings.submit_text' => 'required|string|max:60', 'settings.success_message' => 'required|string|max:1000',
            'settings.notify_emails' => 'present|array|max:10', 'settings.notify_emails.*' => 'email',
            'settings.confirm_email' => 'required|boolean', 'settings.primary_color' => ['required', 'regex:/^#[0-9a-f]{6}$/i'],
        ]);

        return response()->json(['form' => SiteStructure::saveForm($cid, $d['version'], $d['fields'], $d['settings'])]);
    }

    private function payload(int $cid): array
    {
        $dir = SitePageEditor::dir($cid);
        $found = $dir ? WebsiteContent::found($dir) : [];
        $items = $dir ? WebsiteContent::read($dir) : [];

        return [
            'mode' => \App\Models\StoreSetting::forCompany($cid)->front_page_mode ?: 'sections',
            'site_url' => \App\Support\WebsitePaths::url('', $cid),
            // The tabs follow the website's own template.
            'features' => $dir ? SiteStructure::features($dir) + ['menu' => \App\Services\FrontPageMenu::get($cid)['detected']] : null,
            'available' => (bool) $found,
            'version' => $dir ? WebsiteContent::version($dir) : null,
            'base_url' => $dir ? url(SitePageEditor::relDir($cid)).'/' : null,
            'lists' => array_map(fn ($k) => ['key' => $k, 'pages' => $found[$k], 'items' => array_values($items[$k] ?? [])], array_keys($found)),
        ];
    }
}
