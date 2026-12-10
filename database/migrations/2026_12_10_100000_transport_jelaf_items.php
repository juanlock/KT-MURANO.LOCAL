<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The rest of Jelaf's menu (JelafCatalog, user 2026-12-10: "procede a construir / actualizar los tableros"): one row per
 * line of each downloaded report (code = G07, G08, G10, G12, G17, G18, G21, GX20, GX29), day = the report's day. The
 * common fields are columns (doc, branch, point, channel, cashier, amount, extra); the whole line is kept in data (JSON,
 * by the report's own headers). Read by the boards "Canales" and "Devoluciones". Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transport_jelaf_items')) {
            return;
        }
        Schema::create('transport_jelaf_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('code', 8);
            $t->date('day');
            $t->string('doc', 40)->nullable();
            $t->string('branch', 60)->nullable();
            $t->string('point', 60)->nullable();
            $t->string('channel', 60)->nullable();
            $t->string('cashier', 80)->nullable();
            $t->string('status', 30)->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->decimal('extra', 12, 2)->default(0);
            $t->json('data')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['company_id', 'code', 'day']);
            $t->index(['company_id', 'doc']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_jelaf_items');
    }
};
