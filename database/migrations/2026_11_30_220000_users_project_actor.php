<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A login that works on some projects as another login (user's rule, 2026-11-30: "en turismo como turismo-admin cuando
 * abra o edite el proyecto, que aparezca como si lo hubiese hecho jlock, que tiene permiso para todo"):
 * users.project_actor_id = the login it becomes, users.project_actor_projects = the projects (JSON ids). Only on those
 * projects' requests (App\Http\Middleware\ProjectActor). turismo-admin -> juanlock (Juan Lock, the SuperAdmin: every
 * permission; kt-juanlock, the project manager, is an Employee without the projects permission, so the screens stayed
 * read only) on project 34 (Turismo Cautivo 2026). By username, safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'project_actor_id')) {
                $t->unsignedBigInteger('project_actor_id')->nullable();
            }
            if (! Schema::hasColumn('users', 'project_actor_projects')) {
                $t->text('project_actor_projects')->nullable();
            }
        });
        $actor = DB::table('users')->where('username', 'juanlock')->where('type', 'SuperAdmin')->value('id');
        $project = DB::table('projects')->where('title', 'Turismo Cautivo 2026')->whereNull('deleted_at')->value('id');
        if ($actor && $project) {
            DB::table('users')->where('username', 'turismo-admin')
                ->update(['project_actor_id' => $actor, 'project_actor_projects' => json_encode([(int) $project])]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            foreach (['project_actor_id', 'project_actor_projects'] as $c) {
                if (Schema::hasColumn('users', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
