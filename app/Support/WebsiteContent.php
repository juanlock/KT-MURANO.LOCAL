<?php

namespace App\Support;

use App\Services\SitePageEditor;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Website -> Site content (2027-01-01): the lists of a ready-made website that its company manages by itself (social
 * networks, leaders, services, activities...), with a form and no HTML. First case: Apra wants several Facebook pages.
 *
 * A page says where a list goes with <!--murano-list:social--> ... <!--/murano-list:social-->; an option may follow the
 * name ("activities:3" = the first 3, "social:links" = only the links). The items live in the site's own folder
 * (_content.json), so they travel with its files and its saved versions. Saving a list rewrites what is between its marks
 * in every page; everything else of the page stays as it was. The blocks use the template's own CSS classes.
 */
class WebsiteContent
{
    public const FILE = '_content.json';

    /** list => its fields: text | long | url | image | bool. The first one is required. */
    public const LISTS = [
        'social' => ['url' => 'url', 'title' => 'text', 'text' => 'long', 'embed' => 'bool'],
        'people' => ['name' => 'text', 'role' => 'text', 'text' => 'long', 'image' => 'image', 'url' => 'url'],
        'services' => ['title' => 'text', 'text' => 'long', 'url' => 'url'],
        'activities' => ['title' => 'text', 'date' => 'text', 'text' => 'long', 'image' => 'image', 'url' => 'url'],
        'areas' => ['area' => 'text', 'person' => 'text'],
    ];

    public const MAX_ITEMS = 60;

    private const NETWORKS = [
        'Facebook' => ['facebook.com', 'fb.com'], 'Instagram' => ['instagram.com'], 'X (Twitter)' => ['x.com', 'twitter.com'],
        'YouTube' => ['youtube.com', 'youtu.be'], 'TikTok' => ['tiktok.com'], 'WhatsApp' => ['whatsapp.com', 'wa.me'],
        'LinkedIn' => ['linkedin.com'], 'Threads' => ['threads.net', 'threads.com'], 'Telegram' => ['t.me', 'telegram.me'],
    ];

    private const MARK = '~(<!--murano-list:([a-z]+)(?::([a-z0-9]+))?-->)(.*?)(<!--/murano-list:\2-->)~s';

    /** The lists the site's pages have: [list => [page files]]. */
    public static function found(string $dir): array
    {
        $out = [];
        foreach (self::pages($dir) as $f) {
            preg_match_all(self::MARK, (string) file_get_contents($f), $m);
            foreach (array_unique($m[2]) as $k) {
                if (isset(self::LISTS[$k])) {
                    $out[$k][] = basename($f);
                }
            }
        }

        return array_merge(array_intersect_key(array_fill_keys(array_keys(self::LISTS), []), $out), $out);
    }

    /** All the items, by list. */
    public static function read(string $dir): array
    {
        $f = $dir.'/'.self::FILE;

        return is_file($f) ? (array) json_decode((string) file_get_contents($f), true) : [];
    }

    public static function version(string $dir): string
    {
        return md5(json_encode(self::read($dir)));
    }

