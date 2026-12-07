// Exercise the styles used by the review queue, CAR register and QMS browser.
const { spawn, execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const directory = path.join(root, 'storage/framework/testing/dark-mode-registers');
fs.mkdirSync(directory, { recursive: true });
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'public/build/manifest.json'), 'utf8'));
const reportStyles = fs.readFileSync(path.join(root, 'resources/views/admin/reports.blade.php'), 'utf8').match(/<style>([\s\S]*?)<\/style>/)[1];
const html = `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/build/${manifest['resources/css/app.css'].file}">
${['admin-portal','admin-ui','car-register','user-management'].map(name => `<link rel="stylesheet" href="/css/${name}.css">`).join('')}<style>${reportStyles}</style><link rel="stylesheet" href="/css/appearance.css">
</head><body data-portal-role="1"><main id="main-content" class="content-area">
<section class="attention-page directory-page admin-resource-page"><div class="toolbar um-filters"><div class="toolbar-left"><label class="search-box"><svg></svg><input type="search" placeholder="Search User"></label></div></div><div class="table-card"><div class="overflow-x-auto"><table class="directory-table um-table admin-directory-table"><thead class="bg-slate-50"><tr><th>Full Name</th><th>Role</th></tr></thead><tbody><tr><td data-label="Full Name">Example User</td><td data-label="Role"><span class="user-role-pill bg-ustp-purple/10 text-ustp-purple">Auditor</span></td></tr><tr><td data-label="Full Name">Another User</td><td data-label="Role"><span class="user-role-pill bg-ustp-gray/10 text-ustp-gray">Auditee</span></td></tr></tbody></table></div></div></section>
<section class="annual-report attention-page"><div class="ar-metrics"><article class="ar-card ar-metric" data-metric="planned"><div class="ar-metric-copy"><small>Planned Audits</small><strong>30</strong></div><span class="ar-metric-icon">●</span></article></div><div class="attention-tabs ar-tabs"><button class="is-active">Overview</button><button>Audit Lifecycle</button></div><form class="ar-toolbar"><label>Audit year<input type="number" value="2026"></label><div class="ar-actions"><button type="button" class="ar-button">Print</button><a class="ar-button ar-export">Export CSV</a></div></form><div class="ar-meta ar-report-meta"><strong>Annual IQA working analytics</strong><details class="ar-method" open><summary>Report methodology</summary><p>Accepted results</p></details></div>
<div class="ar-grid ar-overview"><article class="ar-card"><h2>Audit Completion</h2><div class="ar-chart"><div class="ar-ring"><div class="ar-ring-center"><strong>20%</strong><small class="ar-muted">Completed</small></div></div><div class="ar-legend"><div>Accepted<strong>3</strong></div></div></div></article><article class="ar-card ar-comparison"><h2>Compliance Overview</h2><div class="ar-unit-list"><div class="ar-unit-line"><span>Information Technology</span><div class="ar-track"><span style="width:50%"></span></div><strong>50%</strong></div></div></article><article class="ar-card ar-car-summary"><h2>Corrective Action Summary</h2><div class="ar-car-grid"><div><small class="ar-muted">Open</small><div class="ar-car-number" data-kind="openCars">5</div></div><div><small class="ar-muted">Overdue</small><div class="ar-car-number" data-kind="overdueCars">5</div></div><div><small class="ar-muted">For Verification</small><div class="ar-car-number" data-kind="awaitingVerificationCars">0</div></div><div><small class="ar-muted">Closed</small><div class="ar-car-number" data-kind="closedCars">2</div></div></div></article></div>
${['Audit Lifecycle','Compliance Results','Corrective Actions','Legacy Checks'].map(label=>`<section class="ar-card ar-table-card ar-report-section" aria-label="${label}"><h2>${label}</h2><div class="report-scroll"><table><thead><tr><th>Department / Office</th><th>Results</th></tr></thead><tbody><tr><th>Information Technology</th><td>5</td></tr></tbody></table></div></section>`).join('')}</section>
<section class="car-register"><div class="car-metrics"><article><div class="car-metric-top"><span>Open</span></div><strong>0</strong></article></div>
<section class="car-panel"><div class="car-register-controls"><header class="car-register-header"><h3>Corrective Action Register</h3></header><form class="car-filters"><input placeholder="Search"></form></div>
<div class="um-table-wrap"><table class="um-table"><thead><tr><th>CAR / Issue</th></tr></thead><tbody><tr><td>No corrective actions match these filters.</td></tr></tbody></table>
<footer class="car-register-pagination"><nav class="app-pagination"><span class="app-pagination-total">0 records</span><label class="app-page-size">Rows <select><option>10</option></select></label><span class="app-pagination-button" aria-disabled="true">Previous</span></nav></footer></div></section></section>
<section class="review-queue"><div class="review-summary stats-grid"><a class="stat-card"><div class="admin-stat-info"><span class="admin-stat-label">Submitted</span><strong class="admin-stat-number">2</strong><small>Ready for your decision</small></div></a></div>
<div class="review-panel"><details class="review-consolidation"><summary>Scoped accepted-result consolidation</summary></details><table class="review-table"><thead><tr><th>Audit</th></tr></thead><tbody><tr><td><strong>Example audit</strong><small>First submission</small><span class="review-badge is-submitted">Submitted</span></td></tr></tbody></table><footer class="review-pagination"><nav class="app-pagination"><span class="app-pagination-total">2 records</span><span class="app-pagination-button" aria-disabled="true">Next</span></nav></footer></div></section>
<section class="qms-explorer"><link rel="stylesheet" href="/css/qms-archives.css"><link rel="stylesheet" href="/css/pagination.css"><div class="qms-workspace"><div class="qms-main">
<div class="qms-location-bar"><div class="qms-navigation"><button class="qms-nav-button">Back</button></div><nav class="qms-breadcrumbs"><button class="qms-address-home">Home</button><span class="qms-crumb"><button>Assigned Audits</button></span></nav><input placeholder="Search"></div>
<div class="qms-browser-controls"><nav class="qms-view-nav"><button>My Drive</button><button class="is-active"><span class="qms-view-icon">●</span><span>Assigned Audits</span></button></nav><div class="qms-view-toggle"><button aria-pressed="false">G</button><button aria-pressed="true">L</button></div></div>
<div class="qms-category-header"><h3>Main Folder</h3></div><div class="qms-folders qms-folder-list"><div class="qms-folder-row-heading"><button>Name</button><span>Owner</span><span>Date modified</span><span>Size</span></div><div class="qms-category-card"><button class="qms-folder"><strong>Example folder</strong><span class="qms-folder-row-owner">Department</span><span class="qms-folder-row-date">November 18</span><span class="qms-folder-row-size">—</span></button></div></div>
<div class="qms-summary"><span><strong>4</strong> documents</span></div><button class="qms-button qms-upload-button">Upload</button>
</div></div></section></main></body></html>`;
const auditorHtml = `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/build/${manifest['resources/css/app.css'].file}">
${['super-admin-portal','auditor-ui','my-assigned-audits','auditee-help','profile','appearance'].map(name => `<link rel="stylesheet" href="/css/${name}.css">`).join('')}
</head><body data-portal-role="2"><main id="main-content" class="view-content-container">
<div class="maa-page"><section class="maa-register"><form class="maa-filters"><label class="maa-search"><input type="search" placeholder="Search audits"></label><label><select><option>All departments</option></select></label></form>
<nav class="maa-pills"><a aria-current="page">All</a><a>Draft</a></nav><article class="maa-card"><h3>Example audit</h3><p class="maa-reference">IQA-001</p><div class="maa-meta"><span>Information Technology</span></div><details class="maa-assignment-context" open><summary>Scope and objectives</summary><p>Example scope</p></details><div class="maa-progress-heading"><span>Checklist evaluated</span><strong>1 of 3</strong></div><progress value="1" max="3"></progress><p class="maa-final-note">Final results are read-only.</p></article></section></div>
<div class="help-center"><header class="help-hero"><h2>How can we help?</h2><div class="help-search"><svg></svg><input placeholder="Search help topics"></div></header><div class="help-layout"><aside class="help-topics"><h2>Explore topics</h2><p class="help-result-count">5 topics</p><nav class="help-desktop"><button class="is-active">Prepare Assigned Audits</button><button>Review Evidence</button></nav></aside><div class="help-content"><span class="help-kicker">AUDITOR GUIDANCE</span><h2>Prepare Assigned Audits</h2><p class="help-intro">Start from your assigned audits.</p><ol class="help-steps"><li><h3>Open the assignment</h3><p>Review scope and criteria.</p></li></ol><p class="help-note">Help note</p><a class="help-primary-link" href="#">Open My Assigned Audits</a></div></div><footer class="help-footer"><h2>Need additional help?</h2><p>Contact your coordinator.</p></footer></div>
<section class="super-admin-profile-page"><article class="super-admin-profile-card"><header class="super-admin-profile-identity"><div class="super-admin-profile-avatar"><button type="button" class="profile-photo-open" aria-label="View full-size profile picture"><img class="profile-photo" alt="Profile photo" src="/images/ustp-claveria-logo.jpg"></button><button type="button" class="super-admin-profile-camera" aria-label="Upload or update profile picture">+</button></div><h2>Example User</h2><p class="super-admin-profile-avatar-hint">Update your photo</p></header><form class="super-admin-profile-form"><label class="super-admin-profile-field"><span>Full Name</span><input value="Example User"></label><label class="super-admin-profile-field"><span>Email</span><input type="email" value="user@example.invalid" readonly></label><label class="super-admin-profile-field"><span>Role</span><input data-profile-role="2" value="Auditor" readonly></label></form><form class="super-admin-password-form"><h3>Change Password</h3><p class="password-requirements">Use at least 12 characters.</p><label class="super-admin-profile-field"><span>Current Password</span><span class="profile-password-input"><input type="password" value="example-password"><button type="button">Show</button></span></label><button type="reset" class="profile-password-cancel">Cancel</button></form></article></section>
</main></body></html>`;
const superAdminUsersHtml = `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/build/${manifest['resources/css/app.css'].file}">
${['super-admin-portal','user-management','filter-popover','appearance'].map(name => `<link rel="stylesheet" href="/css/${name}.css">`).join('')}
</head><body data-portal-role="0"><main id="main-content" class="view-content-container"><section class="attention-page directory-page"><div class="um-page">
<div class="um-filters um-filters-joined ct-filter-toolbar"><label class="um-search ct-filter-search"><input type="search" placeholder="Name, email or user code"></label><details class="ct-filter-popover" open><summary>Filters &amp; sort</summary><div class="ct-filter-popover-panel"><label>Primary role<select><option>All roles</option></select></label></div></details><button class="um-primary">Create User</button></div>
<div class="um-table-wrap"><table class="um-table"><thead><tr><th>Full Name</th><th>Role</th></tr></thead><tbody><tr><td><strong>Example User</strong><small>ATE-0001</small></td><td><span class="um-role bg-ustp-gray/10 text-ustp-gray">Auditee</span><span class="um-role bg-ustp-purple/10 text-ustp-purple">Auditor</span><span class="um-role bg-info/10 text-info">Admin</span><span class="um-role bg-ustp-gold text-ustp-navy">Super Admin</span><span class="um-status is-inactive">Inactive</span></td></tr></tbody></table></div></div>
<div class="um-menu"><button>View User Details</button><button class="um-danger">Deactivate account</button></div>
<dialog class="um-dialog" x-ref="userEditor" open><form><header><h2>Edit User</h2><button class="um-close" type="button">Close</button></header><div class="um-dialog-body"><fieldset><legend>Account Information</legend><label>Full name<input value="Example User"></label><p class="um-field-hint">Choose a role</p><div class="um-audit-assignment"><h3>Authorized administrative scope</h3><p>Select an organization</p><span class="um-selected-unit">Example unit<button type="button">Remove</button></span></div><p class="um-account-note">Account setup note</p></fieldset></div><footer><button class="um-secondary">Cancel</button></footer></form></dialog>
<dialog class="um-dialog" x-ref="userDetails" open><div class="um-dialog-body um-details-content"><section><h3>Account Details</h3><dl class="um-detail-grid"><div><dt>Email</dt><dd>user@example.test</dd></div></dl><p>Account details</p><ul class="um-activity"><li><strong>Account created</strong><span>Activity detail</span></li></ul></section></div></dialog>
</section></main></body></html>`;
const server = http.createServer((req, res) => {
 const url = new URL(req.url, 'http://localhost');
 if (url.pathname === '/' || url.pathname === '/auditor') { res.setHeader('Content-Type','text/html; charset=utf-8'); res.end(url.pathname === '/' ? html : auditorHtml); return; }
 if (url.pathname === '/super-admin-users') { res.setHeader('Content-Type','text/html; charset=utf-8'); res.end(superAdminUsersHtml); return; }
 if (url.pathname === '/reports') {
  const report = fs.readFileSync(path.join(root, 'storage/framework/testing/walkthrough-browser/reports.html'), 'utf8');
  res.setHeader('Content-Type','text/html; charset=utf-8');res.end(report.replace('</head>', '<link rel="stylesheet" href="/css/appearance.css"></head>').replace('</body>', `<script type="module" src="/build/${manifest['resources/js/app.js'].file}"></script></body>`));return;
 }
 if (url.pathname.startsWith('/api/')) {
  const data=url.pathname==='/api/v1/reports'?{data:{year:Number(url.searchParams.get('year')),generatedAt:'2026-12-05T00:00:00Z',scope:'Sample methodology',plans:[],rows:[{unitId:'unit-1',unit:'Information Technology',planned:5,assigned:4,inProgress:1,submitted:1,returned:0,accepted:2,C:3,N:2,O:1,compliance:60,outstandingEvidence:1,openCars:1,overdueCars:1,awaitingVerificationCars:0,closedCars:2,unknownCars:0,linkedCars:2,legacyChecks:0,legacyCompliant:0}]}}:{data:[],meta:{total:0,unread:0},unreadCount:0};
  res.setHeader('Content-Type','application/json');res.end(JSON.stringify(data));return;
 }
 const file = path.resolve(root, 'public', '.' + url.pathname);
 if (!file.startsWith(path.join(root, 'public') + path.sep) || !fs.existsSync(file) || !fs.statSync(file).isFile()) { res.writeHead(404); res.end(); return; }
 res.setHeader('Content-Type', file.endsWith('.jpg') ? 'image/jpeg' : file.endsWith('.js') ? 'text/javascript' : file.endsWith('.css') ? 'text/css' : 'application/octet-stream'); res.end(fs.readFileSync(file));
});
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
(async () => {
 let browser, ws;
 const timer = setTimeout(() => { console.error('Dark-mode browser check timed out'); browser?.kill(); server.close(); process.exit(1); }, 60000);
 try {
  if (!process.env.CT_USERS_DARK_ONLY) execFileSync('php',['tests/Fixtures/walkthrough-ui.php'],{cwd:root,windowsHide:true});
  await new Promise(resolve => server.listen(9426, '127.0.0.1', resolve));
  browser = spawn(process.env.EDGE_BINARY || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', ['--headless','--disable-gpu',...(process.env.CT_BROWSER_NO_SANDBOX ? ['--no-sandbox'] : []),'--remote-debugging-port=9427',`--user-data-dir=${path.join(directory,'edge')}`,'about:blank'], {windowsHide:true,stdio:'ignore'});
  let tabs; for (let i=0;i<60;i++) { try { tabs=await (await fetch('http://127.0.0.1:9427/json')).json(); break; } catch { await delay(200); } } assert.ok(tabs, 'Edge started');
  ws = new WebSocket(tabs.find(tab => tab.type === 'page').webSocketDebuggerUrl); await new Promise(resolve => ws.addEventListener('open', resolve, {once:true}));
  let seq=0; const pending=new Map(); ws.addEventListener('message', e => { const m=JSON.parse(e.data); if (pending.has(m.id)) { pending.get(m.id)(m); pending.delete(m.id); } });
  const send=(method,params={})=>new Promise(resolve=>{const id=++seq;pending.set(id,resolve);ws.send(JSON.stringify({id,method,params}));});
  const evaluate=async expression=>{const result=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(result.result.exceptionDetails)throw Error(JSON.stringify(result.result.exceptionDetails));return result.result.result.value;};
  await send('Page.enable'); await send('Runtime.enable');
  if (!process.env.CT_USERS_DARK_ONLY) {
  for (const width of [1440,390]) {
   await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
   await send('Page.navigate',{url:'http://127.0.0.1:9426/'});
   for(let i=0;i<80;i++){if(await evaluate('!!document.querySelector(".qms-folder-row-owner") && document.readyState === "complete"'))break;await delay(50);}
   const light=await evaluate(`document.documentElement.dataset.theme='light';getComputedStyle(document.querySelector('.car-register-controls')).backgroundColor`);
   await evaluate(`document.documentElement.dataset.theme='dark'`);await delay(300);
   const result=await evaluate(`(()=>{
    const style=s=>getComputedStyle(document.querySelector(s));
    const color=(s,p='color')=>style(s)[p];
    const background=s=>{let el=document.querySelector(s);while(el){const value=getComputedStyle(el).backgroundColor;if(value!=='rgba(0, 0, 0, 0)' && value!=='transparent')return value;el=el.parentElement}return 'rgb(255, 255, 255)'};
    const rgb=c=>c.match(/[\\d.]+/g).slice(0,3).map(Number);
    const luminance=c=>{const v=rgb(c).map(n=>n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4);return .2126*v[0]+.7152*v[1]+.0722*v[2]};
    const contrast=(fg,bg)=>{const a=luminance(fg),b=luminance(bg);return (Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
    const pairs=[['Directory search','.directory-page .search-box input','.directory-page .search-box'],['Directory heading','.directory-table th','.directory-table th'],['Directory value','.directory-table td','.directory-page'],['Auditor role','.user-role-pill.text-ustp-purple','.user-role-pill.text-ustp-purple'],['Auditee role','.user-role-pill.text-ustp-gray','.user-role-pill.text-ustp-gray'],['Report metric','.ar-metric-copy strong','.ar-metric'],['Report metric label','.ar-metric-copy small','.ar-metric'],['Report heading','.ar-overview h2','.ar-overview .ar-card'],['Report chart total','.ar-ring-center strong','.ar-ring-center'],['Report legend','.ar-legend div','.ar-card'],['Report unit','.ar-unit-line span','.ar-comparison'],['Report result','.ar-table-card tbody td','.ar-table-card tbody td'],['Report row heading','.ar-table-card tbody th','.ar-table-card tbody th'],['Report column heading','.ar-table-card thead th','.ar-table-card thead th'],['Report methodology','.ar-method summary','.ar-method'],['Report action','.annual-report .ar-button:not(.ar-export)','.annual-report .ar-button:not(.ar-export)'],['Report export','.ar-export','.ar-export'],['CAR heading','.car-register-header h3','.car-register-controls'],['CAR pagination','.car-register-pagination .app-pagination-total','.car-panel'],['Disabled pagination','.car-register-pagination .app-pagination-button','.car-register-pagination .app-pagination-button'],['Page size','.car-register-pagination .app-page-size','.car-panel'],['Review total','.review-summary .admin-stat-number','.review-summary .stat-card'],['Review details','.review-table td strong','.review-panel'],['QMS navigation','.qms-view-nav button:not(.is-active)','.qms-main'],['QMS active navigation','.qms-view-nav button.is-active','.qms-view-nav button.is-active'],['QMS heading','.qms-category-header h3','.qms-main'],['QMS metadata','.qms-folder-row-owner','.qms-folder'],['QMS breadcrumb','.qms-crumb button','.qms-breadcrumbs'],['QMS total','.qms-summary strong','.qms-main'],['Upload','.qms-upload-button','.qms-upload-button']];
    return {backgrounds:['.directory-page .search-box','.directory-table th','.ar-metric','.ar-overview .ar-card','.ar-table-card','.car-register-controls','.review-panel','.qms-location-bar','.qms-breadcrumbs','.qms-view-toggle'].map(s=>[s,background(s)]),pairs:pairs.map(([name,fg,bg])=>({name,fg:color(fg),bg:background(bg),ratio:contrast(color(fg),background(bg))}))};
   })()`);
   assert.equal(light,'rgb(255, 255, 255)', 'Light register toolbar remains white');
   for(const [selector,background] of result.backgrounds) assert.notEqual(background,'rgb(255, 255, 255)',`${selector} uses a dark surface`);
   for(const {name,fg,bg,ratio} of result.pairs) assert.ok(ratio>=4.5,`${name} contrast ${ratio.toFixed(2)} (${fg} on ${bg}) at ${width}px`);
   const tabs=await evaluate(`Array.from(document.querySelectorAll('.annual-report .ar-table-card'),card=>({surface:getComputedStyle(card).backgroundColor,cell:getComputedStyle(card.querySelector('td')).color}))`);
   assert.equal(tabs.length,4);for(const tab of tabs){assert.equal(tab.surface,'rgb(24, 35, 55)');assert.equal(tab.cell,'rgb(229, 237, 248)');}
   await send('Emulation.setEmulatedMedia',{media:'print'});
   const print=await evaluate(`(()=>{const style=selector=>getComputedStyle(document.querySelector(selector));return {main:style('#main-content').backgroundColor,report:style('.annual-report').backgroundColor,card:style('.ar-table-card').backgroundColor,text:style('.ar-table-card td').color}})()`);
   assert.deepEqual(print,{main:'rgb(255, 255, 255)',report:'rgb(255, 255, 255)',card:'rgb(255, 255, 255)',text:'rgb(0, 0, 0)'},'Print stays light and readable in dark mode');
   await send('Emulation.setEmulatedMedia',{media:'screen'});
   console.log(`PASS ${width}px: directory, report tabs and printing, register, review and QMS contrast`);
  }
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await send('Page.navigate',{url:'http://127.0.0.1:9426/reports'});
  for(let i=0;i<100;i++){if(await evaluate('!!window.Alpine && !!document.querySelector(".annual-report tbody tr") && !Alpine.$data(document.querySelector(".annual-report")).loading'))break;await delay(80);}
  await evaluate(`document.documentElement.dataset.theme='dark'`);await delay(300);
  for(const [index,name] of ['Overview','Audit Lifecycle','Compliance Results','Corrective Actions','Legacy Checks'].entries()){
   await evaluate(`document.querySelectorAll('.annual-report .ar-tabs button')[${index}].click()`);await delay(80);
   const actual=await evaluate(`(()=>{const section=document.querySelector('.annual-report'),button=section.querySelectorAll('.ar-tabs button')[${index}],card=${index===0 ? "section.querySelector('.ar-overview .ar-card')" : `section.querySelector('[aria-label="${name}"]')`},sample=${index===0 ? "card.querySelector('.ar-legend div')" : "card.querySelector('tbody td')"};return {active:button.getAttribute('aria-pressed'),visible:!!card.getClientRects().length,surface:getComputedStyle(card).backgroundColor,text:getComputedStyle(sample).color}})()`);
   assert.deepEqual(actual,{active:'true',visible:true,surface:'rgb(24, 35, 55)',text:'rgb(229, 237, 248)'},`${name} uses the dark theme`);
  }
  console.log('PASS rendered annual report: overview and all four table tabs');
  for (const width of [1440,390]) {
   await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
   await send('Page.navigate',{url:'http://127.0.0.1:9426/auditor'});
   for(let i=0;i<80;i++){if(await evaluate('!!document.querySelector(".help-content") && document.readyState === "complete"'))break;await delay(50);}
   const light=await evaluate(`document.documentElement.dataset.theme='light';getComputedStyle(document.querySelector('.help-content')).backgroundColor`);
   await evaluate(`document.documentElement.dataset.theme='dark'`);await delay(300);
   const result=await evaluate(`(()=>{
    const color=s=>getComputedStyle(document.querySelector(s)).color;
    const background=s=>{let el=document.querySelector(s);while(el){const value=getComputedStyle(el).backgroundColor;if(value!=='rgba(0, 0, 0, 0)' && value!=='transparent')return value;el=el.parentElement}return 'rgb(255, 255, 255)'};
    const rgb=c=>c.match(/[\\d.]+/g).slice(0,3).map(Number);
    const lum=c=>{const v=rgb(c).map(n=>n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4);return .2126*v[0]+.7152*v[1]+.0722*v[2]};
    const contrast=(fg,bg)=>{const a=lum(fg),b=lum(bg);return (Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
    const pairs=[['Audit search','.maa-search input','.maa-search input'],['Audit select','.maa-filters select','.maa-filters select'],['Scope summary','.maa-assignment-context summary','.maa-assignment-context'],['Scope text','.maa-assignment-context p','.maa-assignment-context'],['Audit metadata','.maa-meta','.maa-card'],['Audit progress','.maa-progress-heading strong','.maa-card'],['Help search','.help-search input','.help-search'],['Help heading','.help-content h2','.help-content'],['Help text','.help-steps p','.help-content'],['Help selected topic','.help-desktop button.is-active','.help-desktop button.is-active'],['Help link','.help-primary-link','.help-primary-link'],['Help footer','.help-footer h2','.help-footer'],['Profile name','.super-admin-profile-identity h2','.super-admin-profile-card'],['Password heading','.super-admin-password-form h3','.super-admin-profile-card'],['Profile input','.super-admin-profile-form input','.super-admin-profile-form input'],['Readonly email','.super-admin-profile-form input[type=email]','.super-admin-profile-form input[type=email]'],['Role badge','.super-admin-profile-form input[data-profile-role]','.super-admin-profile-form input[data-profile-role]'],['Password input','.profile-password-input input','.profile-password-input input'],['Cancel','.profile-password-cancel','.profile-password-cancel']];
    return {backgrounds:['.maa-search input','.maa-assignment-context','.help-search','.help-topics','.help-content','.help-footer','.super-admin-profile-form input'].map(s=>[s,background(s)]),pairs:pairs.map(([name,fg,bg])=>({name,fg:color(fg),bg:background(bg),ratio:contrast(color(fg),background(bg))}))};
   })()`);
   assert.equal(light,'rgb(255, 255, 255)','Light help panel remains white');
   for(const [selector,background] of result.backgrounds) assert.notEqual(background,'rgb(255, 255, 255)',`${selector} uses a dark surface`);
   for(const {name,fg,bg,ratio} of result.pairs) assert.ok(ratio>=4.5,`${name} contrast ${ratio.toFixed(2)} (${fg} on ${bg}) at ${width}px`);
   for (const role of [0,1,2,3]) {
    const avatar=await evaluate(`(()=>{document.body.dataset.portalRole='${role}';const button=document.querySelector('.profile-photo-open'),image=button.querySelector('img'),camera=document.querySelector('.super-admin-profile-camera');const b=button.getBoundingClientRect(),i=image.getBoundingClientRect(),s=getComputedStyle(button);let preview=0,upload=0;button.onclick=()=>preview++;camera.onclick=()=>upload++;button.click();camera.click();button.disabled=true;const disabledOpacity=getComputedStyle(button).opacity;button.disabled=false;return {padding:s.padding,radius:s.borderRadius,overflow:s.overflow,buttonWidth:b.width,buttonHeight:b.height,imageWidth:i.width,imageHeight:i.height,imageLeft:i.left-b.left,imageTop:i.top-b.top,naturalWidth:image.naturalWidth,fit:getComputedStyle(image).objectFit,preview,upload,disabledOpacity}})()`);
    assert.equal(avatar.padding,'0px',`Role ${role}: avatar has no inherited button padding`);
    assert.equal(avatar.radius,'50%');assert.equal(avatar.overflow,'hidden');assert.equal(avatar.fit,'cover');
    assert.ok(avatar.naturalWidth>0&&Math.abs(avatar.buttonWidth-avatar.imageWidth)<1&&Math.abs(avatar.buttonHeight-avatar.imageHeight)<1&&Math.abs(avatar.imageLeft)<1&&Math.abs(avatar.imageTop)<1,`Role ${role}: photo fills the circle`);
    assert.equal(avatar.preview,1);assert.equal(avatar.upload,1);assert.equal(avatar.disabledOpacity,'1');
   }
   console.log(`PASS ${width}px: light theme and dark assigned audits, help and profile contrast`);
  }
  }
  for (const width of [1440,390]) {
   await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
   await send('Page.navigate',{url:'http://127.0.0.1:9426/super-admin-users'});
   for(let i=0;i<80;i++){if(await evaluate('!!document.querySelector(".um-role") && document.readyState === "complete"'))break;await delay(50);}
   const light=await evaluate(`document.documentElement.dataset.theme='light';getComputedStyle(document.querySelector('.um-filters')).backgroundColor`);
   assert.equal(light,width>=641?'rgb(255, 255, 255)':'rgba(0, 0, 0, 0)','Light user management toolbar retains its existing surface');
   await evaluate(`document.documentElement.dataset.theme='dark'`);
   const result=await evaluate(`(()=>{
    const background=el=>{for(let node=el;node;node=node.parentElement){const value=getComputedStyle(node).backgroundColor;if(value!=='rgba(0, 0, 0, 0)'&&value!=='transparent')return value}return 'rgb(255, 255, 255)'};
    const rgb=c=>c.match(/[\\d.]+/g).slice(0,3).map(Number);
    const lum=c=>rgb(c).map(n=>n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4).reduce((sum,n,i)=>sum+n*[.2126,.7152,.0722][i],0);
    const selectors=['.um-role.text-ustp-gray','.um-role.text-ustp-purple','.um-role.text-info','.um-role.text-ustp-navy','.um-status.is-inactive','.um-table small','.um-menu button','.um-menu .um-danger','.um-dialog label','.um-dialog legend','.um-dialog .um-field-hint','.um-dialog .um-audit-assignment h3','.um-dialog .um-audit-assignment p','.um-dialog .um-selected-unit','.um-dialog .um-account-note','.um-dialog[x-ref="userDetails"] h3','.um-dialog .um-detail-grid dt','.um-dialog .um-detail-grid dd','.um-dialog .um-activity strong','.um-dialog .um-activity span'];
    return {toolbar:background(document.querySelector('.um-filters')),pairs:selectors.map(selector=>{const el=document.querySelector(selector),fg=getComputedStyle(el).color,bg=background(el),a=lum(fg),b=lum(bg);return {selector,fg,bg,ratio:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)}})};
   })()`);
   assert.equal(result.toolbar,'rgb(24, 35, 55)',`Dark user toolbar uses the intended surface at ${width}px`);
   for(const {selector,fg,bg,ratio} of result.pairs) assert.ok(ratio>=4.5,`${selector} contrast ${ratio.toFixed(2)} (${fg} on ${bg}) at ${width}px`);
   console.log(`PASS ${width}px: Super Admin user toolbar, roles, actions and dialogs`);
  }
 } finally { clearTimeout(timer); ws?.close(); browser?.kill(); server.close(); }
})().catch(error => {console.error(error);process.exitCode=1;});
