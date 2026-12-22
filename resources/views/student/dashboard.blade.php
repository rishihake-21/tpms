@extends('layouts.student')
@use('App\Support\StudentUi', 'U')
@section('title', 'Dashboard')

@push('styles')
<link rel="stylesheet" href="{{ asset('student-ui/dashboard.css') }}">
@endpush

@section('content')
@php
  $sections = U::sections($completeness);
  $blockers = U::blockers($completeness);
  $done = U::sectionsDone($completeness);
  $rows = array_values(array_filter(U::academicRows($student, $completeness, $records), fn ($r) => $r['required'] || $r['shown']));
  $liveExps = array_values(array_filter($experiences, fn ($x) => $x['status'] !== 'SUPERSEDED'));
  $first = explode(' ', trim($student['full_name']))[0];
  $locked = ! empty($student['profile_locked']);
  $canApply = ! empty($completeness['can_apply']);
  $dashboardUrl = fn (array $changes = []) => route('student.dashboard', array_merge($filters, $changes));
  $tabUrl = fn ($name) => route('student.dashboard', ['day' => $filters['day'] ?? null, 'tab' => $name]).'#placement-drives';
@endphp
<div class="student-overview">
  <div class="welcome">
    <div class="welcome-copy">
      <p class="date">{!! U::icon('calendar', 'sm') !!} {{ $today->format('l, j F Y') }}</p>
      <h1>Welcome, {{ $first }}</h1>
      <p class="program">
        {{ $student['department']['program']['name'] ?? 'Programme' }} <b>·</b> {{ $student['department']['name'] ?? 'Department' }}
        <span class="cohort"><b>·</b> Class of {{ $student['graduation_year'] }}</span>
      </p>
    </div>
    <div class="campus" aria-hidden="true">
      <img class="grounds" src="{{ asset('student-ui/sanjivani-campus.jpg') }}" alt="" fetchpriority="high" width="3600" height="2400">
      <img class="building" src="{{ asset('student-ui/sanjivani-building.jpg') }}" alt="" width="2074" height="1612">
    </div>
  </div>
  <section class="overview-stats" aria-label="Placement overview">
    @foreach ([
      ['Eligible drives', $counts['eligible'], 'brief', $tabUrl('eligible')],
      ['Applications', $counts['applied'], 'file', route('student.applications')],
      ['Shortlisted', $counts['shortlisted'], 'shortlist', $tabUrl('shortlisted')],
      ['Interviews', $interviewCount, 'calendar', route('student.applications').'#interviews'],
    ] as [$label, $value, $icon, $url])
      <a href="{{ $url }}"><i>{!! U::icon($icon) !!}</i><span>{{ $label }}<b>{{ $value }}</b></span></a>
    @endforeach
  </section>
  @unless ($canApply)
    <a class="readiness-link" href="#readiness">{!! U::icon('info', 'sm') !!} {{ $locked ? 'Your profile is locked' : 'You cannot apply yet' }} · Review application readiness</a>
  @endunless
  <div class="overview-columns">
    <div class="stack">
      @include('student.dashboard.listings')
      <section class="panel">
        <div class="heading"><h2>My applications</h2><a href="{{ route('student.applications') }}">View all</a></div>
        @forelse ($recentApplications as $application)
          <a class="application-row" href="{{ route('student.applications') }}#application-{{ $application->id }}">
            @include('student.dashboard.company', ['drive' => $application->drive])
            <span>{{ str($application->stage->value)->replace('_', ' ')->lower()->ucfirst() }}</span>
          </a>
        @empty
          <p class="panel-empty">No applications yet. <a href="{{ route('student.drives') }}">Browse drives</a></p>
        @endforelse
      </section>
    </div>
    <div class="stack">
      @include('student.dashboard.schedule')
      <section class="panel">
        <div class="heading"><h2>Recent updates</h2><a href="{{ route('student.notifications') }}">View all</a></div>
        @forelse ($notifications as $notice)
          <a class="update-row" href="{{ route('student.notifications') }}#notice-{{ $notice['id'] }}">
            {!! U::icon(!empty($notice['interview_id']) ? 'calendar' : 'bell', 'sm') !!}
            <span @class(['unread' => !$notice['read']])>{{ $notice['title'] ?? $notice['subject'] ?? 'Notification' }}
              <small>{{ U::dateTime($notice['created_at']) }}</small>
            </span>
          </a>
        @empty
          <p class="panel-empty">No notifications yet.</p>
        @endforelse
      </section>
    </div>
  </div>
