@extends('layouts.admin')

@section('title', 'Dashboard')
@section('nav', 'dashboard')
@include('partials.placement-dashboard', ['area' => 'System Admin', 'role' => 'admin'])

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-dashboard.css') }}">
@endpush

@push('topbar')
  <details class="admin-shortcuts">
    <summary><svg class="icon sm" aria-hidden="true"><use href="#i-plus"/></svg> Quick actions</summary>
    <div>
      <button type="button" data-quick-program>Add programme</button>
      <button type="button" data-add-coordinator>Add coordinator</button>
      <a href="#master-list">Import master list</a>
      <a href="#semesters">Advance semester</a>
    </div>
  </details>
@endpush

@section('content')
  <div id="admin-page-error" aria-live="polite"></div>
  @include('admin.overview')

  <a class="admin-return" href="#dashboard" hidden><svg class="icon sm" aria-hidden="true"><use href="#i-prev"/></svg> Dashboard</a>
  <x-ui.card id="structure" title="Academic structure" data-admin-view hidden>
    <nav class="admin-tabs" aria-label="Academic structure">
      <a href="#structure">Programmes <span>{{ $metrics['programs_total'] }}</span></a>
      <a href="#departments">Departments <span>{{ $departmentRows->count() }}</span></a>
      <a href="#divisions">Divisions</a>
    </nav>
    <div class="admin-structure-layout">
      <section data-structure="structure" aria-labelledby="admin-programs-title">
        <div class="admin-structure-head admin-section-intro">
          <div><h3 id="admin-programs-title">Programmes</h3><p>Set the semester count first, then add departments and divisions.</p></div>
          <button type="button" class="btn btn-primary" id="add-program">Add programme</button>
        </div>
        <div class="tbl-wrap"><table class="tbl" data-cols='["Programme","Semesters","Departments","Status","Actions"]'>
          <thead><tr><th>Programme</th><th>Semesters</th><th>Active departments</th><th>Status</th><th><span class="sr">Actions</span></th></tr></thead>
          <tbody id="program-admin-rows"><tr><td colspan="5"><div class="skel" style="width:60%"></div></td></tr></tbody>
        </table></div>
      </section>
      <section data-structure="departments" aria-labelledby="admin-departments-title">
        <div class="admin-structure-head admin-section-intro">
          <div><h3 id="admin-departments-title">Departments</h3>
            @if ($catalogue->contains('departments', 0))
              <p>Programmes without active departments · {{ $catalogue->where('departments', 0)->implode('name', ', ') }}</p>
            @else
              <p>Coordinator assignments are made at this level.</p>
            @endif
          </div>
          <button type="button" class="btn btn-primary" id="add-department">Add department</button>
        </div>
        <div class="tbl-wrap"><table class="tbl" data-cols='["Department","Programme","Divisions","Status","Actions"]'>
          <thead><tr><th>Department</th><th>Programme</th><th>Active divisions</th><th>Status</th><th><span class="sr">Actions</span></th></tr></thead>
          <tbody id="department-admin-rows"><tr><td colspan="5"><div class="skel" style="width:60%"></div></td></tr></tbody>
        </table></div>
      </section>
      <section data-structure="divisions" aria-labelledby="admin-divisions-title">
        <div class="admin-structure-head admin-section-intro">
          <div><h3 id="admin-divisions-title">Divisions / sections</h3><p>{{ $metrics['divisions_active'] }} active divisions across all departments.</p></div>
          <button type="button" class="btn btn-primary" id="add-division">Add division</button>
        </div>
        @if ($departmentOptions->contains('active_divisions_count', 0))
          <p class="admin-note">Departments without divisions · {{ $departmentOptions->where('active_divisions_count', 0)->map(fn ($d) => $d['program_code'].' '.$d['code'])->implode(', ') }}</p>
        @endif
        <div class="admin-filters">
          <div class="field search"><label for="division-search">Search divisions</label><input id="division-search" type="search" placeholder="Division name or code"></div>
          <div class="field"><label for="division-filter-department">Department</label><select id="division-filter-department"><option value="">All departments</option></select></div>
          <div class="field"><label for="division-filter-status">Status</label><select id="division-filter-status"><option value="all">All divisions</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
        </div>
        <div class="tbl-wrap"><table class="tbl" data-cols='["Division","Department / programme","Status","Actions"]'>
          <thead><tr><th>Division</th><th>Department / programme</th><th>Status</th><th><span class="sr">Actions</span></th></tr></thead>
          <tbody id="division-admin-rows"><tr><td colspan="4"><div class="skel" style="width:60%"></div></td></tr></tbody>
        </table></div>
      </section>
    </div>
  </x-ui.card>

  @include('admin.semesters')

  <x-ui.card id="coordinators" title="Coordinator accounts" data-admin-view hidden>
    <x-slot:actions>
      <button type="button" class="btn btn-primary" data-add-coordinator>
        <svg class="icon sm" aria-hidden="true"><use href="#i-plus"/></svg> Add account
      </button>
    </x-slot:actions>
    <p class="meta" style="margin-bottom:16px">{{ $metrics['coordinators_active'] }} active · {{ $metrics['coordinators_inactive'] }} inactive. Deactivate the current coordinator before assigning a replacement.</p>
    <div class="admin-filters">
      <div class="field search">
        <label for="coord-search">Search accounts</label>
        <input id="coord-search" type="search" placeholder="Name, email or employee ID">
      </div>
      <div class="field">
        <label for="coord-filter-department">Department</label>
        <select id="coord-filter-department">
          <option value="">All departments</option>
          @foreach ($departmentRows as $department)
            <option value="{{ $department['id'] }}">{{ $department['program_name'] }} &middot; {{ $department['code'] }} — {{ $department['name'] }}</option>
          @endforeach
        </select>
      </div>
      <div class="field">
        <label for="coord-filter-status">Account status</label>
        <select id="coord-filter-status">
          <option value="">All accounts</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>
    </div>
    <div class="tbl-wrap">
      <table class="tbl" data-cols='["Coordinator","Department","Employee / title","Status","Actions"]'>
        <thead><tr><th>Coordinator</th><th>Department</th><th>Employee / title</th><th>Status</th><th><span class="sr">Actions</span></th></tr></thead>
        <tbody id="coordinator-rows"><tr><td colspan="5"><div class="skel" style="width:60%"></div></td></tr></tbody>
      </table>
    </div>
  </x-ui.card>

  <x-ui.card id="department-coverage" title="Department coverage" data-admin-view hidden>
    <x-slot:actions><a class="btn btn-secondary" href="#master-list">Import master list</a></x-slot:actions>
    <div class="admin-filters">
      <div class="field">
        <label for="coverage-filter">Show departments</label>
        <select id="coverage-filter">
          <option value="department-coverage">All departments</option>
          <option value="unassigned">Without an active coordinator</option>
          <option value="no-roster">Without a roster</option>
          <option value="pending">With pending registrations</option>
        </select>
      </div>
      <p class="meta" role="status" id="coverage-summary"></p>
    </div>
    <div class="tbl-wrap">
      <table class="tbl" data-cols='["Department","Programme","Active divisions","Coordinator","Registered","Pending","Coverage"]'>
        <thead><tr><th>Department</th><th>Programme</th><th>Active divisions</th><th>Coordinator</th><th>Registered</th><th>Pending</th><th>Coverage</th></tr></thead>
        <tbody id="coverage-rows"><tr><td colspan="7"><div class="skel" style="width:60%"></div></td></tr></tbody>
      </table>
    </div>
  </x-ui.card>

  <div class="admin-main-grid" data-admin-view id="master-list" hidden>
    <x-ui.card title="Student master-list import">
      <div class="admin-section-intro">
        <div>
          <h3>Import the official roster</h3>
          <p>Use current semester numbers. If any row is invalid, the entire file is rejected.</p>
        </div>
        <button type="button" class="btn btn-secondary" id="download-csv-template">Download CSV template</button>
      </div>
      <form id="master-list-form" class="admin-import-form" enctype="multipart/form-data" novalidate>
        <div class="field" data-field="file">
          <label for="master-list-file">CSV file <span aria-hidden="true">*</span></label>
          <input id="master-list-file" name="file" data-f="file" type="file" accept=".csv,.txt,text/csv,text/plain" required>
          <span class="hint">CSV or TXT, maximum 5 MB. Use the provided header row exactly.</span>
          <span class="err" role="alert" hidden></span>
        </div>
        <div class="field" data-field="batch">
          <label for="master-list-batch">Import batch label (optional)</label>
          <input id="master-list-batch" name="batch" data-f="batch" type="text" maxlength="60" placeholder="e.g. 2026-semester-rollover">
          <span class="err" role="alert" hidden></span>
        </div>
        <button type="submit" class="btn btn-primary" id="master-list-submit">Validate and import CSV</button>
      </form>
      <div id="master-list-result" class="admin-import-result" aria-live="polite"></div>
    </x-ui.card>

    <x-ui.card id="recent-batches" title="Recent import batches">
      <div class="tbl-wrap">
        <table class="tbl" data-cols='["Batch","Roster rows","Last updated"]'>
          <thead><tr><th>Batch</th><th>Roster rows</th><th>Last updated</th></tr></thead>
          <tbody id="batch-rows"><tr><td colspan="3"><div class="skel" style="width:60%"></div></td></tr></tbody>
        </table>
      </div>
      <p class="meta" style="margin-top:12px">Rows are grouped by the batch label recorded on the roster. Unlabelled imports are not listed here.</p>
    </x-ui.card>
  </div>

