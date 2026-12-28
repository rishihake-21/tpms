@extends($personal?'layouts.student':'layouts.tpo',['active'=>'career'])
@section('nav','career')
@section('title','Career outcomes')
@section('content')
@include('work.header',['heading'=>$personal?'Offers & outcomes':'Career outcomes','subtitle'=>$personal?'Review your offers, share internship updates and report your plans.':'Review internship progress and survey responses by graduating class.'])
<div class="wf">
@if($personal)
<section><h2>Job offers</h2>
@forelse($offers as $offer)
<article>
<div class="line"><strong>{{ $offer->company->name }} · {{ $offer->role_title }}</strong>
<span>{{ $offer->accepted_at && $offer->status->value==='OFFERED' ? 'Accepted · awaiting TPO verification' : $offer->status->value }}</span></div>
<p>{{ $offer->ctc_lpa!==null ? '₹'.$offer->ctc_lpa.' LPA' : 'Compensation pending' }} · {{ $offer->location??'Location pending' }} · Joining {{ $offer->joining_date?->format('d M Y')??'date pending' }}</p>
@if($offer->status->value==='OFFERED' && !$offer->accepted_at)
<details><summary>Respond to offer</summary>
<p>Declining closes this offer. Acceptance still requires placement office verification. Contact the placement office to correct a submitted decision.</p>
<form class="fields" method="post" action="{{ route('career.decide',$offer->id) }}">@csrf
<input type="hidden" name="version" value="{{ $offer->decisionVersion() }}">
<label>Decision<select name="decision" required><option value="">Select a decision</option><option value="accept">Accept</option><option value="decline">Decline</option></select></label>
<label>Confirm decision<select name="confirm" required><option value="">Review before submitting</option><option value="yes">I confirm my choice</option></select></label>
<div><button>Submit decision</button></div>
</form></details>
@endif
</article>
@empty<p>No offers recorded yet.</p>@endforelse
</section>
<section><h2>Graduate survey</h2>
<p class="context">Your response is shared with the placement office. It has no effect on your official placement record.</p>
<form class="fields" method="post" action="{{ route('career.outcome') }}">@csrf
<label>Destination<select name="destination" required><option value="">Select destination</option>
@foreach($destinations as $option)<option @selected(($outcome->destination??null)===$option)>{{ $option }}</option>@endforeach</select></label>
<label>Organization or university (optional)<input name="organization" maxlength="150" value="{{ $outcome->organization??'' }}"></label>
<div><button>Save response</button></div>
</form></section>
@else
<section><h2>Graduate survey</h2>
<form class="fields" method="get">
<label>Graduation year<input name="year" type="number" min="2000" max="2100" placeholder="All years" value="{{ $year }}"></label>
<div><button>Apply</button> <a href="{{ route('career.export',['year'=>$year]) }}">Download CSV</a></div>
</form>
<p class="context">Self-reported destinations for registered students, separate from verified placements.</p>
@foreach($counts as $row)<article class="line">{{ $row->category }} <strong>{{ $row->total }}</strong></article>@endforeach
</section>
@endif
<section><h2>Internship progress</h2>
@forelse($internships as $intern)
<article>
@if(!$personal)<strong>{{ $intern->student->full_name }} · {{ $intern->student->university_id }}</strong>@endif
<h3>{{ $intern->organization }} · {{ $intern->role_title }}</h3>
<p class="context">Experience record · {{ $intern->status->value }}</p>
@if($personal)
<form class="fields" method="post" action="{{ route('career.progress',$intern->id) }}">@csrf
<label>Work completed and next steps<textarea name="progress" required maxlength="2000"></textarea></label>
<div><button>Share progress</button></div>
</form>
@endif
@foreach($updates->get($intern->id,[]) as $entry)
<p><strong>{{ \Carbon\Carbon::parse($entry->created_at)->timezone(config('tpms.timezone'))->format('d M Y') }}</strong> · {{ $entry->progress }}</p>
@if($entry->feedback)<p>Placement office — {{ $entry->feedback }}</p>
@elseif(!$personal)
<form class="fields" method="post" action="{{ route('career.feedback',$entry->id) }}">@csrf
<label>Feedback<input name="feedback" required maxlength="1000"></label><div><button>Send feedback</button></div></form>
@endif
@endforeach
</article>
@empty<p>No internships to display. @if($personal)<a href="{{ route('student.experience') }}">Manage experience records</a>@endif</p>@endforelse
@include('work.pager',['items'=>$internships,'label'=>'Internships'])
</section>
</div>
@endsection
