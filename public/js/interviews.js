/* TPO drive schedule. The server computes and validates the slots for both preview and save. */
(function () {
  'use strict';
  const { $, $$, api, esc, flash, fail, label, fld, input, openDrawer, closeDrawer, confirmAction, collect, clearErrors } = TPMS;
  const page = $('.interview-page');
  const base = '/tpo/drives/' + page.dataset.drive + '/interviews';
  const max = Number(page.dataset.limit);
  const planner = $('#planner');
  const form = $('#booking-form');
  const candidates = $$('.candidate-option');
  const selected = new Set();
  const rows = $('#booking-rows');
  let preview = null;
  let bookings = [];
  let pending = false;

  function message(box, text) {
    box.textContent = text;
    box.hidden = !text;
    if (text) box.focus();
  }

  function showPlanner(open) {
    if (!planner || pending) return;
    planner.hidden = !open;
    $('#new-interviews').hidden = open;
    $('#new-interviews').setAttribute('aria-expanded', String(open));
    if (open) $('#round').focus();
    else $('#new-interviews').focus();
  }

  function updateCandidates() {
    const search = $('#candidate-search').value.trim().toLowerCase();
    const round = $('#round').value;
    const booked = new Set(bookings.filter((slot) => slot.round === round).map((slot) => String(slot.application_id)));
    let visible = 0;
    let available = 0;
    const order = Array.from(selected);
    for (const row of candidates) {
      const box = $('input', row);
      const allowed = row.dataset.rounds.split(',').includes(round);
      row.hidden = !allowed || !$('span', row).textContent.toLowerCase().includes(search);
      if (!row.hidden) visible++;
      box.checked = selected.has(box.value);
      box.disabled = !box.checked && (booked.has(box.value) || selected.size >= max);
      $('.already-booked', row).hidden = !booked.has(box.value);
      if (!row.hidden && !box.checked && !box.disabled) available++;
      $('.candidate-order', row).textContent = box.checked ? String(order.indexOf(box.value) + 1) : '';
    }
    $('#candidate-count').textContent = selected.size + ' of ' + max + ' selected · ' + visible + ' shown';
    $('#no-candidates').hidden = visible > 0;
    $('#select-shown').disabled = !available;
    $('#clear-selected').disabled = !selected.size;
    $('#check-times').disabled = !selected.size || pending;
  }

  function editPlan() {
    preview = null;
    form.hidden = false;
    $('#slot-preview').hidden = true;
    $('#plan-title').textContent = 'Plan a round';
    message($('#plan-error'), '');
    updateCandidates();
  }

  async function submitPlan(confirm) {
    if (pending || !selected.size || (confirm && !preview)) return;
    const data = preview || {
      round: $('#round').value,
      starts_at: $('#starts-at').value,
      duration_minutes: Number($('#duration').value),
      venue: $('#venue').value.trim(),
      application_ids: Array.from(selected, Number),
    };
    pending = true;
    message($('#plan-error'), '');
    // Freeze the exact payload being checked until the server responds.
    for (const control of $$('input, select, button', planner)) control.disabled = true;
    try {
      const response = await api(base + (confirm ? '' : '/preview'), { method: 'POST', body: data });
      if (confirm) {
        flash('Interviews scheduled. Students have been notified.');
        location.reload();
        return;
      }
      preview = data;
      form.hidden = true;
      $('#plan-title').textContent = 'Review interview times';
      $('#preview-summary').textContent = [
        label('stage', data.round), response.data[0].venue, page.dataset.timezone,
        response.data.length + (response.data.length === 1 ? ' candidate' : ' candidates'),
      ].join(' · ');
      $('#preview-list').innerHTML = response.data.map((slot) =>
        '<li><div><strong>' + esc(slot.student.full_name) + '</strong> · ' + esc(slot.student.university_id) +
        '</div><span class="num">' + esc(slot.time_label) + '</span></li>').join('');
      $('#slot-preview').hidden = false;
    } catch (e) {
      editPlan();
      const errors = Object.values(e.errors || {}).flat();
      message($('#plan-error'), errors.join('\n') || e.message);
    } finally {
      pending = false;
      for (const control of $$('input, select, button', planner)) control.disabled = false;
      updateCandidates();
      if (preview && !confirm) $('#edit-plan').focus();
    }
  }

  if (form) {
    if (!candidates.some((row) => row.dataset.rounds.split(',').includes($('#round').value))) {
      $('#round').value = candidates[0].dataset.rounds.split(',')[0];
    }
    $('#new-interviews').addEventListener('click', () => showPlanner(true));
    $('#close-planner').addEventListener('click', () => { editPlan(); showPlanner(false); });
    $('#candidate-search').addEventListener('input', updateCandidates);
    $('#candidate-search').addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    $('#round').addEventListener('change', () => {
      for (const row of candidates) {
        if (!row.dataset.rounds.split(',').includes($('#round').value)) selected.delete($('input', row).value);
      }
      updateCandidates();
    });
    $('.candidate-list').addEventListener('change', (e) => {
      const box = e.target;
      if (box.checked) selected.add(box.value);
      else selected.delete(box.value);
      updateCandidates();
    });
    $('#select-shown').addEventListener('click', () => {
      for (const row of candidates) {
        const box = $('input', row);
        if (!row.hidden && !box.disabled && selected.size < max) selected.add(box.value);
      }
      updateCandidates();
    });
    $('#clear-selected').addEventListener('click', () => { selected.clear(); updateCandidates(); });
    form.addEventListener('submit', (e) => { e.preventDefault(); submitPlan(false); });
    $('#edit-plan').addEventListener('click', () => { editPlan(); $('#starts-at').focus(); });
    $('#save-plan').addEventListener('click', () => submitPlan(true));
    updateCandidates();
  }

  async function refresh() {
    const button = $('#refresh-bookings');
    button.disabled = true;
    message($('#bookings-error'), '');
    try {
      bookings = (await api(base)).data;
      if (form && !pending && !preview) updateCandidates();
      rows.innerHTML = bookings.length ? bookings.map((slot) => {
        const controls = slot.can_change
          ? (planner ? '<button class="btn btn-secondary btn-sm" data-action="reschedule">Reschedule</button>' : '') +
            '<button class="btn btn-quiet btn-sm" data-action="cancel">Cancel</button>'
          : '<span class="meta">In progress</span>';
        return '<div class="booking" data-slot="' + slot.id + '"><div><strong>' + esc(slot.time_label) +
          '</strong><p class="meta">' + esc(label('stage', slot.round)) + ' · ' + esc(slot.venue) +
          '</p></div><div><strong>' + esc(slot.student.full_name) + '</strong><p class="meta">' +
          esc(slot.student.university_id) + '</p></div><div class="row wrap">' + controls + '</div></div>';
      }).join('') : '<p class="empty">No upcoming interviews for this drive.</p>';
    } catch (e) {
      rows.replaceChildren();
      message($('#bookings-error'), e.message);
    } finally {
      button.disabled = false;
    }
  }

  function reschedule(slot) {
    openDrawer({
      title: 'Reschedule interview',
      meta: esc(slot.student.full_name) + ' · ' + esc(label('stage', slot.round)),
      body: '<div data-summary></div>' +
        fld('f-starts_at', 'Start time · ' + page.dataset.timezone, input('starts_at', 'datetime-local', slot.local_start)) +
        fld('f-duration_minutes', 'Minutes per student', input('duration_minutes', 'number', slot.duration_minutes, 'min="5" max="240"')) +
        fld('f-venue', 'Room or online meeting', input('venue', 'text', slot.venue, 'maxlength="150"')),
      footer: '<button class="btn btn-secondary" data-close>Back</button><button class="btn btn-primary" data-save>Save and notify</button>',
      onMount: (el) => $('[data-save]', el).addEventListener('click', async (e) => {
        const button = e.currentTarget;
        button.disabled = true;
        clearErrors(el);
        try {
          await api('/tpo/interviews/' + slot.id, { method: 'PATCH', body: { ...collect(el), version: slot.version } });
          closeDrawer();
          TPMS.toast('Interview updated. Student notified.');
          await refresh();
        } catch (err) {
          fail(err, Object.keys(err.errors || {}).length ? el : null);
        } finally { button.disabled = false; }
      }),
    });
  }

  rows.addEventListener('click', async (e) => {
    const button = e.target.closest('[data-action]');
    if (!button) return;
    const slot = bookings.find((item) => String(item.id) === button.closest('[data-slot]').dataset.slot);
    if (button.dataset.action === 'reschedule') { reschedule(slot); return; }
    const response = await confirmAction({
      title: 'Cancel interview', message: esc(slot.student.full_name) + ' · ' + esc(slot.time_label) + ' · ' + esc(slot.venue),
      confirmLabel: 'Cancel interview', danger: true, reason: { label: 'Reason shown to the student', required: true },
    });
    if (!response) return;
    button.disabled = true;
    try {
      await api('/tpo/interviews/' + slot.id + '/cancel', { method: 'POST', body: { reason: response.reason, version: slot.version } });
      TPMS.toast('Interview cancelled. Student notified.');
      await refresh();
    } catch (err) { fail(err); } finally { button.disabled = false; }
  });

  $('#refresh-bookings').addEventListener('click', refresh);
  refresh();
})();
