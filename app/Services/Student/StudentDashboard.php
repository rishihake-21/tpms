<?php

namespace App\Services\Student;

use App\Models\Student;
use App\Support\DriveReadiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

final class StudentDashboard
{
    public function __construct(private StudentDriveService $drives) {}

    public function forStudent(Student $student, Request $request): array
    {
        // Ignore malformed query strings rather than redirecting a GET back to itself.
        $input = Validator::make($request->query(), [
            'tab' => 'sometimes|in:eligible,applied,saved,shortlisted,all',
            'day' => 'sometimes|date_format:Y-m-d',
            'location' => 'nullable|string|max:150',
            'minimum' => 'nullable|numeric|between:0,9999.99',
            'q' => 'nullable|string|max:100',
            'page' => 'sometimes|integer|min:1',
        ]);
        $filters = $input->fails() ? [] : array_filter($input->validated(), fn ($value) => $value !== null);
        $today = CarbonImmutable::today(config('tpms.timezone'));
        $interviews = $student->upcomingInterviews()->get();
        $applications = $student->applications()->select(['id', 'drive_id', 'stage', 'applied_at', 'stage_updated_at'])
            ->with('drive.company:id,name')->orderByDesc('stage_updated_at')->orderByDesc('id')->get();

        return [
            'today' => $today,
            'filters' => $filters,
            'recentApplications' => $applications->take(3),
            'interviewCount' => $interviews->count(),
        ] + $this->schedule($interviews, $today, $filters['day'] ?? null)
            + $this->listings($student, $applications, $filters);
    }

    private function schedule(Collection $interviews, CarbonImmutable $today, ?string $day): array
    {
        $byDate = $interviews->groupBy(fn ($slot) => $slot->starts_at->setTimezone($today->timezone)->toDateString());
        $next = $byDate->keys()->first() ?? $today->toDateString();
        $selected = CarbonImmutable::parse($day ?? $next, $today->timezone)->startOfDay();
        $monday = $selected->startOfWeek(CarbonImmutable::MONDAY);

        return [
            'selected' => $selected,
            'week' => array_map(fn ($i) => $monday->addDays($i), range(0, 6)),
            'interviewDays' => $byDate->keys()->all(),
            'slots' => $byDate->get($selected->toDateString(), collect()),
            'nextDay' => $next,
        ];
    }

    private function listings(Student $student, Collection $applications, array $filters): array
    {
        $published = $this->drives->publishedFor($student)->keyBy('drive.id');
        $eligible = $published->filter(fn (DriveReadiness $item) => $item->canApply());
        $saved = $published->only($student->savedDriveIds());
        $shortlisted = $applications->filter(fn ($app) => $app->stage->isInRecruitment());
        $tab = $filters['tab'] ?? 'eligible';

        // Historical applications stay accessible even after the drive leaves the published list.
        $rows = match ($tab) {
            'applied' => $applications,
            'shortlisted' => $shortlisted,
            'saved' => $saved,
            'all' => $published,
            default => $eligible,
        };
        $locations = $rows->pluck('drive.location')->filter()->unique()->sort()->values();
        $query = mb_strtolower($filters['q'] ?? '');
        $matching = $rows->filter(function ($item) use ($filters, $query) {
            $drive = $item->drive;

            return (!isset($filters['location']) || $drive->location === $filters['location'])
                && (!isset($filters['minimum']) || ($drive->ctc_lpa !== null && $drive->ctc_lpa >= $filters['minimum']))
                && ($query === '' || str_contains(mb_strtolower($drive->company->name.' '.$drive->title.' '.$drive->location), $query));
        });

        $lastPage = max(1, (int) ceil($matching->count() / 5));
        $page = min($lastPage, (int) ($filters['page'] ?? 1));

        return [
            'tab' => $tab,
            'counts' => [
                'eligible' => $eligible->count(), 'applied' => $applications->count(),
                'saved' => $saved->count(), 'shortlisted' => $shortlisted->count(), 'all' => $published->count(),
            ],
            'locations' => $locations,
            'savedIds' => $saved->keys()->flip()->all(),
            'listings' => $matching->forPage($page, 5),
            'lastPage' => $lastPage,
            'pageNumber' => $page,
        ];
    }
}
