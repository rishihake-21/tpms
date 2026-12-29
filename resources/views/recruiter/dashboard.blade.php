@php
  $portal = [
    'key' => 'recruiter',
    'label' => 'Recruiter',
    'role' => 'Recruiter',
    'profile' => null,
    'nav' => [
      ['label' => 'Overview', 'items' => [
        ['overview', 'Dashboard', 'dash', '#overview'],
      ]],
      ['label' => 'Recruitment', 'items' => [
        ['hiring', 'Jobs & shortlists', 'file', route('recruiter.hiring')],
        ['drives', 'Hiring drives', 'brief', '#drives'],
        ['applicants', 'Applicants', 'user', '#applicants'],
      ]],
      ['label' => 'Organization', 'items' => [
        ['company', 'Company profile', 'building', '#company'],
      ]],
    ],
  ];
  $active = 'overview';
@endphp
@extends('layouts.portal')

@section('title', 'Dashboard')
@include('partials.university', ['area' => 'Recruiter portal', 'home' => route('recruiter.dashboard')])
@push('styles')
<link rel="stylesheet" href="{{ asset('css/recruiter-workspace.css') }}">
@endpush

@push('topbar')
  <a class="recruiter-company" href="#company">
    <svg class="icon sm" aria-hidden="true"><use href="#i-building"/></svg>
    <span>{{ $company->name }}</span>
  </a>
@endpush

