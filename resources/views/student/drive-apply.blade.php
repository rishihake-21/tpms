@extends('layouts.student')

@section('title', 'Apply to Drive')

@section('content')
    <div class="ph drive-heading">
        <div>
            <a href="{{ route('student.drives.show', $drive) }}" class="linkbtn" style="margin-bottom:8px;display:inline-block">← Back to drive</a>
            <h1>Review application</h1>
            <p class="meta">{{ $drive->company?->name ?? 'Company to be announced' }} · {{ $drive->title }}</p>
        </div>
    </div>

    <div class="stack drive-review">
        <section class="card">
            <div class="card-h"><h2>Before you submit</h2></div>
            @unless ($hasApplied)
                @include('student.partials.drive-readiness', ['showReasons' => false])
            @endunless
            <dl class="dl">
                <div><dt>Package</dt><dd>
                    @if ($drive->ctc_lpa !== null)
                        {{ number_format((float) $drive->ctc_lpa, 2) }}@if ($drive->ctc_max_lpa !== null && (float) $drive->ctc_max_lpa !== (float) $drive->ctc_lpa)–{{ number_format((float) $drive->ctc_max_lpa, 2) }}@endif LPA
                    @else
                        Not disclosed
                    @endif
                </dd></div>
                <div><dt>Application deadline</dt><dd>{{ $drive->application_deadline?->copy()->timezone(config('tpms.timezone', 'Asia/Kolkata'))->format('d M Y, g:i A') ?? 'Not specified' }}</dd></div>
                <div><dt>Drive date</dt><dd>{{ $drive->drive_date?->format('d M Y') ?? 'To be announced' }}</dd></div>
            </dl>
        </section>

        @if ($hasApplied)
            <section class="card">
                <div class="notice">
                    <div>
                        <strong>Already applied</strong>
                        <p>Current stage · {{ str($application->stage->value)->replace('_', ' ')->lower()->ucfirst() }}</p>
                        @if ($application->applied_at)
                            <p>Submitted {{ $application->applied_at->copy()->timezone(config('tpms.timezone', 'Asia/Kolkata'))->format('d M Y, g:i A') }}</p>
                        @endif
                    </div>
                </div>
                <a href="{{ route('student.applications') }}" class="btn btn-primary" style="margin-top:12px">View my applications</a>
            </section>
        @else
            <section class="card">
                <div class="card-h"><h2>Eligibility review</h2></div>
                <p class="meta">Only verified grades count towards academic requirements.</p>
                <div class="list">
                    @foreach ($eligibility->checks as $check)
                        @php
                            [$tone, $result] = match ($check['result']) {
                                'PASS' => ['ok', 'Met'],
                                'PENDING' => ['wait', 'Pending'],
                                'NA' => ['neutral', 'Not applicable'],
                                default => ['no', 'Not met'],
                            };
                            $label = match ($check['criterion']) {
                                'placement_opt_out' => 'Campus placement participation',
                                'already_placed' => 'Prior placement policy',
                                default => $check['label'],
                            };
                        @endphp
                        <div class="li">
                            <div class="l">
                                <div class="t">{{ $label }}</div>
                                @if ($check['message'])
                                    <p class="meta">{{ $check['message'] }}</p>
                                @elseif ($check['actual'] !== null && is_numeric($check['required']))
                                    <p class="meta">Verified {{ $check['actual'] }} · Required {{ $check['required'] }}</p>
                                @endif
                            </div>
                            <div class="r"><span class="badge b-{{ $tone }}">{{ $result }}</span></div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="card">
                <div class="card-h"><h2>Resume</h2></div>
                @if ($resume)
                    <div class="row wrap" style="align-items:center;gap:12px">
                        <div style="flex:1;min-width:180px">
                            <strong>{{ $resume->original_name }}</strong>
                            <p class="meta" style="margin:5px 0 0">Version {{ $resume->version }} · {{ ucfirst(strtolower($resume->status->value)) }}</p>
                        </div>
                        <span class="badge b-{{ $resume->status->value === 'APPROVED' ? 'ok' : ($resume->status->value === 'PENDING' ? 'wait' : 'no') }}">{{ ucfirst(strtolower($resume->status->value)) }}</span>
                    </div>
                    <a href="{{ route('student.documents') }}" class="linkbtn" style="display:inline-block;margin-top:10px">Manage documents</a>
                @else
                    <div class="notice no">No primary resume found. Upload a resume and wait for approval before applying.</div>
                    <a href="{{ route('student.documents') }}#sec-upload" class="btn btn-secondary" style="margin-top:12px">Upload resume</a>
                @endif
            </section>

            @if ($readiness->canApply())
                <section class="card">
                    <div class="card-h"><h2>Declarations</h2></div>
                    <p class="meta">Confirm all three statements to submit. Your eligibility will be checked again at submission.</p>
                    <div class="field"><label class="chk"><input type="checkbox" id="confirm-eligibility"> I confirm that I have reviewed the eligibility criteria.</label></div>
                    <div class="field"><label class="chk"><input type="checkbox" id="confirm-accuracy"> I confirm that my profile information is accurate to the best of my knowledge.</label></div>
                    <div class="field"><label class="chk"><input type="checkbox" id="consent-sharing"> I agree that {{ $drive->company?->name ?? 'the recruiting company' }} may view and download my applicant details, verified academic results and approved résumé for this drive through a time-limited link. My résumé may be shared before shortlisting, including any phone number, email or other details written in it. TPMS releases my phone and personal email fields only after shortlisting.</label></div>
                </section>

                <section class="card">
                    <div id="application-feedback" class="notice" role="status" aria-live="polite" hidden></div>
                    <div class="row wrap" style="justify-content:flex-end;gap:10px">
                        <a href="{{ route('student.drives.show', $drive) }}" class="btn btn-secondary">Cancel</a>
                        <button type="button" class="btn btn-primary" id="btn-submit-application" disabled>Submit application</button>
                    </div>
                </section>
            @else
                <div class="row wrap">
                    <a href="{{ route('student.drives') }}" class="btn btn-secondary">Browse drives</a>
                    <button type="button" class="btn btn-primary" disabled>Submit application</button>
                </div>
            @endif
        @endif
    </div>

