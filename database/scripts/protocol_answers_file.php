<?php
/*
 * Jarvis's answers of a day, without the noise (user, 2026-12-01: "ahí pon todas las respuestas / reportes que me diste sin
 * el ruido"): every kt_logs row of the day -- what the user asked, in full, and the closing message word for word (`done`).
 *
 * ONE FILE PER DAY AND PC (user, 2026-12-02: "crear uno por día - pc ... agrega el texto de lo que te pedí"):
 *   KT-TOOLS/Respuestas/respuestas-YYYY-MM-DD-<PC>.html (+ .md), PC = the kt_logs location (Thundera, Optimum, Home)
 *   of THIS computer, newest first. The page is dark, one answer under the other, and reloads itself every 15 s.
 * Rewritten after every kt_logs row (protocol_kt_log.php), and by Wake-up and Pa Llevar. Reads production's kt_logs
 * (local as fallback). KT-TOOLS travels to every PC through Drive, so each PC's day can be read on the others.
 *
 *   php artisan tinker --execute="$answersDate = '2026-12-02'; $answersPc = 'Thundera'; require '<repo>\database\scripts\protocol_answers_file.php';"
 */
$answersDate ??= now()->toDateString();
if (empty($answersPc)) {
    $host = strtoupper((string) gethostname());
    $answersPc = $host === 'KT-THUNDERA' ? 'Thundera' : ($host === 'KTOPTIMUM_NB' ? 'Optimum' : ($host === 'KT-HOGWARTS' ? 'Hogwarts' : 'Home'));
}
try {
    ob_start();
    require __DIR__.'/protocol_prod_conn.php';
    ob_end_clean();
    $db = Illuminate\Support\Facades\DB::connection('prod');
    $db->getPdo();
} catch (Throwable $e) {
    $db = Illuminate\Support\Facades\DB::connection();
}
$rows = $db->table('kt_logs')->whereDate('log_date', $answersDate)->where('location', $answersPc)->orderByDesc('id')
    ->get(['id', 'location', 'category', 'summary', 'request_user', 'done', 'created_at']);
$day = Carbon\Carbon::parse($answersDate)->format('d-m-Y');

// Markdown (VS Code preview: Ctrl+Shift+V).
$md = "# Respuestas de Jarvis — {$day} — {$answersPc}\n\n"
    .'_'.count($rows).' pedidos · la más nueva arriba · actualizado '.now()->format('h:i A')."_\n\n";
foreach ($rows as $r) {
    $hora = Carbon\Carbon::parse($r->created_at)->format('h:i A');
    $pedido = trim((string) $r->request_user);
    $md .= "---\n\n## #{$r->id} · {$hora} · {$r->location}\n\n"
        .'**Lo que pediste:**'."\n\n> ".str_replace("\n", "\n> ", $pedido)."\n\n"
        .'**Respuesta:**'."\n\n".trim((string) $r->done)."\n\n";
}
$dir = base_path('KT-TOOLS/Respuestas');
if (! is_dir($dir)) {
    mkdir($dir, 0775, true);
}
$file = $dir.DIRECTORY_SEPARATOR.'respuestas-'.$answersDate.'-'.$answersPc.'.md';
file_put_contents($file, $md);

// The page: the request in full on its own box, then the answer.
$body = '';
foreach ($rows as $r) {
    $body .= '<section><div class="h">#'.$r->id.' · '.e(Carbon\Carbon::parse($r->created_at)->format('h:i A')).' · '.e($r->location)
        .($r->summary ? ' · <span class="s">'.e($r->summary).'</span>' : '').'</div>'
        .'<div class="q"><span class="ql">Lo que pediste</span>'.nl2br(e(trim((string) $r->request_user))).'</div>'
        .'<div class="a"><span class="al">Respuesta</span>'
        .Illuminate\Support\Str::markdown(trim((string) $r->done), ['html_input' => 'escape', 'allow_unsafe_links' => false]).'</div></section>';
}
$title = 'Respuestas '.$day.' · '.$answersPc;
$html = '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta http-equiv="refresh" content="15"><title>'.e($title).'</title><style>
body{background:#1e1e1e;color:#d4d4d4;font:14px/1.55 "Segoe UI",system-ui,sans-serif;margin:0;padding:16px 24px}
header{color:#fff;font-size:16px;font-weight:700;margin-bottom:6px}header small{color:#8a8a8a;font-weight:400;font-size:12px;margin-left:8px}
section{padding:14px 0 18px;border-bottom:1px solid #3a3a3a}
.h{color:#6aa9ff;font-size:12px;font-weight:600}.h .s{color:#9a9a9a;font-weight:400}
.q{margin:6px 0 10px;padding:8px 12px;border-left:3px solid #f28c13;background:#262626;border-radius:4px;color:#e8e8e8;white-space:normal}
.ql,.al{display:block;font-size:11px;font-weight:700;letter-spacing:.3px;text-transform:uppercase;margin-bottom:3px}
.ql{color:#f28c13}.al{color:#4ec9b0}
strong{color:#fff}code{background:#2d2d2d;padding:1px 5px;border-radius:4px;font-size:12px}
table{border-collapse:collapse;margin:6px 0}th,td{border:1px solid #444;padding:3px 8px;text-align:left}th{background:#2a2a2a;color:#fff}
ul,ol{margin:4px 0 8px;padding-left:22px}p{margin:4px 0 8px}a{color:#6aa9ff}h1,h2,h3{color:#fff;font-size:15px;margin:10px 0 4px}
</style></head><body><header>'.e('Respuestas de Jarvis — '.$day.' — '.$answersPc).'<small>'.count($rows).' pedidos · la más nueva arriba · actualizado '
    .now()->format('h:i A').'</small></header>'.$body.'</body></html>';
file_put_contents(preg_replace('/\.md$/', '.html', $file), $html);
echo $file, ' (', count($rows), " pedidos) + .html\n";