<dialog class="admin-dialog" id="coordinator-dialog" aria-labelledby="coord-dialog-title">
  <form id="coordinator-form" novalidate>
    <div class="admin-dialog-head">
      <div>
        <h2 id="coord-dialog-title">Add coordinator</h2>
        <p class="meta" id="coord-dialog-subtitle">Create an account for one department.</p>
      </div>
      <button type="button" class="icon-btn" data-close-coordinator aria-label="Close dialog">
        <svg class="icon" aria-hidden="true"><use href="#i-x"/></svg>
      </button>
    </div>
    <div class="admin-dialog-body">
      <div class="admin-form-grid">
        <div class="field full" id="coord-create-department" data-field="department_id">
          <label for="coord-department">Department <span aria-hidden="true">*</span></label>
          <select id="coord-department" name="department_id" data-f="department_id" required>
            <option value="">Choose an available department</option>
            @foreach ($departmentOptions as $department)
              <option value="{{ $department['id'] }}" data-base-label="{{ $department['program_code'] }} &middot; {{ $department['code'] }} — {{ $department['name'] }}">{{ $department['program_code'] }} &middot; {{ $department['code'] }} — {{ $department['name'] }}</option>
            @endforeach
          </select>
          <span class="hint">Departments with an active coordinator are unavailable until that account is deactivated.</span>
          <span class="err" role="alert" hidden></span>
        </div>
        <div class="field full" id="coord-edit-department" hidden>
          <label>Assigned department</label>
          <p class="admin-note" id="coord-current-department"></p>
          <span class="hint">Department reassignment is intentionally done by deactivating and creating an account for the new department.</span>
        </div>
        <div class="field" data-field="name">
          <label for="coord-name">Full name <span aria-hidden="true">*</span></label>
          <input id="coord-name" name="name" data-f="name" type="text" maxlength="150" autocomplete="name" required>
          <span class="err" role="alert" hidden></span>
        </div>
        <div class="field" data-field="email">
          <label for="coord-email">Email <span aria-hidden="true">*</span></label>
          <input id="coord-email" name="email" data-f="email" type="email" maxlength="190" autocomplete="email" required>
          <span class="err" role="alert" hidden></span>
        </div>
        <div class="field full" data-field="password">
          <label for="coord-password">Temporary password <span id="coord-password-required" aria-hidden="true">*</span></label>
          <input id="coord-password" name="password" data-f="password" type="password" autocomplete="new-password" minlength="12">
          <span class="err" role="alert" hidden></span>
          <span class="hint" id="coord-password-hint">At least 12 characters, including uppercase, lowercase and a number. Provide the credentials securely to the coordinator.</span>
        </div>
        <div class="field" data-field="employee_id">
          <label for="coord-employee-id">Employee ID</label>
          <input id="coord-employee-id" name="employee_id" data-f="employee_id" type="text" maxlength="30">
          <span class="err" role="alert" hidden></span>
        </div>
        <div class="field" data-field="phone">
          <label for="coord-phone">Phone</label>
          <input id="coord-phone" name="phone" data-f="phone" type="tel" placeholder="10-digit number or +91 number">
          <span class="err" role="alert" hidden></span>
        </div>
        <div class="field full" data-field="designation">
          <label for="coord-designation">Designation</label>
          <input id="coord-designation" name="designation" data-f="designation" type="text" maxlength="80" placeholder="e.g. T&P Coordinator">
          <span class="err" role="alert" hidden></span>
        </div>
      </div>
    </div>
    <div class="admin-dialog-foot">
      <button type="button" class="btn btn-secondary" data-close-coordinator>Cancel</button>
      <button type="submit" class="btn btn-primary" id="coord-save">Create coordinator</button>
    </div>
  </form>
