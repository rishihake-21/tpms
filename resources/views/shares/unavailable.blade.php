@extends('shares.layout')
@section('title','Applicant access')
@section('body')
<section class="hr-auth" role="alert">
@if($status === 403)
<h1>Verify your email again</h1>
<p>Access requires a current verification code.</p>
<a href="{{ route('share.gate', request()->route('ref')) }}">Return to email verification</a>
@elseif($status === 409)
<h1>Download unavailable</h1>
<p>A file or its approval changed. Refresh the applicant list or contact the placement office.</p>
<a href="{{ route('share.applicants', request()->route('ref')) }}">Refresh applicants</a>
@elseif($status === 429)
<h1>Too many requests</h1>
<p>Wait a few minutes before trying again.</p>
@else
<h1>Access unavailable</h1>
<p>Open the original invitation in your email. If access is still unavailable, contact the placement office.</p>
@endif
</section>
@endsection
