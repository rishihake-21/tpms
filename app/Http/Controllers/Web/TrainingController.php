<?php

namespace App\Http\Controllers\Web;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Student;
use App\Models\TrainingBatch;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TrainingController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    private function batches(User $user)
    {
        $query = TrainingBatch::with(['trainer', 'department']);

        return match ($user->role) {
            Role::TPO => $query,
            Role::TRAINER => $query->where('trainer_id', $user->id),
            Role::STUDENT => $query->whereHas('members', fn ($q) => $q->where('students.user_id', $user->id)),
            default => abort(403)
        };
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $batches = $this->batches($user)->withCount('members')->latest('id')->simplePaginate(20);
        $trainers = $departments = collect();
        if ($user->hasRole(Role::TPO)) {
            $trainers = User::where('role', 'trainer')->where('is_active', true)->orderBy('name')->get();
            $departments = Department::where('is_active', true)->with('program', 'divisions')->orderBy('name')->get();
        }

        return view('work.training', compact('batches', 'trainers', 'departments'));
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:140', 'skill' => 'required|string|max:90',
            'trainer_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'trainer')->where('is_active', true)],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'graduation_year' => 'required|integer|between:2000,2100', 'target' => 'required|integer|between:1,100',
            'division_id' => ['nullable', 'integer', Rule::exists('divisions', 'id')->where('department_id', $request->integer('department_id'))->where('is_active', true)],
        ]);
        $batch = DB::transaction(function () use ($data) {
            $members = Student::where('department_id', $data['department_id'])->where('graduation_year', $data['graduation_year'])
                ->when($data['division_id'] ?? null, fn ($q, $division) => $q->where('division_id', $division))
                ->whereHas('user', fn ($q) => $q->where('is_active', true))->pluck('id');
            if ($members->isEmpty()) {
                throw ValidationException::withMessages(['graduation_year' => 'No active students match this batch.']);
            }
            $batch = TrainingBatch::create(collect($data)->except('division_id')->all());
            foreach ($members->chunk(500) as $chunk) {
                $batch->members()->attach($chunk->all());
            }
            $this->audit->record('training.created', $batch, null, null, ['members' => $members->count()]);

            return $batch;
        });

        return redirect()->route('training.show', $batch->id)->with('status', 'Batch created from the current student roster.');
    }

    public function show(Request $request, int $id)
    {
        $request->validate(['session' => ['nullable', 'integer', 'min:1']]);
        $user = $request->user();
        $batch = $this->batches($user)->findOrFail($id);
        $personal = $user->hasRole(Role::STUDENT);
        $sessions = DB::table('training_sessions')->where('batch_id', $id)->orderByDesc('starts_at')->get();
        $selected = $request->filled('session') ? $sessions->firstWhere('id', $request->integer('session')) : $sessions->first();
        abort_if($request->filled('session') && ! $selected, 404);
        $members = $batch->members()->when($personal, fn ($q) => $q->where('students.user_id', $user->id))
            ->orderBy('students.university_id')->simplePaginate(30, ['students.id', 'students.full_name', 'students.university_id'])->withQueryString();
        abort_if($personal && $members->isEmpty(), 404);
        $results = DB::table('training_results')->whereIn('session_id', $sessions->pluck('id'))
            ->whereIn('student_id', $members->pluck('id'))->get()->groupBy('student_id');

        return view('work.batch', compact('batch', 'personal', 'sessions', 'selected', 'members', 'results'));
    }

    public function schedule(Request $request, int $id)
    {
        $batch = $this->batches($request->user())->findOrFail($id);
        $data = $request->validate(['title' => 'required|string|max:120', 'venue' => 'required|string|max:150',
            'kind' => 'required|in:Workshop,Assessment,Mock interview', 'starts_at' => 'required|date_format:Y-m-d\\TH:i',
            'duration_minutes' => 'nullable|integer|between:15,480']);
        // The form sends campus wall-clock time; it is stored in UTC.
        $start = Carbon::createFromFormat('Y-m-d\\TH:i', $data['starts_at'], config('tpms.timezone'))->utc();
        // Catches a mistyped year: a session cannot be deleted once saved.
        if (! $start->between(now()->subYear(), now()->addYear())) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a date within one year of today.']);
        }
        $data['starts_at'] = $start->toIso8601String();
        $data['duration_minutes'] = (int) ($data['duration_minutes'] ?? 60);
        $end = $start->copy()->addMinutes($data['duration_minutes'])->toIso8601String();
        $session = DB::transaction(function () use ($data, $batch, $end) {
            // Serialize scheduling across the trainer's batches.
            User::lockForUpdate()->findOrFail($batch->trainer_id);
            $busy = DB::table('training_sessions')->whereIn('batch_id', TrainingBatch::where('trainer_id', $batch->trainer_id)->select('id'))
                ->where('starts_at', '<', $end)
                ->whereRaw("starts_at + duration_minutes * interval '1 minute' > ?", [$data['starts_at']])->exists();
            if ($busy) {
                throw ValidationException::withMessages(['starts_at' => 'This trainer already has a session that overlaps this time.']);
            }
            $session = DB::table('training_sessions')->insertGetId(['batch_id' => $batch->id] + $data);
            $this->audit->record('training.scheduled', $batch, null, null, ['session' => $session]);

            return $session;
        });

        return redirect()->route('training.show', [$id, 'session' => $session])->with('status', 'Session scheduled.');
    }

    public function record(Request $request, int $id, int $session)
    {
        $batch = $this->batches($request->user())->findOrFail($id);
        $rows = $request->validate(['rows' => 'required|array|min:1|max:30', 'rows.*' => 'array:student_id,attendance,score,feedback',
            'rows.*.student_id' => 'required|integer|distinct', 'rows.*.attendance' => 'nullable|in:present,absent',
            'rows.*.score' => 'nullable|integer|between:0,100', 'rows.*.feedback' => 'nullable|string|max:800'])['rows'];
        DB::transaction(function () use ($request, $batch, $session, $rows) {
            $lesson = DB::table('training_sessions')->where('batch_id', $batch->id)->lockForUpdate()->find($session);
            abort_unless($lesson, 404);
            if (now()->lt($lesson->starts_at)) {
                throw ValidationException::withMessages(['session' => 'Attendance opens when the session starts.']);
            }
            $members = $batch->members()->whereIn('students.id', array_column($rows, 'student_id'))->count();
            abort_unless($members === count($rows), 404);
            $records = [];
            foreach ($rows as $row) {
                $attendance = $row['attendance'] ?? null;
                if ((! $attendance && ! empty($row['feedback'])) || ($attendance !== 'present' && isset($row['score']))) {
                    throw ValidationException::withMessages(['rows' => 'Mark attendance before giving feedback. Only present students can receive a score.']);
                }
                if (! $attendance) {
                    continue;
                }
                $records[] = ['session_id' => $session, 'student_id' => $row['student_id'], 'present' => $attendance === 'present',
                    'score' => $row['score'] ?? null, 'feedback' => $row['feedback'] ?? null, 'updated_at' => now(), 'recorded_by' => $request->user()->id];
            }
            if (! $records) {
                throw ValidationException::withMessages(['rows' => 'Mark attendance for at least one student.']);
            }
            DB::table('training_results')->upsert($records, ['session_id', 'student_id'], ['present', 'score', 'feedback', 'updated_at', 'recorded_by']);
            $this->audit->record('training.results',$batch,null,null,['session' => $session, 'count' => count($records)]);
        });

        return back()->with('status','Attendance and results saved.');
    }
}
