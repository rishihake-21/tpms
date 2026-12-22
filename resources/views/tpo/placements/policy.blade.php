@extends('layouts.tpo')

@section('title', 'Placement policy')
@section('nav', 'placements')

@section('content')
    @php
        $descriptions = [
            'DRIVE_ONLY' => 'Each drive decides whether placed students may apply. No university offer limit applies.',
            'ONE_OFFER' => 'After the first offer, block new applications and additional offers.',
            'SECOND_OFFER' => 'Allow one more offer for a pay increase or a dream company. Students can hold up to two active offers.',
        ];
        $activeCompanies = $companies->where('is_active', true);
    @endphp

    <div class="ph">
        <div>
            <a class="linkbtn" href="{{ route('tpo.placements') }}">← Back to placements</a>
            <h1>Placement policy</h1>
            <p class="meta">Current rule · <strong>{{ $modes[$policy->mode] }}</strong> · Version {{ $policy->version }}</p>
        </div>
    </div>
    <div class="policy-layout" data-version="{{ $policy->version }}">
        <section class="card" aria-labelledby="policy-heading">
            <div class="card-h"><h2 id="policy-heading">University offer limit</h2></div>
            <p class="meta">Offer limits include pending offers and verified placements, even off campus. Declined offers do not count.</p>
            <div class="policy-modes" role="radiogroup" aria-labelledby="policy-heading">
                @foreach ($modes as $key => $name)
                    <label class="policy-option">
                        <input type="radio" name="mode" value="{{ $key }}" @checked($policy->mode === $key)>
                        <span><strong>{{ $name }}</strong><span class="meta">{{ $descriptions[$key] }}</span></span>
                    </label>
                @endforeach
            </div>
            <div id="exceptions" @if ($policy->mode !== 'SECOND_OFFER') hidden @endif>
                <h2>Second offer exceptions</h2>
                <p class="meta">Choose either condition or both. Meeting one is enough.</p>
                <x-ui.field name="min_increase_percent" type="number" label="Minimum CTC increase (%)" min="1" max="1000" step="1"
                    :value="$policy->min_increase_percent" placeholder="Optional" hint="Use a whole percentage. Leave blank for dream companies only." />
                <div class="field">
                    <label for="company-search">Dream companies</label>
                    <input type="search" id="company-search" placeholder="Search by company name">
                    <div class="policy-companies" role="group" aria-label="Dream companies">
                        @foreach ($companies as $company)
                            <label>
                                <input type="checkbox" value="{{ $company->id }}" @checked(in_array($company->id, $policy->dream_company_ids, true))>
                                <span>{{ $company->name }}{{ $company->is_active ? '' : ' (inactive, remove before saving)' }}</span>
                            </label>
                        @endforeach
                        <p id="no-companies" class="meta" hidden>No matching companies.</p>
                    </div>
                    <div id="selected-count" class="meta" role="status"></div>
                </div>
            </div>
            <div class="notice no" role="alert" id="policy-error" tabindex="-1" hidden></div>
            <div class="policy-footer">
                <span class="meta">Changes apply across all batches.</span>
                <button type="button" class="btn btn-primary" id="save-policy">Save policy</button>
            </div>
        </section>
        <div class="stack">
            <section class="card" aria-labelledby="preview-title">
                <div class="card-h"><h2 id="preview-title">Test a second offer</h2></div>
                <p class="meta">Try the selected rule without saving. This example assumes the drive accepts placed students.</p>
                @if ($activeCompanies->isNotEmpty())
                    <form id="policy-preview">
                        <x-ui.select name="company_id" label="Prospective employer" :options="$activeCompanies->pluck('name', 'id')->all()" />
                        <div class="policy-pay">
                            <x-ui.field name="current_ctc" label="Current CTC (LPA)" type="number" step="0.01" min="0" max="1000" value="6" />
                            <x-ui.field name="proposed_ctc" label="New CTC (LPA)" type="number" step="0.01" min="0" max="1000" value="9" />
                        </div>
                        <button type="submit" class="btn btn-secondary">Check eligibility</button>
                        <div id="policy-result" class="notice" role="status" hidden></div>
                    </form>
                @else
                    <a class="linkbtn" href="{{ route('tpo.companies') }}">Add an active company to try a scenario →</a>
                @endif
            </section>
            <section class="card policy-notes">
                <div class="card-h"><h2>How TPMS applies this rule</h2></div>
                <p>A drive can still exclude students with verified placements. Academic criteria and profile checks always apply.</p>
                <p>For a salary range, TPMS checks the lower end. It checks the actual CTC again when an offer is recorded or verified.</p>
                <p>Saving a new rule keeps existing records. It can block verification of a pending offer.</p>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/placement-policy.js') }}" defer></script>
@endpush
