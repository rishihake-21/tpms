@use('App\Support\StudentUi', 'U')
@php
  $stages = $applications['by_stage'];
  $applicantLink = function ($stage = null) use ($selectedDrive) {
      $query = http_build_query(['stage' => $stage, 'drive_id' => $selectedDrive['id'] ?? null]);

      return '#applicants'.($query ? '?'.$query : '');
  };
  $round = collect(['SHORTLISTED', 'APTITUDE', 'TECHNICAL', 'HR'])->first(fn ($code) => !empty($stages[$code]));
  if ($applied = $stages['APPLIED'] ?? 0) {
      $next = ['Review '.$applied.' '.Str::plural('application', $applied), 'Compare verified academic records and résumés with the role requirements.', 'Review applicants', $applicantLink('APPLIED')];
  } elseif ($round) {
      $next = ['Prepare for selection rounds', 'Check candidate profiles and share interview plans with the placement office.', 'View candidates', $applicantLink($round)];
  } elseif (!empty($stages['SELECTED'])) {
      $next = ['Confirm your selections', 'Share offer details for selected candidates with the placement office.', 'View selections', $applicantLink('SELECTED')];
  } elseif (! $drives) {
      $next = ['Plan your first campus drive', 'Check your company details and share the role and eligibility criteria with the placement office.', 'View company profile', '#company'];
  } elseif (! $applications['total']) {
      $next = ['Check your hiring drives', 'Review the roles and deadlines. Candidates will appear here when they apply.', 'View hiring drives', '#drives'];
  } else {
      $next = ['Review hiring outcomes', 'Check final application stages and confirm placement details with the university.', 'View applicants', $applicantLink()];
  }
@endphp

<section id="overview" class="recruiter-section" data-screen>
  <header class="hiring-hero">
    <img src="{{ asset('student-ui/sanjivani-campus.jpg') }}" alt="" fetchpriority="high" width="3600" height="2400">
    <div>
      <p class="hiring-context">{!! U::icon('building', 'sm') !!} {{ $company->name }} <span>·</span> {{ $selectedDrive['title'] ?? 'Campus hiring' }}</p>
      <h1>{{ $next[0] }}</h1>
      <p>{{ $next[1] }}</p>
      <a class="btn" href="{{ $next[3] }}">{{ $next[2] }} {!! U::icon('next', 'sm') !!}</a>
    </div>
  </header>

  @if ($drives)
    <div class="board-toolbar">
      <div>
        <h2>Candidate pipeline</h2>
        <p class="meta">
          {{ $applications['total'] }} {{ Str::plural('application', $applications['total']) }} · {{ $applications['in_recruitment'] }} in selection rounds
          @if (!empty($stages['REJECTED']))
            · <a href="{{ $applicantLink('REJECTED') }}">{{ $stages['REJECTED'] }} rejected</a>
          @endif
        </p>
      </div>
      <div class="board-controls">
        <select id="board-drive" aria-label="Filter pipeline by hiring drive">
          <option value="">All drives ({{ count($drives) }})</option>
          @foreach ($drives as $drive)
            <option value="{{ $drive['id'] }}" @selected(($selectedDrive['id'] ?? null) === $drive['id'])>{{ $drive['title'] }} · {{ $drive['graduation_year'] }}</option>
          @endforeach
        </select>
        <nav class="view-toggle" aria-label="Candidate views">
          <span aria-current="true">{!! U::icon('dash', 'sm') !!} Board</span>
          <a href="{{ $applicantLink() }}">{!! U::icon('file', 'sm') !!} List</a>
        </nav>
      </div>
    </div>
    <div class="hiring-board">
      @foreach ($columns as $column)
        <section class="hiring-column">
          <div class="column-title">
            <h3>{{ $column['label'] }}</h3>
            <strong>{{ $column['count'] }}</strong>
          </div>
          @forelse ($column['cards'] as $card)
            <button class="candidate" type="button" data-applicant="{{ $card['id'] }}">
              <span class="candidate-top">
                <span class="candidate-avatar" aria-hidden="true">{{ Str::upper(collect(preg_split('/\s+/u', trim($card['name'])))->take(2)->map(fn ($word) => Str::substr($word, 0, 1))->implode('')) }}</span>
                <span><b>{{ $card['name'] }}</b><small>{{ $card['department'] }} · Class of {{ $card['year'] }}</small></span>
                {!! U::icon('next', 'sm') !!}
              </span>
              <span class="candidate-role">{{ $card['role'] }}</span>
              <span class="candidate-bottom">
                <span>{{ $stageNames[$card['stage']] }}</span>
                @if ($card['updated'])<time datetime="{{ $card['updated']->toIso8601String() }}">{{ U::when($card['updated'])->format('j M') }}</time>@endif
              </span>
            </button>
          @empty
            <p class="column-empty">{{ ['No applications at this stage.', 'No candidates shortlisted.', 'No assessments in progress.', 'No selections yet.'][$loop->index] }}</p>
          @endforelse
          @if ($column['count'])
            <div class="column-links">
              @foreach ($column['stages'] as $stage => $count)
                <a href="{{ $applicantLink($stage) }}">
                  @if (count($column['stages']) === 1)
                    View all {{ $count }} {!! U::icon('next', 'sm') !!}
                  @else
                    {{ $stageNames[$stage] }} ({{ $count }})
                  @endif
                </a>
              @endforeach
            </div>
          @endif
        </section>
      @endforeach
    </div>
    @if ($applications['total'])
      <div class="board-footer">
        <span>Up to three recent applications per column · Withdrawn applications excluded</span>
        <a href="{{ $applicantLink() }}">All applicants {!! U::icon('next', 'sm') !!}</a>
      </div>
    @endif
    <section class="card role-summary">
      <div class="card-h"><h2>Hiring drives</h2><a href="#drives">View all drives</a></div>
      @foreach ($selectedDrive ? [$selectedDrive] : array_slice($drives, 0, 4) as $drive)
        <a class="role-line" href="#applicants?drive_id={{ $drive['id'] }}">
          <span class="role-icon">{!! U::icon('brief') !!}</span>
          <span><strong>{{ $drive['title'] }}</strong><small>{{ $drive['location'] ?? 'Location pending' }} · Class of {{ $drive['graduation_year'] }}</small></span>
          <span><small>Application deadline</small>{{ U::dateTime($drive['application_deadline']) ?: 'To be announced' }}</span>
          <span>{{ $drive['applicants_count'] }} {{ Str::plural('applicant', $drive['applicants_count']) }}</span>
          {!! U::icon('next', 'sm') !!}
        </a>
      @endforeach
    </section>
  @else
    <div class="setup-grid">
      <section class="card">
        {!! U::icon('building') !!}
        <h2>Confirm your company details</h2>
        <p>Check the website and recruiter contact information the university has on file.</p>
        <a href="#company">{{ $company->name }} profile →</a>
      </section>
      <section class="card">
        {!! U::icon('brief') !!}
        <h2>Prepare a role description</h2>
        <p>Include the location, compensation, eligible graduation batch and application deadline.</p>
      </section>
      <section class="card">
        {!! U::icon('shortlist') !!}
        <h2>Review applications</h2>
        <p>Once the placement office publishes your drive, you can review student profiles and verified documents here.</p>
      </section>
    </div>
  @endif
</section>
