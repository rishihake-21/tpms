(()=>{'use strict';
const $=s=>document.querySelector(s),$$=s=>Array.from(document.querySelectorAll(s));
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const n=v=>Number(v||0).toLocaleString('en-IN'),dt=v=>v?new Date(v).toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'}):'—';
const title=v=>v==='HR'?'HR':String(v||'Unknown').replaceAll('_',' ').toLowerCase().replace(/\b\w/g,c=>c.toUpperCase());
const initials=v=>String(v||'?').trim().split(/\s+/).slice(0,2).map(x=>x[0]||'').join('').toUpperCase();
const cls=v=>String(v||'').toLowerCase();
async function api(path,params={}){const u=new URL('/api/recruiter/'+path,location.origin);Object.entries(params).forEach(([k,v])=>{if(v!==''&&v!=null)u.searchParams.set(k,v)});const r=await fetch(u,{headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});const b=(r.headers.get('content-type')||'').includes('json')?await r.json():null;if(r.status===401||r.status===419){location.href='/login';throw Error('Your session expired. Sign in again.')}if(!r.ok)throw Error(b?.message||(r.status===403?'Recruiter access is unavailable.':'Unable to load this information.'));return b}
function alertMsg(v){$('#alert').textContent=v;$('#alert').hidden=!v}
let page=1,last=1,timer;
function query(){return{search:$('#f-search').value.trim(),drive_id:$('#f-drive').value,stage:$('#f-stage').value,branch_id:$('#f-branch').value,department_id:$('#f-department').value,graduation_year:$('#f-year').value,skill:$('#f-skill').value.trim(),per_page:$('#f-size').value,page:page}}
function renderApplicants(result) {
  const rows = Array.isArray(result?.data) ? result.data : [];
  const meta = result?.meta || result || {};
  page = Number(meta.current_page || page);
  last = Number(meta.last_page || 1);
  const total = Number(meta.total || 0);
  $('#applicant-count').textContent = n(total) + (total === 1 ? ' application' : ' applications');
  $('#page-summary').textContent = total ? n(meta.from) + '–' + n(meta.to) + ' of ' + n(total) : 'No applicants found';
  $('#page-number').textContent = 'Page ' + page + ' of ' + last;
  $('#prev').disabled = page <= 1;
  $('#next').disabled = page >= last;
  $('#applicant-rows').innerHTML = rows.map(row => {
    const student = row.student, application = row.application;
    const name = student.full_name || 'Applicant';
    const department = [student.department?.name || student.department?.code, student.branch?.name || student.branch?.code].filter(Boolean).join(' / ');
    return `<tr>
      <td><div class="rw-person"><i aria-hidden="true">${esc(initials(name))}</i>
        <span><b>${esc(name)}</b><small>${esc(student.university_id || 'ID unavailable')}</small></span></div></td>
      <td data-l="Drive">${esc(application.drive?.title || '—')}</td>
      <td data-l="Department / branch">${esc(department || '—')}</td>
      <td data-l="Graduation">${esc(student.graduation_year || '—')}</td>
      <td data-l="Stage"><span class="rw-stage ${esc(cls(application.stage))}">${esc(title(application.stage))}</span></td>
      <td data-l="Applied">${esc(dt(application.applied_at))}</td>
      <td class="act"><button class="btn btn-secondary btn-sm" type="button" data-applicant="${Number(application.id)}" aria-label="Review ${esc(name)}">Review</button></td>
    </tr>`;
  }).join('') || '<tr><td colspan="7" class="rw-empty">No applicants match these filters.</td></tr>';
}
let requestId = 0;
async function loadApplicants() {
  clearTimeout(timer);
  const current = ++requestId;
  $('#return-board').href = boardURL($('#f-drive').value);
  $('#applicant-count').textContent = 'Loading…';
  $('#prev').disabled = $('#next').disabled = true;
  const el = $('#applicant-rows');
  el.innerHTML = '<tr><td colspan="7" class="rw-empty">Loading applicants…</td></tr>';
  try {
    const results = await api('applicants', query());
    if (current !== requestId) return;
    renderApplicants(results);
    alertMsg('');
  } catch (e) {
    if (current !== requestId) return;
    el.innerHTML = '<tr><td colspan="7" class="rw-empty">' + esc(e.message) + '</td></tr>';
    $('#applicant-count').textContent = 'Could not load applications';
    $('#page-summary').textContent = '';
    alertMsg(e.message);
  }
}
function schedule() {
  clearTimeout(timer);
  ++requestId;
  page = 1;
  timer = setTimeout(loadApplicants, 250);
}
function resetFilters() {
  for (const id of ['f-search','f-drive','f-stage','f-branch','f-department','f-year','f-skill']) {
    $('#' + id).value = '';
  }
  page = 1;
}
const screens = $$('[data-screen]');
const pageTitle = document.title;
function boardURL(value) {
  const url = new URL(location.pathname, location.origin);
  if (value) url.searchParams.set('drive_id', value);
  url.hash = 'overview';
  return url.href;
}

$('#board-drive')?.addEventListener('change', e => location.assign(boardURL(e.target.value)));

function openSection() {
  const [hash, params] = location.hash.split('?');
  const screen = screens.find(el => '#' + el.id === hash) || $('#overview');
  if ($('#drawer').classList.contains('open')) closeDrawer();
  clearTimeout(timer);
  ++requestId;
  screens.forEach(el => el.hidden = el !== screen);
  for (const item of $$('.sidebar a.nav-item')) {
    const active = item.hash === '#' + screen.id;
    item.classList.toggle('active', active);
    if (active) {
      item.setAttribute('aria-current', 'page');
      const label = item.querySelector('.nav-label').textContent;
      $('.student-crumb strong').textContent = label;
      document.title = pageTitle.replace('Dashboard', label);
    } else {
      item.removeAttribute('aria-current');
    }
  }
  if (screen.id === 'applicants') {
    resetFilters();
    const filters = new URLSearchParams(params);
    $('#f-drive').value = filters.get('drive_id') || '';
    $('#f-stage').value = filters.get('stage') || '';
    loadApplicants();
  }
  $('#content').scrollTop = 0;
  if (hash) $('#content').focus({preventScroll:true});
}

window.addEventListener('hashchange', openSection);
document.addEventListener('click', e => {
  const link = e.target.closest('a[href^="#"]');
  if (link && link.hash === location.hash && !e.ctrlKey && !e.metaKey) {
    e.preventDefault();
    openSection();
  }
});
const field=(k,v)=>'<div class="rw-field"><span>'+esc(k)+'</span><b>'+esc(v??'—')+'</b></div>';
const docRow=(d,label)=>d?'<div class="rw-doc"><span>▧ '+esc(label||d.original_name||d.document_type)+'</span><span><a href="'+esc(d.view_url)+'" target="_blank" rel="noopener">View</a><a href="'+esc(d.download_url)+'">Download</a></span></div>':'';
function showDetail(data){const s=data.student||{},a=data.application||{},records=data.academic_records||[],exps=data.experiences||[],academics=data.academics||{},docs=[];if(data.resume)docs.push(docRow(data.resume,'Resume'));if(s.photo)docs.push(docRow(s.photo,'Photo'));records.forEach(r=>{if(r.document)docs.push(docRow(r.document,(r.label||r.level)+' marksheet'))});exps.forEach(e=>{if(e.certificate)docs.push(docRow(e.certificate,(e.organization||'Experience')+' certificate'))});(data.other_certificates||[]).forEach(d=>docs.push(docRow(d,d.original_name)));
const contact=s.contact||{},links=s.links||{},linkHtml=[['GitHub',links.github],['LinkedIn',links.linkedin],['Portfolio',links.portfolio]].filter(x=>x[1]).map(x=>'<a href="'+esc(x[1])+'" target="_blank" rel="noopener">'+x[0]+' ↗</a>').join('');
$('#detail-name').textContent=s.full_name||'Applicant';$('#detail-subtitle').textContent=(s.university_id||'University ID unavailable')+' · '+(a.drive?.title||'Company applicant');
const photo=s.photo?.view_url?'<img class="rw-detail-avatar" src="'+esc(s.photo.view_url)+'" alt="">':'<span class="rw-detail-avatar">'+esc(initials(s.full_name))+'</span>';
const academic=records.length?'<div class="rw-detail-card"><h3>Verified academic records</h3><div style="overflow-x:auto"><table class="rw-detail-table"><thead><tr><th>Record</th><th>Year</th><th>Score</th><th>CGPA / SGPA</th><th>Backlogs</th></tr></thead><tbody>'+records.map(r=>'<tr><td>'+esc(r.label||r.level)+' '+(r.semester?'· '+esc(r.semester):'')+'</td><td>'+esc(r.passing_year||'—')+'</td><td>'+(r.percentage==null?'—':esc(r.percentage)+'%')+'</td><td>'+esc(r.cgpa??r.sgpa??'—')+'</td><td>'+esc(r.active_backlogs_after_term??'—')+'</td></tr>').join('')+'</tbody></table></div></div>':'<div class="rw-detail-card"><h3>Verified academic records</h3><p class="rw-muted">No verified academic records returned.</p></div>';
const experience=exps.length?exps.map(e=>'<div class="rw-experience"><b>'+esc(e.role_title||e.type)+' · '+esc(e.organization)+'</b><p>'+esc(e.start_date||'')+' – '+esc(e.is_ongoing?'Present':e.end_date||'')+'</p>'+(e.description?'<p>'+esc(e.description)+'</p>':'')+'</div>').join(''):'<p class="rw-muted">No verified experience records returned.</p>';
$('#detail-body').innerHTML='<div class="rw-detail-hero">'+photo+'<div><h3>'+esc(s.full_name||'Applicant')+'</h3><p>'+esc(s.department?.name||'Department not listed')+' · '+esc(s.branch?.name||'Branch not listed')+'</p><span class="rw-stage '+cls(a.stage)+'">'+esc(title(a.stage))+'</span></div></div><div class="rw-detail-card"><h3>Candidate overview</h3><div class="rw-detail-grid">'+field('University ID',s.university_id)+field('Admission type',title(s.admission_type))+field('Current semester',s.current_semester)+field('Graduation year',s.graduation_year)+field('Verified CGPA',academics.cgpa)+field('10th %',academics.tenth_percentage==null?'—':academics.tenth_percentage+'%')+field(academics.diploma_percentage!=null&&academics.twelfth_percentage==null?'Diploma %':'12th %',(academics.twelfth_percentage??academics.diploma_percentage)==null?'—':(academics.twelfth_percentage??academics.diploma_percentage)+'%')+field('Active backlogs',academics.active_backlogs??'—')+field('Applied on',dt(a.applied_at))+field('Stage updated',dt(a.stage_updated_at))+'</div></div><div class="rw-detail-card"><h3>Contact visibility</h3>'+(contact.visible?'<div class="rw-detail-grid">'+field('Email',contact.email)+field('Phone',contact.phone)+'</div>':'<div class="rw-hidden-contact">Contact details are hidden at this application stage by the university’s recruiter visibility policy.</div>')+'</div><div class="rw-detail-card"><h3>Skills</h3><div class="rw-chips">'+(s.skills||[]).map(x=>'<span class="rw-chip">'+esc(x)+'</span>').join('')+'</div></div>'+(linkHtml?'<div class="rw-detail-card"><h3>Candidate links</h3><div class="rw-profile-links">'+linkHtml+'</div></div>':'')+academic+'<div class="rw-detail-card"><h3>Verified experience</h3>'+experience+'</div><div class="rw-detail-card"><h3>Approved documents</h3>'+(docs.join('')||'<p class="rw-muted">No approved documents returned.</p>')+'</div>'}
let detailRequest = 0, trigger;
const background = $$('.topbar, .sidebar, .recruiter-page, .skip');
async function openApplicant(button) {
  const current = ++detailRequest;
  trigger = button;
  background.forEach(el => el.inert = true);
  $('#drawer-backdrop').hidden = false;
  const drawer = $('#drawer');
  drawer.inert = false;
  drawer.classList.add('open');
  drawer.setAttribute('aria-hidden', 'false');
  $('#detail-name').textContent = 'Loading applicant…';
  $('#detail-subtitle').textContent = '';
  $('#detail-body').textContent = 'Loading verified applicant information…';
  $('#detail-body').scrollTop = 0;
  $('#detail-close').focus({preventScroll:true});
  try {
    const result = await api('applicants/' + button.dataset.applicant);
    if (current === detailRequest) showDetail(result.data || {});
  } catch (e) {
    if (current === detailRequest) $('#detail-body').innerHTML = '<div class="rw-detail-error">' + esc(e.message) + '</div>';
  }
}
function closeDrawer() {
  if ($('#drawer').inert) return;
  ++detailRequest;
  background.forEach(el => el.inert = false);
  trigger?.focus({preventScroll:true});
  $('#drawer').classList.remove('open');
  $('#drawer').inert = true;
  $('#drawer').setAttribute('aria-hidden', 'true');
  $('#drawer-backdrop').hidden = true;
  $('#detail-body').replaceChildren();
}
$('.recruiter-page').addEventListener('click', e => {
  const button = e.target.closest('[data-applicant]');
  if (button) openApplicant(button);
});
['f-drive','f-stage','f-branch','f-department','f-year','f-size'].forEach(id=>$('#'+id).addEventListener('change',schedule));
for (const id of ['f-search', 'f-skill']) $('#'+id).addEventListener('input',schedule);
$('#f-clear').addEventListener('click', () => {
  resetFilters();
  $('#f-size').value = '20';
  loadApplicants();
});
$('#prev').addEventListener('click',()=>{if(page>1){page--;loadApplicants()}});$('#next').addEventListener('click',()=>{if(page<last){page++;loadApplicants()}});
$('#detail-close').addEventListener('click',closeDrawer);$('#drawer-backdrop').addEventListener('click',closeDrawer);document.addEventListener('keydown',e=>{if(e.key==='Escape')closeDrawer()});
openSection();
})();
