<x-ui.card id="semesters" title="Advance semester" data-admin-view hidden>
  <p class="meta" style="margin-bottom:16px">Choose a programme, then review one graduation batch and current semester at a time. Only active departments are included.</p>
  <div class="admin-filters">
    <div class="field">
      <label for="semester-program">Programme</label>
      <select id="semester-program"><option value="">Choose a programme</option></select>
    </div>
    <div class="field">
      <label for="semester-department">Department</label>
      <select id="semester-department" disabled><option value="">All active departments</option></select>
    </div>
    <button type="button" id="semester-refresh" class="btn btn-secondary" disabled>Refresh</button>
  </div>
  <p role="status" id="semester-result"></p>
  <p id="semester-order" class="admin-note" hidden>Some batches span multiple semesters. If advancing several groups in the same year, start with the highest semester to avoid advancing anyone twice.</p>
  <div class="tbl-wrap">
    <table class="tbl" data-cols='["Graduation batch","Semester","Roster","Eligible","Excluded","Action"]'>
      <thead><tr><th>Graduation batch</th><th>Semester</th><th>Roster</th><th>Eligible</th><th>Excluded</th><th><span class="sr">Action</span></th></tr></thead>
      <tbody id="semester-rows"><tr><td colspan="6"><p class="empty">Choose a programme to see its batches.</p></td></tr></tbody>
    </table>
  </div>
</x-ui.card>

<dialog class="admin-dialog" id="semester-dialog" aria-labelledby="semester-title" aria-describedby="semester-scope semester-impact">
  <div class="admin-dialog-head">
    <div>
      <h2 id="semester-title"></h2>
      <p class="meta" id="semester-scope"></p>
    </div>
  </div>
  <div class="admin-dialog-body stack">
    <p id="semester-counts"></p>
    <p class="admin-note" id="semester-impact">The master list and linked profiles will advance together. Graduation years and marks stay unchanged. Students may need their latest marksheet to apply for placements.</p>
  </div>
  <div class="admin-dialog-foot">
    <button type="button" id="semester-cancel" class="btn btn-secondary" autofocus>Cancel</button>
    <button type="button" id="semester-confirm" class="btn btn-primary">Confirm advance</button>
  </div>
</dialog>
