<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeTask;
use App\Models\Project;
use App\Models\Task;
use App\utils\helpers;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    use \App\Http\Controllers\Concerns\ScopesProjects; // multicompany (2026-11-19): tasks of the list company's projects only

    /** Projects offered by the forms / filters: the list company's. */
    private function projectList(Request $request)
    {
        return $this->scopeListToCompany(Project::where('deleted_at', '=', null), $request)->orderBy('id', 'desc')->get(['id', 'title', 'company_id']);
    }

    /** The task's company is its project's (never another company's project). */
    private function projectCompanyId(Request $request): int
    {
        $this->abortUnlessProjectInScope($request, $request['project_id']);

        return (int) Project::whereKey($request['project_id'])->value('company_id');
    }

    /**
     * Requirement + reason (2026-11-22) also kept as the description other screens read; a form without them (the old task
     * form) sends its description as before.
     */
    private function composedDescription(Request $request): ?string
    {
        if (! $request->has('requirement') && ! $request->has('reason')) {
            return $request['description'];
        }
        $req = trim((string) $request['requirement']);
        $why = trim((string) $request['reason']);

        return trim(($req !== '' ? 'Qué buscamos: '.$req : '').($why !== '' ? "\n\nPor qué: ".$why : '')) ?: null;
    }

    /** The stage (milestone) sent, only one of the task's project (2026-11-21). */
    private function checkedStage(Request $request): ?int
    {
        $sid = (int) $request['milestone_id'];
        if (! $sid) {
            return null;
        }
        abort_unless(\App\Models\ProjectMilestone::whereKey($sid)->where('project_id', $request['project_id'])->whereNull('deleted_at')->exists(),
            422, __('The stage does not belong to this project.'));

        return $sid;
    }

    /** Assignees: the project's members (its company or the client's) or the project company's employees. */
    private function checkedAssignees(Request $request): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($request['assigned_to'] ?? [])))));
        if (! $ids) {
            return [];
        }
        $pid = (int) $request['project_id'];
        $cid = (int) Project::whereKey($pid)->value('company_id');
        $members = \Illuminate\Support\Facades\DB::table('employee_project')->where('project_id', $pid)->pluck('employee_id')->map(fn ($v) => (int) $v)->all();
        $own = Employee::whereIn('id', $ids)->where('company_id', $cid)->whereNull('deleted_at')->pluck('id')->map(fn ($v) => (int) $v)->all();
        foreach ($ids as $i) {
            abort_unless(in_array($i, $members, true) || in_array($i, $own, true), 422, __('An employee does not belong to this project.'));
        }

        return $ids;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        // A member of the project reads its task list (2026-11-22, App\Support\ProjectMembers): that project only.
        $memberOf = \App\Support\ProjectMembers::memberProject($request);
        if (! $memberOf) {
            $this->authorizeForUser($request->user('api'), 'view', Task::class);
        }
        // How many items do you want to display.
        $perPage = $request->limit;
        $pageStart = \Request::get('page', 1);
        // Start displaying items from this number;
        $offSet = ($pageStart * $perPage) - $perPage;
        $order = $request->SortField;
        $dir = $request->SortType;
        $data = [];
        $helpers = new helpers;
        // Filter fields With Params to retrieve
        $param = [
            0 => 'like',
            1 => '=',
            2 => '=',
            3 => '=',
            4 => '=',
        ];
        $columns = [
            0 => 'status',
            1 => 'project_id',
            2 => 'start_date',
            3 => 'end_date',
            4 => 'company_id',
        ];
        $tasks = $memberOf ? Task::with('company', 'project')->where('deleted_at', '=', null)->where('project_id', $memberOf)
            : $this->onlyScopedProjects(Task::with('company', 'project')->where('deleted_at', '=', null), $request);

        // Multiple Filter
        $Filtred = $helpers->filter($tasks, $columns, $param, $request)
        // Search With Multiple Param
            ->where(function ($query) use ($request) {
                return $query->when($request->filled('search'), function ($query) use ($request) {
                    return $query->where('title', 'LIKE', "%{$request->search}%")
                        ->orWhere(function ($query) use ($request) {
                            return $query->whereHas('company', function ($q) use ($request) {
                                $q->where('name', 'LIKE', "%{$request->search}%");
                            });
                        })
                        ->orWhere(function ($query) use ($request) {
                            return $query->whereHas('project', function ($q) use ($request) {
                                $q->where('title', 'LIKE', "%{$request->search}%");
                            });
                        });
                });
            });

        $totalRows = $Filtred->count();
        if ($perPage == '-1') {
            $perPage = $totalRows;
        }
        $tasks = $Filtred->offset($offSet)
            ->limit($perPage)
            ->orderBy($order, $dir)
            ->get();

        foreach ($tasks as $task) {
            $item['id'] = $task->id;
            $item['title'] = $task->title;
            $item['start_date'] = $task->start_date;
            $item['end_date'] = $task->end_date;
            $item['project_title'] = optional($task['project'])->title;
            $item['company_name'] = optional($task['company'])->name;
            $item['status'] = $task->status;

            $data[] = $item;
        }

        $companies = \App\Support\CompanyNames::visibleTo($request->user('api'));
        $projects = $this->projectList($request);

        $count_not_started = $this->onlyScopedProjects(Task::where('deleted_at', '=', null), $request)
            ->where('status', '=', 'not_started')
            ->count();

        $count_in_progress = $this->onlyScopedProjects(Task::where('deleted_at', '=', null), $request)
            ->where('status', '=', 'progress')
            ->count();

        $count_cancelled = $this->onlyScopedProjects(Task::where('deleted_at', '=', null), $request)
            ->where('status', '=', 'cancelled')
            ->count();

        $count_completed = $this->onlyScopedProjects(Task::where('deleted_at', '=', null), $request)
            ->where('status', '=', 'completed')
            ->count();

        return response()->json([
            'tasks' => $data,
            'companies' => $companies,
            'projects' => $projects,
            'count_not_started' => $count_not_started,
            'count_in_progress' => $count_in_progress,
            'count_cancelled' => $count_cancelled,
            'count_completed' => $count_completed,
            'totalRows' => $totalRows,
        ]);

    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'view', Task::class);

        $projects = $this->projectList($request);
        $companies = \App\Support\CompanyNames::visibleTo($request->user('api'));

        return response()->json([
            'projects' => $projects,
            'companies' => $companies,
        ]);

    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'view', Task::class);

        $request->validate([
            'title' => 'required|string|max:255',
            'project_id' => 'required',
            'start_date' => 'required',
            'end_date' => 'required',
            'status' => 'required',
            'company_id' => 'required',
        ]);
        $cid = $this->projectCompanyId($request);

        $task = Task::create([
            'title' => $request['title'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'project_id' => $request['project_id'],
            'company_id' => $cid,
            'status' => $request['status'],
            'description' => $this->composedDescription($request),
            // Only when the form sends them (the old task form doesn't): never wiped by it.
            ...($request->has('requirement') || $request->has('reason') ? ['requirement' => $request['requirement'], 'reason' => $request['reason']] : []),
            // A meeting: date and time, medium, link or place (2026-11-22); only when the form sends them.
            ...($request->has('is_meeting') ? [
                'is_meeting' => $request->boolean('is_meeting'),
                'meeting_at' => $request->boolean('is_meeting') && $request['meeting_at'] ? date('Y-m-d H:i:s', strtotime($request['meeting_at'])) : null,
                'meeting_medium' => $request->boolean('is_meeting') ? mb_substr((string) $request['meeting_medium'], 0, 30) ?: null : null,
                'meeting_link' => $request->boolean('is_meeting') ? mb_substr((string) $request['meeting_link'], 0, 1000) ?: null : null,
            ] : []),
            // Points / questions of a meeting, each with its answer (2026-11-22); only when the form sends them.
            ...($request->has('meeting_points') ? ['meeting_points' => $this->meetingPoints($request)] : []),
            'priority' => $request['priority'] ?: 'medium', // NOT NULL column: a task without one never saved (2026-11-19)
            'estimated_hour' => $request['estimated_hour'],
            'task_progress' => $request['task_progress'] ?: 0,
            'milestone_id' => $this->checkedStage($request),
            'objective_id' => (int) $request['objective_id'] && \Illuminate\Support\Facades\DB::table('project_objectives')->where('id', (int) $request['objective_id'])->where('project_id', $request['project_id'])->whereNull('deleted_at')->exists() ? (int) $request['objective_id'] : null,
        ]);

        // No one picked = the project manager (2026-11-21).
        $who = $this->checkedAssignees($request);
        if (! $who) {
            $mgr = \Illuminate\Support\Facades\DB::table('employee_project')->where('project_id', $task->project_id)->where('is_manager', 1)->value('employee_id');
            $who = $mgr ? [(int) $mgr] : [];
        }
        $task->assignedEmployees()->sync($who);

        return response()->json(['success' => true, 'id' => $task->id]);

    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $this->authorizeForUser($request->user('api'), 'view', Task::class);

        $task = Task::where('deleted_at', '=', null)->findOrFail($id);
        $discussions = TaskDiscussion::where('task_id', $id)->where('deleted_at', '=', null)->with('User:id,username')->orderBy('id', 'desc')->get();
        $documents = TaskDocument::where('task_id', $id)->where('deleted_at', '=', null)->orderBy('id', 'desc')->get();

        return response()->json([
            'task' => $task,
            'discussions' => $discussions,
            'documents' => $documents,
        ]);

    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'view', Task::class);

        $task = $this->onlyScopedProjects(Task::where('deleted_at', '=', null), $request)->findOrFail($id);
        $assigned_employees = EmployeeTask::where('task_id', $id)->pluck('employee_id')->toArray();
        $projects = $this->projectList($request);
        $companies = \App\Support\CompanyNames::visibleTo($request->user('api'));
        $employees = Employee::where('company_id', $task->company_id)->where('deleted_at', '=', null)->orderBy('id', 'desc')->get(['id', 'username']);

        return response()->json([
            'task' => $task,
            'assigned_employees' => $assigned_employees,
            'projects' => $projects,
            'companies' => $companies,
            'employees' => $employees,
        ]);

    }

    /**
     * The meeting's points as JSON [{q, a, diff?, impact?}]: empty rows dropped, at most 80, each text trimmed and capped.
     * A section header (2026-11-30: the agenda by file) is {kind: 'section', title, diff, impact} and is kept as it is.
     */
    private function meetingPoints(Request $request): ?string
    {
        $cut = fn ($v, $n) => mb_substr(trim((string) ($v ?? '')), 0, $n);
        // {cols: 'K,L', match: 'texto|otro'}: the rows of the section's differences workbook a point / table row is about.
        $drill = fn ($d) => is_array($d) && (trim((string) ($d['cols'] ?? '')) !== '' || trim((string) ($d['match'] ?? '')) !== '')
            ? ['cols' => $cut(preg_replace('/[^A-Za-z,]/', '', (string) ($d['cols'] ?? '')), 80), 'match' => $cut($d['match'] ?? '', 200)] : null;
        $rows = collect((array) $request->input('meeting_points', []))
            ->map(fn ($p) => ($p['kind'] ?? '') === 'section'
                ? array_filter(['kind' => 'section', 'title' => $cut($p['title'] ?? '', 300), 'diff' => $cut($p['diff'] ?? '', 2000), 'impact' => $cut($p['impact'] ?? '', 2000),
                    // The section's figures as a small table {cols: [...], rows: [[...]]} (2026-11-30: "en tipo tabla").
                    'table' => is_array($p['table'] ?? null) ? [
                        'cols' => array_map(fn ($c) => $cut($c, 60), array_slice((array) ($p['table']['cols'] ?? []), 0, 8)),
                        'rows' => array_map(fn ($r) => array_map(fn ($c) => $cut($c, 200), array_slice((array) $r, 0, 8)), array_slice((array) ($p['table']['rows'] ?? []), 0, 20)),
                        // Per row: which differences of the workbook it is about (the drill-down modal, 2026-11-30).
                        'drill' => array_map($drill, array_slice((array) ($p['table']['drill'] ?? []), 0, 20)),
                    ] : null,
                    // The workbooks behind the section: the differences one, Mayte's and Murano's (project_documents ids).
                    'src' => is_array($p['src'] ?? null) ? array_map('intval', array_intersect_key($p['src'], array_flip(['diff', 'mayte', 'murano']))) : null,
                    // The section's files (project_documents ids) to download from its header (2026-11-30).
                    'files' => is_array($p['files'] ?? null) ? array_values(array_map(fn ($f) => ['id' => (int) ($f['id'] ?? 0), 'label' => $cut($f['label'] ?? '', 80), 'name' => $cut($f['name'] ?? '', 200)],
                        array_slice(array_filter((array) $p['files'], fn ($f) => (int) ($f['id'] ?? 0) > 0), 0, 8))) : null,
                ], fn ($v) => $v !== null)
                : array_filter(['q' => $cut($p['q'] ?? '', 1000), 'a' => $cut($p['a'] ?? '', 4000), 'diff' => $cut($p['diff'] ?? '', 1000), 'impact' => $cut($p['impact'] ?? '', 1000),
                    'fix' => $cut($p['fix'] ?? '', 1000), 'drill' => $drill($p['drill'] ?? null),
                    // Closed without an answer (why) and where the point comes from (2026-12-01).
                    'closed' => $cut($p['closed'] ?? '', 300),
                    'peek' => is_array($p['peek'] ?? null) && (int) ($p['peek']['doc'] ?? 0) > 0
                        ? ['doc' => (int) $p['peek']['doc'], 'name' => $cut($p['peek']['name'] ?? '', 200), 'sheet' => $cut($p['peek']['sheet'] ?? '', 100),
                            'cell' => $cut($p['peek']['cell'] ?? '', 12), 'where' => $cut($p['peek']['where'] ?? '', 300)] : null],
                    fn ($v, $k) => ($v !== '' && $v !== null) || in_array($k, ['q', 'a'], true), ARRAY_FILTER_USE_BOTH))
            ->filter(fn ($p) => ($p['kind'] ?? '') === 'section' ? $p['title'] !== '' : ($p['q'] !== '' || $p['a'] !== ''))->take(80)->values();

        return $rows->isEmpty() ? null : json_encode($rows, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'view', Task::class);

        $request->validate([
            'title' => 'required|string|max:255',
            'project_id' => 'required',
            'start_date' => 'required',
            'end_date' => 'required',
            'status' => 'required',
            'company_id' => 'required',
        ]);
        $this->onlyScopedProjects(Task::where('deleted_at', '=', null), $request)->findOrFail($id);
        $cid = $this->projectCompanyId($request);

        Task::whereId($id)->update([
            'title' => $request['title'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'project_id' => $request['project_id'],
            'company_id' => $cid,
            'status' => $request['status'],
            'description' => $this->composedDescription($request),
            // Only when the form sends them (the old task form doesn't): never wiped by it.
            ...($request->has('requirement') || $request->has('reason') ? ['requirement' => $request['requirement'], 'reason' => $request['reason']] : []),
            // A meeting: date and time, medium, link or place (2026-11-22); only when the form sends them.
            ...($request->has('is_meeting') ? [
                'is_meeting' => $request->boolean('is_meeting'),
                'meeting_at' => $request->boolean('is_meeting') && $request['meeting_at'] ? date('Y-m-d H:i:s', strtotime($request['meeting_at'])) : null,
                'meeting_medium' => $request->boolean('is_meeting') ? mb_substr((string) $request['meeting_medium'], 0, 30) ?: null : null,
                'meeting_link' => $request->boolean('is_meeting') ? mb_substr((string) $request['meeting_link'], 0, 1000) ?: null : null,
            ] : []),
            // Points / questions of a meeting, each with its answer (2026-11-22); only when the form sends them.
            ...($request->has('meeting_points') ? ['meeting_points' => $this->meetingPoints($request)] : []),
            'priority' => $request['priority'] ?: 'medium', // NOT NULL column: a task without one never saved (2026-11-19)
            'estimated_hour' => $request['estimated_hour'],
            'task_progress' => $request['task_progress'] ?: 0,
            'milestone_id' => $this->checkedStage($request),
            'objective_id' => (int) $request['objective_id'] && \Illuminate\Support\Facades\DB::table('project_objectives')->where('id', (int) $request['objective_id'])->where('project_id', $request['project_id'])->whereNull('deleted_at')->exists() ? (int) $request['objective_id'] : null,
        ]);

        $task = Task::where('deleted_at', '=', null)->findOrFail($id);
        $task->assignedEmployees()->sync($this->checkedAssignees($request));

        return response()->json(['success' => true]);

    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'view', Task::class);

        $this->onlyScopedProjects(Task::whereId($id), $request)->update([
            'deleted_at' => Carbon::now(),
        ]);

        return response()->json(['success' => true]);

    }

    /**
     * The task board, grouped by status.
     *
     * This method (and the two below) are reached by routes that already
     * existed but had no implementation â€” calling them used to 500. The board
     * columns are the statuses the Tasks list already filters on, so the two
     * screens can never disagree about what states exist.
     */
    public function tasks_kanban(Request $request)
    {
        // A member of the project reads its board (2026-11-22, App\Support\ProjectMembers): that project only.
        $memberOf = \App\Support\ProjectMembers::memberProject($request);
        if (! $memberOf) {
            $this->authorizeForUser($request->user('api'), 'view', Task::class);
        }

        $tasks = ($memberOf ? Task::with('project')->where('deleted_at', '=', null)->where('project_id', $memberOf) : $this->onlyScopedProjects(Task::with('project')->where('deleted_at', '=', null), $request))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->project_id))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->priority))
            ->when($request->filled('search'), fn ($q) => $q->where('title', 'LIKE', "%{$request->search}%"))
            ->orderBy('end_date')
            ->get();

        $today = \Carbon\Carbon::today();

        $present = function ($task) use ($today) {
            $overdue = $task->end_date
                && $task->status !== 'completed'
                && \Carbon\Carbon::parse($task->end_date)->lt($today);

            return [
                'id' => $task->id,
                'title' => $task->title,
                'project_id' => $task->project_id,
                'project_title' => $task->project ? $task->project->title : null,
                'start_date' => $task->start_date,
                'end_date' => $task->end_date,
                'status' => $task->status,
                'priority' => $task->priority,
                'progress' => (int) $task->task_progress,
                'estimated_hour' => $task->estimated_hour === null ? null : (float) $task->estimated_hour,
                'is_overdue' => $overdue,
            ];
        };

        $columns = [];
        foreach (['not_started', 'progress', 'completed', 'cancelled'] as $status) {
            $columns[$status] = $tasks->where('status', $status)->map($present)->values();
        }

        return response()->json([
            'columns' => $columns,
            'total' => $tasks->count(),
            'overdue' => $tasks->filter(fn ($t) => $present($t)['is_overdue'])->count(),
        ]);
    }

    /** Move a card between board columns. */
    public function task_change_status(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'update', Task::class);

        $request->validate([
            'id' => 'required|exists:tasks,id',
            'status' => 'required|in:not_started,progress,completed,cancelled',
        ]);

        $task = $this->onlyScopedProjects(Task::where('deleted_at', '=', null), $request)->findOrFail($request->id);
        $task->status = $request->status;
        // Completing from the board should not leave the bar at 40%.
        if ($request->status === 'completed') {
            $task->task_progress = 100;
        }
        $task->save();

        return response()->json(['success' => true, 'status' => $task->status]);
    }

    /** Same change, addressed by route parameter. */
    public function update_task_status(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'update', Task::class);

        $request->validate(['status' => 'required|in:not_started,progress,completed,cancelled']);

        $task = Task::where('deleted_at', '=', null)->findOrFail($id);
        $task->status = $request->status;
        if ($request->status === 'completed') {
            $task->task_progress = 100;
        }
        $task->save();

        return response()->json(['success' => true, 'status' => $task->status]);
    }
}
