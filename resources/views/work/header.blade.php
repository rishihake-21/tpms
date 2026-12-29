@push('styles')
<link rel="stylesheet" href="{{ asset('css/workflows.css') }}">
@endpush
<header class="wf-heading"><h1>{{ $heading }}</h1><p>{{ $subtitle }}</p></header>
@if ($errors->any())
<div class="wf-warning" role="alert">{{ $errors->first() }}</div>
@endif
@if (session('status'))<p class="wf-message" role="status">{{ session('status') }}</p>@endif
