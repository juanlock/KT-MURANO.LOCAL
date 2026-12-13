<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin Knowledge Base as HTD-IT (2026-12-13): the title colour is Normal / Red / Green (it was a yes/no star: yes = red),
 * a procedure belongs to SEVERAL applications (it_kb_article_applications, filled from the old application_id) and keeps
 * where it came from (source). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_kb_articles')) {
            return;
        }
        if (Schema::getColumnType('it_kb_articles', 'highlight') !== 'string' && ! Schema::hasColumn('it_kb_articles', 'highlight_color')) {
            Schema::table('it_kb_articles', fn (Blueprint $t) => $t->string('highlight_color', 10)->nullable()->after('highlight'));
            DB::table('it_kb_articles')->where('highlight', 1)->update(['highlight_color' => 'red']);
            Schema::table('it_kb_articles', fn (Blueprint $t) => $t->dropColumn('highlight'));
            Schema::table('it_kb_articles', fn (Blueprint $t) => $t->renameColumn('highlight_color', 'highlight'));
        }
        if (! Schema::hasColumn('it_kb_articles', 'source')) {
            Schema::table('it_kb_articles', fn (Blueprint $t) => $t->string('source', 191)->nullable()->after('status'));
        }
        if (! Schema::hasTable('it_kb_article_applications')) {
            Schema::create('it_kb_article_applications', function (Blueprint $t) {
                $t->unsignedBigInteger('article_id');
                $t->unsignedBigInteger('application_id')->index();
                $t->primary(['article_id', 'application_id']);
            });
            foreach (DB::table('it_kb_articles')->whereNotNull('application_id')->get(['id', 'application_id']) as $a) {
                DB::table('it_kb_article_applications')->insertOrIgnore(['article_id' => $a->id, 'application_id' => $a->application_id]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('it_kb_article_applications');
    }
};
