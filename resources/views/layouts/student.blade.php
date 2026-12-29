@use('App\Support\StudentUi', 'U')
{{--
  Student portal: its navigation on top of the shared shell (layouts/portal.blade.php).
  StudentPageController supplies $active, $user and $unread for every page; the ??= fallbacks keep the
  chrome safe if a view is rendered another way.
--}}
@php
  $user ??= auth()->user();
  $unread ??= auth()->user()?->notifications()->whereNull('read_at')->count() ?? 0;
  $active ??= \Illuminate\Support\Facades\Route::currentRouteName();
  $nav = fn (string $route) => [$route, ...U::NAV[$route], route($route)];
  $portal = [
    'key' => 'student',
    'label' => 'Student portal',
    'role' => 'Student',
    'profile' => route('student.profile'),
    'nav' => [
      ['label' => 'Placements', 'items' => [
        $nav('student.dashboard'), $nav('student.drives'), $nav('student.applications'),
        ['career', 'Offers & outcomes', 'award', route('career')],
        ['training', 'Training', 'calendar', route('training')],
        ['interviews', 'Interviews', 'calendar', route('student.applications').'#interviews'],
        ['saved', 'Saved drives', 'bookmark', route('student.dashboard', ['tab' => 'saved']).'#placement-drives'],
      ]],
      ['label' => 'Student record', 'items' => [
        $nav('student.profile'), $nav('student.academic'), $nav('student.experience'), $nav('student.documents'),
        [...$nav('student.notifications'), $unread],
      ]],
    ],
  ];
@endphp
@include('partials.university', ['area' => 'Student portal', 'home' => route('student.dashboard')])
@push('before-content')
  @if (!auth()->user()->hasVerifiedEmail())
    <section class="card" aria-labelledby="verify-email-title">
      <h2 id="verify-email-title">Verify your email to apply for drives</h2>
      <p>Open the link sent to <strong>{{ auth()->user()->email }}</strong> to confirm your address and receive placement updates.</p>
      @if (session('verification_sent'))
        <p role="status">A new link has been sent. Check your inbox and spam folder.</p>
      @endif
      <form method="post" action="{{ route('verification.send') }}">
        @csrf
        <button class="btn btn-secondary" type="submit">Resend verification link</button>
      </form>
    </section>
  @endif
@endpush
@push('sidebar-bottom')
  @isset($completeness)
    <a class="profile-progress" href="{{ route('student.dashboard') }}#readiness">
      <strong>{!! U::icon($completeness['can_apply'] ? 'shortlist' : 'info', 'sm') !!} {{ $completeness['can_apply'] ? 'Ready to apply' : 'Profile readiness' }}</strong>
      <span class="profile-meter" aria-hidden="true">
        @foreach (U::sections($completeness) as $section)
          <i @class(['complete' => $section['status'] === 'COMPLETE'])></i>
        @endforeach
      </span>
      {{ U::sectionsDone($completeness) }} of 7 sections complete
    </a>
  @endisset
@endpush
@push('topbar')
<button class="portal-search" type="button" aria-label="Search portal" aria-haspopup="dialog">
  {!! U::icon('search', 'sm') !!} <span>Search portal</span><kbd>Ctrl K</kbd>
</button>
<a class="icon-btn" href="{{ route('student.notifications') }}" aria-label="Notifications, {{ $unread }} unread">
  {!! U::icon('bell') !!}@if ($unread)<span class="count">{{ $unread }}</span>@endif
</a>
@endpush
@push('portal-scripts')
<dialog class="student-search" aria-labelledby="student-search-title">
  <div class="card-h">
    <h2 id="student-search-title">Search portal</h2>
    <form method="dialog"><button class="icon-btn" aria-label="Close search">{!! U::icon('x') !!}</button></form>
  </div>
  <form method="get" action="{{ route('student.dashboard') }}#placement-drives">
    <input type="hidden" name="tab" value="all">
    <input type="search" name="q" aria-label="Company, role, location or page" placeholder="Company, role, location or page" maxlength="100" autofocus>
    <button type="submit" class="btn btn-primary">Search drives</button>
  </form>
  <nav aria-label="Portal shortcuts">
    @foreach ($portal['nav'] as $group)
      @foreach ($group['items'] as $item)
        <a href="{{ $item[3] }}">{!! U::icon($item[2], 'sm') !!}{{ $item[1] }}</a>
      @endforeach
    @endforeach
  </nav>
</dialog>
<script src="{{ asset('student-ui/portal.js') }}" defer></script>
<script nonce="{{ Vite::cspNonce() }}">
  window.TPMS = {
    urls: {
      login: @json(route('login')),
      profile: @json(route('student.x.profile.update')),
      academic: @json(route('student.x.academic.store')),
      experience: @json(route('student.x.experience.store')),
      documents: @json(route('student.x.documents.store'))
    }
  };
</script>
<script src="{{ asset('js/student.js') }}" defer></script>
@endpush
@extends('layouts.portal')
