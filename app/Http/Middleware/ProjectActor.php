<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A login that works on some projects as another (user's rule, 2026-11-30): on a request about one of
 * users.project_actor_projects, the API user becomes users.project_actor_id -- its permissions in the project and its
 * name on what is done (activities, answers, documents, tasks). Every other request stays the login's own.
 * E.g. turismo-admin works on "Turismo Cautivo 2026" as Juan Lock (juanlock, the SuperAdmin: every permission).
 */
class ProjectActor
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user('api');
        if (! $user || empty($user->project_actor_id) || empty($user->project_actor_projects)) {
            return $next($request);
        }
        $allowed = array_map('intval', (array) json_decode((string) $user->project_actor_projects, true));
        $project = self::projectOf($request);
        if ($project === null || ! in_array($project, $allowed, true)) {
            return $next($request);
        }
        $actor = User::find($user->project_actor_id);
        if (! $actor || ! $actor->statut) {
            return $next($request);
        }
        $request->attributes->set('project_actor_of', $user->id);
        // A SuperAdmin actor works in the project's own company, whatever company the screen sends.
        if ($actor->type === 'SuperAdmin') {
            $request->merge(['company_id' => (int) DB::table('projects')->where('id', $project)->value('company_id')]);
        }
        Auth::guard('api')->setUser($actor);
        $request->setUserResolver(fn () => $actor);

        return $next($request);
    }

    /** The project a request is about, from its path (or the body of a new task / milestone / time log / document). */
    public static function projectOf(Request $request): ?int
    {
        $p = preg_replace('#^api/#', '', trim($request->path(), '/'));
        if (preg_match('#^(?:my/)?projects/(\d+)#', $p, $m)) {
            return (int) $m[1];
        }
        $lookups = [
            '#^(?:my/)?tasks/(\d+)#' => 'tasks', '#^update_task_status/(\d+)#' => 'tasks',
            '#^task_activities/(\d+)#' => 'task_activities',
            '#^(?:project-questions|my/questions)/(\d+)#' => 'project_questions',
            '#^(?:project_files|project_documents)/(\d+)#' => 'project_documents',
            '#^project_milestones/(\d+)#' => 'project_milestones', '#^project_time_logs/(\d+)#' => 'project_time_logs',
        ];
        foreach ($lookups as $re => $table) {
            if (preg_match($re, $p, $m)) {
                $id = DB::table($table)->where('id', (int) $m[1])->value('project_id');

                return $id ? (int) $id : null;
            }
        }
        if (preg_match('#^(?:tasks|project_milestones|project_time_logs|project_documents)$#', $p) && $request->filled('project_id')) {
            return (int) $request->input('project_id');
        }

        return null;
    }
}
