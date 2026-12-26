@push('styles')
<link rel="stylesheet" href="{{ asset('student-ui/portal.css') }}">
@endpush
@section('portal-brand')
  <img class="portal-logo" src="{{ asset('student-ui/sanjivani-university.png') }}" alt="Sanjivani University">
  <span class="student-crumb">{{ $area }} <span>/</span> <strong>@yield('title', 'Dashboard')</strong></span>
@endsection
@push('sidebar-top')
  <a class="university" href="{{ $home }}">
    <img class="portal-logo" src="{{ asset('student-ui/sanjivani-university.png') }}" alt="Sanjivani University">
  </a>
@endpush
