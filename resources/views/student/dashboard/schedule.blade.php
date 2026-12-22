@use('App\Support\StudentUi', 'U')
@use('App\Models\Interview')
@php $dayUrl = fn ($date) => $dashboardUrl(['day' => $date]).'#schedule'; @endphp
<section class="panel schedule" id="schedule" aria-labelledby="schedule-title">
    <div class="heading">
        <h2 id="schedule-title">My schedule</h2>
        <a href="{{ route('student.applications') }}#interviews" aria-label="Full interview schedule">{!! U::icon('calendar', 'sm') !!}</a>
    </div>
    <div class="month">
        <strong>{{ $selected->format('F Y') }}</strong>
        <a href="{{ $dayUrl($selected->subWeek()->toDateString()) }}" aria-label="Previous week">{!! U::icon('prev', 'sm') !!}</a>
        <a href="{{ $dayUrl($selected->addWeek()->toDateString()) }}" aria-label="Next week">{!! U::icon('next', 'sm') !!}</a>
    </div>
    <div class="days">
        @foreach ($week as $day)
            @php $booked = in_array($day->toDateString(), $interviewDays, true); @endphp
            <a href="{{ $dayUrl($day->toDateString()) }}" @class(['booked' => $booked])
               aria-label="{{ $day->format('l, j F Y') }}{{ $booked ? ', interview scheduled' : '' }}"
               @if ($day->isSameDay($selected)) aria-current="date" @endif>
                {{ substr($day->format('D'), 0, 2) }}<b>{{ $day->day }}</b>
            </a>
        @endforeach
    </div>
    @forelse ($slots as $slot)
        @php
            $start = $slot->starts_at->setTimezone($today->timezone);
            $end = $slot->ends_at->setTimezone($today->timezone);
            $online = filter_var($slot->venue, FILTER_VALIDATE_URL) && str_starts_with($slot->venue, 'https://');
        @endphp
        <article class="slot">
            <div class="slot-time">{{ $start->isSameDay($today) ? 'Today' : $start->format('j M') }} · {{ $start->format('g:i A') }} – {{ $end->format($start->isSameDay($end) ? 'g:i A T' : 'j M, g:i A T') }}</div>
            <h3>{{ $slot->application->drive->company->name }} <span>· {{ Interview::ROUNDS[$slot->round] }} interview</span></h3>
            @if ($online)
                <a href="{{ $slot->venue }}" target="_blank" rel="noopener noreferrer">Join online meeting</a>
            @else
                <p class="meta">{{ $slot->venue }}</p>
            @endif
            <a class="btn btn-primary" href="{{ route('student.applications') }}#interview-{{ $slot->id }}">View interview</a>
        </article>
    @empty
        <div class="slot">
            <p>No upcoming interviews on {{ $selected->format('j M') }}.</p>
            @if ($interviewCount)
                <a href="{{ $dayUrl($nextDay) }}">Next interview · {{ \Carbon\CarbonImmutable::parse($nextDay)->format('j M') }}</a>
            @elseif (!$today->isSameDay($selected))
                <a href="{{ $dayUrl($today->toDateString()) }}">Back to today</a>
            @endif
        </div>
    @endforelse
</section>
