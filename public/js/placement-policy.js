(function () {
  'use strict';
  const { $, $$, api, flash, confirmAction } = TPMS;
  const page = $('.policy-layout');
  const save = $('#save-policy');
  const preview = $('#policy-preview');
  const result = $('#policy-result');
  const error = $('#policy-error');
  const companies = $$('.policy-companies label');
  const endpoint = '/tpo/placement-policy';
  const mode = () => $('input[name=mode]:checked', page).value;
  const selected = () => $$('.policy-companies input:checked').map((box) => Number(box.value));
  let busy = false;

  function settings() {
    const second = mode() === 'SECOND_OFFER';
    return {
      mode: mode(),
      min_increase_percent: second ? $('#f-min_increase_percent').value || null : null,
      dream_company_ids: second ? selected() : [],
    };
  }

  function refresh() {
    $('#exceptions').hidden = mode() !== 'SECOND_OFFER';
    $('#selected-count').textContent = selected().length + ' selected';
    error.hidden = true;
    if (result) result.hidden = true;
  }

  function filterCompanies() {
    const query = $('#company-search').value.trim().toLowerCase();
    companies.forEach((row) => { row.hidden = !row.textContent.toLowerCase().includes(query); });
    $('#no-companies').hidden = companies.some((row) => !row.hidden);
  }

  function freeze(value) {
    busy = value;
    $$('input, select, button', page).forEach((el) => { el.disabled = value; });
  }

  function showError(box, err) {
    box.className = 'notice no';
    box.textContent = Object.values(err.errors || {}).flat().join(' ') || err.message;
    box.hidden = false;
    if (box === error) box.focus();
  }

  page.addEventListener('input', (event) => {
    if (event.target.id === 'company-search') filterCompanies();
    else refresh();
  });

  if (preview) preview.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (busy) return;
    const body = {
      ...settings(),
      company_id: $('#f-company_id').value,
      current_ctc: $('#f-current_ctc').value || null,
      proposed_ctc: $('#f-proposed_ctc').value || null,
    };
    freeze(true);
    result.hidden = true;
    try {
      const { data } = await api(endpoint + '/preview', { method: 'POST', body });
      result.className = 'notice ' + (data.allowed ? 'ok' : 'wait');
      result.textContent = (data.allowed ? 'Allowed. ' : 'Blocked. ') + data.message;
      result.hidden = false;
    } catch (err) { showError(result, err); }
    finally { freeze(false); }
  });

  save.addEventListener('click', async () => {
    if (busy) return;
    const body = { ...settings(), version: Number(page.dataset.version) };
    const label = $('input[name=mode]:checked', page).closest('label').querySelector('strong').textContent;
    const terms = [];
    if (body.min_increase_percent) terms.push('a CTC increase of at least ' + Number(body.min_increase_percent) + '%');
    if (body.dream_company_ids.length) {
      const count = body.dream_company_ids.length;
      terms.push('an offer from ' + (count === 1 ? 'the selected dream company' : 'one of ' + count + ' selected dream companies'));
    }
    const conditions = terms.length ? ' A second offer requires ' + terms.join(' or ') + '.' : '';
    error.hidden = true;
    freeze(true);
    try {
      const confirmed = await confirmAction({
        title: 'Save placement policy',
        message: 'Apply “' + TPMS.esc(label) + '” to all batches now?' + conditions + ' Pending offers will be checked against this rule at verification.',
        confirmLabel: 'Apply policy',
      });
      if (!confirmed) return;
      await api(endpoint, { method: 'PUT', body });
      flash('Placement policy saved.');
      location.reload();
    } catch (err) { showError(error, err); }
    finally { freeze(false); }
  });
  refresh();
  filterCompanies();
})();
