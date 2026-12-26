@extends('layouts.tpo')
@use('App\Support\StudentUi', 'U')
@section('title', 'Dashboard')
@section('nav', 'dashboard')
@include('partials.placement-dashboard', ['area' => 'TPO portal', 'role' => 'tpo'])

@section('content')
@php
  $batch = $graduationYear ? ['graduation_year' => $graduationYear] : [];
  $live = $stats['drives']['by_status']['PUBLISHED'] ?? 0;
  $closing = $stats['drives']['closing_in_7_days'];
  $drives = route('tpo.drives', $batch + ['status' => 'PUBLISHED']);
  $offers = $stats['placements']['open_offers'];
  $offered = route('tpo.placements', $batch + ['status' => 'OFFERED']);
  $drafts = $stats['drives']['by_status']['DRAFT'] ?? 0;
  $backlog = $stats['verification_backlog'];
  $steps = [];
  if ($offers) {
    $steps[] = ['award', 'Verify '.$offers.' '.Str::plural('offer', $offers), 'Check the offer details before counting a student as placed.', 'Review offers', $offered];
  }
  if ($drafts) {
    $steps[] = ['file', 'Review '.$drafts.' draft '.Str::plural('drive', $drafts), 'Confirm eligibility and deadlines before publishing to students.', 'Open drafts', route('tpo.drives', $batch + ['status' => 'DRAFT'])];
  }
  if ($next = $closing->first()) {
    $steps[] = ['calendar', 'Check the deadline for '.$next['company'], $next['title'].' · Applications close '.U::dateTime($next['application_deadline']).'.', 'View drive', route('tpo.drives.show', $next['id'])];
  }
  if (! $steps) {
    $steps[] = $live
      ? ['check', 'Offers and drafts are up to date', 'Review applications and plan the next selection round for active drives.', 'View drives', $drives]
      : ['brief', 'Plan the next campus drive', 'Choose a company, set eligibility and add an application deadline.', 'Create drive', route('tpo.drives.create')];
  }
  $metrics = [
    ['Students', $stats['students']['total'], 'user', '#departments'],
    ['Live drives', $live, 'brief', $drives],
    ['Applications', $stats['applications']['total'], 'file', route('tpo.applications', $batch)],
    ['Open offers', $offers, 'award', $offered],
  ];
  $ctc = fn ($v) => $v === null ? '–' : number_format($v, 2).' LPA';
@endphp
<div class="placement-dashboard">
  <div>
    <x-ui.campus-overview :metrics="$metrics">
      Training &amp; Placement Office <b>·</b> Sanjivani University
    </x-ui.campus-overview>
  </div>
  <div class="dashboard-columns">
    <div class="stack">
      <x-ui.next-steps title="Needs your attention" :steps="$steps" />
      <x-ui.application-stages :applications="$stats['applications']" role="tpo" :batch="$batch" />
    </div>
    <div class="stack">
      <x-ui.placement-outcome :stats="$stats" :url="route('tpo.placements', $batch)" />
      <x-ui.card title="Coordinator reviews" id="reviews">
        <p class="meta">Department coordinators verify student submissions.</p>
        <dl class="placement-facts">
          <div><dt>Pending academic records</dt><dd>{{ $backlog['academic_records'] }}</dd></div>
          <div><dt>Pending experience entries</dt><dd>{{ $backlog['experiences'] }}</dd></div>
        </dl>
      </x-ui.card>
    </div>
  </div>
  <x-ui.card id="closing" title="Closing in the next 7 days">
    <x-slot:actions><a href="{{ $drives }}">All live drives</a></x-slot:actions>
    @forelse ($closing as $drive)
      <a class="deadline-row" href="{{ route('tpo.drives.show', $drive['id']) }}">
        <span class="company-mark">{{ Str::upper(Str::substr($drive['company'], 0, 1)) }}</span>
        <span><strong>{{ $drive['company'] }}</strong><small>{{ $drive['title'] }}</small></span>
        <time datetime="{{ $drive['application_deadline']->toIso8601String() }}" @class(['due-today' => $drive['application_deadline'] < now()->addDay()])>
          {{ U::dateTime($drive['application_deadline']) }}
          @if ($drive['application_deadline'] < now()->addDay())<small>Under 24 hours</small>@endif
        </time>
        {!! U::icon('next', 'sm') !!}
      </a>
    @empty
      <p class="meta">No drives close in the next 7 days.</p>
    @endforelse
  </x-ui.card>
  <x-ui.card id="departments" title="Departments">
    <x-slot:actions><a href="{{ route('tpo.reports', $batch) }}">Full reports</a></x-slot:actions>
    <div class="tbl-wrap">
      <table class="tbl nums">
        <thead><tr><th>Department</th><th>Students</th><th>Applied</th><th>Placed</th><th>Unplaced</th><th>Placement %</th><th>Highest CTC</th><th>Average CTC</th></tr></thead>
        <tbody>
          @forelse ($departments as $r)
            <tr>
              <td><strong>{{ $r['code'] }} · {{ $r['name'] }}</strong><span class="sub">{{ $r['program_code'] }} · {{ $r['program'] }}</span></td>
              <td data-l="Students">{{ $r['students'] }}</td><td data-l="Applied">{{ $r['applied'] }}</td>
              <td data-l="Placed">{{ $r['placed'] }}</td><td data-l="Unplaced">{{ $r['unplaced'] }}</td>
              <td data-l="Placement %">{{ $r['placement_percentage'] === null ? '–' : $r['placement_percentage'].'%' }}</td>
              <td data-l="Highest CTC">{{ $ctc($r['highest_ctc_lpa']) }}</td><td data-l="Average CTC">{{ $ctc($r['average_ctc_lpa']) }}</td>
            </tr>
          @empty
            <tr><td colspan="8">No students in this batch.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </x-ui.card>
  <x-ui.card id="companies" title="Companies">
    <x-slot:actions><a href="{{ route('tpo.reports', $batch) }}#sec-companies">All companies</a></x-slot:actions>
    <div class="tbl-wrap">
      <table class="tbl nums">
        <thead><tr><th>Company</th><th>Drives</th><th>Applications</th><th>Selected</th><th>Placed</th><th>Highest CTC</th></tr></thead>
        <tbody>
          @forelse ($companies as $r)
            <tr>
              <td><strong>{{ $r['company'] }}</strong></td><td data-l="Drives">{{ $r['drives'] }}</td>
              <td data-l="Applications">{{ $r['applications'] }}</td><td data-l="Selected">{{ $r['students_selected'] }}</td>
              <td data-l="Placed">{{ $r['students_placed'] }}</td><td data-l="Highest CTC">{{ $ctc($r['highest_ctc_lpa']) }}</td>
            </tr>
          @empty
            <tr><td colspan="6">No companies for this batch yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </x-ui.card>
</div>
@endsection
