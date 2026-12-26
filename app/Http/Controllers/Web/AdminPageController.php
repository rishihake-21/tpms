<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Program;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminPageController extends Controller
{
    public function dashboard(): View
    {
        $programs = Program::query()->orderBy('name')->get();
        $departments = Department::query()
            ->withCount(['divisions as active_divisions_count' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('name')->get();
        $programById = $programs->keyBy('id');
        $coordinators = DB::table('coordinators')->where('is_active', true)->pluck('department_id');

        // Admins need registration counts, never individual student profiles or marks.
        $roster = DB::table('student_master_list')->groupBy('department_id')
            ->selectRaw('department_id, COUNT(*) AS total, COUNT(claimed_at) AS registered')
            ->get()->keyBy('department_id');

        $departmentRows = $departments->map(function (Department $department) use ($programById, $roster) {
            $program = $programById->get($department->program_id);
            $counts = $roster->get($department->id);

            return [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
                'is_active' => $department->is_active && $program?->is_active,
                'program_id' => $department->program_id,
                'program_name' => $program?->name,
                'program_code' => $program?->code,
                'active_divisions_count' => (int) $department->active_divisions_count,
                'students' => (int) ($counts->total ?? 0),
                'registered' => (int) ($counts->registered ?? 0),
            ];
        });
        $active = $departmentRows->where('is_active', true);
        $byProgram = $departmentRows->groupBy('program_id');
        $catalogue = $programs->where('is_active', true)->map(function (Program $program) use ($byProgram) {
            $rows = $byProgram->get($program->id, collect());
            $active = $rows->where('is_active', true);

            return [
                'id' => $program->id,
                'name' => $program->name,
                'semesters' => $program->total_semesters,
                'departments' => $active->count(),
                'divisions' => $active->sum('active_divisions_count'),
                'students' => $rows->sum('students'),
            ];
        });

        $metrics = [
            'programs_total' => $programs->count(),
            'departments_active' => $active->count(),
            'divisions_active' => $active->sum('active_divisions_count'),
            'coordinators_active' => $coordinators->count(),
            'coordinators_inactive' => DB::table('coordinators')->where('is_active', false)->count(),
            'covered' => $active->whereIn('id', $coordinators)->count(),
            'with_divisions' => $active->where('active_divisions_count', '>', 0)->count(),
            'with_roster' => $active->where('students', '>', 0)->count(),
            'roster_total' => $roster->sum('total'),
            'roster_claimed' => $roster->sum('registered'),
        ];

        $recentBatches = DB::table('student_master_list')
            ->selectRaw('import_batch AS name, COUNT(*) AS entries, MAX(updated_at) AS last_updated')
            ->whereNotNull('import_batch')->groupBy('import_batch')
            ->orderByDesc('last_updated')->orderBy('import_batch')->limit(5)->get();

        return view('admin.dashboard', [
            'departmentRows' => $departmentRows,
            'departmentOptions' => $active,
            'catalogue' => $catalogue,
            'metrics' => $metrics,
            'recentBatches' => $recentBatches,
            'updates' => $this->recentUpdates($recentBatches),
        ]);
    }

    private function recentUpdates(Collection $batches): Collection
    {
        $sections = [
            'program' => ['Programme', 'book', '#structure'],
            'department' => ['Department', 'building', '#departments'],
            'division' => ['Division', 'dash', '#divisions'],
            'coordinator' => ['Coordinator account', 'user', '#coordinators'],
        ];
        $actions = ['program.semester_advanced'];
        foreach (array_keys($sections) as $section) {
            foreach (['created', 'updated', 'deactivated', 'reactivated'] as $verb) {
                $actions[] = $section.'.'.$verb;
            }
        }

        // Only administrative events and safe labels reach the page. Never serialise audit payloads.
        $changes = AuditLog::query()->whereIn('action', $actions)->whereNull('student_id')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(5)
            ->get(['action', 'created_at', 'new_values->code as code', 'meta->graduation_year as batch'])
            ->map(function (AuditLog $event) use ($sections) {
                [$section, $verb] = explode('.', $event->action);
                [$name, $icon, $link] = $sections[$section];
                $label = $name.' '.$verb.($event->code ? ' · '.$event->code : '');
                if ($verb === 'semester_advanced') {
                    $label = 'Semester advanced · Class of '.$event->batch;
                    $icon = 'calendar';
                    $link = '#semesters';
                }

                return [$label, $icon, $link, $event->created_at];
            });

        // Registration and progression also touch roster rows, so this is a change time, not an import time.
        $rosterChanges = $batches->filter(fn ($batch) => $batch->last_updated)
            ->map(fn ($batch) => ['Roster updated · '.$batch->name, 'file', '#recent-batches', $batch->last_updated]);

        return $changes->concat($rosterChanges)->sortByDesc(fn ($row) => $row[3] instanceof \DateTimeInterface ? $row[3]->getTimestamp() : strtotime($row[3]))->take(5);
    }
}