</dialog>

<dialog id="program-dialog" class="admin-dialog" aria-labelledby="program-dialog-title">
  <form id="program-form">
    <div class="admin-dialog-head"><div><h2 id="program-dialog-title">Add programme</h2><p class="meta" id="program-dialog-subtitle">Create a university programme.</p></div><button type="button" class="icon-btn" data-close-program aria-label="Close programme form">&times;</button></div>
    <div class="admin-dialog-body"><div class="admin-form-grid">
      <div class="full" data-summary role="alert"></div>
      <div class="field" data-field="name"><label for="program-name">Programme name <span aria-hidden="true">*</span></label><input id="program-name" name="name" data-f="name" type="text" maxlength="120" required><span class="err" role="alert" hidden></span></div>
      <div class="field" data-field="code"><label for="program-code">Programme code <span aria-hidden="true">*</span></label><input id="program-code" name="code" data-f="code" type="text" maxlength="20" pattern="[A-Za-z0-9_\-]+" placeholder="e.g. BTECH" required><span class="hint">Saved in uppercase.</span><span class="err" role="alert" hidden></span></div>
      <div class="field full" data-field="total_semesters">
        <label for="program-semesters">Total semesters <span aria-hidden="true">*</span></label>
        <select id="program-semesters" name="total_semesters" data-f="total_semesters" required aria-describedby="program-hint">
          <option value="">Choose programme duration</option>
          @foreach (range(\App\Models\Program::MIN_SEMESTERS, \App\Models\Program::MAX_SEMESTERS) as $count)
            <option value="{{ $count }}">{{ $count }} {{ Str::plural('semester', $count) }}</option>
          @endforeach
        </select>
        <span class="hint" id="program-hint">MBA and M.Tech typically have 4 semesters, BBA 6, B.Tech 8 and integrated programmes 10.</span>
        <span class="err" role="alert" hidden></span>
      </div>
      <div class="full" id="program-range" aria-live="polite"></div>
      <p class="admin-note full">This sets the final semester. To move students forward, use Advance semester after saving.</p>
    </div></div>
    <div class="admin-dialog-foot"><button type="button" class="btn btn-secondary" data-close-program>Cancel</button><button type="submit" class="btn btn-primary" id="program-save">Create programme</button></div>
  </form>
</dialog>

<dialog id="department-dialog" class="admin-dialog" aria-labelledby="department-dialog-title">
  <form id="department-form" novalidate>
    <div class="admin-dialog-head"><div><h2 id="department-dialog-title">Add department</h2><p class="meta" id="department-dialog-subtitle">Create a department within a programme.</p></div><button type="button" class="icon-btn" data-close-department aria-label="Close department form">&times;</button></div>
    <div class="admin-dialog-body"><div class="admin-form-grid">
      <div class="full" data-summary role="alert"></div>
      <div class="field full" data-field="program_id"><label for="department-program">Programme <span aria-hidden="true">*</span></label><select id="department-program" name="program_id" data-f="program_id" required><option value="">Choose an active programme</option></select><span class="err" role="alert" hidden></span></div>
      <div class="field" data-field="name"><label for="department-name">Department name <span aria-hidden="true">*</span></label><input id="department-name" name="name" data-f="name" type="text" maxlength="120" required><span class="err" role="alert" hidden></span></div>
      <div class="field" data-field="code"><label for="department-code">Department code <span aria-hidden="true">*</span></label><input id="department-code" name="code" data-f="code" type="text" maxlength="20" pattern="[A-Za-z0-9_\-]+" placeholder="e.g. CSE" required><span class="hint">Unique within the selected programme. Letters, numbers, hyphens and underscores; saved in uppercase.</span><span class="err" role="alert" hidden></span></div>
    </div></div>
    <div class="admin-dialog-foot"><button type="button" class="btn btn-secondary" data-close-department>Cancel</button><button type="submit" class="btn btn-primary" id="department-save">Create department</button></div>
  </form>
</dialog>

<dialog id="division-dialog" class="admin-dialog" aria-labelledby="division-dialog-title">
  <form id="division-form" novalidate>
    <div class="admin-dialog-head"><div><h2 id="division-dialog-title">Add division</h2><p class="meta" id="division-dialog-subtitle">Add a division beneath a department.</p></div><button type="button" class="icon-btn" data-close-division aria-label="Close division form">&times;</button></div>
    <div class="admin-dialog-body"><div class="admin-form-grid">
      <div class="field full" data-field="department_id" id="division-department-field"><label for="division-department">Parent department <span aria-hidden="true">*</span></label><select id="division-department" name="department_id" data-f="department_id" required><option value="">Choose an active department</option></select><span class="err" role="alert" hidden></span></div>
      <div class="field full" id="division-current-department-field" hidden><label>Parent department</label><p class="admin-note" id="division-current-department"></p><span class="hint">The parent department cannot be changed after creation.</span></div>
      <div class="field" data-field="name"><label for="division-name">Division name <span aria-hidden="true">*</span></label><input id="division-name" name="name" data-f="name" type="text" maxlength="120" placeholder="e.g. SY CSE-A" required><span class="err" role="alert" hidden></span></div>
      <div class="field" data-field="code"><label for="division-code">Division code <span aria-hidden="true">*</span></label><input id="division-code" name="code" data-f="code" type="text" maxlength="30" pattern="[A-Za-z0-9_\-]+" placeholder="e.g. SYCSE-A" required><span class="hint">Unique within the selected department; saved in uppercase.</span><span class="err" role="alert" hidden></span></div>
    </div></div>
    <div class="admin-dialog-foot"><button type="button" class="btn btn-secondary" data-close-division>Cancel</button><button type="submit" class="btn btn-primary" id="division-save">Create division</button></div>
  </form>
