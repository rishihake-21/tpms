{{-- Wrapper for the filter controls above a table. Children use <x-ui.select filter> or .field > input[data-filter]. --}}
<form {{ $attributes->merge(['class' => 'filters']) }} role="search">
  {{ $slot }}
</form>
<script nonce="{{ Vite::cspNonce() }}">document.currentScript.previousElementSibling.addEventListener('submit', (e) => e.preventDefault());</script>
