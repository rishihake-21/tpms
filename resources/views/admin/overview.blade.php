@use('App\Support\StudentUi', 'U')
@php
  $count = $metrics['departments_active'];
  $students = $metrics['roster_total'];
  $registered = $metrics['roster_claimed'];
  $vacancies = $count - $metrics['covered'];
  $missingDivisions = $count - $metrics['with_divisions'];
  $missingRosters = $count - $metrics['with_roster'];
  $emptyPrograms = $catalogue->where('departments', 0)->count();
  $steps = [];
  if ($catalogue->isEmpty()) {
      $steps[] = ['book', 'Set up a programme', 'Create or activate a programme and set its semester count.', 'Programmes', '#structure'];
  }
  if ($emptyPrograms) {
      $steps[] = ['building', 'Add departments to '.$emptyPrograms.' '.Str::plural('programme', $emptyPrograms),
          'Start with '.$catalogue->firstWhere('departments', 0)['name'].'. Each department can have its own coordinator.', 'Departments', '#departments'];
  }
  if ($missingDivisions) {
      $steps[] = ['dash', 'Set up divisions for '.$missingDivisions.' '.Str::plural('department', $missingDivisions),
          'Add or activate a class division before importing its students.', 'Divisions', '#divisions'];
  }
  if ($vacancies) {
      $steps[] = ['user', $vacancies === 1 ? 'Assign the remaining coordinator' : 'Assign coordinators to '.$vacancies.' departments',
          'Each department needs one active T&P coordinator to verify student records.', 'Assign', '#unassigned'];
  }
  if ($students > $registered) {
      $waiting = $students - $registered;
      $steps[] = ['file', 'Follow up on '.$waiting.' pending '.Str::plural('registration', $waiting),
          'Check which departments still have unregistered students and contact their coordinators.', 'Review', '#pending'];
  }
  if ($missingRosters && $metrics['with_divisions']) {
      $steps[] = ['up', $students ? 'Check '.$missingRosters.' '.Str::plural('department', $missingRosters).' without a roster' : 'Import the first student roster',
          $students ? 'Confirm which departments are taking part, then import their student lists.' : 'Download the CSV template and add the official student list to enable registration.',
          $students ? 'Check roster' : 'Import CSV', $students ? '#no-roster' : '#master-list'];
  }
  if ($students && $count && count($steps) < 2) {
      $steps[] = ['calendar', 'Review semester changes', 'Check each batch against the academic calendar before advancing students.', 'View batches', '#semesters'];
  }
  if ($students && $count && !$missingRosters && count($steps) < 2) {
      $steps[] = ['up', 'Prepare for the next intake', 'Use the university roster template when the next admission list is ready.', 'Get template', '#master-list'];
  }
  $summary = [
    ['Programmes', $catalogue->count(), 'book', '#structure'],
    ['Departments', $count, 'building', '#departments'],
    ['Coordinators', $metrics['coordinators_active'], 'user', '#coordinators'],
    ['Students on roster', number_format($students), 'file', '#department-coverage'],
  ];
  $progress = [
    ['Departments with divisions', $metrics['with_divisions'], $count, '#divisions'],
    ['Coordinator coverage', $metrics['covered'], $count, $vacancies ? '#unassigned' : '#department-coverage'],
    ['Departments with a roster', $metrics['with_roster'], $count, $missingRosters ? '#no-roster' : '#department-coverage'],
    ['Registered students', $registered, $students, $students > $registered ? '#pending' : '#department-coverage'],
  ];
@endphp

<div class="placement-dashboard admin-home" id="dashboard" data-admin-view>
  <div>
    <x-ui.campus-overview label="University administration overview" :metrics="$summary" :first="preg_match('/^system admin(istrator)?$/i', trim(auth()->user()->name)) ? '' : null">
      System Administrator <span class="cohort"><b>·</b> Sanjivani University</span>
    </x-ui.campus-overview>
  </div>
  <div class="admin-overview-grid">
    <x-ui.next-steps :steps="$steps" />
    <x-ui.card title="Work in progress" id="admin-progress">
      <x-slot:actions><a href="#department-coverage">Details</a></x-slot:actions>
      @foreach ($progress as [$label, $done, $total, $link])
        <a class="admin-progress-row" href="{{ $link }}">
          <span>{{ $label }}</span>
          <span class="progress-value">@if ($total)<strong>{{ number_format($done) }}</strong> / {{ number_format($total) }}@else No {{ $loop->last ? 'roster' : 'departments' }} yet @endif</span>
          <span class="stage-track" aria-hidden="true">@if ($done)<i style="width: {{ 100 * $done / $total }}%"></i>@endif</span>
        </a>
      @endforeach
    </x-ui.card>
    <x-ui.card id="admin-programmes" title="Programme overview">
      <x-slot:actions><a href="#structure">Manage programmes</a></x-slot:actions>
      @if ($catalogue->isNotEmpty())
        <div class="admin-catalogue">
          <table>
            <thead><tr><th>Programme</th><th>Departments</th><th>Divisions</th><th>Students</th></tr></thead>
            <tbody>
            @foreach ($catalogue as $program)
              <tr>
                <td><b>{{ $program['name'] }}</b><small>{{ $program['semesters'] }} {{ Str::plural('semester', $program['semesters']) }}</small></td>
                <td>{{ $program['departments'] }}</td><td>{{ $program['divisions'] }}</td><td>{{ number_format($program['students']) }}</td>
              </tr>
            @endforeach
            </tbody>
          </table>
        </div>
      @else
        <p class="meta">Active programmes will appear here with their departments, divisions and student counts.</p>
      @endif
    </x-ui.card>
    <x-ui.card title="Recent updates" id="admin-updates">
      @forelse ($updates as [$label, $icon, $link, $date])
        <a class="admin-update" href="{{ $link }}">
          {!! U::icon($icon, 'sm') !!}
          <span>{{ $label }}<small>{{ U::dateTime($date) }}</small></span>
          {!! U::icon('next', 'sm') !!}
        </a>
      @empty
        <p class="meta">Changes to programmes, coordinator accounts, semesters and labelled rosters will appear here.</p>
      @endforelse
    </x-ui.card>
  </div>
</div>
