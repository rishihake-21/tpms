@extends('layouts.staff')
@section('nav','overview')
@section('title','Department overview')
@section('content')
@include('work.header',['heading'=>$department->name,'subtitle'=>'Placement outcomes for your department. Placement rate excludes students who opted out.'])
<div class="wf">
<section>
<form class="fields" method="get">
<label>Graduation year<input type="number" min="2000" max="2100" name="year" placeholder="All years" value="{{ request('year') }}"></label>
<div><button>Apply filter</button> <a href="{{ route('hod.dashboard') }}">Reset</a></div>
</form>
</section>
<section class="fields">
@foreach(['Registered'=>$summary['students']['total'],'Applied'=>$summary['applications']['students_applied'],'Placed'=>$summary['placements']['placed_students'],'Placement rate'=>isset($summary['placements']['placement_percentage'])?$summary['placements']['placement_percentage'].'%':'—','Active drives'=>$summary['active_drives']] as $label=>$value)
<div>{{ $label }}<strong class="metric">{{ $value }}</strong></div>
@endforeach
</section>
<section><h2>Applications by stage</h2>
@forelse($summary['applications']['by_stage'] as $name=>$value)
<article class="line"><span>{{ ucfirst(strtolower(str_replace('_',' ',$name))) }}</span><strong>{{ $value }}</strong></article>
@empty<p>No applications recorded.</p>@endforelse
</section>
</div>
@endsection
