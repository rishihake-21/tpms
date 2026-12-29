@include('partials.university', ['home' => route($role.'.dashboard')])
@push('styles')
<link rel="stylesheet" href="{{ asset('student-ui/dashboard.css') }}">
<link rel="stylesheet" href="{{ asset('css/placement-dashboard.css') }}">
@endpush
@if (in_array($role, ['coordinator', 'tpo'], true))
  @push('topbar')
    <div class="dashboard-batch">
      <x-ui.segmented name="graduation_year" label="Batch" all-label="All batches" :options="array_combine($years, $years)" :selected="$graduationYear" />
      @if (count($years) <= 6)
        <select class="compact-batch" aria-label="Graduation batch">
          <option value="">All batches</option>
          @foreach ($years as $year)
            <option value="{{ $year }}" @selected($year == $graduationYear)>{{ $year }}</option>
          @endforeach
        </select>
      @endif
    </div>
  @endpush
  @push('scripts')
    <script nonce="{{ Vite::cspNonce() }}">
      document.querySelector('.dashboard-batch').addEventListener('change', event => {
        const year = event.target.value;
        location.assign(location.pathname + (year ? '?graduation_year=' + encodeURIComponent(year) : ''));
      });
    </script>
  @endpush
@endif
