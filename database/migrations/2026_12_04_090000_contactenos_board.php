<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Contáctenos board (user, 2026-12-04): form_submissions.auto_reply_at = when the automatic reply of the message's topic
 * was sent (FormNotifier::topicReply), so the board can count them; and the new board for the roles that already have a
 * board list with Reclamos (Turismo's Operaciones). Roles without a list see every board their permissions allow.
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('form_submissions', 'auto_reply_at')) {
            Schema::table('form_submissions', function (Blueprint $t) {
                $t->timestamp('auto_reply_at')->nullable()->after('attended_note');
            });
        }
        foreach (DB::table('roles')->whereNull('deleted_at')->where('dashboard_tabs', 'like', '%transport_claims%')->get(['id', 'dashboard_tabs']) as $r) {
            $tabs = json_decode((string) $r->dashboard_tabs, true);
            if (is_array($tabs) && ! in_array('transport_contacts', $tabs, true)) {
                array_splice($tabs, array_search('transport_claims', $tabs, true) + 1, 0, ['transport_contacts']);
                DB::table('roles')->where('id', $r->id)->update(['dashboard_tabs' => json_encode($tabs), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
    }
};
