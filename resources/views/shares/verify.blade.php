@extends('shares.layout')
@section('title','Verify access')
@section('body')
<section class="hr-auth">
<small>Company access</small>
<h1>Verify your email</h1>
<p>Only the invited mailbox can receive the one-time code. No account or password is needed.</p>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($requested)
<form method="post" action="{{ route('share.verify',$ref) }}">@csrf
<label for="code">Six-digit code</label>
<input name="code" id="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
<button>View applicants</button>
</form>
<p>Use this browser within 10 minutes. A new code replaces the previous one.</p>
@endif
<form method="post" action="{{ route('share.code',$ref) }}">@csrf
<button @class(['secondary'=>$requested])>{{ $requested?'Send a new code':'Email me a code' }}</button>
</form>
</section>
@endsection
