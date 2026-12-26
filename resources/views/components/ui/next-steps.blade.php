@props(['steps', 'title' => 'What to do next'])
@use('App\Support\StudentUi', 'U')
<section class="card next-steps" aria-labelledby="next-heading">
  <div class="card-h"><h2 id="next-heading">{{ $title }}</h2></div>
  <ul class="task-list">
    @foreach ($steps as [$icon, $heading, $hint, $action, $url])
      <li>
        <span class="task-icon">{!! U::icon($icon) !!}</span>
        <div><h3 id="task-{{ $loop->index }}">{{ $heading }}</h3><p>{{ $hint }}</p></div>
        <a aria-describedby="task-{{ $loop->index }}" class="btn {{ $loop->first ? 'btn-primary' : 'btn-secondary' }}" href="{{ $url }}">{{ $action }}</a>
      </li>
    @endforeach
  </ul>
</section>
