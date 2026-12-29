@php
  $role=auth()->user()->role->value;
  $label=match($role){'hod'=>'Head of department','trainer'=>'Trainer','recruiter'=>'Recruiter'};
  $nav=match($role){
    'hod'=>[['overview','Department','chart',route('hod.dashboard')]],
    'trainer'=>[['training','Training','calendar',route('training')]],
    'recruiter'=>[['dashboard','Dashboard','dash',route('recruiter.dashboard')],['hiring','Jobs & shortlists','file',route('recruiter.hiring')]],
  };
  $portal=['key'=>$role,'label'=>$label,'role'=>$label,'profile'=>null,'nav'=>[['label'=>'Workspace','items'=>$nav]]];
  $active=trim($__env->yieldContent('nav'));
@endphp
@include('partials.university',['area'=>$label,'home'=>$nav[0][3]])
@extends('layouts.portal')