</dialog>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-semesters.js') }}"></script>
<script nonce="{{ Vite::cspNonce() }}">
(function () {
  'use strict';

  const { $, api, esc, fillRows, toast, flash, fail, fmtDT, notice, clearErrors } = TPMS;
  const departmentRows = @json($departmentRows);
  const recentBatches = @json($recentBatches);
  const coordinatorDialog = $('#coordinator-dialog');
  const coordinatorForm = $('#coordinator-form');
  const masterListForm = $('#master-list-form');
  let coordinatorRequest, structureRequest;
  let coordinators = [];
  let editingId = null;
  const programDialog = $('#program-dialog');
  const programForm = $('#program-form');
  const departmentDialog = $('#department-dialog');
  const departmentForm = $('#department-form');
  const divisionDialog = $('#division-dialog');
  const divisionForm = $('#division-form');
  let structure = { programs: [], departments: [], divisions: [] };
  let editingProgramId = null;
  let editingDepartmentId = null;
  let editingDivisionId = null;

  function statusBadge(active) {
    return active
      ? '<span class="admin-status active">Active</span>'
      : '<span class="admin-status inactive">Inactive</span>';
  }

  function syncStructureSelects() {
    const selectedProgram = $('#department-program').value;
    const selectedDepartment = $('#division-department').value;
    const selectedFilterDepartment = $('#division-filter-department').value;
    $('#department-program').innerHTML = '<option value="">Choose an active programme</option>' + structure.programs.map((program) =>
      '<option value="' + esc(program.id) + '"' + (program.is_active ? '' : ' disabled') + '>' +
      esc(program.code + ' — ' + program.name + (program.is_active ? '' : ' (inactive)')) + '</option>'
    ).join('');
    if (structure.programs.some((program) => String(program.id) === selectedProgram)) {
      $('#department-program').value = selectedProgram;
    }

    $('#division-department').innerHTML = '<option value="">Choose an active department</option>' + structure.departments.map((department) => {
      const active = department.is_active && department.program && department.program.is_active;
      return '<option value="' + esc(department.id) + '"' + (active ? '' : ' disabled') + '>' +
        esc(department.code + ' — ' + department.name + ' (' + (department.program ? department.program.name : 'Programme') + ')' + (active ? '' : ' (inactive)')) + '</option>';
    }).join('');
    if (structure.departments.some((department) => String(department.id) === selectedDepartment)) {
      $('#division-department').value = selectedDepartment;
    }

    $('#division-filter-department').innerHTML = '<option value="">All departments</option>' + structure.departments.map((department) =>
      '<option value="' + esc(department.id) + '">' + esc(department.code + ' — ' + department.name) + '</option>'
    ).join('');
    if (structure.departments.some((department) => String(department.id) === selectedFilterDepartment)) {
      $('#division-filter-department').value = selectedFilterDepartment;
    }
    $('#add-department').disabled = !structure.programs.some((program) => program.is_active);
    $('#add-division').disabled = !structure.departments.some((department) => department.is_active && department.program && department.program.is_active);
  }

  function renderStructure() {
    fillRows($('#program-admin-rows'), structure.programs, (program) => {
      const edit = '<button type="button" class="btn btn-secondary" data-program-action="edit" data-id="' + esc(program.id) + '">Edit</button>';
      const advance = program.is_active && program.active_departments_count
        ? '<button type="button" class="btn btn-secondary" data-program-action="semesters" data-id="' + esc(program.id) + '">Advance semester</button>' : '';
      const toggle = program.is_active
        ? '<button type="button" class="btn btn-danger" data-program-action="deactivate" data-id="' + esc(program.id) + '">Deactivate</button>'
        : '<button type="button" class="btn btn-secondary" data-program-action="reactivate" data-id="' + esc(program.id) + '">Reactivate</button>';
      return [
        '<span class="admin-account-cell"><b>' + esc(program.name) + '</b><span class="sub">' + esc(program.code) + '</span></span>',
        '<span class="num">' + esc(program.total_semesters) + '</span>',
        '<span class="num">' + esc(program.active_departments_count) + '</span>',
        statusBadge(program.is_active),
        { html: '<div class="admin-actions">' + advance + edit + toggle + '</div>', cls: 'act' }
      ];
    }, 'No programmes found.');

    fillRows($('#department-admin-rows'), structure.departments, (department) => {
      const edit = '<button type="button" class="btn btn-secondary" data-department-action="edit" data-id="' + esc(department.id) + '">Edit</button>';
      const toggle = department.is_active
        ? '<button type="button" class="btn btn-danger" data-department-action="deactivate" data-id="' + esc(department.id) + '">Deactivate</button>'
        : '<button type="button" class="btn btn-secondary" data-department-action="reactivate" data-id="' + esc(department.id) + '">Reactivate</button>';
      return [
        '<span class="admin-account-cell"><b>' + esc(department.name) + '</b><span class="sub">' + esc(department.code) + '</span></span>',
        '<span class="admin-account-cell"><b>' + esc(department.program ? department.program.name : '—') + '</b><span class="sub">' + esc(department.program ? department.program.code : '') + '</span></span>',
        '<span class="num">' + esc(department.active_divisions_count) + '</span>',
        statusBadge(department.is_active),
        { html: '<div class="admin-actions">' + edit + toggle + '</div>', cls: 'act' }
      ];
    }, 'No departments found.');

    const query = $('#division-search').value.trim().toLowerCase();
    const departmentFilter = $('#division-filter-department').value;
    const statusFilter = $('#division-filter-status').value;
    const divisions = structure.divisions.filter((division) => {
      if (departmentFilter && String(division.department_id) !== departmentFilter) return false;
      if (statusFilter === 'active' && !division.is_active) return false;
      if (statusFilter === 'inactive' && division.is_active) return false;
      if (query && !(division.name + ' ' + division.code).toLowerCase().includes(query)) return false;
      return true;
    });

    fillRows($('#division-admin-rows'), divisions, (division) => {
      const edit = '<button type="button" class="btn btn-secondary" data-division-action="edit" data-id="' + esc(division.id) + '">Edit</button>';
      const toggle = division.is_active
        ? '<button type="button" class="btn btn-danger" data-division-action="deactivate" data-id="' + esc(division.id) + '">Deactivate</button>'
        : '<button type="button" class="btn btn-secondary" data-division-action="reactivate" data-id="' + esc(division.id) + '">Reactivate</button>';
      const department = division.department || {};
      const program = department.program || {};
      return [
        '<span class="admin-account-cell"><b>' + esc(division.name) + '</b><span class="sub">' + esc(division.code) + '</span></span>',
        '<span class="admin-account-cell"><b>' + esc(department.code || '—') + ' · ' + esc(department.name || 'Unknown department') + '</b><span class="sub">' + esc(program.name || 'Unknown programme') + '</span></span>',
        statusBadge(division.is_active),
        { html: '<div class="admin-actions">' + edit + toggle + '</div>', cls: 'act' }
      ];
    }, 'No divisions match these filters.');
  }

  async function loadStructure() {
    $('#add-department').disabled = $('#add-division').disabled = true;
    try {
      const response = await api('/admin/structure');
      structure = response.data || { programs: [], departments: [], divisions: [] };
      syncStructureSelects();
      TPMS.semesters.setStructure(structure);
      renderStructure();
    } catch (error) {
      fail(error);
      structureRequest = null;
      fillRows($('#program-admin-rows'), [], () => [], 'Could not load programmes.');
      fillRows($('#department-admin-rows'), [], () => [], 'Could not load departments.');
      fillRows($('#division-admin-rows'), [], () => [], 'Could not load divisions.');
    }
  }

  function renderProgramRange() {
    const count = Number($('#program-semesters').value);
    $('#program-range').innerHTML = Array.from({ length: count }, (_, index) =>
      '<span>' + (index + 1) + (index + 1 === count ? ' · Final' : '') + '</span>'
    ).join('');
  }

  $('#program-semesters').addEventListener('change', renderProgramRange);

  function openCreateProgram() {
    editingProgramId = null;
    programForm.reset();
    clearErrors(programForm);
    renderProgramRange();
    $('#program-dialog-title').textContent = 'Add programme';
    $('#program-dialog-subtitle').textContent = 'Create a university programme with a unique name, code and semester count.';
    $('#program-save').textContent = 'Create programme';
    programDialog.showModal();
    $('#program-name').focus();
  }

  function openEditProgram(program) {
    editingProgramId = program.id;
    programForm.reset();
    clearErrors(programForm);
    $('#program-dialog-title').textContent = 'Edit programme';
    $('#program-dialog-subtitle').textContent = 'Existing departments remain associated with this programme.';
    $('#program-name').value = program.name || '';
    $('#program-code').value = program.code || '';
    $('#program-semesters').value = String(program.total_semesters);
    renderProgramRange();
    $('#program-save').textContent = 'Save changes';
    programDialog.showModal();
    $('#program-name').focus();
  }

  function openCreateDepartment() {
    if (!structure.programs.some((program) => program.is_active)) {
      toast('Create or reactivate a programme before adding a department.', 'info');
      return;
    }
    editingDepartmentId = null;
    departmentForm.reset();
    clearErrors(departmentForm);
    syncStructureSelects();
    $('#department-dialog-title').textContent = 'Add department';
    $('#department-dialog-subtitle').textContent = 'Create a department within an active programme.';
    $('#department-program').disabled = false;
    $('#department-program').required = true;
    $('#department-save').textContent = 'Create department';
    departmentDialog.showModal();
    $('#department-program').focus();
  }

  function openEditDepartment(department) {
    editingDepartmentId = department.id;
    departmentForm.reset();
    clearErrors(departmentForm);
    syncStructureSelects();
    $('#department-dialog-title').textContent = 'Edit department';
    $('#department-dialog-subtitle').textContent = 'Change the department name, code or parent programme.';
    $('#department-name').value = department.name || '';
    $('#department-code').value = department.code || '';
    $('#department-program').value = String(department.program_id);
    $('#department-program').disabled = false;
    $('#department-program').required = true;
    $('#department-save').textContent = 'Save changes';
    departmentDialog.showModal();
    $('#department-name').focus();
  }

  function openCreateDivision() {
    if (!structure.departments.some((department) => department.is_active && department.program && department.program.is_active)) {
      toast('Create or reactivate a department under an active programme first.', 'info');
      return;
    }
    editingDivisionId = null;
    divisionForm.reset();
    clearErrors(divisionForm);
    syncStructureSelects();
    $('#division-dialog-title').textContent = 'Add division';
    $('#division-dialog-subtitle').textContent = 'Create a class/section within an active department.';
    $('#division-department-field').hidden = false;
    $('#division-current-department-field').hidden = true;
    $('#division-department').disabled = false;
    $('#division-department').required = true;
    $('#division-save').textContent = 'Create division';
    divisionDialog.showModal();
    $('#division-department').focus();
  }

  function openEditDivision(division) {
    editingDivisionId = division.id;
    divisionForm.reset();
    clearErrors(divisionForm);
    $('#division-dialog-title').textContent = 'Edit division';
    $('#division-dialog-subtitle').textContent = 'Update the division/section name or code.';
    $('#division-department-field').hidden = true;
    $('#division-current-department-field').hidden = false;
    const department = division.department || {};
    const program = department.program || {};
    $('#division-current-department').textContent = (program.name || 'Programme') + ' · ' + (department.code || '') + ' — ' + (department.name || '');
    $('#division-department').disabled = true;
    $('#division-department').required = false;
    $('#division-name').value = division.name || '';
    $('#division-code').value = division.code || '';
    $('#division-save').textContent = 'Save changes';
    divisionDialog.showModal();
    $('#division-name').focus();
  }

  $('#add-program').addEventListener('click', openCreateProgram);
  $('#add-department').addEventListener('click', openCreateDepartment);
  $('#add-division').addEventListener('click', openCreateDivision);
  document.querySelectorAll('[data-close-program]').forEach((button) => button.addEventListener('click', () => programDialog.close()));
  document.querySelectorAll('[data-close-department]').forEach((button) => button.addEventListener('click', () => departmentDialog.close()));
  document.querySelectorAll('[data-close-division]').forEach((button) => button.addEventListener('click', () => divisionDialog.close()));

  programForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearErrors(programForm);
    const body = {
      name: $('#program-name').value.trim(),
      code: $('#program-code').value.trim().toUpperCase(),
      total_semesters: Number($('#program-semesters').value)
    };
    const button = $('#program-save');
    button.disabled = true;
    try {
      await api(editingProgramId === null ? '/admin/programs' : '/admin/programs/' + editingProgramId, {
        method: editingProgramId === null ? 'POST' : 'PATCH', body
      });
      flash(editingProgramId === null ? 'Programme created.' : 'Programme updated.');
      window.location.reload();
    } catch (error) {
      if (error.status === 409) TPMS.showErrors(programForm, { conflict: [error.message] });
      else fail(error, programForm);
    } finally {
      button.disabled = false;
    }
  });

  departmentForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearErrors(departmentForm);
    const programId = $('#department-program').value;
    if (!programId) {
      toast('Choose a programme.', 'info');
      return;
    }
    const body = {
      name: $('#department-name').value.trim(),
      code: $('#department-code').value.trim().toUpperCase(),
      program_id: Number(programId)
    };
    const button = $('#department-save');
    button.disabled = true;
    try {
      const url = editingDepartmentId === null ? '/admin/programs/' + programId + '/departments' : '/admin/departments/' + editingDepartmentId;
      await api(url, { method: editingDepartmentId === null ? 'POST' : 'PATCH', body });
      flash(editingDepartmentId === null ? 'Department created.' : 'Department updated.');
      window.location.reload();
    } catch (error) {
      if (error.status === 409) TPMS.showErrors(departmentForm, { conflict: [error.message] });
      else fail(error, departmentForm);
    } finally {
      button.disabled = false;
    }
  });

  divisionForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearErrors(divisionForm);
    const departmentId = $('#division-department').value;
    if (editingDivisionId === null && !departmentId) {
      toast('Choose a parent department.', 'info');
      return;
    }
    const body = {
      name: $('#division-name').value.trim(),
      code: $('#division-code').value.trim().toUpperCase()
    };
    const url = editingDivisionId === null ? '/admin/departments/' + departmentId + '/divisions' : '/admin/divisions/' + editingDivisionId;
    const button = $('#division-save');
    button.disabled = true;
    try {
      await api(url, { method: editingDivisionId === null ? 'POST' : 'PATCH', body });
      flash(editingDivisionId === null ? 'Division created.' : 'Division updated.');
      window.location.reload();
    } catch (error) {
      fail(error, divisionForm);
    } finally {
      button.disabled = false;
    }
  });

  $('#program-admin-rows').addEventListener('click', async (event) => {
    const button = event.target.closest('[data-program-action]');
    if (!button) return;
    const program = structure.programs.find((item) => String(item.id) === button.dataset.id);
    if (!program) return;
    const action = button.dataset.programAction;
    if (action === 'semesters') {
      TPMS.semesters.select(program.id);
      location.hash = 'semesters';
      return;
    }
    if (action === 'edit') { openEditProgram(program); return; }
    if (action === 'deactivate' && !window.confirm('Deactivate ' + program.name + '? Active departments must be deactivated first. Existing data is retained.')) return;
    if (action === 'reactivate' && !window.confirm('Reactivate ' + program.name + '? Departments remain in their current states.')) return;
    button.disabled = true;
    try {
      await api('/admin/programs/' + program.id + '/' + action, { method: 'POST', body: {} });
      flash(action === 'deactivate' ? 'Programme deactivated.' : 'Programme reactivated.');
      window.location.reload();
    } catch (error) {
      fail(error);
      button.disabled = false;
    }
  });

  $('#department-admin-rows').addEventListener('click', async (event) => {
    const button = event.target.closest('[data-department-action]');
    if (!button) return;
    const department = structure.departments.find((item) => String(item.id) === button.dataset.id);
    if (!department) return;
    const action = button.dataset.departmentAction;
    if (action === 'edit') { openEditDepartment(department); return; }
    if (action === 'deactivate' && !window.confirm('Deactivate ' + department.name + '? Active divisions and its active coordinator must be deactivated first. Existing students remain assigned.')) return;
    if (action === 'reactivate' && !window.confirm('Reactivate ' + department.name + '? Its divisions and coordinator keep their current status.')) return;
    button.disabled = true;
    try {
      await api('/admin/departments/' + department.id + '/' + action, { method: 'POST', body: {} });
      flash(action === 'deactivate' ? 'Department deactivated.' : 'Department reactivated.');
      window.location.reload();
    } catch (error) {
      fail(error);
      button.disabled = false;
    }
  });

  $('#division-admin-rows').addEventListener('click', async (event) => {
    const button = event.target.closest('[data-division-action]');
    if (!button) return;
    const division = structure.divisions.find((item) => String(item.id) === button.dataset.id);
    if (!division) return;
    const action = button.dataset.divisionAction;
    if (action === 'edit') { openEditDivision(division); return; }
    if (action === 'deactivate' && !window.confirm('Deactivate division ' + division.name + '? Existing students and historical references are retained.')) return;
    if (action === 'reactivate' && !window.confirm('Reactivate division ' + division.name + '? Its parent department and programme must be active.')) return;
    button.disabled = true;
    try {
      await api('/admin/divisions/' + division.id + '/' + action, { method: 'POST', body: {} });
      flash(action === 'deactivate' ? 'Division deactivated.' : 'Division reactivated.');
      window.location.reload();
    } catch (error) {
      fail(error);
      button.disabled = false;
    }
  });

  $('#division-search').addEventListener('input', renderStructure);
  $('#division-filter-department').addEventListener('change', renderStructure);
  $('#division-filter-status').addEventListener('change', renderStructure);

  function updateDepartmentOptions() {
    const select = $('#coord-department');
    if (!select) return;
    const activeIds = new Set(coordinators.filter((row) => row.is_active).map((row) => String(row.department.id)));
    Array.from(select.options).forEach((option) => {
      if (!option.value) return;
      const base = option.dataset.baseLabel || option.textContent;
      option.disabled = activeIds.has(option.value);
      option.textContent = base + (option.disabled ? ' — active coordinator assigned' : '');
    });
  }

  function filteredCoordinators() {
    const query = $('#coord-search').value.trim().toLowerCase();
    const department = $('#coord-filter-department').value;
    const status = $('#coord-filter-status').value;
    return coordinators.filter((row) => {
      if (department && String(row.department.id) !== department) return false;
      if (status === 'active' && !row.is_active) return false;
      if (status === 'inactive' && row.is_active) return false;
      if (query) {
        const text = [row.name, row.email, row.employee_id, row.designation, row.department.name, row.department.code, row.department.program && row.department.program.name].join(' ').toLowerCase();
        if (!text.includes(query)) return false;
      }
      return true;
    });
  }

  function renderCoordinatorTable() {
    const rows = filteredCoordinators();
    fillRows($('#coordinator-rows'), rows, (row) => {
      const state = row.is_active
        ? '<span class="admin-status active">Active</span>'
        : '<span class="admin-status inactive">Inactive</span>';
      const edit = '<button type="button" class="btn btn-secondary" data-coordinator-action="edit" data-id="' + esc(row.id) + '">Edit</button>';
      const stateButton = row.is_active
        ? '<button type="button" class="btn btn-danger" data-coordinator-action="deactivate" data-id="' + esc(row.id) + '">Deactivate</button>'
        : '<button type="button" class="btn btn-secondary" data-coordinator-action="reactivate" data-id="' + esc(row.id) + '">Reactivate</button>';
      return [
        '<div class="admin-account-cell"><b>' + esc(row.name) + '</b><span class="sub">' + esc(row.email) + '</span></div>',
        '<span class="admin-account-cell"><b>' + esc(row.department.code) + '</b><span class="sub">' + esc(row.department.name) + '</span><span class="sub">' + esc(row.department.program ? row.department.program.name : '') + '</span></span>',
        '<span class="admin-account-cell">' + esc(row.employee_id || '—') + '<span class="sub">' + esc(row.designation || '—') + '</span></span>',
        state,
        { html: '<div class="admin-actions">' + edit + stateButton + '</div>', cls: 'act' }
      ];
    }, 'No coordinator accounts match these filters.');
  }

  const coverageFilter = $('#coverage-filter');

  function renderCoverage() {
    const assignments = new Map(coordinators.filter(row => row.is_active).map(row => [row.department.id, row]));
    const filtered = departmentRows.filter(dept => {
      switch (coverageFilter.value) {
        case 'unassigned': return dept.is_active && !assignments.has(dept.id);
        case 'no-roster': return dept.is_active && !dept.students;
        case 'pending': return dept.students > dept.registered;
        default: return true;
      }
    });
    const pending = filtered.reduce((sum, dept) => sum + dept.students - dept.registered, 0);
    $('#coverage-summary').textContent = filtered.length + ' of ' + departmentRows.length + ' departments · ' +
      pending + ' pending registration' + (pending === 1 ? '' : 's');
    fillRows($('#coverage-rows'), filtered, (department) => {
      const coordinator = assignments.get(department.id);
      let coverage = '<span class="meta">Inactive</span>';
      if (department.is_active) {
        coverage = coordinator
          ? '<span class="badge b-ok">Covered</span>'
          : '<button type="button" class="btn btn-secondary" data-assign="' + department.id + '">Assign coordinator</button>';
      }
      return [
        '<b>' + esc(department.code) + '</b><span class="sub">' + esc(department.name) + '</span>',
        esc(department.program_name || '—'),
        esc(department.active_divisions_count),
        coordinator
          ? '<b>' + esc(coordinator.name) + '</b><span class="sub">' + esc(coordinator.email) + '</span>'
          : '<span class="meta">Unassigned</span>',
        department.students ? esc(department.registered + ' / ' + department.students) : '<span class="meta">No roster</span>',
        esc(department.students - department.registered),
        coverage
      ];
    }, 'No departments match this filter.');
  }

  coverageFilter.addEventListener('change', () => { location.hash = coverageFilter.value; });
  $('#coverage-rows').addEventListener('click', event => {
    const button = event.target.closest('[data-assign]');
    if (button) openCreateDialog(button.dataset.assign);
  });

  async function loadCoordinators() {
    try {
      const response = await api('/admin/coordinators');
      coordinators = response.data || [];
      updateDepartmentOptions();
      renderCoordinatorTable();
      $('#admin-page-error').replaceChildren();
      return true;
    } catch (error) {
      $('#admin-page-error').innerHTML = '<div style="margin-bottom:16px">' + notice('no', 'info', esc(error.message)) + '</div>';
      fail(error);
      coordinatorRequest = null;
      fillRows($('#coverage-rows'), [], () => [], 'Could not load department coverage.');
      fillRows($('#coordinator-rows'), [], () => [], 'Could not load coordinator accounts.');
    }
  }

  function renderRecentBatches() {
    fillRows($('#batch-rows'), recentBatches, (batch) => [
      esc(batch.name),
      '<span class="num">' + esc(batch.entries) + '</span>',
      esc(batch.last_updated ? fmtDT(batch.last_updated) : '—')
    ], 'No labelled import batches found yet.');
  }

  function clearCoordinatorErrors() {
    clearErrors(coordinatorForm);
  }

  function openCreateDialog(departmentId = null) {
    const departmentSelect = $('#coord-department');
    const hasVacancy = departmentSelect && Array.from(departmentSelect.options).some((option) => option.value && !option.disabled);
    if (!hasVacancy) {
      toast('Every active department already has a coordinator, or there are no active departments. Deactivate an account or activate a department before adding another.', 'info');
      return;
    }
    editingId = null;
    coordinatorForm.reset();
    clearCoordinatorErrors();
    if (departmentId) departmentSelect.value = departmentId;
    $('#coord-dialog-title').textContent = 'Add coordinator';
    $('#coord-dialog-subtitle').textContent = 'Create an account for one department.';
    $('#coord-create-department').hidden = false;
    $('#coord-edit-department').hidden = true;
    $('#coord-department').required = true;
    $('#coord-password').required = true;
    $('#coord-password').placeholder = '';
    $('#coord-password-hint').textContent = 'At least 12 characters, including uppercase, lowercase and a number. Provide the credentials securely to the coordinator.';
    $('#coord-password-required').hidden = false;
    $('#coord-save').textContent = 'Create coordinator';
    coordinatorDialog.showModal();
    $('#coord-name').focus();
  }

  function openEditDialog(row) {
    editingId = row.id;
    coordinatorForm.reset();
    clearCoordinatorErrors();
    $('#coord-dialog-title').textContent = 'Edit coordinator';
    $('#coord-dialog-subtitle').textContent = 'Update account details. Department reassignment is not supported in edit mode.';
    $('#coord-create-department').hidden = true;
    $('#coord-edit-department').hidden = false;
    $('#coord-current-department').textContent = (row.department.program ? row.department.program.name + ' · ' : '') + row.department.code + ' — ' + row.department.name;
    $('#coord-department').required = false;
    $('#coord-name').value = row.name || '';
    $('#coord-email').value = row.email || '';
    $('#coord-employee-id').value = row.employee_id || '';
    $('#coord-phone').value = row.phone || '';
    $('#coord-designation').value = row.designation || '';
    $('#coord-password').required = false;
    $('#coord-password').placeholder = 'Leave blank to keep current password';
    $('#coord-password-hint').textContent = 'Leave blank to keep the current password. A new password must be at least 12 characters with uppercase, lowercase and a number. Resetting it revokes existing sessions and API tokens.';
    $('#coord-password-required').hidden = true;
    $('#coord-save').textContent = 'Save changes';
    coordinatorDialog.showModal();
    $('#coord-name').focus();
  }

  document.querySelectorAll('[data-add-coordinator]').forEach(button => button.addEventListener('click', async () => {
    coordinatorRequest ??= loadCoordinators();
    if (await coordinatorRequest && !coordinatorDialog.open) openCreateDialog();
  }));
  document.querySelectorAll('[data-close-coordinator]').forEach((button) => button.addEventListener('click', () => coordinatorDialog.close()));

  coordinatorForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearCoordinatorErrors();

    const body = {
      name: $('#coord-name').value.trim(),
      email: $('#coord-email').value.trim(),
      employee_id: $('#coord-employee-id').value.trim() || null,
      phone: $('#coord-phone').value.trim() || null,
      designation: $('#coord-designation').value.trim() || null
    };
    const password = $('#coord-password').value;
    if (editingId === null) {
      const departmentValue = $('#coord-department').value;
      if (departmentValue) {
        body.department_id = Number(departmentValue);
      }
      body.password = password;
    } else if (password !== '') {
      body.password = password;
    }

    const button = $('#coord-save');
    button.disabled = true;
    try {
      await api(editingId === null ? '/admin/coordinators' : '/admin/coordinators/' + editingId, {
        method: editingId === null ? 'POST' : 'PATCH',
        body
      });
      flash(editingId === null ? 'Coordinator account created.' : 'Coordinator account updated.');
      window.location.reload();
    } catch (error) {
      fail(error, coordinatorForm);
    } finally {
      button.disabled = false;
    }
  });

  $('#coordinator-rows').addEventListener('click', async (event) => {
    const button = event.target.closest('[data-coordinator-action]');
    if (!button) return;
    const row = coordinators.find((item) => String(item.id) === button.dataset.id);
    if (!row) return;

    if (button.dataset.coordinatorAction === 'edit') {
      openEditDialog(row);
      return;
    }

    if (button.dataset.coordinatorAction === 'deactivate') {
      const reason = window.prompt('Optional reason for deactivating ' + row.name + '. Cancel to leave the account unchanged.', '');
      if (reason === null) return;
      if (!window.confirm('Deactivate ' + row.name + '? Their active sessions and API tokens will be revoked.')) return;
      button.disabled = true;
      try {
        await api('/admin/coordinators/' + row.id + '/deactivate', { method: 'POST', body: { reason: reason.trim() || null } });
        flash('Coordinator account deactivated and tokens revoked.');
        window.location.reload();
      } catch (error) {
        fail(error);
        button.disabled = false;
      }
      return;
    }

    if (button.dataset.coordinatorAction === 'reactivate') {
      if (!window.confirm('Reactivate ' + row.name + '? The department must not already have another active coordinator.')) return;
      button.disabled = true;
      try {
        await api('/admin/coordinators/' + row.id + '/reactivate', { method: 'POST', body: {} });
        flash('Coordinator account reactivated.');
        window.location.reload();
      } catch (error) {
        fail(error);
        button.disabled = false;
      }
    }
  });

  ['coord-search', 'coord-filter-department', 'coord-filter-status'].forEach((id) => {
    const element = $('#' + id);
    element.addEventListener(element.tagName === 'INPUT' ? 'input' : 'change', renderCoordinatorTable);
  });

  $('#download-csv-template').addEventListener('click', () => {
    const header = 'university_id,full_name,institutional_email,program_code,department_code,division_code,admission_type,admission_year,graduation_year,current_semester\r\n';
    const blob = new Blob([header], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = 'tpms-master-list-template.csv';
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    URL.revokeObjectURL(url);
  });

  masterListForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearErrors(masterListForm);
    $('#master-list-result').innerHTML = '';

    const file = $('#master-list-file').files[0];
    if (!file) {
      toast('Choose a CSV file first.', 'info');
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      toast('The file must be 5 MB or smaller.', 'info');
      return;
    }
    if (!window.confirm('Import this roster? Existing university IDs are updated, and any invalid row rejects the entire file.')) return;

    const submit = $('#master-list-submit');
    submit.disabled = true;
    submit.textContent = 'Validating and importing…';
    try {
      const response = await fetch('/api/master-list/import', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        },
        body: new FormData(masterListForm)
      });
      let result = null;
      try { result = await response.json(); } catch (_) { result = null; }
      if (!response.ok) {
        const error = new Error((result && result.message) || 'Roster import failed.');
        error.status = response.status;
        error.errors = (result && result.errors) || {};
        throw error;
      }

      flash('Roster import complete: ' + (result.created || 0) + ' created, ' + (result.updated || 0) + ' updated.');
      window.location.reload();
    } catch (error) {
      fail(error, masterListForm);
    } finally {
      submit.disabled = false;
      submit.textContent = 'Validate and import CSV';
    }
  });

  // Each sidebar link is a bookmarkable view. Load the larger management tables on first use.
  const views = Array.from(document.querySelectorAll('[data-admin-view]'));
  const shortcuts = $('.admin-shortcuts');
  const aliases = new Map([
    ['departments', 'structure'], ['divisions', 'structure'],
    ['unassigned', 'department-coverage'], ['no-roster', 'department-coverage'],
    ['pending', 'department-coverage'], ['recent-batches', 'master-list']
  ]);
  let refreshOverview = false;

  function showView(event) {
    const key = location.hash.slice(1) || 'dashboard';
    const target = aliases.get(key) || key;
    const current = views.find(view => view.id === target) || $('#dashboard');
    if (refreshOverview && (current.id === 'dashboard' || current.id === 'master-list')) {
      location.reload();
      return;
    }
    views.forEach(view => { view.hidden = view !== current; });
    $('.admin-return').hidden = current.id === 'dashboard';
    document.querySelectorAll('.sidebar a.nav-item').forEach(link => {
      const active = link.hash === '#' + current.id;
      link.classList.toggle('active', active);
      if (active) {
        link.setAttribute('aria-current', 'page');
        $('.student-crumb strong').textContent = link.dataset.tip;
      } else link.removeAttribute('aria-current');
    });
    if (current.id === 'structure' || current.id === 'semesters') {
      document.querySelectorAll('[data-structure]').forEach(section => { section.hidden = section.dataset.structure !== key; });
      document.querySelectorAll('.admin-tabs a').forEach(link => {
        if (link.hash === '#' + key) link.setAttribute('aria-current', 'location');
        else link.removeAttribute('aria-current');
      });
      structureRequest ??= loadStructure();
    }
    if (current.id === 'coordinators' || current.id === 'department-coverage') {
      coverageFilter.value = current.id === 'department-coverage' ? key : 'department-coverage';
      coordinatorRequest ??= loadCoordinators();
      coordinatorRequest.then(loaded => { if (loaded) renderCoverage(); });
    }
    if (current.id === 'master-list') renderRecentBatches();

    if (event && document.activeElement !== coverageFilter) {
      const heading = current.querySelector('h1, h2');
      heading.tabIndex = -1;
      heading.focus({ preventScroll: true });
    }
    if (key === 'recent-batches') $('#recent-batches').scrollIntoView();
    else $('#content').scrollTop = 0;
  }

  document.addEventListener('click', event => {
    if (!event.target.closest('.admin-shortcuts summary')) shortcuts.open = false;
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && shortcuts.open) {
      shortcuts.open = false;
      $('summary', shortcuts).focus();
    }
  });
  shortcuts.addEventListener('focusout', event => {
    if (event.relatedTarget && !shortcuts.contains(event.relatedTarget)) shortcuts.open = false;
  });
  $('[data-quick-program]').addEventListener('click', openCreateProgram);
  $('#semesters').addEventListener('semester-advanced', () => { refreshOverview = true; });
  window.addEventListener('hashchange', showView);
  showView();
})();
</script>
@endpush
