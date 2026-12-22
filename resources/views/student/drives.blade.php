@extends('layouts.student')

@section('title', 'Placement drives')

@section('content')
    <x-ui.page-header title="Placement drives"
        :meta="e('Published drives'.(($studentGroup = $student->division?->name ?? $student->branch?->name) ? ' · '.$studentGroup.' · Batch '.$student->graduation_year : '').'. Open drives are sorted by deadline.')">
        <a href="{{ route('student.documents') }}#sec-upload" class="btn btn-secondary">Review my resume</a>
    </x-ui.page-header>

    @if ($totalCount)
        <nav class="drive-filters" aria-label="Filter placement drives">
            <a href="{{ route('student.drives') }}" @if (!$readyOnly) aria-current="page" @endif>All drives <span>{{ $totalCount }}</span></a>
            <a href="{{ route('student.drives', ['ready' => 1]) }}" @if ($readyOnly) aria-current="page" @endif>Ready to apply <span>{{ $readyCount }}</span></a>
        </nav>
    @endif

    @if ($drives->isNotEmpty())
        <section class="card flush" aria-label="Placement drives">
            <ul class="drives">
                @foreach ($drives as $item)
                    @php
                        $drive = $item->drive;
                        $c = $drive->eligibility;
                        $crit = $c ? array_filter([
                            $c->min_cgpa !== null ? 'CGPA ≥ '.$c->min_cgpa : null,
                            $c->min_tenth_percentage !== null ? '10th ≥ '.$c->min_tenth_percentage.'%' : null,
                            $c->min_twelfth_percentage !== null ? '12th ≥ '.$c->min_twelfth_percentage.'%' : null,
                            $c->min_diploma_percentage !== null ? 'Diploma ≥ '.$c->min_diploma_percentage.'%' : null,
                            $c->max_active_backlogs !== null ? 'Active backlogs ≤ '.$c->max_active_backlogs : null,
                            $c->max_total_backlogs !== null ? 'Total backlogs ≤ '.$c->max_total_backlogs : null,
                        ]) : [];
                        $hours = $drive->application_deadline ? now()->diffInHours($drive->application_deadline, false) : null;
                        $left = match (true) {
                            $hours === null => null,
                            $hours <= 0 => 'Closed',
                            $hours < 1 => 'Closes in under an hour',
                            $hours < 24 => 'Closes in under 24 hours',
                            $hours < 24 * 7 => (int) ceil($hours / 24).' days left',
                            default => null,
                        };
                    @endphp
                    <li class="drive">
                        <div class="drive-main">
                            <div class="drive-co">{{ $drive->company?->name ?? 'Company to be announced' }}</div>
                            <a class="drive-t" href="{{ route('student.drives.show', $drive->id) }}">{{ $drive->title }}</a>
                            <div class="drive-status" data-status="{{ $item->status }}">
                                @if ($item->application)
                                    Application · {{ str($item->application->stage->value)->replace('_', ' ')->lower()->ucfirst() }}
                                @else
                                    {{ $item->label }}
                                @endif
                            </div>
                            @if ($item->reason)
                                <p class="meta">{{ $item->reason }}</p>
                            @elseif ($item->status === 'NOT_ELIGIBLE')
                                <p class="meta">{{ collect($item->eligibility->checks)->firstWhere('result', 'FAIL')['message'] }}</p>
                            @elseif ($item->status === 'ACTION_REQUIRED')
                                <p class="meta">{{ collect(\App\Support\StudentUi::blockers($item->profile))->where('status', '!=', 'IN_REVIEW')->pluck('name')->implode(' · ') }}</p>
                            @endif
                            @if ($crit)
                                <ul class="crit" aria-label="Eligibility">@foreach ($crit as $criterion)<li>{{ $criterion }}</li>@endforeach</ul>
                            @else
                                <p class="meta" style="margin:8px 0 0">No academic thresholds listed</p>
                            @endif
                        </div>
                        <div class="drive-pay">
                            @if ($drive->ctc_lpa !== null)
                                {{ number_format((float) $drive->ctc_lpa, 2) }}@if ($drive->ctc_max_lpa !== null && (float) $drive->ctc_max_lpa !== (float) $drive->ctc_lpa)–{{ number_format((float) $drive->ctc_max_lpa, 2) }}@endif <small>LPA</small>
                            @else
                                <span class="meta">Not disclosed</span>
                            @endif
                        </div>
                        <div class="drive-due">
                            <span class="cap">Apply by</span>
                            @if ($drive->application_deadline)
                                @php($deadlineLocal = $drive->application_deadline->copy()->timezone(config('tpms.timezone', 'Asia/Kolkata')))
                                <b>{{ $deadlineLocal->format('d M Y') }}</b>
                                <span class="meta">{{ $deadlineLocal->format('g:i A') }}@if ($left) <span class="due{{ $hours < 72 ? ' soon' : '' }}">{{ $left }}</span>@endif</span>
                            @else
                                <span class="meta">Deadline not set</span>
                            @endif
                        </div>
                        <div class="drive-controls">
                            @if ($item->canApply())
                                <a href="{{ route('student.drives.apply', $drive) }}" class="btn btn-primary">Review &amp; apply</a>
                            @elseif ($item->application)
                                <a href="{{ route('student.applications') }}" class="btn btn-secondary">My applications</a>
                            @else
                                <a href="{{ route('student.drives.show', $drive) }}" class="btn btn-secondary">View drive</a>
                            @endif
                            @include('student.partials.bookmark')
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
        <p class="meta" style="margin-top:12px">Eligibility and profile readiness are checked again when you submit an application.</p>
    @elseif ($readyOnly && $totalCount)
        <section class="card">
            <h2>No drives are ready to apply for yet</h2>
            <p class="meta">Open a drive to see its requirements and any outstanding profile checks.</p>
            <a class="linkbtn" href="{{ route('student.drives') }}">View all drives</a>
        </section>
    @else
        <section class="card">
            <p class="empty">No published placement drives are available right now. Check again later or contact your T&amp;P coordinator if you think a drive should be visible.</p>
        </section>
    @endif
@endsection
