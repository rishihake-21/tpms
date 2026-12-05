<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Department;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * System admin dashboard. This page intentionally reports only administration and roster
 * metadata; student academic records, experience documents and placement details stay outside
 * the system-admin data scope.
 */
class AdminPageController extends Controller
{
    public function dashboard(): View
    {
        $departments = Department::query()
            ->with('program:id,name,code,is_active')
            ->withCount(['divisions as active_divisions_count' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'program_id', 'is_active']);

        $programStats = DB::table('programs')
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN is_active THEN 1 ELSE 0 END), 0) AS active')
            ->first();

        $coordinatorStats = DB::table('coordinators')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_active THEN 1 ELSE 0 END), 0) AS active, COALESCE(SUM(CASE WHEN NOT is_active THEN 1 ELSE 0 END), 0) AS inactive')
            ->first();

        $rosterStats = DB::table('student_master_list')
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN claimed_at IS NULL THEN 1 ELSE 0 END), 0) AS unclaimed, COALESCE(SUM(CASE WHEN claimed_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS claimed')
            ->first();

        $metrics = [
            'departments_total' => $departments->count(),
            'departments_active' => $departments->where('is_active', true)->count(),
            'divisions_active' => (int) $departments->sum('active_divisions_count'),
            'programs_total' => (int) ($programStats?->total ?? 0),
            'programs_active' => (int) ($programStats?->active ?? 0),
            'coordinators_active' => (int) ($coordinatorStats?->active ?? 0),
            'coordinators_inactive' => (int) ($coordinatorStats?->inactive ?? 0),
            'roster_total' => (int) ($rosterStats?->total ?? 0),
            'roster_unclaimed' => (int) ($rosterStats?->unclaimed ?? 0),
            'roster_claimed' => (int) ($rosterStats?->claimed ?? 0),
        ];

        $recentBatches = DB::table('student_master_list')
            ->select('import_batch')
            ->selectRaw('COUNT(*) AS entries')
            ->selectRaw('MAX(updated_at) AS last_updated')
            ->whereNotNull('import_batch')
            ->groupBy('import_batch')
            ->orderByDesc('last_updated')
            ->limit(5)
            ->get()
            ->map(fn ($batch) => [
                'name' => $batch->import_batch,
                'entries' => (int) $batch->entries,
                'last_updated' => $batch->last_updated,
            ])
            ->values();

        return view('admin.dashboard', [
            'departments' => $departments,
            'departmentRows' => $departments
                ->map(fn ($department) => [
                    'id' => $department->id,
                    'name' => $department->name,
                    'code' => $department->code,
                    'is_active' => (bool) $department->is_active,
                    'program_id' => (int) $department->program_id,
                    'program_name' => $department->program?->name,
                    'program_code' => $department->program?->code,
                    'active_divisions_count' => (int) $department->active_divisions_count,
                ])
                ->values(),
            'departmentOptions' => $departments
                ->where('is_active', true)
                ->map(fn ($department) => [
                    'id' => $department->id,
                    'name' => $department->name,
                    'code' => $department->code,
                    'program_id' => (int) $department->program_id,
                    'program_name' => $department->program?->name,
                    'program_code' => $department->program?->code,
                    'active_divisions_count' => (int) $department->active_divisions_count,
                ])
                ->values(),
            'metrics' => $metrics,
            'recentBatches' => $recentBatches,
        ]);
    }
}