</div>

  <div class="stack">
    <section class="card" id="readiness" aria-labelledby="h-ready">
      <div class="card-h"><h2 id="h-ready">Application readiness</h2></div>
      <div class="ready">
        <p class="ready-state {{ $canApply ? 'ok' : 'no' }}">{{ $canApply ? 'You can apply to drives' : 'You cannot apply yet' }}</p>
        <div class="ready-bar">
          <div class="seg" role="img" aria-label="{{ $done }} of 7 sections complete">
            @foreach ($sections as $s)<i class="{{ $s['status'] === 'COMPLETE' ? 'on' : '' }}"></i>@endforeach
          </div>
          <p class="meta num">{{ $done }} of 7 sections complete</p>
        </div>
      </div>
      @foreach ($blockers as $b)
        <div class="blk">
          <div><b>{{ $b['name'] }}</b>: {{ $b['hint'] }}</div>
          <a class="btn btn-secondary" href="{{ route($b['route']) }}#{{ $b['anchor'] }}">Go to section</a>
        </div>
      @endforeach
      @if (empty($blockers) && $locked)
        <div class="blk"><div>{!! U::icon('lock', 'sm') !!} Your profile is locked (batch completed). Contact the T&amp;P office.</div></div>
      @endif
    </section>

    <section class="card" aria-labelledby="h-sec">
      <div class="card-h"><h2 id="h-sec">Profile sections</h2></div>
      <p class="meta">{{ $student['university_id'] }} · {{ $student['division']['name'] ?? $student['branch']['name'] ?? 'Division not assigned' }} · Semester {{ $student['current_semester'] }} · {{ U::admission($student['admission_type']) }}</p>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Section</th><th>Status</th><th>What to do</th><th><span class="sr">Action</span></th></tr></thead>
          <tbody>
            @foreach ($sections as $s)
              <tr>
                <td data-l="Section" class="nw"><span class="ltr">{{ $s['letter'] }}</span>{{ $s['name'] }}</td>
                <td data-l="Status">{!! U::badge('sec', $s['status']) !!}</td>
                <td data-l="What to do">@if ($s['status'] === 'COMPLETE')<span class="meta">&ndash;</span>@else{{ $s['hint'] }}@endif</td>
                <td class="act"><a class="btn btn-secondary" href="{{ route($s['route']) }}#{{ $s['anchor'] }}">Open</a></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" aria-labelledby="h-acad">
      <div class="card-h"><h2 id="h-acad">Academic records</h2><div class="acts"><a class="linkbtn" href="{{ route('student.academic') }}">View all</a></div></div>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Record</th><th>Status</th><th>Marks</th><th>Marksheet</th><th><span class="sr">Action</span></th></tr></thead>
          <tbody>
            @foreach ($rows as $row)
              <tr>
                <td data-l="Record"><b>{{ $row['label'] }}</b></td>
                <td data-l="Status">@include('student.partials.acad-status', ['row' => $row])</td>
                <td data-l="Marks">@if (U::marks($row['shown']) !== null)<span class="num">{{ U::marks($row['shown']) }}</span>@else<span class="meta">&ndash;</span>@endif</td>
                <td data-l="Marksheet">@if ($row['shown'])@include('student.partials.file-link', ['doc' => $row['shown']['document'] ?? null])@else<span class="meta">&ndash;</span>@endif</td>
                <td class="act">@include('student.partials.acad-actions', ['row' => $row, 'full' => false])</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" aria-labelledby="h-doc">
      <div class="card-h"><h2 id="h-doc">Documents</h2><div class="acts"><a class="linkbtn" href="{{ route('student.documents') }}">View all</a></div></div>
      @if (count($documents))
        <div class="list">
          @foreach ($documents as $d)
            <div class="li">
              <div class="l">
                <div class="t">{{ U::docType($d['document_type']) }}@if ($d['is_primary']) <span class="tag">Primary</span>@endif</div>
                <div class="meta">{{ $d['original_name'] }}</div>
              </div>
              <div class="r">{!! U::badge('doc', $d['status']) !!}<span class="meta num">Version {{ $d['version'] }}</span></div>
            </div>
          @endforeach
        </div>
      @else
        <p class="empty">No documents uploaded yet.</p>
      @endif
    </section>
    <section class="card" aria-labelledby="h-exp">
      <div class="card-h"><h2 id="h-exp">Experience</h2><div class="acts"><a class="linkbtn" href="{{ route('student.experience') }}">View all</a></div></div>
      @if (count($liveExps))
        <div class="list">
          @foreach ($liveExps as $x)
            <div class="li">
              <div class="l">
                <div class="t">{{ U::expType($x['type']) }} &middot; {{ $x['organization'] }} &middot; {{ $x['role_title'] }}</div>
                <div class="meta">{{ U::expDates($x) }}</div>
              </div>
              <div class="r">{!! U::badge('rec', $x['status']) !!}</div>
            </div>
          @endforeach
        </div>
      @else
        <p class="empty">Optional: add internships or work experience.</p>
      @endif
    </section>
  </div>
@include('student.partials.acad-drawers')
@endsection
