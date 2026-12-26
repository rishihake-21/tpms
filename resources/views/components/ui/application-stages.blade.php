@props(['applications', 'role', 'batch' => []])
@php
  $recruiter = $role === 'recruiter';
  $target = fn ($stage = '') => $recruiter
      ? '#applicants'.($stage ? '?stage='.$stage : '')
      : route($role.'.applications', $batch + ($stage ? ['stage' => $stage] : []));
  $stages = ['APPLIED' => 'Applied', 'SHORTLISTED' => 'Shortlisted', 'APTITUDE' => 'Aptitude', 'TECHNICAL' => 'Technical', 'HR' => 'HR', 'SELECTED' => 'Selected', 'OFFER_RECEIVED' => 'Offer received', 'PLACED' => 'Placed', 'REJECTED' => 'Rejected', 'WITHDRAWN' => 'Withdrawn'];
@endphp
<x-ui.card id="pipeline" :title="$recruiter ? 'Hiring pipeline' : 'Where applications stand'">
  <x-slot:actions><a href="{{ $target() }}">{{ $recruiter ? 'All applicants' : 'All applications' }}</a></x-slot:actions>
  @if ($applications['total'])
    <p class="meta">
      {{ $applications['in_recruitment'] }} in selection rounds · {{ $applications['selected'] }} selected, offered or placed
    </p>
    <div class="stage-list">
      @foreach ($stages as $code => $name)
        @php($count = $applications['by_stage'][$code] ?? 0)
        @continue(! $count)
        @php($share = round(100 * $count / $applications['total'], 1))
        <a href="{{ $target($code) }}" @class(['positive' => in_array($code, ['SELECTED', 'OFFER_RECEIVED', 'PLACED']), 'ended' => in_array($code, ['REJECTED', 'WITHDRAWN'])])>
          <span>{{ $name }}</span>
          <span class="stage-track"><i style="width:{{ $share }}%"></i></span>
          <b>{{ $count }}</b><small>{{ $share }}%</small>
        </a>
      @endforeach
    </div>
    @if ($recruiter)<p class="meta">Withdrawn applications are excluded.</p>@endif
  @else
    <p class="meta">Applications will appear here as students apply to drives.</p>
  @endif
</x-ui.card>
