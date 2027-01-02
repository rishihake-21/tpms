@extends($recruiter ? 'layouts.staff' : 'layouts.tpo')
@section('title','Recruitment')
@section('nav','hiring')
@section('content')
@include('work.header',['heading'=>$recruiter?'Jobs & shortlists':'Hiring review','subtitle'=>$recruiter?'Submit opportunities and recommend candidates for review.':'Review proposals, approve recommendations and record round results.'])
<div class="wf">
@if($recruiter)
<details @if(!$proposals->count() || $errors->any()) open @endif><summary>Submit a job or internship</summary>
<form class="fields" action="{{ route('recruiter.submit') }}" method="post">@csrf
<label>Position<input name="title" value="{{ old('title') }}" maxlength="150" required></label>
<label>Employment type<select name="employment_type">
@foreach(['FULL_TIME'=>'Full time','INTERNSHIP'=>'Internship','INTERNSHIP_PPO'=>'Internship with PPO'] as $code=>$label)
<option value="{{ $code }}" @selected(old('employment_type')===$code)>{{ $label }}</option>
@endforeach
</select></label>
<label>Location<input name="location" value="{{ old('location') }}"></label>
<label>CTC in ₹ lakh per year<input type="number" min="0" max="1000" step=".01" name="ctc_lpa" value="{{ old('ctc_lpa') }}"></label>
<label>Graduation year<input name="graduation_year" type="number" value="{{ old('graduation_year',now()->year+1) }}" required></label>
<label>Apply by ({{ config('tpms.timezone') }})<input name="application_deadline" type="datetime-local" value="{{ old('application_deadline') }}" required></label>
<label class="span">Responsibilities, requirements and stipend if applicable<textarea name="description" rows="4" maxlength="5000" required>{{ old('description') }}</textarea></label>
<div><button>Submit for review</button></div>
</form></details>
@endif
@if($waiting->isNotEmpty())
<section><h2>Shortlist suggestions waiting</h2>
@foreach($waiting as $item)
<p><a href="{{ route('tpo.hiring',['drive'=>$item->id]) }}">{{ $item->company }} · {{ $item->title }}</a> — {{ $item->total }} waiting</p>
@endforeach
</section>
@endif
<section><h2>Job proposals</h2>
@forelse($proposals as $job)
<article>
<div class="line"><strong>{{ $job->company->name }} · {{ $job->details['title'] }}</strong><span>{{ $job->status }}</span></div>
<p class="context">{{ str_replace('_',' ', $job->details['employment_type']) }} · Class of {{ $job->details['graduation_year'] }} · {{ $job->details['location'] ?? 'Location pending' }} · {{ isset($job->details['ctc_lpa']) ? '₹'.$job->details['ctc_lpa'].' LPA' : 'See terms' }} · Apply by {{ \Carbon\Carbon::parse($job->details['application_deadline'])->timezone(config('tpms.timezone'))->format('d M Y, H:i T') }}</p>
<p>{{ $job->details['description'] }}</p>
@if($job->feedback)<p>Review note — {{ $job->feedback }}</p>@endif
@if(!$recruiter && $job->status==='Pending')
<form method="post" class="fields" action="{{ route('tpo.review',$job) }}">@csrf
<label>Note (required for returns)<input name="feedback" maxlength="1000"></label>
<div class="line"><button name="decision" value="Approved">Approve as draft</button><button class="secondary" name="decision" value="Returned">Return</button></div>
</form>
@elseif(!$recruiter && $job->drive_id)<a href="{{ route('tpo.drives.show',$job->drive_id) }}">Open drive</a>@endif
</article>
@empty<p>No proposals have been submitted.</p>@endforelse
@include('work.pager',['items'=>$proposals,'label'=>'Job proposals'])
</section>
@if($drive)
<section><h2>Recruitment rounds</h2>
<form method="get" class="fields">
<label>Drive<select name="drive">@foreach($drives as $item)<option value="{{ $item->id }}" @selected($item->is($drive))>{{ $item->company->name }} · {{ $item->title }} · {{ $item->graduation_year }} (#{{ $item->id }})</option>@endforeach</select></label>
<div><button class="secondary">Load drive</button></div>
</form>
<ol class="sequence">@foreach($rounds as $step)<li>{{ $step->title }}</li>@endforeach</ol>
@if(!$recruiter)
<form action="{{ route('tpo.round',$drive) }}" method="post" class="fields">@csrf
<label>Next round<input name="title" required maxlength="100" placeholder="Technical interview 2"></label>
<div><button>Add round</button></div></form>
<p class="context">Evaluations are internal. Update official stages in <a href="{{ route('tpo.applications') }}">Applications</a>.</p>
@endif
</section>
<section><h2>{{ $recruiter ? 'Active applicants' : 'Applicants and results' }} · {{ $drive->title }}</h2>
@forelse($candidates as $app)
<article>
<div class="line"><strong>{{ $app->student->full_name }} · {{ $app->student->department->code }}</strong><small>{{ $app->stage->value }}</small></div>
@if($app->stage->value==='APPLIED')
@if($app->recommended_by)
@if($recruiter)<p>Recommendation pending review</p>
@else<form action="{{ route('tpo.decide',$app->id) }}" method="post">@csrf
<button name="decision" value="approve">Approve shortlist</button> <button class="secondary" name="decision" value="dismiss">Dismiss recommendation</button>
</form>@endif
@elseif($recruiter)
<form method="post" action="{{ route('recruiter.recommend',$app->id) }}">@csrf<button>Recommend for shortlist</button></form>
@endif
@elseif(!$recruiter && $app->stage->isInRecruitment())
@foreach($rounds as $step)
@php($result=$scores->get($app->id,collect())->firstWhere('round_id',$step->id))
<details><summary>{{ $step->title }} · {{ $result ? $result->verdict.' ('.$result->score.'/100)' : 'Awaiting score' }}</summary>
<form class="fields" method="post" action="{{ route('tpo.score',[$step->id,$app->id]) }}">@csrf
<label>Score / 100<input type="number" name="score" min="0" max="100" required value="{{ $result->score??'' }}"></label>
<label>Result<select name="verdict" required><option value="">Choose result</option>@foreach(['Pass','Hold','Fail'] as $value)<option @selected(($result->verdict??'')===$value)>{{ $value }}</option>@endforeach</select></label>
<label>Internal notes<input name="notes" maxlength="1000" value="{{ $result->notes??'' }}"></label>
<div><button>Save evaluation</button></div></form></details>
@endforeach
@endif
@if(!$recruiter && !$app->stage->isInRecruitment())
{{-- Decided applications: history only, scores can no longer be changed. --}}
@foreach($rounds as $step)
@php($result=$scores->get($app->id,collect())->firstWhere('round_id',$step->id))
@if($result)<p>{{ $step->title }} · {{ $result->verdict }} ({{ $result->score }}/100){{ $result->notes ? ' · '.$result->notes : '' }}</p>@endif
@endforeach
@endif
</article>
@empty<p>No active applications for this drive.</p>@endforelse
@include('work.pager',['items'=>$candidates,'label'=>'Applicants'])
</section>
@endif
</div>
@endsection
