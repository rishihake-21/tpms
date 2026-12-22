<div id="interview-{{ $slot->id }}" class="booking student-booking">
    <div>
        <strong>{{ $slot->timeLabel() }}</strong>
        <p class="meta">{{ config('tpms.timezone') }} · {{ \App\Models\Interview::ROUNDS[$slot->round] }} interview</p>
    </div>
    <div>
        <strong>{{ $slot->application->drive->company->name }}</strong>
        <p class="meta">{{ $slot->application->drive->title }}</p>
    </div>
    <div>
        @if (filter_var($slot->venue, FILTER_VALIDATE_URL) && str_starts_with($slot->venue, 'https://'))
            <a class="linkbtn" href="{{ $slot->venue }}" target="_blank" rel="noopener noreferrer">Join online meeting ↗</a>
        @else
            <span class="cap">Venue</span>
            <p>{{ $slot->venue }}</p>
        @endif
    </div>
</div>
