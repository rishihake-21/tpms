@extends('shares.layout')
@section('title','Applicants')
@section('body')
<div class="hr-heading">
<div><small>{{ $drive->company->name }} · Class of {{ $drive->graduation_year }}</small><h1>{{ $drive->title }}</h1></div>
<form method="post" action="{{ route('share.leave',$ref) }}">@csrf<button class="secondary">End access</button></form>
</div>
<section class="hr-list">
<div class="hr-heading"><h2>Applicants</h2>
@if($page->count())<a class="hr-button" href="{{ route('share.csv',$ref) }}">Download all applicants (CSV)</a>@endif</div>
<p>Return shortlisted application IDs to the placement office. Contact details become available after shortlisting. Access and downloads are recorded.</p>
@if($share->include_resumes)
<div class="hr-resumes">
<strong>{{ $resumeCount }} {{ $resumeCount === 1 ? 'résumé' : 'résumés' }} available</strong>
@if($resumeCount)
<p>Match each file to its application ID in the CSV. Download individually below.@if($packs->isNotEmpty()) ZIP files cover all pages.@endif</p>
@if($packs->isNotEmpty())
<div class="hr-packs">
@foreach($packs as $pack)
<form method="post" action="{{ route('share.archive',$ref) }}">@csrf
@foreach($pack as $id)<input type="hidden" name="applications[]" value="{{ $id }}">@endforeach
<button class="secondary">@if($packs->count() === 1)Download all résumés (ZIP)@else ZIP {{ $loop->iteration }} · {{ $pack->count() }} files @endif</button>
</form>
@endforeach
</div>
@endif
@else
<p>Files appear after shortlisting or when the placement office clears a contact-free résumé for early viewing.</p>
@endif
</div>
@endif
@forelse($rows as $row)
<article>
<div><small>Application #{{ $row['id'] }} · {{ $row['fields']['Stage'] }}</small>
<h3>{{ $row['fields']['Name'] }}</h3>
<p>{{ $row['fields']['Department'] }} · {{ $row['fields']['Graduation year'] }} · Verified CGPA {{ $row['fields']['Verified CGPA at application']??'—' }}</p>
@if($row['fields']['Personal email'] || $row['fields']['Phone'])
<p>{{ $row['fields']['Personal email'] }} {{ $row['fields']['Phone'] }}</p>
@endif
</div>
@if($row['resume'])<a href="{{ route('share.resume',[$ref,$row['id']]) }}">Download résumé</a>@endif
</article>
@empty<p>No applicants are currently available for this drive.</p>@endforelse
@include('work.pager',['items'=>$page,'label'=>'Applicants'])
</section>
<p>For this recruitment drive only. Access expires 30 minutes after verification, or sooner if the invitation ends.</p>
@endsection
