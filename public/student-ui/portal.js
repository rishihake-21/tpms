(() => {
  'use strict';

  const search = document.querySelector('.student-search');
  const input = search.querySelector('input[type=search]');
  const shortcuts = search.querySelectorAll('nav a');
  const openSearch = () => {
    search.showModal();
    input.select();
  };
  document.querySelector('.portal-search').addEventListener('click', openSearch);
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
      if (document.querySelector('#drawer-root > *')) return;
      event.preventDefault();
      openSearch();
    }
  });
  input.addEventListener('input', () => {
    const query = input.value.trim().toLowerCase();
    shortcuts.forEach(item => { item.hidden = !item.textContent.toLowerCase().includes(query); });
  });
  search.addEventListener('click', event => {
    if (event.target.closest('a')) search.close();
  });

  // All changes to drive visibility and eligibility are evaluated by Laravel.
  // Enhance ordinary dashboard links so switching a day or tab keeps the student's place.
  const overview = document.querySelector('.student-overview');
  if (!overview) return;

  let pending;
  async function update(url, focusSelector) {
    pending?.abort();
    const request = new AbortController();
    pending = request;
    overview.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(url, { signal: request.signal, cache: 'no-store' });
      if (!response.ok || response.redirected) throw new Error('Navigation required');
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const next = page.querySelector('.student-overview');
      if (!next) throw new Error('Navigation required');
      if (request.signal.aborted) return;
      overview.replaceChildren(...next.childNodes);
      history.replaceState(null, '', url);
      overview.querySelector(focusSelector)?.focus({preventScroll: true});
    } catch (error) {
      if (!request.signal.aborted) location.assign(url);
    } finally {
      if (pending === request) overview.removeAttribute('aria-busy');
    }
  }

  overview.addEventListener('click', event => {
    const toggle = event.target.closest('[aria-controls="listing-filters"]');
    if (toggle) {
      const form = document.getElementById('listing-filters');
      form.hidden = !form.hidden;
      toggle.setAttribute('aria-expanded', String(!form.hidden));
      if (!form.hidden) form.querySelector('input[type=search]').focus();
      return;
    }
    const link = event.target.closest('a');
    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey ||
        event.metaKey || event.altKey || event.shiftKey) return;
    const url = new URL(link.href);
    if (url.origin !== location.origin || url.pathname !== location.pathname) return;
    if (link.closest('.schedule') && url.hash === '#schedule') {
      event.preventDefault();
      update(url, '.days [aria-current]');
    } else if (link.closest('.listing-panel') && url.hash === '#placement-drives') {
      event.preventDefault();
      update(url, '.listing-nav [aria-current]');
    }
  });
})();
