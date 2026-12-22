<?php

/*
 * Wake-up step (user's rule, 2026-12-21): rebuild from kt_logs every answers page that is missing in
 * KT-TOOLS/Respuestas, for every PC (location) and day since the pages exist (2026-12-02). A KT-TOOLS pull
 * mirrors the last PC's push, so pages of a PC that had not pushed get lost; kt_logs (production's copy) has them.
 * Today's page of this PC is always rewritten.
 *
 *   php artisan tinker --execute="require '<repo>/database/scripts/protocol_answers_missing.php';"
 */

use Illuminate\Support\Facades\DB;

$dir = base_path('KT-TOOLS/Respuestas');
$pairs = DB::table('kt_logs')->whereNull('deleted_at')->where('log_date', '>=', '2026-12-02')
    ->selectRaw('DATE(log_date) d, location')->distinct()->orderBy('d')->get();
$made = [];
foreach ($pairs as $p) {
    $isToday = $p->d === now()->toDateString();
    if (! $p->location || (! $isToday && is_file("$dir/respuestas-{$p->d}-{$p->location}.html"))) {
        continue;
    }
    $answersDate = $p->d;
    $answersPc = $p->location;
    ob_start();
    try {
        require __DIR__.'/protocol_answers_file.php';
    } catch (\Throwable $e) {
        echo '';
    }
    ob_end_clean();
    if (! $isToday) {
        $made[] = "{$p->d}-{$p->location}";
    }
}
echo 'answers pages rebuilt from kt_logs: '.count($made).($made ? ' ('.implode(', ', $made).')' : '')."\n";
