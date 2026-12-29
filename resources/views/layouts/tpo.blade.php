{{-- TPO portal: its navigation on top of the shared shell (layouts/portal.blade.php). --}}
@php
  $active = trim($__env->yieldContent('nav', 'dashboard'));
  $portal = [
    'key' => 'tpo',
    'label' => 'TPO',
    'role' => 'Training & Placement Officer',
    'profile' => null,
    'nav' => [
      ['label' => 'Overview', 'items' => [
        ['dashboard', 'Dashboard', 'dash', route('tpo.dashboard')],
      ]],
      ['label' => 'Recruitment', 'items' => [
        ['career', 'Career outcomes', 'chart', route('career')],
        ['contacts', 'Company follow-ups', 'building', route('tpo.contacts')],
        ['training', 'Training', 'calendar', route('training')],
        ['hiring', 'Hiring review', 'file', route('tpo.hiring')],
        ['companies', 'Companies', 'building', route('tpo.companies')],
        ['drives', 'Drives', 'brief', route('tpo.drives')],
        ['applications', 'Applications', 'file', route('tpo.applications')],
        ['placements', 'Placements', 'award', route('tpo.placements')],
      ]],
      ['label' => 'Insights', 'items' => [
        ['reports', 'Reports', 'chart', route('tpo.reports')],
      ]],
    ],
  ];
@endphp
@push('portal-scripts')
<script src="{{ asset('js/tpms-portal.js') }}"></script>
@endpush
@extends('layouts.portal')
