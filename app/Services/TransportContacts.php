<?php

namespace App\Services;

use App\Support\FormSchema;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Contáctenos board (user, 2026-12-04): the website's contact form(s) of a company (forms with settings.kind = contact) --
 * what people ask most (the topic they picked and what their message asks for), how many are still waiting, how fast they
 * are attended, which got the automatic reply of their topic, and each message for the live cards / table.
 * from / to null = the whole history.
 */
class TransportContacts
{
    /**
     * What the message asks for, by its words (several topics hide inside "Otro" / "Comprar pasaje"). First match wins:
     * the unmistakable requests first (a ticket that did not arrive, cancel, change, a failed payment), then the loose words
     * ("boleto", "correo" alone), then prices / schedules, and "comprar" last.
     */
    private const ASKS = [
        // Offers / follow-ups that are not customers (SEO, catalogs, "I wrote to you a few days ago").
        ['spam', '/\b(offer|catalog|seo|marketing|backlink|follow-up|i wrote to you|partnership|promote your)\b/u'],
        ['ticket', '/no (me )?(lleg|aparec|envi)|copia|comprobante|reenv|confirm/u'],
        ['refund', '/devoluc|devolver|reembols|anul|cancel/u'],
        ['change', '/cambi|reprogram|postergar|modific|otra fecha|traslad|nombre del pasajero/u'],
        ['payment', '/tarjeta|yape|plin|cvv|visa|mastercard|no (me )?(acepta|deja|pasa)|cobr|debit|rechaz|pagar|pago/u'],
        ['lost', '/olvid|perd[ií]|extravi/u'],
        ['parcel', '/encomienda|paquete|env[ií]o|enviar/u'],
        ['ticket', '/boleto|correo|factura|ticket/u'],
        ['price', '/precio|cu[aá]nto|costo|cuesta|tarifa|promoc|descuento/u'],
        ['schedule', '/horario|a qu[eé] hora|hora de salida|salidas|sale el|salen|itinerario/u'],
        // A route and a date with no other words is someone wanting to travel.
        ['buy', '/compr|reserv|pasaje|passj|asiento|viajar|separar|lima|chiclayo|chep[eé]n|trujillo|pacasmayo|guadalupe/u'],
    ];

