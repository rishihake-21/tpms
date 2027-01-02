@extends(match(auth()->user()->role->value){'tpo'=>'layouts.tpo','student'=>'layouts.student',default=>'layouts.staff'},['active'=>'training'])
@section('title',$batch->title)
@section('nav','training')
@section('content')
@include('work.header',['heading'=>$batch->title,'subtitle'=>$batch->skill.' · Target '.$batch->target.'% · '.$batch->trainer->name.' · '.$batch->department->code.' '.$batch->graduation_year])
<div class="wf">
<a href="{{ route('training') }}">All batches</a>
@if(!$personal)
<details @if(!$selected || $errors->has('starts_at')) open @endif><summary>Schedule a session</summary>
<form class="fields" method="post" action="{{ route('training.schedule',$batch) }}">@csrf
<label>Session name<input required name="title" maxlength="120" value="{{ old('title') }}"></label>
<label>Format<select name="kind">@foreach(['Workshop','Assessment','Mock interview'] as $kind)<option @selected(old('kind')===$kind)>{{ $kind }}</option>@endforeach</select></label>
<label>Start ({{ config('tpms.timezone') }})<input required type="datetime-local" name="starts_at" value="{{ old('starts_at') }}"></label>
<label>Length (minutes)<input required type="number" name="duration_minutes" min="15" max="480" value="{{ old('duration_minutes',60) }}"></label>
<label>Venue or meeting link<input name="venue" required maxlength="150" value="{{ old('venue') }}"></label>
<div><button>Schedule session</button></div>
</form></details>
@endif
@if($personal)
@php($mine=$results->get($members->first()->id,collect())->keyBy('session_id'))
@php($average=$mine->avg('score'))
<section class="fields">
<div>Attendance recorded<strong class="metric">{{ $mine->where('present',true)->count() }} / {{ $mine->count() }}</strong></div>
<div>Mean score<strong class="metric">{{ $average===null ? '—' : round($average,1).'%' }}</strong></div>
<div>Gap to target<strong class="metric">{{ $average===null ? '—' : max(0,round($batch->target-$average,1)).' pts' }}</strong></div>
</section>
@endif
<section><h2>Sessions</h2>
@forelse($sessions as $lesson)
<article>
<div class="line"><strong>{{ $lesson->title }}</strong><span>{{ \Carbon\Carbon::parse($lesson->starts_at)->timezone(config('tpms.timezone'))->format('d M Y · H:i T') }}</span></div>
<p>{{ $lesson->kind }} · {{ $lesson->duration_minutes }} min · {{ $lesson->venue }}</p>
@if($personal)
@php($result=$mine->get($lesson->id))
@if($result)
<p>{{ $result->present?'Present':'Absent' }} · {{ $result->score===null ? 'No score' : $result->score.'/100' }}</p>
@if($result->feedback)<p>Trainer feedback — {{ $result->feedback }}</p>@endif
@endif
@else
<a href="{{ route('training.show',[$batch,'session'=>$lesson->id]) }}#results">Attendance & results</a>
@endif
</article>
@empty<p>No sessions scheduled yet.</p>@endforelse
</section>
@if(!$personal && $selected)
<section id="results"><h2>{{ $selected->title }} · Attendance & results</h2>
@if(now()->lt($selected->starts_at))<p>Attendance opens when the session starts.</p>
@else
<p class="context">Save each page before moving on. Unmarked rows retain their previous values. Feedback is visible to the student.</p>
<form method="post" action="{{ route('training.record',[$batch,$selected->id]) }}">@csrf
@foreach($members as $i=>$member)
@php($history=$results->get($member->id,collect()))
@php($result=$history->firstWhere('session_id',$selected->id))
@php($mean=$history->avg('score'))
<article>
<div class="line"><strong>{{ $member->full_name }} · {{ $member->university_id }}</strong>
<small>Present {{ $history->where('present',true)->count() }}/{{ $history->count() }} · {{ $mean===null ? 'Unscored' : round($mean,1).'% mean · '.($mean>=$batch->target?'On target':'Below target') }}</small></div>
<div class="fields">
<input type="hidden" name="rows[{{ $i }}][student_id]" value="{{ $member->id }}">
<label>Attendance<select name="rows[{{ $i }}][attendance]"><option value="">Unmarked</option>
<option value="present" @selected($result?->present)>Present</option><option value="absent" @selected($result && !$result->present)>Absent</option></select></label>
<label>Score / 100<input type="number" min="0" max="100" name="rows[{{ $i }}][score]" value="{{ $result->score??'' }}"></label>
<label>Feedback<input name="rows[{{ $i }}][feedback]" maxlength="800" value="{{ $result->feedback??'' }}"></label>
</div></article>
@endforeach
<button>Save this page</button>
</form>
@include('work.pager',['items'=>$members,'label'=>'Training members'])
@endif
</section>
@endif
</div>
@endsection
