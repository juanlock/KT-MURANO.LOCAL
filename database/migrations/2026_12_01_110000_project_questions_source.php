<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Where a project question's information comes from (user, 2026-12-01: "es complicado que un humano recuerde texto de un
 * Excel enviado... separa las preguntas describiendo de qué archivos te refieres"): project_questions.source JSON
 * {group, origin, docs: [file names of the project], sheet, cell, where}. The PREGUNTAS window groups the questions by
 * it, shows where the information comes from and opens the piece of the Excel with the cell marked. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('project_questions', 'source')) {
            Schema::table('project_questions', function (Blueprint $t) {
                $t->json('source')->nullable()->after('help');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_questions', 'source')) {
            Schema::table('project_questions', fn (Blueprint $t) => $t->dropColumn('source'));
        }
    }
};
