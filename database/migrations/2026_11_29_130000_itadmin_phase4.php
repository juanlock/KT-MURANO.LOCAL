<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * IT Admin, phase 4 (2026-11-29, from HTD-IT): the Knowledge Base (articles with ordered steps, private files and encrypted
 * secrets) and Applications (the software the company uses: provider, links, support contacts, logo; its licenses and
 * passwords point to it). The IT Dashboard reads what already exists. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_kb_articles')) {
            Schema::create('it_kb_articles', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('number')->nullable();
                $t->string('title', 255);
                $t->string('subtitle', 255)->nullable();
                $t->longText('content')->nullable();
                $t->string('category', 80)->nullable();
                $t->string('frequency', 80)->nullable();                    // how often it is done: daily, monthly, on demand...
                $t->boolean('highlight')->default(false);
                $t->date('last_reviewed')->nullable();
                $t->unsignedBigInteger('application_id')->nullable();
                $t->string('status', 10)->default('Active');
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_kb_steps')) {
            Schema::create('it_kb_steps', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('article_id')->index();
                $t->unsignedInteger('sort_order')->default(0);
                $t->longText('description')->nullable();
                $t->longText('notes')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_kb_files')) {
            Schema::create('it_kb_files', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('article_id')->index();
                $t->string('name', 255);
                $t->string('path', 255);                                    // files/company_{id}/itadmin/kb/... (private)
                $t->string('mime', 120)->nullable();
                $t->unsignedBigInteger('size')->default(0);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_kb_secrets')) {
            Schema::create('it_kb_secrets', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('article_id')->index();
                $t->string('label', 191)->nullable();
                $t->text('secret');                                        // encrypted; shown only to whoever opens the vault
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_applications')) {
            Schema::create('it_applications', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 191);
                $t->string('category', 50)->nullable();
                $t->string('used_by', 191)->nullable();                     // who uses it (area / team)
                $t->unsignedBigInteger('provider_id')->nullable();
                $t->unsignedInteger('sort_order')->default(0);
                $t->string('url', 255)->nullable();
                $t->string('logo', 255)->nullable();                        // files/company_{id}/itadmin/apps/... (public: only a logo)
                $t->text('description')->nullable();
                $t->string('support_phone', 100)->nullable();
                $t->string('support_email', 191)->nullable();
                $t->string('support_url', 255)->nullable();
                $t->text('links')->nullable();                              // JSON [{label, url}]
                $t->text('notes')->nullable();
                $t->string('status', 20)->default('Active');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_application_contacts')) {
            Schema::create('it_application_contacts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('application_id')->index();
                $t->string('kind', 20)->default('Support');                 // Support | Sales | Account
                $t->string('name', 191)->nullable();
                $t->string('role', 191)->nullable();
                $t->string('phone', 191)->nullable();
                $t->string('ivr', 191)->nullable();
                $t->string('email', 191)->nullable();
                $t->unsignedSmallInteger('sort_order')->default(0);
                $t->timestamps();
            });
        }
        foreach (['it_licenses', 'it_credentials'] as $table) {
            if (! Schema::hasColumn($table, 'application_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('application_id')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['it_application_contacts', 'it_applications', 'it_kb_secrets', 'it_kb_files', 'it_kb_steps', 'it_kb_articles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
