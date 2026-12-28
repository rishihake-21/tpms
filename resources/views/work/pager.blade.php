@if($items->hasPages())
<nav class="pager" aria-label="{{ $label }}">
@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
<span>Page {{ $items->currentPage() }}</span>
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