    /** Save one list and put it in the pages. */
    public static function save(string $dir, string $list, array $items): void
    {
        $content = self::read($dir);
        $content[$list] = self::clean($list, $items);
        File::put($dir.'/'.self::FILE, json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), true);
        self::publish($dir);
    }

    /** Rewrite every marked block from the saved items; returns the pages changed. */
    public static function publish(string $dir): int
    {
        $content = self::read($dir);
        $n = 0;
        foreach (self::pages($dir, true) as $f) {
            $html = (string) file_get_contents($f);
            $new = preg_replace_callback(self::MARK, fn ($m) => isset(self::LISTS[$m[2]], $content[$m[2]])
                ? $m[1].self::render($m[2], $content[$m[2]], $m[3]).$m[5] : $m[0], $html);
            if (is_string($new) && $new !== $html) {
                File::put($f, $new, true);
                $n++;
            }
        }

        return $n;
    }

    /** Only the known fields, trimmed; links must be http(s) and pictures files of the site. */
    public static function clean(string $list, array $items): array
    {
        $fields = self::LISTS[$list];
        $out = [];
        foreach (array_values($items) as $n => $item) {
            $row = [];
            foreach ($fields as $key => $type) {
                $v = $item[$key] ?? null;
                if ($type === 'bool') {
                    $row[$key] = filter_var($v, FILTER_VALIDATE_BOOLEAN);
                    continue;
                }
                $v = mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $type === 'long' ? 1000 : ($type === 'text' ? 200 : 500));
                if ($type === 'url' && $v !== '') {
                    // A page of the site itself (noticias/x.html, historia.html#y) stays as it is.
                    $v = preg_match('~^[A-Za-z0-9_][A-Za-z0-9_/-]*\.html(#[\w-]+)?$~', $v) ? $v : self::link($v, $n);
                }
                $v = $type === 'image' ? self::picture($v, $n) : $v;
                $row[$key] = $v;
            }
            if ($row[array_key_first($fields)] === '') {
                self::fail($n, __('Fill in the required fields'));
            }
            $out[] = $row;
        }

        return $out;
    }

    /** A full http(s) address ("facebook.com/x" gets its https://); '' stays ''. */
    public static function link(string $v, int $n = 0): string
    {
        $v = $v === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $v) ? $v : 'https://'.ltrim($v, '/');
        if ($v !== '' && (! preg_match('~^https?://[^\s/]+\.[^\s/]+~i', $v) || ! filter_var($v, FILTER_VALIDATE_URL))) {
            self::fail($n, __('The link is not valid').': '.$v);
        }

        return $v;
    }

    /** A picture file of the site; '' stays ''. */
    public static function picture(string $v, int $n = 0): string
    {
        if ($v !== '' && (str_contains($v, '..') || ! preg_match('~^[A-Za-z0-9_][A-Za-z0-9_./-]*\.(jpe?g|png|webp|gif)$~i', $v))) {
            self::fail($n, __('The picture is not valid'));
        }

        return $v;
    }

    private static function fail(int $n, string $message): void
    {
        throw ValidationException::withMessages(['items' => '#'.($n + 1).' '.$message]);
    }

    /** The social network of a link, by its address (null = another website). */
    public static function network(string $url): ?string
    {
        $host = preg_replace('~^(www|m|web|es-la|es|chat|api)\.~', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
        foreach (self::NETWORKS as $name => $hosts) {
            if (in_array($host, $hosts, true)) {
                return $name;
            }
        }

        return null;
    }

    /** The frame that shows a page's posts: Facebook pages and Instagram profiles; null for the rest. */
    private static function embedUrl(string $url): ?string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path === '') {
            return null;
        }
        $network = self::network($url);
        if ($network === 'Facebook') {
            // One publication (a photo, post, video or reel), not a page: its own frame; the page's one came out empty.
            if (preg_match('~^(photo|photo\.php|permalink\.php|story\.php|watch|reel|share)(/|$)|/(posts|photos|videos|reels)/~', $path)) {
                return 'https://www.facebook.com/plugins/post.php?href='.rawurlencode($url).'&show_text=true&width=500';
            }
            return 'https://www.facebook.com/plugins/page.php?href='.rawurlencode($url).'&tabs=timeline&width=500&height=520&adapt_container_width=true';
        }

        return $network === 'Instagram' && preg_match('~^[A-Za-z0-9._]+$~', $path) ? 'https://www.instagram.com/'.$path.'/embed/' : null;
    }

    private static function render(string $list, array $items, string $option): string
    {
        if (ctype_digit($option)) {
            $items = array_slice($items, 0, (int) $option);
        }
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $long = fn ($v) => $v === '' ? '' : '<p>'.nl2br($e($v), false).'</p>';
        $link = fn ($i, $label) => ($i['url'] ?? '') === '' ? '' : '<p><a href="'.$e($i['url']).'">'.$label.'</a></p>';
        $photo = fn ($i, $alt) => ($i['image'] ?? '') === '' ? '' : '<img src="'.$e($i['image']).'" alt="'.$e($alt).'" loading="lazy">';
        $grid = fn ($cols, $cells) => $cells ? '<div class="g '.$cols.'" style="align-items:stretch">'.implode('', $cells).'</div>' : '';

        switch ($list) {
            case 'social':
                $name = fn ($i) => $i['title'] !== '' ? $i['title'] : (self::network($i['url']) ?? preg_replace('~^www\.~', '', (string) parse_url($i['url'], PHP_URL_HOST)));
                if ($option === 'links') {
                    return '<p>'.implode('<br>', array_map(fn ($i) => '<a href="'.$e($i['url']).'">'.$e($name($i)).'</a>', $items)).'</p>';
                }
                $frames = $cards = [];
                foreach ($items as $i) {
                    $net = self::network($i['url']);
                    $sub = $net && $net !== $name($i) ? '<p class="n">'.$net.'</p>' : '';
                    if (! empty($i['embed']) && ($src = self::embedUrl($i['url']))) {
                        $frames[] = '<div><h2>'.$e($name($i)).'</h2>'.$sub.$long($i['text']).'<iframe src="'.$e($src).'" title="'.$e($name($i)).'" loading="lazy"></iframe>'
                            .'<p style="margin-top:14px"><a class="btn" href="'.$e($i['url']).'">Abrir en '.$net.'</a></p></div>';
                    } else {
                        $cards[] = '<div class="t"><div><h3>'.$e($name($i)).'</h3>'.$sub.$long($i['text']).$link($i, 'Visitar').'</div></div>';
                    }
                }

                return ($frames ? '<section class="b"><div class="g g2" style="align-items:end">'.implode('', $frames).'</div></section>' : '')
                    .($cards ? '<section class="b claro"><h2>'.($frames ? 'Más canales' : 'Nuestros canales').'</h2>'.$grid('g2', $cards).'</section>' : '');
            case 'people':
                return $grid('g2', array_map(fn ($i) => '<div class="t">'.$photo($i, $i['name']).'<div><h3>'.$e($i['name']).'</h3><p>'.$e($i['role']).'</p>'.$long($i['text']).$link($i, 'Ver más').'</div></div>', $items));
            case 'services':
                return $grid('g3', array_map(fn ($i) => '<div class="t"><div><h3>'.$e($i['title']).'</h3>'.$long($i['text']).$link($i, 'Ver más').'</div></div>', $items));
            case 'activities':
                return $grid('g3', array_map(fn ($i) => '<article class="t">'.$photo($i, $i['title']).'<div><time>'.$e($i['date']).'</time><h3>'.$e($i['title']).'</h3>'.$long($i['text']).$link($i, 'Leer la nota').'</div></article>', $items));
            default: // areas
                return '<div class="s"><table><thead><tr><th>Área</th><th>Responsable</th></tr></thead><tbody>'
                    .implode('', array_map(fn ($i) => '<tr><td>'.$e($i['area']).'</td><td>'.$e($i['person']).'</td></tr>', $items)).'</tbody></table></div>';
        }
    }

    /**
     * Copies of "Partido político" made before its pages had lists (2027-01-01): put the marks where the fixed blocks
     * were, with the template's items. A page already marked, or edited in Website -> Pages, is left alone.
     *
     * @return array<string, string> page => done | marked | edited | different
     */
    public static function upgradePolitical(string $dir, ?int $companyId = null): array
    {
        $tpl = WebsiteTemplates::absPath('partido-politico').'/'.self::FILE;
        if (! is_file($tpl)) {
            return [];
        }
        $rules = [
            'redes.html' => [['<section class="b"><div class="g g2" style="align-items:start"><div><h2>Instagram</h2>', '</main>', 'social', '', true]],
            'dirigentes.html' => [
                ['<h2>Dirección nacional</h2>', '<p class="n"', 'people', '', false], ['<h2>Servicios a la comunidad</h2>', '<p class="n"', 'services', '', false],
                ['<h2>Actividades realizadas</h2>', '</section>', 'activities', '', false], ['<h2>Secretarías y comisiones</h2>', '</section>', 'areas', '', false],
            ],
            'index.html' => [['<h2>Noticias y actividades</h2>', '</section>', 'activities', ':3', false]],
        ];
        $report = [];
        foreach (self::pages($dir) as $f) {
            $page = basename($f);
            $html = (string) file_get_contents($f);
            if (str_contains($html, '<!--murano-list:')) {
                $report[$page] = 'marked';
                continue;
            }
            if ($companyId && SitePageEditor::isEdited($companyId, $page)) {
                $report[$page] = 'edited';
                continue;
            }
            $ok = true;
            foreach (array_merge($rules[$page] ?? [], [['<h3>Síguenos</h3>', '</div></div></footer>', 'social', ':links', false]]) as [$from, $to, $list, $option, $withStart]) {
                $a = strpos($html, $from);
                $b = $a === false ? false : strpos($html, $to, $a + strlen($from));
                if ($b === false) {
                    $ok = false;
                    break;
                }
                $a += $withStart ? 0 : strlen($from);
                $html = substr($html, 0, $a).'<!--murano-list:'.$list.$option.'--><!--/murano-list:'.$list.'-->'.substr($html, $b);
            }
            if ($ok) {
                File::put($f, $html, true);
            }
            $report[$page] = $ok ? 'done' : 'different';
        }
        if (in_array('done', $report, true)) {
            if (! is_file($dir.'/'.self::FILE)) {
                copy($tpl, $dir.'/'.self::FILE);
            }
            self::publish($dir);
        }

        return $report;
    }

    /**
     * "Partido político" (2027-01-01): its menu becomes a real list, which is what the Menu editor (FrontPageMenu) reads.
     * display:contents keeps it looking the same. Safe to run twice; returns the pages changed.
     */
    public static function upgradeMenu(string $dir): int
    {
        $n = 0;
        foreach (self::pages($dir, true) as $f) {
            $html = (string) file_get_contents($f);
            $new = preg_replace_callback('~<nav>((?:<a\b[^>]*>[^<]*</a>)+)</nav>~', fn ($m) => '<nav><ul>'.preg_replace('~<a\b.*?</a>~', '<li>$0</li>',
                preg_replace('~\sclass="?on"?\s+aria-current="?page"?~', ' aria-current="page"', $m[1])).'</ul></nav>', $html);
            if (is_string($new) && $new !== $html) {
                File::put($f, $new, true);
                $n++;
            }
        }
        $css = is_file($dir.'/style.css') ? (string) file_get_contents($dir.'/style.css') : '';
        if (str_contains($css, 'nav a.on{') && ! str_contains($css, 'nav ul')) {
            File::put($dir.'/style.css', str_replace('nav a.on{', 'nav ul,nav li{display:contents}nav a[aria-current]{', $css), true);
            $v = substr(md5_file($dir.'/style.css'), 0, 8);
            foreach (self::pages($dir, true) as $f) {
                $html = (string) file_get_contents($f);
                File::put($f, preg_replace('~(href="(?:\.\./)?style\.css)(?:\?v=\w+)?"~', '$1?v='.$v.'"', $html), true);
            }
        }

        return $n;
    }

    /** @return string[] */
    private static function pages(string $dir, bool $deep = false): array
    {
        return array_merge(glob($dir.'/*.html') ?: [], $deep ? (glob($dir.'/noticias/*.html') ?: []) : []);
    }
}
