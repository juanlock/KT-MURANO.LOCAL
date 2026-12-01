<?php
/*
 * Jarvis's answers of a day, without the noise (user, 2026-12-01: "abre otra ventana visual code.. y ahí pon todas las
 * respuestas / reportes que me diste sin el ruido"): every kt_logs row of the day -- the request and the closing message
 * word for word (`done`) -- into KT-TOOLS/Respuestas/respuestas-YYYY-MM-DD.md, newest first. Rewritten after every
 * request; VS Code reloads the open file (Markdown preview: Ctrl+Shift+V). Reads production's kt_logs (local as fallback).
 *
 *   php artisan tinker --execute="$answersDate = '2026-12-01'; require '<repo>\database\scripts\protocol_answers_file.php';"
 */
$answersDate ??= now()->toDateString();
try {
    require __DIR__.'/protocol_prod_conn.php';
    $db = Illuminate\Support\Facades\DB::connection('prod');
    $db->getPdo();
} catch (Throwable $e) {
    $db = Illuminate\Support\Facades\DB::connection();
}
$rows = $db->table('kt_logs')->whereDate('log_date', $answersDate)->orderByDesc('id')
    ->get(['id', 'location', 'category', 'summary', 'request_user', 'done', 'created_at']);
$md = '# Respuestas de Jarvis — '.Carbon\Carbon::parse($answersDate)->format('d-m-Y')."\n\n"
    .'_'.count($rows).' pedidos · la más nueva arriba · actualizado '.now()->format('h:i A')."_\n\n";
foreach ($rows as $r) {
    $hora = Carbon\Carbon::parse($r->created_at)->format('h:i A');
    $pedido = trim(preg_replace('/\s+/', ' ', (string) $r->request_user));
    $md .= "---\n\n## #{$r->id} · {$hora} · {$r->location}\n\n"
        .'> **Pediste:** '.mb_substr($pedido, 0, 600).(mb_strlen($pedido) > 600 ? '…' : '')."\n\n"
        .trim((string) $r->done)."\n\n";
}
$dir = base_path('KT-TOOLS/Respuestas');
if (! is_dir($dir)) {
    mkdir($dir, 0775, true);
}
$file = $dir.DIRECTORY_SEPARATOR.'respuestas-'.$answersDate.'.md';
file_put_contents($file, $md);
// The same answers as a simple page, like the chat (user, 2026-12-01: "algo simple como ver esos reportes así, uno debajo
// del otro"): dark, one answer under the other, newest first, reloads itself every 15 s. Open it in the browser.
$body = '';
foreach ($rows as $r) {
    $body .= '<section><div class="h">#'.$r->id.' · '.e(Carbon\Carbon::parse($r->created_at)->format('h:i A')).' · '.e($r->location).'</div>'
        .'<div class="q">'.e(mb_substr(trim(preg_replace('/\s+/', ' ', (string) $r->request_user)), 0, 400)).'</div>'
        .Illuminate\Support\Str::markdown(trim((string) $r->done), ['html_input' => 'escape', 'allow_unsafe_links' => false]).'</section>';
}
$html = '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta http-equiv="refresh" content="15"><title>Respuestas '
    .e($answersDate).'</title><style>
body{background:#1e1e1e;color:#d4d4d4;font:14px/1.55 "Segoe UI",system-ui,sans-serif;margin:0;padding:16px 24px}
section{padding:14px 0 18px;border-bottom:1px solid #3a3a3a}
.h{color:#6aa9ff;font-size:12px;font-weight:600}.q{color:#8a8a8a;font-size:12px;margin:2px 0 8px}
strong{color:#fff}code{background:#2d2d2d;padding:1px 5px;border-radius:4px;font-size:12px}
table{border-collapse:collapse;margin:6px 0}th,td{border:1px solid #444;padding:3px 8px;text-align:left}th{background:#2a2a2a;color:#fff}
ul,ol{margin:4px 0 8px;padding-left:22px}p{margin:4px 0 8px}a{color:#6aa9ff}h1,h2,h3{color:#fff;font-size:15px;margin:10px 0 4px}
</style></head><body>'.$body.'</body></html>';
file_put_contents(preg_replace('/\.md$/', '.html', $file), $html);
echo $file, ' (', count($rows), " pedidos) + .html\n";
