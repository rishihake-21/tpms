@extends('layouts.tpo')
@section('nav','contacts')
@section('title','Company follow-ups')
@section('content')
@include('work.header',['heading'=>'Company follow-ups','subtitle'=>'Record recruiter conversations and track the next contact date.'])
<div class="wf">
<section>
<form class="fields" method="get">
<label>Company<select name="company"><option value="">All companies</option>
@foreach($companies as $item)<option value="{{ $item->id }}" @selected($company===$item->id)>{{ $item->name }}</option>@endforeach</select></label>
<div><button>Filter history</button></div>
</form></section>
<details><summary>Log interaction</summary>
<form class="fields" method="post" action="{{ route('tpo.contact') }}">@csrf
<label>Company<select name="company_id" required><option value="">Select company</option>
@foreach($companies as $item)<option value="{{ $item->id }}" @selected($company===$item->id)>{{ $item->name }}</option>@endforeach</select></label>
<label>Follow up on<input name="follow_up" type="date"></label>
<label class="span">Summary and next action<textarea name="summary" maxlength="1200" rows="3" required></textarea></label>
<div><button>Log interaction</button></div></form>
</details>
<section><h2>Contact history</h2>
@forelse($contacts as $entry)
<article>
<div class="line"><strong>{{ $entry->company }}</strong><span>{{ $entry->completed_at ? 'Completed' : ($entry->follow_up ? 'Follow up by '.$entry->follow_up : 'No date set') }}</span></div>
<p>{{ $entry->summary }}</p>
<div class="line"><small>{{ $entry->owner }} · {{ \Carbon\Carbon::parse($entry->created_at)->timezone(config('tpms.timezone'))->format('d M Y') }}</small>
@if(!$entry->completed_at && $entry->owner_id===auth()->id())
<form method="post" action="{{ route('tpo.complete',$entry->id) }}">@csrf<button class="secondary">Mark complete</button></form>
@endif</div>
</article>
@empty<p>No interactions recorded yet.</p>@endforelse
@include('work.pager',['items'=>$contacts,'label'=>'Contacts'])
</section></div>
@endsection