    /** The company's contact forms: [id => settings]. */
    public static function forms(int $cid): array
    {
        $out = [];
        foreach (DB::table('forms')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'name', 'settings']) as $f) {
            $s = FormSchema::settings(json_decode((string) $f->settings, true));
            if ($s['kind'] === 'contact') {
                $out[$f->id] = ['name' => $f->name, 's' => $s];
            }
        }

        return $out;
    }

    public static function ask(string $text): string
    {
        $t = mb_strtolower($text);
        foreach (self::ASKS as [$k, $re]) {
            if (preg_match($re, $t)) {
                return $k;
            }
        }

        return 'other';
    }

    public static function compute(int $cid, ?string $from, ?string $to): array
    {
        $forms = self::forms($cid);
        $base = ['has_form' => (bool) $forms, 'forms' => array_map(fn ($id, $f) => ['id' => $id, 'name' => $f['name']], array_keys($forms), $forms),
            'from' => $from, 'to' => $to, 'total' => 0];
        if (! $forms) {
            return $base;
        }
        $q = fn () => DB::table('form_submissions')->whereIn('form_id', array_keys($forms))->whereNull('deleted_at')
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'draft'));
        $rows = $q()->when($from, fn ($w) => $w->whereDate('created_at', '>=', $from))->when($to, fn ($w) => $w->whereDate('created_at', '<=', $to))
            ->orderByDesc('created_at')->get(['id', 'form_id', 'number', 'data', 'is_read', 'attended_at', 'auto_reply_at', 'is_spam', 'created_at']);
        $first = $rows->min('created_at');
        $from = $from ?: ($first ? substr((string) $first, 0, 10) : now()->toDateString());
        $to = $to ?: now()->toDateString();
        // The same number of days just before, to say whether more or fewer people write.
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $previous = $base['from'] ? $q()->whereDate('created_at', '>=', Carbon::parse($from)->subDays($days)->toDateString())
            ->whereDate('created_at', '<', $from)->count() : null;

        $list = [];
        $topics = [];
        $asks = [];
        $hours = [];
        foreach ($rows as $r) {
            $s = $forms[$r->form_id]['s'];
            $d = json_decode((string) $r->data, true) ?: [];
            $topic = $s['topic_field'] ? trim((string) ($d[$s['topic_field']] ?? '')) : '';
            $text = trim((string) ($d['message'] ?? $d['mensaje'] ?? collect($d)->first(fn ($v, $k) => is_string($v) && mb_strlen($v) > 15 && ! str_starts_with((string) $k, '_') && ! filter_var($v, FILTER_VALIDATE_EMAIL)) ?? ''));
            $ask = $r->is_spam ? 'spam' : self::ask($text); // marked spam by hand wins
            $h = $r->attended_at ? round(Carbon::parse($r->created_at)->diffInMinutes(Carbon::parse($r->attended_at)) / 60, 1) : null;
            if ($h !== null) {
                $hours[] = $h;
            }
            $topics[$topic] ??= ['n' => 0, 'attended' => 0];
            $topics[$topic]['n']++;
            $topics[$topic]['attended'] += $r->attended_at ? 1 : 0;
            $asks[$ask] = ($asks[$ask] ?? 0) + 1;
            $list[] = ['id' => $r->id, 'form_id' => $r->form_id, 'ref' => $s['number_prefix'].$r->number, 'at' => (string) $r->created_at,
                'name' => trim((string) ($d['full_name'] ?? $d['name'] ?? $d['nombre'] ?? '')), 'phone' => trim((string) ($d['telephone'] ?? $d['phone'] ?? $d['telefono'] ?? '')),
                'topic' => $topic, 'ask' => $ask, 'text' => mb_substr(preg_replace('/\s+/', ' ', $text), 0, 400),
                'read' => (bool) $r->is_read, 'attended' => (bool) $r->attended_at, 'hours' => $h, 'auto' => (bool) $r->auto_reply_at];
        }

        // Each topic with its automatic reply's state (active = sent by itself, draft = suggested, not sent).
        $replies = [];
        foreach ($forms as $id => $f) {
            foreach ($f['s']['topic_replies'] as $t => $rep) {
                $replies[$t] = ['form_id' => $id, 'active' => ($replies[$t]['active'] ?? false) || $rep['active']];
            }
        }
        foreach (array_keys($replies) as $t) {
            $topics[$t] ??= ['n' => 0, 'attended' => 0];
        }
        uasort($topics, fn ($a, $b) => $b['n'] <=> $a['n']);
        arsort($asks);
        sort($hours);
        $median = $hours ? $hours[intdiv(count($hours), 2)] : null;

        // Trend: by day up to 45 days, by week up to ~10 months, else by month.
        $unit = $days <= 45 ? 'day' : ($days <= 300 ? 'week' : 'month');
        $key = fn ($at) => match ($unit) {
            'day' => substr($at, 0, 10),
            'week' => Carbon::parse($at)->startOfWeek()->toDateString(),
            default => substr($at, 0, 7).'-01',
        };
        $points = [];
        for ($c = Carbon::parse($key($from)); $c->lte(Carbon::parse($to)) && count($points) < 400; $unit === 'day' ? $c->addDay() : ($unit === 'week' ? $c->addWeek() : $c->addMonth())) {
            $points[$c->toDateString()] = ['date' => $c->toDateString(), 'n' => 0, 'attended' => 0];
        }
        foreach ($list as $m) {
            $k = $key($m['at']);
            if (isset($points[$k])) {
                $points[$k]['n']++;
                $points[$k]['attended'] += $m['attended'] ? 1 : 0;
            }
        }

        return array_merge($base, [
            'from' => $from, 'to' => $to, 'total' => count($list), 'previous' => $previous,
            'unread' => count(array_filter($list, fn ($m) => ! $m['read'])),
            'attended' => count(array_filter($list, fn ($m) => $m['attended'])),
            'auto' => count(array_filter($list, fn ($m) => $m['auto'])),
            'median_hours' => $median,
            'topics' => array_map(fn ($t, $v) => ['name' => (string) $t, 'n' => $v['n'], 'attended' => $v['attended'],
                'reply' => isset($replies[$t]) ? ($replies[$t]['active'] ? 'active' : 'draft') : null, 'form_id' => $replies[$t]['form_id'] ?? null], array_keys($topics), $topics),
            'asks' => array_map(fn ($k, $n) => ['key' => $k, 'n' => $n], array_keys($asks), $asks),
            'replies_active' => count(array_filter($replies, fn ($r) => $r['active'])), 'replies_total' => count($replies),
            'trend' => ['unit' => $unit, 'points' => array_values($points)],
            'list' => $list,
        ]);
    }
}
