@props(['stats', 'url'])
@php
  $students = $stats['students'];
  $p = $stats['placements'];
  $rate = $p['placement_percentage'];
  $eligible = $students['total'] - $students['opted_out_of_placement'];
  $ctc = fn ($v) => $v === null ? '–' : number_format($v, 2).' LPA';
@endphp
<x-ui.card id="outcome" title="Placement rate">
  <x-slot:actions><a href="{{ $url }}">Placements</a></x-slot:actions>
  <div class="outcome-main">
    <strong class="rate" style="--rate:{{ $rate ?? 0 }}%">{{ $rate === null ? '–' : $rate.'%' }}</strong>
    <dl class="placement-facts">
      <div><dt>Placed</dt><dd>{{ $p['placed_students'] }}</dd></div>
      <div><dt>Not yet placed</dt><dd>{{ $p['unplaced_students'] }}</dd></div>
      <div><dt>Open offers</dt><dd>{{ $p['open_offers'] }}</dd></div>
    </dl>
  </div>
  <p class="meta">
    @if ($eligible)
      {{ $eligible - $p['unplaced_students'] }} of {{ $eligible }} participating students placed.
    @elseif ($students['total'])
      All students opted out of placement.
    @else
      No students in this batch yet.
    @endif
    @if ($eligible && $students['opted_out_of_placement'])
      {{ $students['opted_out_of_placement'] }} opted out and are excluded from the rate.
    @endif
  </p>
  @if (array_key_exists('highest_ctc_lpa', $p))
    <dl class="packages">
      <div><dt>Highest package</dt><dd>{{ $ctc($p['highest_ctc_lpa']) }}</dd></div>
      <div><dt>Average package</dt><dd>{{ $ctc($p['average_ctc_lpa']) }}</dd></div>
    </dl>
  @endif
</x-ui.card>
