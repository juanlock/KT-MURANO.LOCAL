<?php

namespace App\Support;

use App\Services\SitePageEditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin Website -> Structure / Contact form / Appearance (2027-01-01), for an imported website.
 *
 *  - Blocks: the direct children of the page's <main> (a murano-list with its marks is one block). They are moved, hidden
 *    (kept whole in a <template>, so nothing of it runs or shows) or added; only an added one can be deleted, so the
 *    website's own information is never lost here. The page's first version is kept (SitePageEditor::restore).
 *  - Pages: a new one takes the front page's header, menu and footer; only a page made here can be deleted.
 *  - Appearance: the notice on top, the search engines' noindex and the colours (:root variables of style.css).
 */
class SiteStructure
{
    public const TYPES = ['text', 'photo', 'button', 'form'];

    private const ADDED = 'data-murano-added';
    private const PAGE_MARK = '<meta name="murano-page" content="1">';
    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];

    /** ['before', 'blocks' => string[], 'after'] or null when the page has no single <main> that can be split. */
    private static function split(string $html): ?array
    {
        if (preg_match_all('~<main\b[^>]*>~i', $html, $o, PREG_OFFSET_CAPTURE) !== 1 || ($end = stripos($html, '</main>')) === false) {
            return null;
        }
        $start = $o[0][0][1] + strlen($o[0][0][0]);
        if ($end < $start) {
            return null;
        }
        $main = substr($html, $start, $end - $start);
        preg_match_all('~<!--.*?-->|<(script|style|noscript|textarea|template)\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?</\1\s*>|<[/a-zA-Z](?:"[^"]*"|\'[^\']*\'|[^\'">])*>|[^<]+|<~si', $main, $m);
        $blocks = [];
        $cur = '';
        $stack = [];
        foreach ($m[0] as $raw) {
            $cur .= $raw;
            $closed = false;
            if (str_starts_with($raw, '<!--')) {
                if (preg_match('~^<!--murano-list:[a-z0-9:]+-->$~', $raw)) {
                    $stack[] = '!list';
                } elseif (preg_match('~^<!--/murano-list:[a-z]+-->$~', $raw)) {
                    $stack = array_slice($stack, 0, (int) array_search('!list', $stack, true));
                    $closed = true;
                }
            } elseif (preg_match('~^<(script|style|noscript|textarea|template)\b~i', $raw)) {
                $closed = true;
            } elseif (preg_match('~^<(/?)([a-zA-Z][a-zA-Z0-9-]*)~', $raw, $t)) {
                $name = strtolower($t[2]);
                if ($t[1] === '/') {
                    $pos = array_keys($stack, $name, true);
                    if ($pos) {
                        $stack = array_slice($stack, 0, end($pos));
                        $closed = true;
                    }
                } elseif (in_array($name, self::VOID, true) || str_ends_with($raw, '/>')) {
                    $closed = true;
                } else {
                    $stack[] = $name;
                }
            }
            if ($closed && ! $stack) {
                $blocks[] = $cur;
                $cur = '';
            }
        }
        if ($stack) {
            return null; // something is not closed: moving pieces would break the page
        }
        if (trim($cur) !== '' || ! $blocks) {
            $blocks[] = $cur;
        } else {
            $blocks[count($blocks) - 1] .= $cur;
        }

        return ['before' => substr($html, 0, $start), 'blocks' => $blocks, 'after' => substr($html, $end)];
    }

    /** What this website allows, by its template: Admin Website shows only these tabs (user, 2027-01-01). */
    public static function features(string $dir): array
    {
        $out = ['structure' => false, 'form' => false];
        foreach (glob($dir.'/*.html') ?: [] as $f) {
            $html = (string) file_get_contents($f);
            $out['form'] = $out['form'] || str_contains($html, 'data-murano-form="');
            $out['structure'] = $out['structure'] || self::split($html) !== null;
            if ($out['form'] && $out['structure']) {
                break;
            }
        }

        return $out;
    }

    public static function load(int $companyId, string $file): array
    {
        $abs = SitePageEditor::path($companyId, $file);
        $html = (string) file_get_contents($abs);
        $p = self::split($html);

        return [
            'file' => $file,
            'url' => url(SitePageEditor::relDir($companyId)).'/'.$file,
            'version' => md5($html),
            'edited' => SitePageEditor::isEdited($companyId, $file),
            'removable' => str_contains($html, self::PAGE_MARK),
            'available' => $p !== null,
            'blocks' => $p ? array_values(array_filter(array_map(fn ($b, $i) => self::info($b, $i), $p['blocks'], array_keys($p['blocks'])))) : [],
        ];
    }

    private static function info(string $b, int $i): ?array
    {
        if (trim(preg_replace('~<!--.*?-->~s', '', $b)) === '' && ! str_contains($b, '<!--murano-list:')) {
            return null;
        }
        $plain = fn ($h) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', preg_replace('~<(script|style)\b.*?</\1\s*>~is', '', $h))), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $title = preg_match('~<h[1-3]\b[^>]*>(.*?)</h[1-3]>~is', $b, $m) ? $plain($m[1]) : '';
        preg_match('~<!--murano-list:([a-z]+)~', $b, $l);

        return [
            'id' => $i,
            'title' => Str::limit($title, 90),
            'text' => Str::limit($title !== '' ? Str::after($plain($b), $title) : $plain($b), 140),
            'list' => $l[1] ?? null,
            'form' => str_contains($b, 'data-murano-form='),
            'hidden' => (bool) preg_match('~^\s*<template data-murano-hidden>~', $b),
            'added' => str_contains($b, self::ADDED),
        ];
    }

    /** One change in a page: move (to) | show | hide | delete | add (type, title, text, image, button, url, to). */
    public static function change(int $companyId, string $file, string $version, string $action, array $d): array
    {
        $abs = SitePageEditor::path($companyId, $file);
        $html = (string) file_get_contents($abs);
        abort_if(md5($html) !== $version, 409, __('This page changed since you opened it. It was loaded again.'));
        $p = self::split($html);
        abort_unless($p, 422, __('The sections of this page cannot be managed here.'));
        $blocks = $p['blocks'];
        $id = (int) ($d['id'] ?? -1);
        $to = max(0, min(count($blocks), (int) ($d['to'] ?? count($blocks))));
        if ($action === 'add') {
            array_splice($blocks, $to, 0, [self::newBlock($companyId, $d)]);
        } else {
            abort_unless(isset($blocks[$id]), 404);
            $b = $blocks[$id];
            switch ($action) {
                case 'move':
                    array_splice($blocks, $id, 1);
                    array_splice($blocks, min($to, count($blocks)), 0, [$b]);
                    break;
                case 'hide':
                    // A nested <template> would close the wrapper early.
                    abort_if(stripos($b, '<template') !== false, 422, __('The sections of this page cannot be managed here.'));
                    $blocks[$id] = '<template data-murano-hidden>'.$b.'</template>';
                    break;
                case 'show':
                    $blocks[$id] = preg_replace('~^\s*<template data-murano-hidden>(.*)</template>~s', '$1', $b);
                    break;
                case 'delete':
                    abort_unless(str_contains($b, self::ADDED), 422, __('This section came with the website: hide it instead.'));
                    array_splice($blocks, $id, 1);
                    break;
                default:
                    abort(404);
            }
        }
        $new = $p['before'].implode('', $blocks).$p['after'];
        if (str_contains($new, 'data-murano-form=') && ! str_contains($new, 'murano-forms.js')) {
            $script = '<script src="'.htmlspecialchars(rtrim(PublicUrl::base($companyId), '/').'/embed/murano-forms.js', ENT_QUOTES).'" async></script>';
            $at = strripos($new, '</body>');
            $new = $at === false ? $new.$script : substr_replace($new, $script."\n", $at, 0);
        }
        SitePageEditor::keep($companyId, $file);
        File::put($abs, $new, true);
        WebsiteContent::publish(dirname($abs)); // a list shown again has today's items

        return self::load($companyId, $file);
    }

    private static function newBlock(int $companyId, array $d): string
    {
        $e = fn ($k, $max) => htmlspecialchars(mb_substr(trim((string) ($d[$k] ?? '')), 0, $max), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = $e('title', 200);
        $text = implode('', array_map(fn ($p) => '<p>'.nl2br(trim($p), false).'</p>', array_filter(preg_split('/\R{2,}/', $e('text', 8000)), 'trim')));
        $head = ($title !== '' ? "<h2>{$title}</h2>" : '').$text;
        $type = (string) ($d['type'] ?? '');
        if ($title === '') {
            throw ValidationException::withMessages(['title' => __('Fill in the required fields')]);
        }
        $open = '<section class="b'.($type === 'button' ? ' rojo' : ($type === 'form' ? ' claro' : '')).'" '.self::ADDED.'="'.$type.'">';
        $style = 'style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:28px;align-items:center"';
        switch ($type) {
            case 'text':
                return $open.$head."</section>\n";
            case 'photo':
                $src = WebsiteContent::picture((string) ($d['image'] ?? ''));
                if ($src === '') {
                    throw ValidationException::withMessages(['image' => __('The picture is not valid')]);
                }

                return $open."<div {$style}><div>{$head}</div><img src=\"{$src}\" alt=\"{$title}\" loading=\"lazy\" style=\"max-width:100%;border-radius:6px\"></div></section>\n";
            case 'button':
                $url = trim((string) ($d['url'] ?? ''));
                // A page of the site, or a full address.
                if (! preg_match('~^[a-z0-9][a-z0-9_-]*\.html(#[\w-]+)?$~i', $url)) {
                    $url = WebsiteContent::link($url);
                }
                if ($url === '' || $e('button', 60) === '') {
                    throw ValidationException::withMessages(['url' => __('Fill in the required fields')]);
                }

                return $open.$head.'<p><a class="btn" href="'.htmlspecialchars($url, ENT_QUOTES).'">'.$e('button', 60)."</a></p></section>\n";
            case 'form':
                return $open."<div {$style}><div>{$head}</div>".'<div class="murano-contact-form" data-murano-form="'.WebsiteTemplateForms::ensureForm($companyId)->public_key.'" style="width:100%"></div></div></section>'."\n";
        }
        abort(404);
    }

    /* ------------------------------------------------------------ pages */

    public static function addPage(int $companyId, string $title): array
    {
        $title = trim(strip_tags($title));
        $slug = Str::limit(Str::slug($title), 60, '');
        if ($slug === '') {
            throw ValidationException::withMessages(['title' => __('Fill in the required fields')]);
        }
        $dir = SitePageEditor::dir($companyId);
        $p = self::split((string) file_get_contents(SitePageEditor::path($companyId, 'index.html')));
        abort_unless($p, 422, __('The sections of this page cannot be managed here.'));
        if (is_file("{$dir}/{$slug}.html")) {
            throw ValidationException::withMessages(['title' => __('There is already a page with that name')]);
        }
        $e = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $top = preg_replace_callback('~(<title[^>]*>)(.*?)(</title>)~is', fn ($m) => $m[1].$e.' | '.$m[2].$m[3], $p['before'], 1);
        $top = preg_replace('~<meta name="description"[^>]*>~i', '', $top);
        $top = preg_replace('~(\s+class="?on"?)?\s+aria-current="?page"?~i', '', $top); // the menu's "you are here"
        $top = preg_replace('~</head>~i', self::PAGE_MARK.'</head>', $top, 1);
        File::put("{$dir}/{$slug}.html", $top."\n<section class=\"b rojo\"><h1>{$e}</h1></section>\n".$p['after'], true);

        return self::load($companyId, "{$slug}.html");
    }

    public static function deletePage(int $companyId, string $file): void
    {
        $abs = SitePageEditor::path($companyId, $file);
        abort_unless(str_contains((string) file_get_contents($abs), self::PAGE_MARK), 422, __('This page came with the website and cannot be deleted here.'));
        $bin = storage_path("app/site-deleted/company_{$companyId}");
        File::ensureDirectoryExists($bin);
        File::move($abs, $bin.'/'.date('Ymd-His').'-'.basename($abs));
        SitePageEditor::forgetOriginal($companyId, $file);
    }

    /* ------------------------------------------------------- appearance */

    private const NOTICE = '~<p class="aviso">(.*?)</p>\n?~s';
    private const NOINDEX = '~<meta name="robots" content="noindex[^"]*">~i';

    public static function look(int $companyId): array
    {
        $dir = SitePageEditor::dir($companyId);
        $html = (string) @file_get_contents($dir.'/index.html');
        $css = (string) @file_get_contents($dir.'/style.css');
        $color = fn ($v) => preg_match('~--'.$v.':\s*(#[0-9a-f]{6})\b~i', $css, $m) ? strtolower($m[1]) : null;

        return [
            'notice' => preg_match(self::NOTICE, $html, $m) ? html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
            'search' => ! preg_match(self::NOINDEX, $html),
            'color' => $color('rojo'),
            'color_dark' => $color('oscuro'),
        ];
    }

    public static function saveLook(int $companyId, array $d): array
    {
        $dir = SitePageEditor::dir($companyId);
        $css = $dir.'/style.css';
        if (is_file($css)) {
            $old = $new = (string) file_get_contents($css);
            foreach (['color' => 'rojo', 'color_dark' => 'oscuro'] as $k => $v) {
                if (! empty($d[$k])) {
                    $new = preg_replace('~(--'.$v.':\s*)#[0-9a-f]{6}\b~i', '${1}'.$d[$k], $new, 1);
                }
            }
            if ($new !== $old) {
                File::put($css, $new, true);
            }
        }
        $v = is_file($css) ? substr(md5_file($css), 0, 8) : '';
        $notice = trim((string) ($d['notice'] ?? ''));
        $notice = $notice === '' ? '' : '<p class="aviso">'.htmlspecialchars($notice, ENT_QUOTES, 'UTF-8')."</p>\n";
        // The kept first versions too: "Restore" must not bring the old notice back.
        $files = array_merge(glob($dir.'/*.html') ?: [], glob($dir.'/noticias/*.html') ?: [], glob(dirname(SitePageEditor::originalFile($companyId, 'x')).'/*.html') ?: []);
        foreach ($files as $f) {
            $html = $new = (string) file_get_contents($f);
            $new = preg_replace(self::NOTICE, '', $new);
            $new = preg_replace(self::NOINDEX, '', $new);
            if ($notice !== '') {
                $new = preg_replace_callback('~<body\b[^>]*>\n?~i', fn ($m) => rtrim($m[0])."\n".$notice, $new, 1);
            }
            if (empty($d['search'])) {
                $new = preg_replace('~</title>~i', '</title><meta name="robots" content="noindex">', $new, 1);
            }
            if ($v !== '') { // a new address, so browsers and the CDN take the new colours
                $new = preg_replace('~(href="(?:\.\./)?style\.css)(?:\?v=\w+)?"~', '$1?v='.$v.'"', $new);
            }
            if (is_string($new) && $new !== $html) {
                File::put($f, $new, true);
            }
        }

        return self::look($companyId);
    }

    /* ----------------------------------------------------- contact form */

    /** The company's own form that its website shows, or null. */
    public static function form(int $companyId): ?object
    {
        $keys = [];
        foreach (glob(SitePageEditor::dir($companyId).'/*.html') ?: [] as $f) {
            if (preg_match_all('~data-murano-form="([A-Za-z0-9_-]+)"~', (string) file_get_contents($f), $m)) {
                foreach ($m[1] as $k) {
                    $keys[$k][] = basename($f);
                }
            }
        }
        $form = $keys ? DB::table('forms')->where('company_id', $companyId)->whereNull('deleted_at')->whereIn('public_key', array_keys($keys))->orderBy('id')->first() : null;
        if ($form) {
            $form->pages = array_values(array_unique($keys[$form->public_key]));
        }

        return $form;
    }

    public static function formOut(int $companyId): ?array
    {
        if (! $f = self::form($companyId)) {
            return null;
        }
        $s = FormSchema::settings(json_decode((string) $f->settings, true));

        return ['id' => $f->id, 'name' => $f->name, 'pages' => $f->pages, 'version' => md5($f->fields.$f->settings),
            'fields' => json_decode((string) $f->fields, true) ?: [],
            'settings' => array_intersect_key($s, array_flip(self::FORM_SETTINGS))];
    }

    private const FORM_SETTINGS = ['submit_text', 'success_message', 'notify_emails', 'confirm_email', 'primary_color'];

    public static function saveForm(int $companyId, string $version, array $fields, array $settings): array
    {
        $f = self::form($companyId);
        abort_unless($f, 404);
        abort_if(md5($f->fields.$f->settings) !== $version, 409, __('Someone else changed this list. It was loaded again.'));
        // What this screen doesn't show of a field (placeholder, limits...) stays as it was.
        $old = collect(json_decode((string) $f->fields, true) ?: [])->keyBy('key');
        $fields = FormSchema::fields(array_map(fn ($x) => (array) $x + (array) $old->get($x['key'] ?? '', []), $fields));
        $inputs = FormSchema::inputs($fields);
        foreach ($inputs as $x) {
            if ($x['label'] === '' || (in_array($x['type'], ['select', 'radio', 'checkbox'], true) && ! $x['options'])) {
                throw ValidationException::withMessages(['fields' => __('Fill in the required fields')]);
            }
        }
        if (! $inputs) {
            throw ValidationException::withMessages(['fields' => __('Fill in the required fields')]);
        }
        $s = array_merge(FormSchema::settings(json_decode((string) $f->settings, true)), array_intersect_key($settings, array_flip(self::FORM_SETTINGS)));
        $emails = array_column(array_filter($inputs, fn ($x) => $x['type'] === 'email'), 'key');
        foreach (['reply_to_field', 'confirm_field'] as $k) {
            if (! in_array($s[$k], $emails, true)) {
                $s[$k] = $emails[0] ?? '';
            }
        }
        $s['confirm_email'] = $s['confirm_email'] && $s['confirm_field'] !== '';
        DB::table('forms')->where('id', $f->id)->update(['fields' => json_encode($fields), 'settings' => json_encode(FormSchema::settings($s)), 'updated_at' => now()]);

        return self::formOut($companyId);
    }
}