@if ($readiness->canApply())
<script nonce="{{ Vite::cspNonce() }}">
(function () {
    'use strict';
    const checkboxes = [
        document.getElementById('confirm-eligibility'),
        document.getElementById('confirm-accuracy'),
        document.getElementById('consent-sharing')
    ];
    const submitButton = document.getElementById('btn-submit-application');
    const feedback = document.getElementById('application-feedback');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    function updateButton() {
        if (!submitButton) return;
        submitButton.disabled = !checkboxes.every((box) => box && box.checked) || submitButton.dataset.loading === 'true';
    }

    function showFeedback(message, type) {
        feedback.hidden = false;
        feedback.className = 'notice ' + type;
        feedback.textContent = message;
    }

    checkboxes.forEach((box) => box?.addEventListener('change', updateButton));
    updateButton();

    submitButton?.addEventListener('click', async function () {
        if (submitButton.disabled) return;
        submitButton.dataset.loading = 'true';
        submitButton.textContent = 'Submitting…';
        submitButton.disabled = true;
        feedback.hidden = true;

        try {
            const response = await fetch(@json(url('/api/student/drives/' . $drive->id . '/apply')), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrf ? {'X-CSRF-TOKEN': csrf} : {})
                },
                body: JSON.stringify({
                    declarations: {
                        eligibility: Boolean(checkboxes[0]?.checked),
                        accuracy: Boolean(checkboxes[1]?.checked),
                        sharing: Boolean(checkboxes[2]?.checked)
                    }
                })
            });

            const payload = await response.json().catch(() => ({}));
            if (response.status !== 201 || !payload.data?.id) {
                const errors = payload.errors ? Object.values(payload.errors).flat() : [];
                const message = errors.length ? errors.join(' ') : (payload.message || 'We could not submit your application. Please try again or contact the T&P office.');
                showFeedback(message, response.status === 409 ? 'wait' : 'no');
                return;
            }

            showFeedback('Application submitted successfully. Your application reference is #' + payload.data.id + '.', 'ok');
            submitButton.textContent = 'Application submitted';
            const applicationsLink = document.createElement('a');
            applicationsLink.href = @json(route('student.applications'));
            applicationsLink.className = 'btn btn-secondary';
            applicationsLink.style.marginTop = '12px';
            applicationsLink.textContent = 'View my applications';
            feedback.appendChild(document.createElement('br'));
            feedback.appendChild(applicationsLink);
        } catch (error) {
            showFeedback('A network error prevented submission. Please check your connection and try again.', 'no');
        } finally {
            if (submitButton.dataset.loading === 'true' && submitButton.textContent !== 'Application submitted') {
                submitButton.dataset.loading = 'false';
                submitButton.textContent = 'Submit application';
                updateButton();
            }
        }
    });
})();
</script>
@endif
@endsection
