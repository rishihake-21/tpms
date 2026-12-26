@props(['metrics', 'label' => 'Placement overview', 'first' => null, 'today' => now(config('tpms.timezone'))])
@use('App\Support\StudentUi', 'U')
@php
  $name = trim(auth()->user()->name);
  $personal = ! preg_match('/(coordinator|recruiter|placement officer|tpo|t&p office)$/i', $name);
  $first ??= $personal ? Str::before($name, ' ') : '';
@endphp
  <div class="welcome">
    <div class="welcome-copy">
      <p class="date">{!! U::icon('calendar', 'sm') !!} {{ $today->format('l, j F Y') }}</p>
      <h1>{{ $first ? 'Welcome, '.$first : 'Welcome back' }}</h1>
      <p class="program">
        {{ $slot }}
      </p>
    </div>
    <div class="campus" aria-hidden="true">
      <img class="grounds" src="{{ asset('student-ui/sanjivani-campus.jpg') }}" alt="" fetchpriority="high" width="3600" height="2400">
      <img class="building" src="{{ asset('student-ui/sanjivani-building.jpg') }}" alt="" width="2074" height="1612">
    </div>
  </div>
  <section class="overview-stats" aria-label="{{ $label }}">
    @foreach ($metrics as [$label, $value, $icon, $url])
      <a href="{{ $url }}"><i>{!! U::icon($icon) !!}</i><span>{{ $label }}<b>{{ $value }}</b></span></a>
    @endforeach
  </section>
