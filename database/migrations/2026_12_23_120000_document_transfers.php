<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Document Archive -> Transfers (user, 2026-12-23: "quiero que ese módulo tenga todas estas características", Hexiosec
 * Transfer as the model; phase 1 = sends + requests, encryption on the server).
 *
 * - documents / document_versions.encrypted: the stored file is encrypted (App\Support\FileVault).
 * - document_shares: one row per send (files to people, by link) or request (a link for people to upload files to a
 *   folder). Link token, expiry, optional password, email verification with a code, allowed recipients, download cap,
 *   revoke, owner notifications.
 * - document_share_items: the documents of a send.  document_share_events: who opened / downloaded / uploaded, when, from where.
 * - document_share_codes: the one-time email codes (hashed).
 * - settings.doc_share_max_days / doc_share_domains: the company's longest link life and the only recipient domains allowed.
 * - Permission documents_share (send / request / revoke), given to every role that can already add documents.
 * - The documents folders become private (no direct URL): the app serves the files.
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['documents', 'document_versions'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'encrypted')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->boolean('encrypted')->default(false)->after('size');
                });
            }
        }

        if (! Schema::hasTable('document_shares')) {
            Schema::create('document_shares', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('kind', 10);                                  // send | request
                $t->char('token', 48)->unique();
                $t->string('title', 191);
                $t->text('message')->nullable();
                $t->unsignedBigInteger('folder_id')->nullable();         // request: where the uploads go
                $t->text('recipients')->nullable();                      // JSON emails; null = anyone with the link
                $t->boolean('require_verification')->default(false);     // email code before access
                $t->string('password_hash', 255)->nullable();
                $t->dateTime('expires_at')->index();
                $t->unsignedInteger('max_downloads')->nullable();        // send: total downloads allowed
                $t->unsignedInteger('download_count')->default(0);
                $t->unsignedInteger('max_files')->nullable();            // request: files allowed in all
                $t->unsignedInteger('upload_count')->default(0);
                $t->boolean('notify_owner')->default(true);
                $t->string('lang', 5)->default('es');
                $t->dateTime('revoked_at')->nullable();
                $t->dateTime('last_activity_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable()->index();
                $t->timestamps();
                $t->softDeletes();
            });
        }
        if (! Schema::hasTable('document_share_items')) {
            Schema::create('document_share_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('share_id')->index();
                $t->unsignedBigInteger('document_id')->index();
                $t->unsignedInteger('download_count')->default(0);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('document_share_events')) {
            Schema::create('document_share_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('share_id')->index();
                $t->string('event', 30);
                $t->string('email', 191)->nullable();
                $t->string('name', 191)->nullable();
                $t->unsignedBigInteger('document_id')->nullable();
                $t->string('detail', 255)->nullable();
                $t->string('ip', 45)->nullable();
                $t->string('user_agent', 255)->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->dateTime('created_at')->index();
            });
        }
        if (! Schema::hasTable('document_share_codes')) {
            Schema::create('document_share_codes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('share_id')->index();
                $t->string('email', 191);
                $t->string('code_hash', 255);
                $t->unsignedTinyInteger('attempts')->default(0);
                $t->dateTime('expires_at');
                $t->dateTime('verified_at')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('settings')) {
            if (! Schema::hasColumn('settings', 'doc_share_max_days')) {
                Schema::table('settings', fn (Blueprint $t) => $t->unsignedSmallInteger('doc_share_max_days')->default(30));
            }
            if (! Schema::hasColumn('settings', 'doc_share_domains')) {
                Schema::table('settings', fn (Blueprint $t) => $t->text('doc_share_domains')->nullable());
            }
        }

        // Permission + every role that can add documents gets it.
        if (! DB::table('permissions')->where('name', 'documents_share')->exists()) {
            DB::table('permissions')->insert(['name' => 'documents_share', 'label' => 'Document Archive: send files and request files by link',
                'created_at' => now(), 'updated_at' => now()]);
        }
        $share = DB::table('permissions')->where('name', 'documents_share')->value('id');
        $add = DB::table('permissions')->where('name', 'documents_add')->value('id');
        if ($share && $add) {
            foreach (DB::table('permission_role')->where('permission_id', $add)->pluck('role_id') as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $share)->exists()) {
                    DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $share]);
                }
            }
        }
        if (class_exists(TranslationKeys::class)) {
            TranslationKeys::ensure('Perm_Documents_Share', ['en' => 'Send and request files by link', 'es' => 'Enviar y solicitar archivos por enlace']);
        }

        // The documents folders become private: the app serves the files from now on.
        foreach (glob(public_path('files/company_*/documents'), GLOB_ONLYDIR) ?: [] as $dir) {
            \App\Support\CompanyFiles::protect($dir);
        }
    }

    public function down(): void
    {
        // Kept on purpose: transfers are an audit trail.
    }
};
