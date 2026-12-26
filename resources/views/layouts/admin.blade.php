{{-- System Admin portal: its navigation on top of the shared shell (layouts/portal.blade.php). --}}
@php
  $active = trim($__env->yieldContent('nav', 'dashboard'));
  $dashboard = route('admin.dashboard');
  $portal = [
    'key' => 'admin',
    'label' => 'System Admin',
    'role' => 'System Administrator',
    'profile' => null,
    'nav' => [
      ['label' => 'Overview', 'items' => [
        ['dashboard', 'Dashboard', 'dash', $dashboard . '#dashboard'],
      ]],
      ['label' => 'Administration', 'items' => [
        ['structure', 'Academic structure', 'building', $dashboard . '#structure'],
        ['coordinators', 'Coordinators', 'user', $dashboard . '#coordinators'],
        ['department-coverage', 'Dept. coverage', 'chart', $dashboard . '#department-coverage'],
      ]],
      ['label' => 'Students', 'items' => [
        ['master-list', 'Master list', 'up', $dashboard . '#master-list'],
        ['semesters', 'Advance semester', 'calendar', $dashboard . '#semesters'],
      ]],
    ],
  ];
@endphp
@push('portal-scripts')
<script src="{{ asset('js/tpms-portal.js') }}"></script>
@endpush
@extends('layouts.portal')
