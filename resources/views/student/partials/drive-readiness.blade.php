@php
    $variant = match ($readiness->status) {
        'READY' => 'ok',
        'NOT_ELIGIBLE', 'LOCKED' => 'no',
        'UNAVAILABLE' => 'neutral',
        default => 'wait',
    };
@endphp
<div class="drive-readiness">
    <div class="notice {{ $variant }}" role="status">
        <div>
            <strong>{{ $readiness->label }}</strong>
            @if ($readiness->reason)
                <p>{{ $readiness->reason }}</p>
            @elseif ($readiness->canApply())
                <p>Your verified records meet the criteria and your primary resume is approved.</p>
                @if ($showReasons)
                    @php($offerRule = collect($eligibility->checks)->firstWhere('criterion', 'placement_policy'))
                    @if ($offerRule && $offerRule['actual'] > 0)
                        <p>{{ $offerRule['message'] }}</p>
                    @endif
                @endif
            @elseif ($showReasons && $readiness->status === 'NOT_ELIGIBLE')
                @foreach ($eligibility->checks as $check)
                    @if ($check['result'] === 'FAIL')
                        <p>{{ $check['message'] }}</p>
                    @endif
                @endforeach
            @elseif ($showReasons && $readiness->status === 'ACTION_REQUIRED')
                <p>Complete the steps below before you apply.</p>
            @elseif ($showReasons && !$eligibility->isEligible())
                <p>The coordinator needs to verify your records before we can confirm eligibility.</p>
            @elseif (!$eligibility->isEligible())
                <p>See the eligibility review below for the criteria that still need attention.</p>
            @endif
        </div>
    </div>
    @if (!$readiness->reason)
        @foreach (\App\Support\StudentUi::blockers($readiness->profile) as $blocker)
            <div class="drive-task">
                <a class="linkbtn" href="{{ route($blocker['route']) }}#{{ $blocker['anchor'] }}">{{ $blocker['name'] }} →</a>
                <p class="meta">{{ $blocker['hint'] }}</p>
            </div>
        @endforeach
        @if (in_array('placement_opt_out', $eligibility->failedCriteria(), true))
            <div class="drive-task">
                <a class="linkbtn" href="{{ route('student.profile') }}#sec-preferences">Review placement preferences →</a>
            </div>
        @endif
    @endif
</div>
