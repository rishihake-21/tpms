@extends('layouts.student')

@section('title', 'Drive Details')

@section('content')
    <div class="ph drive-heading">
        <div>
            <a href="{{ route('student.drives') }}" class="linkbtn" style="margin-bottom:8px;display:inline-block">← Back to drives</a>
            <h1>{{ $drive->company?->name ?? 'Company to be announced' }} — {{ $drive->title }}</h1>
            <p class="meta">{{ $drive->employment_type ? str_replace('_', ' ', $drive->employment_type) . ' · ' : '' }}Batch {{ $drive->graduation_year }}</p>
        </div>
        <span class="badge b-{{ $drive->status->value === 'PUBLISHED' ? 'ok' : ($drive->status->value === 'CLOSED' ? 'no' : 'wait') }}">{{ str_replace('_', ' ', $drive->status->value) }}</span>
    </div>

    <div class="stack">
        @if (session('status'))
            <div class="notice ok" role="status">{{ session('status') }}</div>
        @endif

        <div class="grid drive-detail">
            <div class="c7 stack">
                <section class="card">
                    <div class="card-h"><h2>About this drive</h2></div>
                    @if ($drive->description)
                        <p style="color:var(--text);line-height:1.6;white-space:pre-line">{{ $drive->description }}</p>
                    @else
                        <p class="meta">No additional company description has been provided.</p>
                    @endif
                    @if ($drive->additional_requirements)
                        <div style="margin-top:18px;padding-top:18px;border-top:1px solid var(--border-row)">
                            <h3 style="font:600 14px var(--font);margin:0 0 8px;color:var(--text-muted)">Additional requirements</h3>
                            <p style="color:var(--text);line-height:1.6;white-space:pre-line">{{ $drive->additional_requirements }}</p>
                        </div>
                    @endif
                </section>

                <section class="card">
                    <div class="card-h"><h2>Drive details</h2></div>
                    <dl class="dl">
                        <div><dt>Package</dt><dd>
                            @if ($drive->ctc_lpa !== null)
                                {{ number_format((float) $drive->ctc_lpa, 2) }}@if ($drive->ctc_max_lpa !== null && (float) $drive->ctc_max_lpa !== (float) $drive->ctc_lpa)–{{ number_format((float) $drive->ctc_max_lpa, 2) }}@endif LPA
                            @else
                                Not disclosed
                            @endif
                        </dd></div>
                        <div><dt>Employment type</dt><dd>{{ $drive->employment_type ? str_replace('_', ' ', $drive->employment_type) : 'Not specified' }}</dd></div>
                        <div><dt>Location</dt><dd>{{ $drive->location ?: 'Not specified' }}</dd></div>
                        <div><dt>Drive date</dt><dd>{{ $drive->drive_date?->format('d M Y') ?? 'To be announced' }}</dd></div>
                        <div><dt>Application deadline</dt><dd>{{ $drive->application_deadline?->copy()->timezone(config('tpms.timezone', 'Asia/Kolkata'))->format('d M Y, g:i A') ?? 'Not specified' }}</dd></div>
                        <div><dt>Target departments</dt><dd>
                            @if ($drive->departments->isNotEmpty())
                                {{ $drive->departments->map(fn ($department) => trim(($department->program?->name ? $department->program->name . ' · ' : '') . $department->code . ' — ' . $department->name))->unique()->implode(', ') }}
                            @else
                                {{ $drive->branches->pluck('name')->filter()->unique()->implode(', ') ?: 'Check with the T&P office' }}
                            @endif
                        </dd></div>
                        <div><dt>Your division</dt><dd>{{ $student->division?->name ?? $student->branch?->name ?? 'Not assigned' }}</dd></div>
                        <div><dt>Graduation year</dt><dd>{{ $drive->graduation_year }}</dd></div>
                    </dl>
                </section>

                <section class="card">
                    <div class="card-h"><h2>Eligibility criteria</h2></div>
                    @php
                        $criteria = $drive->eligibility ? array_filter([
                            'Minimum CGPA' => [$drive->eligibility->min_cgpa, ''],
                            '10th percentage' => [$drive->eligibility->min_tenth_percentage, '%'],
                            '12th percentage' => [$drive->eligibility->min_twelfth_percentage, '%'],
                            'Diploma percentage' => [$drive->eligibility->min_diploma_percentage, '%'],
                            'Maximum active backlogs' => [$drive->eligibility->max_active_backlogs, ''],
                            'Maximum total backlogs' => [$drive->eligibility->max_total_backlogs, ''],
                        ], fn ($criterion) => $criterion[0] !== null) : [];
                    @endphp
                    @if ($criteria)
                        <div class="list">
                            @foreach ($criteria as $label => $criterion)
                                <div class="li"><div class="l"><div class="t">{{ $label }}</div></div><div class="r"><strong>{{ $criterion[0] }}{{ $criterion[1] }}</strong></div></div>
                            @endforeach
                            @if ($drive->eligibility->diploma_counts_as_twelfth && $drive->eligibility->min_twelfth_percentage !== null)
                                <div class="li"><p class="meta">Lateral-entry students may use a diploma in place of 12th marks.</p></div>
                            @endif
                        </div>
                    @else
                        <p class="meta">This drive has no academic cutoffs. You still need verified academic records and an approved primary resume.</p>
                    @endif
                </section>
            </div>

            <div class="c5 sticky-side">
                <section class="card">
                    <div class="card-h"><h2>Your application</h2></div>
                    @if ($hasApplied)
                        <p>Application stage · {{ str($application->stage->value)->replace('_', ' ')->lower()->ucfirst() }}</p>
                        <a href="{{ route('student.applications') }}" class="btn btn-secondary">View my applications</a>
                    @else
                        @include('student.partials.drive-readiness', ['showReasons' => true])
                        @if ($readiness->canApply())
                            <a href="{{ route('student.drives.apply', $drive) }}" class="btn btn-primary">Review application →</a>
                        @elseif (!$readiness->reason)
                            <a href="{{ route('student.drives.apply', $drive) }}" class="linkbtn">See full eligibility review →</a>
                        @endif
                    @endif
                </section>
            </div>
        </div>
    </div>
@endsection
