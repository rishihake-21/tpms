@extends('layouts.tpo')
@section('nav','drives')
@section('title','Share with company')
@section('content')
@include('work.header',['heading'=>'Share with company','subtitle'=>$drive->company->name.' · '.$drive->title.' · '.$drive->graduation_year])
@push('styles')<link rel="stylesheet" href="{{ asset('css/drive-share.css') }}">@endpush
<div class="wf">
<a href="{{ route('tpo.drives.show',$drive) }}">Back to drive</a>
@if(in_array($drive->status->value,['PUBLISHED','CLOSED'],true) && $drive->company->is_active)
<section>
<h2>Invite an HR contact</h2>
<p>{{ $count }} eligible {{ Str::plural('applicant',$count) }} currently visible. This list updates as students apply or withdraw. Only applications with recorded sharing consent are included.</p>
<form method="post" class="fields" action="{{ route('tpo.shares.send',$drive) }}">@csrf
<label class="span">Company email<input type="email" name="recipient" required maxlength="254" placeholder="hr@company.com" value="{{ old('recipient') }}"></label>
<label class="span share-check"><input type="checkbox" name="include_resumes" value="1"> Include résumés</label>
<p class="span context"><strong>{{ $available }} of {{ $count }} applicants have shareable résumés now.</strong>
With this option enabled, HR can download approved files individually or in ZIP batches. Before shortlisting, <a href="#early-reviews">review each contact-free file</a> to release it. The CSV contains no résumé links.</p>
<div class="span line"><button>Email secure link</button><small>Valid for 14 days · Email code required · Read only</small></div>
</form>
</section>
@else
<p>Sharing is unavailable while the drive or company is inactive.</p>
@endif
<section><h2>Invitations</h2>
@forelse($shares as $share)
<article class="line">
<div><strong>{{ $share->recipient }}</strong> · Link #{{ $share->id }}<p class="context">{{ $share->include_resumes ? 'List and permitted résumés' : 'List only' }} · {{ $share->revoked_at ? 'Disabled' : ($share->expires_at->isPast()?'Expired':'Expires') }} {{ ($share->revoked_at??$share->expires_at)->format('d M Y, H:i T') }}</p></div>
@if(!$share->revoked_at && $share->expires_at->isFuture())
<form method="post" action="{{ route('tpo.shares.revoke',[$drive,$share]) }}">@csrf<button class="secondary">Disable link</button></form>
@endif
</article>
@empty<p>No invitations sent yet.</p>@endforelse
@include('work.pager',['items'=>$shares,'label'=>'Invitations'])
</section>
<details id="early-reviews" @if(request()->has('files') || ($count && $available < $count)) open @endif>
<summary>Review résumés for early access</summary>
<p>Check the file, including links and metadata, for phone numbers and personal email addresses. Only clear a contact-free copy. This applies to all résumé-enabled links for this drive and only to the reviewed version.</p>
@forelse($files as $file)
<article>
<div class="line"><strong>#{{ $file->applicant }} · {{ $file->full_name }}</strong>
<a href="{{ route('documents.download',$file->uuid) }}">Download version {{ $file->version }} for review</a></div>
<form method="post" class="line" action="{{ route('tpo.shares.review',[$drive,$file->applicant,$file->uuid]) }}">@csrf
@if($file->cleared_at)
<span>Cleared for early access</span><button class="secondary" name="action" value="remove">Remove clearance</button>
@else
<label class="share-check"><input type="checkbox" name="checked" value="1" required> I checked this version and it contains no phone number or personal email.</label>
<button name="action" value="clear">Allow early access</button>
@endif
</form>
</article>
@empty<p>No approved résumés awaiting shortlisting.</p>@endforelse
@include('work.pager',['items'=>$files,'label'=>'Résumé reviews'])
</details>
<section><h2>Access history</h2>
<p class="context">Access is attributed to the verified mailbox. Disabling a link cannot recall files already saved.</p>
@forelse($events as $event)
<article class="line">
<div><strong>{{ str($event->action)->after('share.')->replace('_',' ')->ucfirst() }}</strong> · {{ $event->meta['recipient']??'' }}
@if(isset($event->meta['application_id'])) · Application #{{ $event->meta['application_id'] }} @endif
@if(isset($event->meta['files']))
· {{ $event->meta['count'] }} files · Application IDs {{ implode(', ', array_keys($event->meta['files'])) }}
@elseif(isset($event->meta['count'])) · {{ $event->meta['count'] }} rows @endif
<small> · Link #{{ $event->subject_id }}</small></div>
<small>{{ $event->created_at->format('d M Y, H:i:s T') }}</small>
</article>
@empty<p>No activity yet.</p>@endforelse
@include('work.pager',['items'=>$events,'label'=>'Share access history'])
</section>
</div>
@endsection
