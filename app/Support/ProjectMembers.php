<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Project members see the whole project (user's rule, 2026-11-22: "que todos los miembros del equipo puedan ver todos los
 * tabs como el jefe de proyecto... solo puedan editar sus tareas asignadas"). Projects are their own module and a team can
 * mix companies, so a member -- whatever their company, role or modules -- reads every tab of THAT project (overview,
 * objectives, stages, status, timeline, calendar, report, list, members, documents, hours) through the same endpoints,
 * limited to that project; writing stays with the project's editors, and a member writes only on the tasks assigned to
 * them (ProjectTeamController::canWorkOnTask).
 */
class ProjectMembers
{
    /**
     * Is this login a member of the project (one of its employee records is on the team)? A company's IT Admin -- that
     * company's SuperAdmin (user's rule, 2026-11-25 / 2026-11-30: "turismo-admin que también se le muestre el botón
     * proyectos") -- counts as a member, read only, of every project its company's people take part in (it has no employee
     * record, so it never writes on a task: ProjectTeamController::canWorkOnTask).
     */
    public static function isMember(?int $userId, ?int $projectId): bool
    {
        if (! $userId || ! $projectId) {
            return false;
        }
        if (DB::table('employee_project as ep')->join('employees as e', 'e.id', '=', 'ep.employee_id')
            ->where('ep.project_id', $projectId)->where('e.user_id', $userId)->whereNull('e.deleted_at')->exists()) {
            return true;
        }
        $cid = self::itAdminCompany($userId);

        return $cid && in_array($projectId, self::companyProjectIds($cid), true);
    }

    /** The company whose IT Admin this login is (role "IT Admin" of that company), else null. */
    public static function itAdminCompany(?int $userId): ?int
    {
        if (! $userId) {
            return null;
        }
        $cid = (int) DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->where('ru.user_id', $userId)
            ->where('r.name', CompanyRoles::ADMIN)->whereNull('r.deleted_at')->value('r.company_id');

        return $cid && $cid !== 999 ? $cid : null;
    }

    /** Projects where an employee of the company is on the team, plus the company's own projects. */
    public static function companyProjectIds(int $companyId): array
    {
        return DB::table('projects')->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('company_id', $companyId)
                ->orWhereIn('id', DB::table('employee_project as ep')->join('employees as e', 'e.id', '=', 'ep.employee_id')
                    ->where('e.company_id', $companyId)->whereNull('e.deleted_at')->select('ep.project_id')))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** The project a list request is about (?project_id=) when the signed-in login is a member of it, else null. */
    public static function memberProject(Request $request): ?int
    {
        $pid = (int) $request->input('project_id');

        return $pid && self::isMember(optional($request->user('api'))->id, $pid) ? $pid : null;
    }
}