@section('content')
<div class="recruiter-page">
  @php
    $stageNames = ['APPLIED' => 'Applied', 'SHORTLISTED' => 'Shortlisted', 'APTITUDE' => 'Aptitude', 'TECHNICAL' => 'Technical', 'HR' => 'HR', 'SELECTED' => 'Selected', 'OFFER_RECEIVED' => 'Offer received', 'PLACED' => 'Placed', 'REJECTED' => 'Rejected'];
  @endphp
  @include('recruiter.overview')

  <section id="drives" data-screen hidden class="recruiter-section">
    <div class="card-h"><h1>Hiring drives</h1><a href="#company">{{ $company->name }} · Company profile</a></div>
    <div id="drive-grid" class="grid recruiter-drive-grid">
      @forelse ($drives as $drive)
        @php
          $closed = $drive['status'] === 'CLOSED';
          $advanced = $drive['applicants_count'] - ($drive['stages']['APPLIED'] ?? 0) - ($drive['stages']['REJECTED'] ?? 0);
          $ctc = $drive['ctc_lpa'];
          $maximum = $drive['ctc_max_lpa'];
        @endphp
        <article class="rw-drive-card">
          <div class="rw-drive-top">
            <svg class="icon" aria-hidden="true"><use href="#i-brief"/></svg>
            <span @class(['rw-status', 'closed' => $closed])>{{ $closed ? 'Closed' : 'Published' }}</span>
          </div>
          <h3>{{ $drive['title'] }}</h3>
          <p class="rw-drive-meta">{{ $drive['employment_type'] ?? 'Type not listed' }} · {{ $drive['location'] ?? 'Location not listed' }}</p>
          @if ($drive['application_deadline'])
            <p class="rw-drive-meta">Deadline · {{ \App\Support\StudentUi::dateTime($drive['application_deadline']) }}</p>
          @endif
          <div class="rw-drive-counts">
            <div><span>Applicants</span><b>{{ $drive['applicants_count'] }}</b></div>
            <div><span>Shortlisted or later</span><b>{{ $advanced }}</b></div>
            <div><span>Package</span><b>{{ $ctc === null ? 'Not listed' : $ctc.($maximum && $maximum != $ctc ? '–'.$maximum : '').' LPA' }}</b></div>
            <div><span>Graduation batch</span><b>{{ $drive['graduation_year'] }}</b></div>
          </div>
          <a class="rw-drive-open" href="#applicants?drive_id={{ $drive['id'] }}">View applicants →</a>
        </article>
      @empty
        <p class="card meta">Your company’s published and closed drives will appear here.</p>
      @endforelse
    </div>
  </section>

  <section id="applicants" data-screen hidden class="stack recruiter-section">
    <header class="ph">
      <div><h1>Applicants</h1><p class="meta" id="applicant-count" aria-live="polite">Loading…</p></div>
      <nav class="view-toggle" aria-label="Candidate views">
        <a id="return-board" href="#overview"><svg class="icon sm" aria-hidden="true"><use href="#i-dash"/></svg> Board</a>
        <span aria-current="true"><svg class="icon sm" aria-hidden="true"><use href="#i-file"/></svg> List</span>
      </nav>
    </header>
    <div id="alert" class="notice no" role="status" hidden></div>
    <section class="card recruiter-applicant-card">
      <div class="filters">
        <div class="field grow"><label for="f-search">Search candidate</label><input id="f-search" type="search" placeholder="Name or university ID"></div>
        <div class="field"><label for="f-drive">Hiring drive</label><select id="f-drive"><option value="">All drives</option>
          @foreach ($drives as $drive)<option value="{{ $drive['id'] }}">{{ $drive['title'] }} · {{ $drive['graduation_year'] }}</option>@endforeach
        </select></div>
        <div class="field"><label for="f-stage">Application stage</label><select id="f-stage"><option value="">All stages</option>
          @foreach ($stageNames as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
        </select></div>
        <button id="f-clear" class="btn btn-secondary" type="button">Clear filters</button>
      </div>
      <details class="more-filters">
        <summary>More filters</summary>
        <div class="filters recruiter-extra-filters">
          <div class="field"><label for="f-branch">Branch ID</label><input id="f-branch" type="number" min="1" placeholder="Optional"></div>
          <div class="field"><label for="f-department">Department ID</label><input id="f-department" type="number" min="1" placeholder="Optional"></div>
          <div class="field"><label for="f-year">Graduation year</label><input id="f-year" type="number" min="2000" max="2100" placeholder="e.g. 2027"></div>
          <div class="field"><label for="f-skill">Skill</label><input id="f-skill" maxlength="50" placeholder="e.g. Java"></div>
          <div class="field"><label for="f-size">Rows per page</label><select id="f-size"><option>10</option><option selected>20</option><option>50</option></select></div>
        </div>
      </details>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Candidate</th><th>Drive</th><th>Department / branch</th><th>Graduation</th><th>Stage</th><th>Applied</th><th></th></tr></thead>
          <tbody id="applicant-rows"><tr><td colspan="7"><div class="skel"></div></td></tr></tbody>
        </table>
      </div>
      <div class="pager">
        <span id="page-summary" class="meta">—</span>
        <div class="row">
          <button id="prev" class="btn btn-secondary" type="button" disabled>Previous</button>
          <span id="page-number" class="meta">Page 1</span>
          <button id="next" class="btn btn-secondary" type="button" disabled>Next</button>
        </div>
      </div>
    </section>
  </section>

  <section id="company" data-screen hidden class="card recruiter-section">
    <div class="card-h"><h1>Company profile</h1><a href="#overview">Back to dashboard</a></div>
    <h3>{{ $company->name }}</h3>
    <p class="meta">{{ $company->industry ?? 'Industry not specified' }}</p>
    <dl class="dl recruiter-profile-facts">
      <div><dt>Recruiter</dt><dd>{{ auth()->user()->name }}</dd></div>
      <div><dt>Email</dt><dd>{{ auth()->user()->email }}</dd></div>
      <div><dt>Phone</dt><dd>{{ $recruiter->phone ?? '–' }}</dd></div>
      <div><dt>Designation</dt><dd>{{ $recruiter->designation ?? '–' }}</dd></div>
      <div><dt>Website</dt><dd>
        @if ($company->website)
          <a href="{{ preg_match('~^https?://~i', $company->website) ? $company->website : 'https://'.$company->website }}">{{ $company->website }}</a>
        @else
          Not provided
        @endif
      </dd></div>
    </dl>
  </section>
</div>

<div id="drawer-backdrop" class="scrim rw-backdrop recruiter-backdrop" hidden></div>
<aside id="drawer" role="dialog" aria-modal="true" aria-labelledby="detail-name" inert class="drawer rw-drawer recruiter-drawer" aria-hidden="true">
  <header class="dr-h">
    <div><small class="cap">Candidate profile</small><h2 id="detail-name">Applicant</h2><p id="detail-subtitle" class="meta"></p></div>
    <button id="detail-close" class="icon-btn" type="button" aria-label="Close candidate profile">×</button>
  </header>
  <div id="detail-body" class="dr-b rw-drawer-body recruiter-detail-body">Select an applicant to view verified details.</div>
</aside>
@endsection

@push('scripts')
<script src="{{ asset('js/recruiter-workspace.js') }}" defer></script>
@endpush
