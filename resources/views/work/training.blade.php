@extends(match(auth()->user()->role->value){'tpo'=>'layouts.tpo','student'=>'layouts.student',default=>'layouts.staff'},['active'=>'training'])
@section('title','Training')
@section('nav','training')
@section('content')
@include('work.header',['heading'=>'Training','subtitle'=>'Workshops, assessments and mock interviews by batch.'])
<div class="wf">
@if(auth()->user()->role->value==='tpo')
<details @if(!$batches->count() || $errors->any()) open @endif><summary>Create training batch</summary>
@if(!$trainers->count())<p>Ask the system administrator to provision a trainer account first.</p>
@else
<form class="fields" method="post" action="{{ route('training.create') }}">@csrf
<label>Programme<input name="title" required value="{{ old('title') }}" maxlength="140" placeholder="Interview preparation"></label>
<label>Skill<input name="skill" required value="{{ old('skill') }}" maxlength="90" placeholder="Communication"></label>
<label>Trainer<select name="trainer_id" required><option value="">Select trainer</option>
@foreach($trainers as $trainer)<option value="{{ $trainer->id }}" @selected(old('trainer_id')==$trainer->id)>{{ $trainer->name }} · {{ $trainer->email }}</option>@endforeach</select></label>
<label>Department<select name="department_id" required><option value="">Select department</option>
@foreach($departments as $dep)<option value="{{ $dep->id }}" @selected(old('department_id')==$dep->id)>{{ $dep->program?->code }} · {{ $dep->name }}</option>@endforeach</select></label>
<label>Division<select name="division_id"><option value="">All divisions</option>
@foreach($departments as $dep)@foreach($dep->divisions as $div)@continue(!$div->is_active)<option value="{{ $div->id }}" @selected(old('division_id')==$div->id)>{{ $dep->program?->code }} · {{ $dep->code }} · {{ $div->code }}</option>@endforeach @endforeach
</select></label>
<label>Graduation year<input type="number" name="graduation_year" required min="2000" max="2100" value="{{ old('graduation_year',now()->year+1) }}"></label>
<label>Target score (%)<input type="number" name="target" min="1" max="100" required value="{{ old('target',75) }}"></label>
<p class="span context">This enrols all currently active students in the selected department, division and graduation year. Future registrations do not change the batch.</p>
<div><button>Create batch</button></div>
</form>
@endif
</details>
@endif
<section><h2>My batches</h2>
@forelse($batches as $batch)
<article><div class="line"><h3><a href="{{ route('training.show',$batch) }}">{{ $batch->title }}</a></h3><span>{{ $batch->department->code }} · {{ $batch->graduation_year }}</span></div>
<p>{{ $batch->skill }} · Target {{ $batch->target }}% · {{ $batch->trainer->name }} · {{ $batch->members_count }} enrolled</p></article>
@empty<p>No training batches assigned yet.</p>@endforelse
@include('work.pager',['items'=>$batches,'label'=>'Batches'])
</section>
</div>
@endsection
