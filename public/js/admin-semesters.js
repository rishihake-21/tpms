(function () {
  'use strict';

  const { $, api, esc, fillRows } = TPMS;
  const program = $('#semester-program');
  const department = $('#semester-department');
  const refresh = $('#semester-refresh');
  const rows = $('#semester-rows');
  const result = $('#semester-result');
  const dialog = $('#semester-dialog');
  const confirm = $('#semester-confirm');
  const cancel = $('#semester-cancel');
  let departments = [];
  let batches = [];
  let revision = 0;
  let pending = null;

  function setStructure(structure) {
    departments = structure.departments;
    program.length = 1;
    structure.programs.filter(p => p.is_active).forEach(p => {
      program.add(new Option(p.code + ' · ' + p.name + ' (' + p.total_semesters + ' sem)', p.id));
    });
    select('');
  }

  function select(id) {
    program.value = String(id);
    department.length = 1;
    departments.filter(d => d.is_active && String(d.program_id) === program.value)
      .forEach(d => department.add(new Option(d.code + ' · ' + d.name, d.id)));
    department.disabled = department.length === 1;
    load();
  }

  function excluded(batch) {
    const reasons = [];
    if (batch.locked) reasons.push(batch.locked + ' locked');
    if (batch.inconsistent) reasons.push(batch.inconsistent + (batch.inconsistent === 1 ? ' roster mismatch' : ' roster mismatches'));
    return reasons.join(' · ');
  }

  function render(batch) {
    const final = batch.next_semester === null;
    const action = batch.eligible
      ? '<button type="button" class="btn btn-secondary" data-review="' + esc(batch.preview) + '">Review advance</button>'
      : '<span class="meta">' + (final ? 'Final semester' : 'None eligible') + '</span>';
    return [
      '<b>Class of ' + esc(batch.graduation_year) + '</b>',
      '<b class="num">' + esc(batch.current_semester) + (final ? '' : ' → ' + esc(batch.next_semester)) + '</b>',
      esc(batch.total),
      '<span class="admin-account-cell"><b>' + esc(batch.eligible) + '</b>' +
        (final ? '' : '<span class="sub">' + esc(batch.registered) + ' registered · ' + esc(batch.unclaimed) + ' awaiting registration</span>') + '</span>',
      final ? 'Entire batch' : esc(excluded(batch) || 'None'),
      { html: action, cls: 'act' }
    ];
  }

  function endpoint() {
    return '/admin/programs/' + program.value + '/semesters';
  }

  async function load(message = '') {
    const current = ++revision;
    batches = [];
    result.textContent = message;
    $('#semester-order').hidden = true;
    refresh.disabled = true;
    if (!program.value || department.disabled) {
      fillRows(rows, [], render, program.value ? 'Add an active department to this programme first.' : 'Choose a programme to see its batches.');
      return;
    }
    fillRows(rows, [], render, 'Loading batches…');
    try {
      const response = await api(endpoint(), { query: { department_id: department.value } });
      if (current !== revision) return;
      batches = response.data;
      const years = batches.filter(batch => batch.eligible).map(batch => batch.graduation_year);
      $('#semester-order').hidden = new Set(years).size === years.length;
      fillRows(rows, batches, render, 'No students in this selection. Check the master list or choose another department.');
    } catch (error) {
      if (current === revision) fillRows(rows, [], render, esc(error.message || 'Could not load batches.'));
    } finally {
      if (current === revision) refresh.disabled = false;
    }
  }

  program.addEventListener('change', () => select(program.value));
  department.addEventListener('change', () => load());
  refresh.addEventListener('click', () => load());
  rows.addEventListener('click', event => {
    const button = event.target.closest('[data-review]');
    if (!button) return;
    const batch = batches.find(row => row.preview === button.dataset.review);
    if (!batch || !batch.eligible) return;
    pending = {
      department_id: department.value || null,
      graduation_year: batch.graduation_year,
      current_semester: batch.current_semester,
      preview: batch.preview
    };
    $('#semester-title').textContent = 'Advance from semester ' + batch.current_semester + ' to ' + batch.next_semester + '?';
    $('#semester-scope').textContent = [program.selectedOptions[0].text, department.selectedOptions[0].text,
      'Class of ' + batch.graduation_year].join(' · ');
    const skipped = excluded(batch);
    $('#semester-counts').textContent = 'Advancing ' + batch.eligible + ' of ' + batch.total + ' students (' +
      batch.registered + ' registered, ' + batch.unclaimed + ' awaiting registration).' +
      (skipped ? ' Excluded from this change — ' + skipped + '.' : '');
    confirm.textContent = 'Advance to semester ' + batch.next_semester;
    dialog.showModal();
  });

  cancel.addEventListener('click', () => dialog.close());
  dialog.addEventListener('cancel', event => { if (confirm.disabled) event.preventDefault(); });
  confirm.addEventListener('click', async () => {
    if (confirm.disabled || !pending) return;
    confirm.disabled = cancel.disabled = true;
    confirm.textContent = 'Advancing…';
    let message;
    try {
      const { data } = await api(endpoint() + '/advance', { method: 'POST', body: pending });
      $('#semesters').dispatchEvent(new Event('semester-advanced'));
      message = 'Class of ' + data.graduation_year + ' · Advanced ' + data.advanced +
        (data.advanced === 1 ? ' student' : ' students') + ' to semester ' + data.current_semester + '.';
    } catch (error) {
      message = error.message || 'Could not confirm the change. Check the refreshed batch before retrying.';
    } finally {
      dialog.close();
      pending = null;
      confirm.disabled = cancel.disabled = false;
      load(message);
    }
  });

  TPMS.semesters = { setStructure, select };
})();
