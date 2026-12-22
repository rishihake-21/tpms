<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentDriveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SavedDriveController extends Controller
{
    public function store(Request $request, int $drive, StudentDriveService $drives): RedirectResponse
    {
        $student = $this->currentStudent($request);
        // A bookmark is not permission to see a drive or to apply.
        $drives->publishedQuery($student)->findOrFail($drive, ['id']);
        DB::table('saved_drives')->insertOrIgnore(['student_id' => $student->id, 'drive_id' => $drive]);

        return back(fallback: route('student.dashboard'))->with('status', 'Drive saved.');
    }

    public function destroy(Request $request, int $drive): RedirectResponse
    {
        DB::table('saved_drives')->where('student_id', $this->currentStudent($request)->id)
            ->where('drive_id', $drive)->delete();

        return back(fallback: route('student.dashboard'))->with('status', 'Drive removed from saved drives.');
    }
}
