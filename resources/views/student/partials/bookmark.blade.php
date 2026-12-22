@php($saved = isset($savedIds[$drive->id]))
<form class="save-drive" method="post" action="{{ route($saved ? 'student.x.saved.destroy' : 'student.x.saved.store', $drive->id) }}">
    @csrf
    @if ($saved)
        @method('DELETE')
    @endif
    <button type="submit" class="icon-btn" aria-pressed="{{ $saved ? 'true' : 'false' }}"
            aria-label="{{ $saved ? 'Unsave' : 'Save' }} {{ $drive->company->name }} · {{ $drive->title }}"
            title="{{ $saved ? 'Remove from saved drives' : 'Save drive' }}">
        <svg class="icon" aria-hidden="true"><use href="#i-bookmark"/></svg>
    </button>
</form>
