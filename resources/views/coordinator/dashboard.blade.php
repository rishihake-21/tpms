@extends('layouts.coordinator')
@section('title', 'Dashboard')
@section('nav', 'dashboard')
@include('partials.placement-dashboard', ['area' => 'Coordinator portal', 'role' => 'coordinator'])

@section('content')
@php
  $batch = $graduationYear ? ['graduation_year' => $graduationYear] : [];
  $s = $stats['students'];
  $v = $stats['verification_queue'];
  $a = $stats['applications'];
  $pending = $v['academic_records'] + $v['experiences'] + $v['documents'];
  $queue = route('coordinator.queue', $batch);
  $drives = route('coordinator.drives', $batch + ['status' => 'PUBLISHED']);
  $steps = [];
  foreach ([
    ['academic', 'book', $v['academic_records'], 'academic record', 'Compare marks with the uploaded marksheets so students can apply.'],
    ['document', 'file', $v['documents'], 'document', 'Check that each file is legible and matches its document type.'],
    ['experience', 'brief', $v['experiences'], 'experience entry', 'Confirm the role and dates against the supporting certificate.'],
  ] as [$type, $icon, $count, $name, $hint]) {
    if ($count) {
      $steps[] = [$icon, 'Verify '.$count.' '.Str::plural($name, $count), $hint, 'Review', route('coordinator.queue', $batch + ['type' => $type])];
    }
  }
  if ($open = $v['open_reupload_requests']) {
    $steps[] = ['up', $open.' open re-upload '.Str::plural('request', $open), 'Check which students still need to send replacement files.', 'Follow up', route('coordinator.reuploads', $batch + ['status' => 'OPEN'])];
  }
  if (! $steps) {
    $steps[] = $stats['active_drives']
      ? ['check', 'Verification is up to date', 'Check drive deadlines and remind eligible students to apply.', 'View drives', $drives]
      : ['check', 'Verification is up to date', 'Check the department roster before the next placement drive.', 'View students', route('coordinator.students', $batch)];
  }
  $metrics = [
    ['Students', $s['total'], 'user', route('coordinator.students', $batch)],
    ['To verify', $pending, 'check', $queue],
    ['Active drives', $stats['active_drives'], 'brief', $drives],
    ['Applications', $a['total'], 'file', route('coordinator.applications', $batch)],
  ];
@endphp
<div class="placement-dashboard">
  <div>
    <x-ui.campus-overview :metrics="$metrics">
      T&amp;P Coordinator <b>·</b> {{ $department['name'] }}
      @if (!empty($department['program']['code']))<span class="cohort"><b>·</b> {{ $department['program']['code'] }}</span>@endif
    </x-ui.campus-overview>
  </div>
  <div class="dashboard-columns">
    <div class="stack">
      <x-ui.next-steps :steps="$steps" />
      <x-ui.application-stages :applications="$a" role="coordinator" :batch="$batch" />
    </div>
    <div class="stack">
      <x-ui.placement-outcome :stats="$stats" :url="route('coordinator.placements', $batch)" />
      <x-ui.card id="semesters" title="Students by semester">
        <x-slot:actions><a href="{{ route('coordinator.students', $batch) }}">Directory</a></x-slot:actions>
        <p class="meta">{{ $a['students_applied'] }} {{ Str::plural('student', $a['students_applied']) }} applied · {{ $s['lateral_entry'] }} lateral entry</p>
        @forelse ($s['by_semester'] as $sem => $count)
          <a class="semester-row" href="{{ route('coordinator.students', $batch + ['semester' => $sem]) }}">
            Semester {{ $sem }} <strong>{{ $count }}</strong>
          </a>
        @empty
          <p class="meta">No students in this batch.</p>
        @endforelse
      </x-ui.card>
    </div>
  </div>
</div>
@endsection
