@use('App\Support\StudentUi', 'U')
@php
    $history = in_array($tab, ['applied', 'shortlisted'], true);
    $filtering = isset($filters['q']) || isset($filters['location']) || isset($filters['minimum']);
    $tabs = ['eligible' => 'Eligible', 'applied' => 'Applied', 'saved' => 'Saved'];
    if ($tab === 'shortlisted') $tabs = ['shortlisted' => 'Shortlisted', 'applied' => 'Applied'];
    if ($tab === 'all') $tabs = ['all' => 'All drives', 'eligible' => 'Eligible', 'saved' => 'Saved'];
@endphp
<section class="panel listing-panel" id="placement-drives" aria-labelledby="listings-title">
    <div class="heading">
        <h2 id="listings-title">Placement drives</h2>
        <a href="{{ route('student.drives') }}">View all drives</a>
    </div>
    <div class="listing-nav">
        @foreach ($tabs as $key => $name)
            <a href="{{ $tabUrl($key) }}" @if ($key === $tab) aria-current="true" @endif>{{ $name }} <small>{{ $counts[$key] }}</small></a>
        @endforeach
        <button type="button" aria-expanded="{{ $filtering ? 'true' : 'false' }}" aria-controls="listing-filters" aria-label="Filter drives">
            {!! U::icon('filter', 'sm') !!}<span>Filters</span>
        </button>
    </div>
    <form id="listing-filters" method="get" action="{{ route('student.dashboard') }}#placement-drives" @if (!$filtering) hidden @endif>
        <input type="hidden" name="tab" value="{{ $tab }}">
        @isset($filters['day'])<input type="hidden" name="day" value="{{ $filters['day'] }}">@endisset
        <label>Company or role<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
        <label>Location
            <select name="location">
                <option value="">All locations</option>
                @foreach ($locations as $city)
                    <option @selected(($filters['location'] ?? '') === $city)>{{ $city }}</option>
                @endforeach
            </select>
        </label>
        <label>Minimum LPA<input type="number" step="0.01" min="0" max="9999.99" name="minimum" value="{{ $filters['minimum'] ?? '' }}"></label>
        <button class="btn btn-primary">Apply filters</button>
        <a href="{{ $tabUrl($tab) }}">Reset</a>
    </form>
    @if ($listings->isEmpty())
        <div class="panel-empty">
            @if ($filtering)
                No matching drives. <a href="{{ $tabUrl($tab) }}">Clear filters</a>
            @elseif ($tab === 'saved')
                Bookmark a drive to find it here. <a href="{{ route('student.drives') }}">Browse drives</a>
            @elseif ($history)
                {{ $tab === 'shortlisted' ? 'No active shortlists.' : 'No applications yet.' }} <a href="{{ route('student.drives') }}">Browse drives</a>
            @else
                {{ $counts['all'] ? 'No drives are ready to apply for yet.' : 'No published drives are available for your batch.' }}
                @if ($counts['all'])<a href="{{ route('student.drives') }}">Check requirements</a>@endif
            @endif
        </div>
    @else
        <table class="opportunities">
            <thead><tr>
                <th>Company &amp; role</th><th>Package</th><th>{{ $history ? 'Stage' : 'Apply by' }}</th>
                <th><span class="sr">{{ $history ? 'View application' : 'Save' }}</span></th>
            </tr></thead>
            <tbody>
                @foreach ($listings as $item)
                    @php
                        $drive = $item->drive;
                        $url = $history
                            ? route('student.applications').'#application-'.$item->id
                            : route($item->canApply() ? 'student.drives.apply' : 'student.drives.show', $drive);
                        $due = $drive->application_deadline?->copy()->setTimezone($today->timezone);
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ $url }}">@include('student.dashboard.company')</a>
                            @if (!$history && !$item->canApply())
                                <small class="listing-status">{{ $item->label }}</small>
                            @endif
                        </td>
                        <td>
                            @if ($drive->ctc_lpa === null)
                                Not disclosed
                            @else
                                ₹{{ $drive->ctc_lpa }}@if ($drive->ctc_max_lpa > $drive->ctc_lpa)–{{ $drive->ctc_max_lpa }}@endif LPA
                            @endif
                        </td>
                        <td>
                            @if ($history)
                                {{ str($item->stage->value)->replace('_', ' ')->lower()->ucfirst() }}
                            @elseif ($due)
                                <time datetime="{{ $due->toIso8601String() }}" title="{{ $due->format('j M Y, g:i A T') }}" @class(['due-today' => $due->isSameDay($today)])>
                                    {{ $due->isSameDay($today) ? 'Today' : ($due->isSameDay($today->addDay()) ? 'Tomorrow' : $due->format('j M')) }}
                                    <small>{{ $due->format('g:i A') }}</small>
                                </time>
                            @else
                                Not set
                            @endif
                        </td>
                        <td>
                            @if ($history)
                                <a class="icon-btn" href="{{ $url }}" aria-label="View application for {{ $drive->title }}">{!! U::icon('next', 'sm') !!}</a>
                            @else
                                @include('student.partials.bookmark')
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($lastPage > 1)
            <nav class="listing-pages" aria-label="Drive pages">
                @if ($pageNumber > 1)<a href="{{ $dashboardUrl(['page' => $pageNumber - 1]) }}#placement-drives">Previous</a>@endif
                <span>Page {{ $pageNumber }} of {{ $lastPage }}</span>
                @if ($pageNumber < $lastPage)<a href="{{ $dashboardUrl(['page' => $pageNumber + 1]) }}#placement-drives">Next</a>@endif
            </nav>
        @endif
    @endif
</section>
