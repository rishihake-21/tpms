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
        ['dashboard', 'Dashboard', 'dash', $dashboard],
      ]],
      ['label' => 'Administration', 'items' => [
        ['structure', 'Programmes & divisions', 'building', $dashboard . '#structure'],
        ['coordinators', 'Coordinator accounts', 'user', $dashboard . '#coordinators'],
        ['master-list', 'Master list import', 'up', $dashboard . '#master-list'],
      ]],
    ],
  ];
@endphp
@push('portal-scripts')
<script src="{{ asset('js/tpms-portal.js') }}"></script>
@endpush
@extends('layouts.portal')
