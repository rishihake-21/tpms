@extends('layouts.tpo')
@section('title', 'Interview schedule')
@section('nav', 'drives')

@section('content')
    <div class="ph">
        <div>
            <a class="linkbtn" href="{{ route('tpo.drives.show', $drive) }}">← Back to drive</a>
            <h1>Interview schedule</h1>
            <p class="meta">{{ $drive->company->name }} · {{ $drive->title }} · All times in {{ $timezone }}</p>
        </div>
        @if ($drive->company->is_active && $candidates->isNotEmpty())
            <button class="btn btn-primary" id="new-interviews" aria-controls="planner" aria-expanded="false">Schedule interviews</button>
        @endif
    </div>

    <div class="stack interview-page" data-drive="{{ $drive->id }}" data-timezone="{{ $timezone }}" data-limit="{{ $maxCandidates }}">
        @if (! $drive->company->is_active)
            <p class="notice wait">The company is inactive. You can still cancel upcoming bookings.</p>
        @elseif ($candidates->isEmpty())
            <div class="notice">
                <p>Shortlist applicants or move them into a recruitment round to schedule interviews.
                    <a class="linkbtn" href="{{ route('tpo.drives.show', $drive) }}#applications">Manage applications</a>
                </p>
            </div>
        @else
            <section class="card" id="planner" hidden aria-labelledby="plan-title">
                <div class="card-h">
                    <h2 id="plan-title">Plan a round</h2>
                    <button type="button" class="linkbtn" id="close-planner">Close</button>
                </div>
                <form id="booking-form">
                    <div class="plan-grid">
                        <div class="plan-fields">
                            <div class="field">
                                <label for="round">Recruitment round</label>
                                <select id="round" required>
                                    @foreach ($rounds as $value => $label)
                                        <option value="{{ $value }}" @selected($value === 'TECHNICAL')>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field">
                                <label for="starts-at">First interview · {{ $timezone }}</label>
                                <input id="starts-at" type="datetime-local" required min="{{ now($timezone)->addMinute()->format('Y-m-d\TH:i') }}">
                            </div>
                            <div class="field">
                                <label for="duration">Minutes per student</label>
                                <input id="duration" type="number" min="5" max="240" value="30" required>
                            </div>
                            <div class="field">
                                <label for="venue">Room or online meeting</label>
                                <input id="venue" type="text" required maxlength="150" placeholder="e.g. Placement Block, Room 204">
                            </div>
                        </div>
                        <div class="candidate-panel">
                            <div class="field">
                                <label for="candidate-search">Candidates</label>
                                <input id="candidate-search" type="search" placeholder="Search name or university ID">
                            </div>
                            <div class="candidate-tools">
                                <button type="button" class="linkbtn" id="select-shown">Select visible</button>
                                <button type="button" class="linkbtn" id="clear-selected">Clear selection</button>
                            </div>
                            <div class="candidate-list" role="group" aria-label="Choose candidates in interview order">
                                @foreach ($candidates as $candidate)
                                    <label class="candidate-option" data-rounds="{{ implode(',', \App\Models\Interview::roundsFor($candidate->stage)) }}">
                                        <input type="checkbox" value="{{ $candidate->id }}">
                                        <span><strong>{{ $candidate->student->full_name }}</strong>
                                            <span class="meta">{{ $candidate->student->university_id }} · {{ $candidate->stage->value === 'HR' ? 'HR' : str($candidate->stage->value)->lower()->ucfirst() }}<span class="already-booked" hidden> · Scheduled</span></span>
                                        </span>
                                        <span class="candidate-order" aria-hidden="true"></span>
                                    </label>
                                @endforeach
                                <p class="empty" id="no-candidates" hidden>No matching candidates at this stage.</p>
                            </div>
                            <div class="meta" id="candidate-count" role="status"></div>
                        </div>
                    </div>
                    <div class="plan-actions">
                        <p class="meta">Slots run back to back in selection order. Previewing checks conflicts without sending notices.</p>
                        <button class="btn btn-primary" type="submit" id="check-times" disabled>Preview schedule</button>
                    </div>
                </form>
                <div id="plan-error" role="alert" class="notice no" tabindex="-1" hidden></div>
                <div id="slot-preview" hidden>
                    <p id="preview-summary"></p>
                    <ol class="preview-list" id="preview-list"></ol>
                    <div class="plan-actions">
                        <button type="button" class="btn btn-secondary" id="edit-plan">Edit schedule</button>
                        <button type="button" class="btn btn-primary" id="save-plan">Confirm and notify</button>
                    </div>
                </div>
            </section>
        @endif

        <section class="card" id="bookings" aria-labelledby="bookings-title">
            <div class="card-h">
                <h2 id="bookings-title">Upcoming interviews</h2>
                <button type="button" class="linkbtn" id="refresh-bookings">Refresh</button>
            </div>
            <div id="bookings-error" role="alert" hidden class="notice no"></div>
            <div id="booking-rows" aria-live="polite"><div class="skel"></div></div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/interviews.js') }}" defer></script>
@endpush
