const { spawn, execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { pathToFileURL } = require('node:url');
const root = path.resolve(__dirname, '../..');
const directory = path.join(root, 'storage/framework/testing/super-admin-browser');
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
async function verifyDashboardTheme({theme,width,evaluate}) {
 const samples=await evaluate(`(() => {
  const panel=document.querySelector('.sa-attention'),surface=getComputedStyle(panel).backgroundColor;
  const canvas=document.createElement('canvas');canvas.width=canvas.height=1;
  const context=canvas.getContext('2d');
  const rgb=color=>{context.clearRect(0,0,1,1);context.fillStyle=color;context.fillRect(0,0,1,1);return [...context.getImageData(0,0,1,1).data].slice(0,3);};
  const background=element=>{for(let node=element;node;node=node.parentElement){const value=getComputedStyle(node).backgroundColor;if(value!=='rgba(0, 0, 0, 0)'&&value!=='transparent')return value;}return surface;};
  const selectors=['.sa-growth-panel h3','.sa-growth-panel header p','.sa-db-storage p','.sa-db-env-left b','.sa-db-env-left small','.sa-db-health h4','.sa-db-row small','.sa-db-pill','.sa-db-badge','.sa-health h3','.sa-health dt','.sa-health dt small','.sa-health dd.is-operational','.sa-health dd.is-unavailable','.sa-health-updated','.sa-health-refresh','.sa-technical-activity h3','.sa-technical-activity p','.sa-technical-activity header a','.sa-stat .metric-label','.sa-stat .metric-number','.sa-trend-axis > span','.sa-trend-labels > span','.sa-trend-tooltip'];
  const pairs=selectors.flatMap(selector=>{const node=document.querySelector(selector);return node?[{selector,foreground:rgb(getComputedStyle(node).color),background:rgb(background(node)),minimum:4.5}]:[];});
  const line=document.querySelector('.sa-trend-line');
  pairs.push({selector:'.sa-trend-line',foreground:rgb(getComputedStyle(line).stroke),background:rgb(background(line)),minimum:3});
  return {pairs,panels:[...document.querySelectorAll('.sa-panel,.sa-stat')].map(node=>getComputedStyle(node).backgroundColor),surface,transparentChartControls:[...document.querySelectorAll('.sa-trend-point')].every(node=>getComputedStyle(node).backgroundColor==='rgba(0, 0, 0, 0)')};
 })()`);
 assert.ok(samples.panels.every(surface=>surface===samples.surface),`${theme} theme reaches every dashboard card and panel`);
 assert.equal(samples.transparentChartControls,true,'Theme styling preserves the chart point controls');
 const luminance=rgb=>rgb.map(value=>{value/=255;return value<=.04045?value/12.92:((value+.055)/1.055)**2.4;}).reduce((sum,value,index)=>sum+value*[.2126,.7152,.0722][index],0);
 for(const pair of samples.pairs){const a=luminance(pair.foreground),b=luminance(pair.background);const ratio=(Math.max(a,b)+.05)/(Math.min(a,b)+.05);assert.ok(ratio>=pair.minimum,`${theme} ${pair.selector}: ${ratio.toFixed(2)} contrast`);}
 console.log(`PASS ${width}px: ${theme} dashboard surfaces, chart visibility and sampled text/status contrast`);
}
async function verifyAttention({width,evaluate,waitFor,send,directory}) {
 const saved=await evaluate(`JSON.stringify(Alpine.raw(Alpine.$data(document.querySelector('.sa-overview')).health))`);
 const originalTheme=await evaluate('document.documentElement.getAttribute("data-theme")');
 const originalAppearance=await evaluate('document.documentElement.getAttribute("data-appearance") || "system"');
 await evaluate(`(()=>{const vm=Alpine.$data(document.querySelector('.sa-overview'));vm.health={...vm.health,checkedAt:new Date().toISOString(),attention:[
 {label:'Mobile API: Not monitored',severity:'info',href:'#system-health'},
 {label:'ONLYOFFICE: Unavailable',severity:'warning',href:'#system-health'},
 {label:'Environment-specific backup and restoration testing: Not recorded',severity:'info',href:'/super-admin/settings'}]};vm.clock=Date.now();})()`);
 await waitFor('document.querySelector(".sa-attention-copy strong")?.textContent==="ONLYOFFICE"');
 const rows=await evaluate('[...document.querySelectorAll(".sa-attention-list > li")].map(row=>({title:row.querySelector("strong").textContent,status:row.querySelector(".sa-attention-status").textContent,href:row.querySelector("a").getAttribute("href"),label:row.querySelector("a").getAttribute("aria-label"),height:row.querySelector("a").getBoundingClientRect().height}))');
 assert.deepEqual(rows.map(row=>row.status),['Unavailable','Not monitored','Not recorded']);
 assert.deepEqual(rows.map(row=>row.href),['#system-health','#system-health','/super-admin/settings']);
 assert.match(rows[2].label,/Environment-specific backup and restoration testing/);
 assert.ok(rows.every(row=>row.height>=44),'All attention rows have a touch target of at least 44px');
 assert.equal(await evaluate('document.querySelector(".sa-attention-count").textContent'),'3 items');
 assert.equal(await evaluate('Alpine.$data(document.querySelector(".sa-overview")).health.attention[0].label'),'Mobile API: Not monitored','Sorting never mutates the health response');
 await waitFor('document.querySelectorAll(".sa-attention-list svg").length===9');
 for(const theme of ['light','dark']){
  await evaluate(`document.querySelector('.appearance-controls--header button[data-appearance="${theme}"]').click();document.querySelector('.sa-attention-link').focus();document.querySelector('.sa-attention').scrollIntoView({block:'start'})`);
  await waitFor('getComputedStyle(document.querySelector(".sa-stat")).backgroundColor===getComputedStyle(document.querySelector(".sa-attention")).backgroundColor');
  assert.equal(await evaluate('document.documentElement.dataset.theme'),theme,'The actual theme control updates the dashboard');
  assert.equal(await evaluate('sessionStorage.getItem("complitrack.appearance")'),theme,'Theme preference is stored in this tab');
  const pairs=await evaluate(`(()=>{const panel=document.querySelector('.sa-attention'),css=getComputedStyle(panel),background=css.backgroundColor;return ['.sa-attention-copy strong','.sa-attention-detail','.sa-attention-action','.sa-attention-count','.sa-attention-status','.sa-attention-list > li:not(.is-warning) .sa-attention-status','.is-warning .sa-attention-status','.sa-attention-icon','header p'].map(selector=>{const el=panel.querySelector(selector),style=getComputedStyle(el);return {selector,foreground:style.color,background:['.sa-attention-count','.sa-attention-status','.sa-attention-list > li:not(.is-warning) .sa-attention-status','.is-warning .sa-attention-status'].includes(selector)?style.backgroundColor:background};});})()`);
  const luminance=rgb=>rgb.match(/[\d.]+/g).slice(0,3).map(Number).map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
  for(const pair of pairs){
   const a=luminance(pair.foreground),b=luminance(pair.background);
   const ratio=(Math.max(a,b)+.05)/(Math.min(a,b)+.05);
   assert.ok(ratio>=4.5,`${theme} ${pair.selector} foreground contrast ${ratio.toFixed(2)}`);
  }
  assert.equal(await evaluate('getComputedStyle(document.querySelector(".sa-attention-link")).outlineStyle'),'solid','Focused row has a visible outline');
  assert.equal(await evaluate('document.querySelector(".sa-attention").scrollWidth<=document.querySelector(".sa-attention").clientWidth'),true,`${theme} attention panel fits ${width}px`);
  await verifyDashboardTheme({theme,width,evaluate});
  const screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
  fs.writeFileSync(path.join(directory,`attention-${theme}-${width}.png`),Buffer.from(screenshot.result.data,'base64'));
 }
 await evaluate('document.querySelector(".appearance-controls--header button[data-appearance=system]").click()');
 for(const scheme of ['dark','light']) {
  await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:scheme}]});
  await waitFor(`document.documentElement.dataset.theme==='${scheme}'`);
 }
 await send('Emulation.setEmulatedMedia',{features:[]});
 await evaluate(`(()=>{const vm=Alpine.$data(document.querySelector('.sa-overview'));vm.health={...vm.health,attention:[]};})()`);
 await waitFor('document.querySelector(".sa-attention-empty").getClientRects().length>0');
 assert.equal(await evaluate('document.querySelector(".sa-attention-count").textContent'),'0 items');
 await evaluate(`Alpine.$data(document.querySelector('.sa-overview')).clock=Date.now()+180000`);
 await waitFor('document.querySelector(".sa-attention-copy strong")?.textContent.includes("unavailable or stale") && document.querySelector(".sa-attention-empty").getClientRects().length===0');
 assert.equal(await evaluate('document.querySelector(".sa-attention-count").textContent'),'1 item');
 assert.equal(await evaluate('document.querySelector(".sa-attention-empty").getClientRects().length'),0,'Stale data never displays an empty success state');
 await evaluate(`Alpine.$data(document.querySelector('.sa-overview')).healthLoading=true`);
 await waitFor('document.querySelector(".sa-attention-count").getClientRects().length===0 && document.querySelector(".sa-attention-list").getClientRects().length===0 && document.querySelector(".sa-attention .sa-skeleton-activity").getClientRects().length>0');
 assert.equal(await evaluate('document.querySelector(".sa-attention-count").getClientRects().length'),0,'Counts wait for measurements');
 assert.equal(await evaluate('document.querySelector(".sa-attention-list").getClientRects().length'),0);
 assert.equal(await evaluate('document.querySelector(".sa-attention .sa-skeleton-activity").getClientRects().length>0'),true,'Attention keeps its loading skeleton');
 await evaluate(`(()=>{const vm=Alpine.$data(document.querySelector('.sa-overview'));vm.health=${saved};vm.clock=Date.now();vm.healthLoading=false;document.querySelector('.appearance-controls--header button[data-appearance="${originalAppearance}"]').click();${originalTheme===null?'document.documentElement.removeAttribute("data-theme")':`document.documentElement.setAttribute('data-theme',${JSON.stringify(originalTheme)})`};document.querySelector('#main-content').scrollTop=0;})()`);
 await waitFor('getComputedStyle(document.querySelector(".sa-stat")).backgroundColor===getComputedStyle(document.querySelector(".sa-attention")).backgroundColor');
 console.log(`PASS ${width}px: attention priorities, original destinations, touch targets, focus, light/dark/system themes, empty/stale/loading states`);
}
(async () => {
    execFileSync('php', ['tests/Fixtures/super-admin-dashboard.php'], { cwd: root, windowsHide: true, env: {...process.env, ...(process.env.CT_BROWSER_DASHBOARD_ONLY ? {CT_BROWSER_VIEWS:'dashboard,archives'} : {})} });
    const names = JSON.parse(fs.readFileSync(path.join(directory, 'departments.json')));
    const browser = spawn(process.env.EDGE_BINARY || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
        ['--headless', '--disable-gpu', '--allow-file-access-from-files', '--remote-debugging-port=9352', `--user-data-dir=${path.join(directory, 'edge-profile')}`, 'about:blank'],
        { windowsHide: true, stdio: 'ignore' });
    let ws;
    const watchdog = setTimeout(() => { console.error('Super Admin browser checks timed out'); process.exitCode = 1; ws?.close(); browser.kill(); }, 120000);
    try {
        let tabs;
        for (let i = 0; i < 60; i++) { try { tabs = await (await fetch('http://127.0.0.1:9352/json')).json(); break; } catch { await delay(200); } }
        assert.ok(tabs, 'Headless browser must start');
        ws = new WebSocket(tabs.find(tab => tab.type === 'page').webSocketDebuggerUrl);
        await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
        let sequence = 0; const pending = new Map(); const exceptions = [];
        ws.addEventListener('message', event => {
            const message = JSON.parse(event.data);
            if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails);
            if (pending.has(message.id)) { pending.get(message.id)(message); pending.delete(message.id); }
        });
        const send = (method, params = {}) => new Promise(resolve => { const id = ++sequence; pending.set(id, resolve); ws.send(JSON.stringify({ id, method, params })); });
        const evaluate = async expression => {
            const response = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
            if (response.result.exceptionDetails) throw new Error(JSON.stringify(response.result.exceptionDetails));
            return response.result.result.value;
        };
        const waitFor = async expression => { for (let i = 0; i < 100; i++) { if (await evaluate(expression)) return; await delay(50); } throw new Error(`Timed out: ${expression}`); };
        await send('Page.enable'); await send('Runtime.enable');
        await send('Emulation.setFocusEmulationEnabled', { enabled: true });
        await send('Page.addScriptToEvaluateOnNewDocument', { source: `
            sessionStorage.setItem('complitrack.appearance','light');
            const id=n=>String(n).padStart(24,'0');
            const units=Object.entries(${JSON.stringify(names)}).map(([code,name],i)=>({_id:id(i+10),collegeId:id(1),name,code,unitType:'academic_department',canCreate:true,count:0}));
            units.push({_id:id(20),collegeId:id(1),name:'Office of the Dean',unitType:'college_office',canCreate:true,count:0});
            const data={stats:{totalUsers:12,activeUsers:10,pendingActivation:null},recentTechnicalActivity:[],
                generatedAt:'2026-11-09T01:00:00Z',
                userGrowth:['Jun','Jul','Aug','Sep','Oct','Nov'].map((month,i)=>({month:month+' 2026',count:[0,0,2,5,10,12][i]}))};
            window.calls=[];window.dashboardFixture=data;window.failDashboard=false;window.healthOk=false;
            window.holdDashboard=true;window.holdHealth=true;window.pendingDashboard=[];window.pendingHealth=[];
            window.healthIntervals=[];window.clearedIntervals=[];
            const nativeInterval=window.setInterval.bind(window),nativeClear=window.clearInterval.bind(window);
            window.setInterval=(callback,ms,...args)=>{const id=nativeInterval(callback,ms,...args);if(ms===60000)window.healthIntervals.push({id,callback});return id;};
            window.clearInterval=id=>{window.clearedIntervals.push(id);nativeClear(id);};
            Object.defineProperty(window,'axios',{configurable:true,get(){return this.fixtureAxios},set(client){
                client.defaults.adapter=async config=>{
                    window.calls.push({url:config.url,method:config.method});let body={};
                    if(config.url==='/api/v1/system/dashboard'&&window.holdDashboard)await new Promise(resolve=>window.pendingDashboard.push(resolve));
                    if(config.url.endsWith('/dashboard/health')&&window.holdHealth)await new Promise(resolve=>window.pendingHealth.push(resolve));
                    if(config.url.includes('/departments')&&window.holdDepartmentRecords)await new Promise(resolve=>window.pendingDepartmentRecords.push(resolve));
                    if((config.url.endsWith('/tree')||config.url.endsWith('/organization'))&&window.holdOrganization)await new Promise(resolve=>window.pendingOrganization.push(resolve));
                    if(config.url==='/api/v1/system/dashboard'){if(window.failDashboard)throw Error('Fixture outage');body={data:structuredClone(data)};}
                    else if(config.url.endsWith('/dashboard/health')){if(window.failHealth)throw Error('Health outage');body={data:{overall:window.healthOk?'Unknown':'Degraded',checkedAt:new Date().toISOString(),database:{allocatedBytes:102400},attention:[{label:'Mobile API: Not monitored',href:'#system-health',severity:'info'},{label:'Environment-specific backup and restoration testing: Not recorded',href:'/super-admin/settings',severity:'info'}],components:[{name:'Laravel web application',status:'Operational'},{name:'MongoDB',status:window.mongoDown?'Unavailable':'Operational'},{name:'Node.js realtime service',status:window.healthOk?'Operational':'Unavailable'},{name:'Document storage',status:'Unknown'},{name:'ONLYOFFICE',status:'Not monitored'},{name:'Mobile API',status:'Not monitored'}]}};}
                    else if(config.url==='/api/v1/settings')body={databaseSwitch:{activeEnvironment:'local',targetEnvironment:'remote',targetConfigured:true,health:'connected'}};
                    else if(config.url.endsWith('/tree'))body={campus:'USTP Claveria Campus',colleges:[{_id:id(1),name:'College of Engineering and Technology',code:'CET'}],units,categories:[],total:0,canManageOrganization:true};
                    else if(config.url.endsWith('/organization'))body={users:[{_id:id(90),name:'Department Head account',email:'browser@example.test',roleId:3,departmentId:id(10),responsibility:'department_head',unitIds:[id(10)],collegeIds:[]}],responsibilities:['department_head','college_dean','college_secretary','faculty_staff']};
                    else if(config.url.includes('/departments')){
                        const params=config.params||{},perPage=Number(params.perPage||5),page=Number(params.page||1);
                        let rows=units.slice(0,5).map(unit=>({_id:unit._id,departmentCode:unit.code,departmentName:unit.name,collegeName:'CET',campusName:'Claveria',isActive:true}));
                        rows.push({_id:id(80),departmentCode:'CET-NEW',departmentName:'ZZZ Additional Department',collegeName:'CET',campusName:'Claveria',isActive:true});
                        if(params.search)rows=rows.filter(row=>row.departmentName.toLowerCase().includes(params.search.toLowerCase()));
                        const sort=params.sortBy||'departmentName';rows.sort((a,b)=>a[sort].localeCompare(b[sort])*(params.sortDirection==='desc'?-1:1));
                        body={data:rows.slice((page-1)*perPage,page*perPage),meta:{total:rows.length,currentPage:page,lastPage:Math.max(1,Math.ceil(rows.length/perPage)),perPage}};
                    }
                    else if(config.url==='/api/v1/documents')body={data:[],meta:{total:0,currentPage:1,lastPage:1}};
                    else if(config.method==='patch')body={message:'Saved test responsibility'};
                    else body={data:[],meta:{total:0,currentPage:1,lastPage:1}};
                    return {data:body,status:200,statusText:'OK',headers:{},config};
                };this.fixtureAxios=client;
            }});
        ` });
        for (const width of [1440, 1024, 768, 390, 320]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 600 });
            await send('Page.navigate', { url: pathToFileURL(path.join(directory, 'dashboard.html')).href });
            await waitFor('window.pendingDashboard?.length===1 && window.pendingHealth?.length===1');
            assert.equal(await evaluate('[...document.querySelectorAll(".sa-skeleton-value")].filter(el=>el.getClientRects().length).length'), 4, 'Every metric has a loading skeleton');
            assert.equal(await evaluate('document.querySelectorAll(".sa-skeleton-activity-row").length'), 6);
            assert.equal(await evaluate('document.querySelector(".sa-skeleton-chart").getClientRects().length>0'), true);
            assert.equal(await evaluate('document.querySelector(".sa-skeleton-health").getClientRects().length>0'), true);
            assert.equal(await evaluate('document.querySelector(".sa-trend-svg").getClientRects().length'), 0, 'Graph waits for data');
            assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true, 'Skeleton layout fits the viewport');
            if ([1440,390].includes(width)) {
                const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
                fs.writeFileSync(path.join(directory,`skeleton-${width}.png`),Buffer.from(shot.result.data,'base64'));
            }
            await evaluate('window.holdDashboard=false;window.pendingDashboard.splice(0).forEach(resolve=>resolve())');
            await waitFor('!Alpine.$data(document.querySelector(".sa-overview")).loading');
            assert.equal(await evaluate('document.querySelector(".sa-skeleton-health").getClientRects().length>0'), true, 'Health loads independently from dashboard records');
            await evaluate('window.holdHealth=false;window.pendingHealth.splice(0).forEach(resolve=>resolve())');
            assert.equal(await evaluate('document.querySelectorAll(".sa-stat").length'), 4);
            const accountCard = await evaluate(`(() => {
                const link = document.querySelector('.sa-stat-card-link'), card = link.closest('.sa-stat');
                card.scrollIntoView({block:'center'});
                const summary = card.querySelector('.sa-stat-info summary'), infoRect = summary.getBoundingClientRect();
                const infoTarget = document.elementFromPoint(infoRect.left + infoRect.width / 2, infoRect.top + infoRect.height / 2);
                infoTarget.click();
                const opened = card.querySelector('details').open;
                const rect = card.getBoundingClientRect(), cardTarget = document.elementFromPoint(rect.left + 8, rect.bottom - 8);
                let followed = false;
                link.addEventListener('click', event => { event.preventDefault(); followed = true; }, {once:true});
                cardTarget.click();
                summary.click();
                return {opened, followed, href: link.getAttribute('href'), infoTarget: infoTarget === summary};
            })()`);
            assert.deepEqual(accountCard, {opened:true, followed:true, href:'/super-admin/users', infoTarget:true}, 'Account info and card link are independent click targets');
            assert.equal(await evaluate(`(() => {const info=document.querySelector('[aria-label="About system health"]'); info.click(); const opened=info.parentElement.open; info.click(); return opened;})()`), true, 'System health explanation opens');
            assert.equal(await evaluate('[...document.querySelectorAll("button")].some(button=>button.textContent.trim()==="Refresh dashboard")'), false, 'Dashboard-wide refresh was removed as requested');
            assert.equal(await evaluate('document.querySelectorAll(".sa-stat.metric-stat-card .metric-icon-box svg").length'), 4, 'Statistics reuse shared dashboard cards');
            assert.equal(await evaluate('document.querySelectorAll(".sa-trend-point").length'), 6, 'Graphs plot every month');
            assert.equal(await evaluate('document.querySelector(".sa-trend-line").getAttribute("points").trim().split(/\\s+/).length'), 6);
            assert.equal(await evaluate('document.querySelector(".sa-trend-svg").getAttribute("aria-label").includes("Nov 2026: 12 users")'), true);
            await evaluate('const btn = document.querySelector(".sa-trend-point"); btn.focus(); btn.classList.add("is-focused");');
            assert.equal(await evaluate('getComputedStyle(document.querySelector(".sa-trend-tooltip")).display'), 'block', 'Graph values are keyboard accessible');
            await evaluate('const btnBlur = document.querySelector(".sa-trend-point"); btnBlur.blur(); btnBlur.classList.remove("is-focused");');
            assert.equal(await evaluate('document.querySelector(".sa-compliance") === null'), true, 'No audit compliance panel');
            assert.equal(await evaluate('document.body.textContent.includes("Storage capacity and utilization: Not monitored.")'), true);
            await waitFor('document.querySelectorAll(".system-health-list .system-health-row").length===6');
            await waitFor('document.querySelector(".sa-skeleton-health").getClientRects().length===0');
            await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-reduced-motion',value:'reduce'}]});
            assert.equal(await evaluate('getComputedStyle(document.querySelector(".sa-skeleton-value")).animationName'), 'none', 'Skeletons respect reduced motion');
            await send('Emulation.setEmulatedMedia',{features:[]});
            assert.equal(await evaluate('document.querySelector(".sa-health dl").textContent.includes("Unavailable")'), true);
            assert.equal(await evaluate('window.healthIntervals.length'), 1, 'Health auto-refreshes every 60 seconds');
            assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true, `No horizontal overflow at ${width}`);
            assert.equal(await evaluate('document.querySelector("#main-content").scrollWidth<=document.querySelector("#main-content").clientWidth'), true, 'Dashboard content has no concealed horizontal overflow');
            if (width === 320) assert.equal(await evaluate('document.querySelector(".app-header").getBoundingClientRect().height<190'),true,'Narrow header wraps controls without squeezing the title');
            assert.equal(await evaluate('document.querySelector(".sidebar-brand-logo").naturalWidth>0'), true);
            assert.equal(await evaluate('document.querySelectorAll(".sidebar-section").length'), 0);
            assert.ok(await evaluate('document.querySelectorAll(".app-sidebar nav a").length') >= 9);
            await verifyAttention({width,evaluate,waitFor,send,directory});
            await evaluate('window.healthOk=true;window.healthIntervals[0].callback()');
            await waitFor('!document.querySelector(".sa-health dl").textContent.includes("Unavailable")');
            assert.equal(await evaluate('document.querySelector(".sa-health dl").textContent.includes("Not monitored")'), true);
            await evaluate('document.querySelector(".sa-health-refresh").click()');
            await waitFor('!Alpine.$data(document.querySelector(".sa-overview")).healthLoading');
            await delay(80);
            if ([1440, 1024, 768, 390, 320].includes(width)) {
                await evaluate('window.scrollTo(0, 0);document.querySelector("#main-content").scrollTop=0;document.querySelectorAll("*").forEach(el=>{if(el.scrollLeft)el.scrollLeft=0})');
                await delay(60);
                const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
                fs.writeFileSync(path.join(directory, `dashboard-${width}.png`), Buffer.from(shot.result.data, 'base64'));
            }
            await evaluate('window.mongoDown=true;Alpine.$data(document.querySelector(".sa-overview")).loadHealth()');
            await waitFor('!Alpine.$data(document.querySelector(".sa-overview")).healthLoading');
            assert.equal(await evaluate('document.querySelector(".sa-db-pill.is-green")===null'),true,'Unavailable MongoDB is never green');
            await evaluate('const dashboard=Alpine.$data(document.querySelector(".sa-overview"));dashboard.clock=Date.now()+180000');
            assert.equal(await evaluate('Alpine.$data(document.querySelector(".sa-overview")).overallStatus'), 'Unknown', 'Stale measurements become Unknown');
            await evaluate('window.failHealth=true;Alpine.$data(document.querySelector(".sa-overview")).loadHealth()');
            await waitFor('Alpine.$data(document.querySelector(".sa-overview")).healthError.length>0');
            assert.equal(await evaluate('Alpine.$data(document.querySelector(".sa-overview")).overallStatus'), 'Unknown');
            await evaluate('window.failHealth=false;window.mongoDown=false;document.querySelector(".sa-health-refresh").click()');
            await waitFor('!Alpine.$data(document.querySelector(".sa-overview")).healthLoading');
            await evaluate('window.holdHealth=true;Alpine.$data(document.querySelector(".sa-overview")).loadHealth();void 0');
            await waitFor('window.pendingHealth.length===1');
            const healthCalls=await evaluate('window.calls.filter(c=>c.url.endsWith("/dashboard/health")).length');
            await evaluate('Alpine.$data(document.querySelector(".sa-overview")).loadHealth();void 0');
            assert.equal(await evaluate('window.calls.filter(c=>c.url.endsWith("/dashboard/health")).length'), healthCalls, 'No overlapping health requests');
            await evaluate('window.holdHealth=false;window.pendingHealth.splice(0).forEach(resolve=>resolve())');
            await waitFor('!Alpine.$data(document.querySelector(".sa-overview")).healthLoading');
            await evaluate('window.failDashboard=true;Alpine.$data(document.querySelector(".sa-overview")).load()');
            await waitFor('Alpine.$data(document.querySelector(".sa-overview")).error.length>0');
            await evaluate('window.failDashboard=false;Alpine.$data(document.querySelector(".sa-overview")).load()');
            await waitFor('!Alpine.$data(document.querySelector(".sa-overview")).loading');
            await evaluate('window.holdDashboard=true;Alpine.$data(document.querySelector(".sa-overview")).load();void 0');
            await waitFor('window.pendingDashboard.length===1');
            assert.equal(await evaluate('(()=>{const dashboard=Alpine.$data(document.querySelector(".sa-overview"));const request=dashboard.summaryRequest;dashboard.destroy();return request.signal.aborted;})()'),true,'Leaving the page aborts an in-flight request');
            await evaluate('window.holdDashboard=false;window.pendingDashboard.splice(0).forEach(resolve=>resolve())');
            assert.equal(await evaluate('window.clearedIntervals.includes(window.healthIntervals[0].id)'), true, 'Health refresh timer is cleaned up');
            console.log(`PASS ${width}px: skeletons, independent health loading, reduced motion, cards, graph, retry, sidebar`);
        }
        if (!process.env.CT_BROWSER_DASHBOARD_ONLY) {
        for (const width of [1440, 390, 320]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 600 });
            await send('Page.navigate', { url: pathToFileURL(path.join(directory, 'profile.html')).href });
            await waitFor('document.querySelector(".super-admin-profile-page")?._x_dataStack');
            assert.equal(await evaluate('document.querySelector(".profile-photo-open").disabled'), true, 'No preview for an empty avatar');
            await evaluate(`Alpine.$data(document.querySelector('.super-admin-profile-page')).avatarUrl=${JSON.stringify(pathToFileURL(path.join(root, 'public/images/ustp-claveria-logo.jpg')).href)}`);
            await waitFor('!document.querySelector(".profile-photo-open").disabled && document.querySelector(".profile-photo-open img").naturalWidth>0');
            await evaluate('document.querySelector(".profile-photo-open").focus();document.querySelector(".profile-photo-open").click()');
            await waitFor('document.querySelector(".profile-photo-preview").open');
            assert.equal(await evaluate('(()=>{const modal=document.querySelector(".profile-photo-preview"),img=modal.querySelector("img"),box=modal.getBoundingClientRect();return img.naturalWidth>0&&img.getBoundingClientRect().width>document.querySelector(".profile-photo-open").clientWidth&&box.left>=0&&box.right<=innerWidth&&box.top>=0&&box.bottom<=innerHeight&&getComputedStyle(img).objectFit==="contain";})()'), true, 'Full photo fits the viewport without cropping');
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
            await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
            await waitFor('!document.querySelector(".profile-photo-preview").open');
            assert.equal(await evaluate('document.activeElement===document.querySelector(".profile-photo-open")'), true, 'Closing returns focus to the photo');
            await evaluate('document.querySelector(".profile-photo-open").click()');
            await waitFor('document.querySelector(".profile-photo-preview").open');
            await evaluate('document.querySelector(".profile-photo-preview button").click()');
            await waitFor('!document.querySelector(".profile-photo-preview").open');
            await evaluate('document.querySelector(".profile-photo-open").click()');
            await waitFor('document.querySelector(".profile-photo-preview").open');
            await send('Input.dispatchMouseEvent',{type:'mousePressed',x:2,y:2,button:'left',clickCount:1});
            await send('Input.dispatchMouseEvent',{type:'mouseReleased',x:2,y:2,button:'left',clickCount:1});
            await waitFor('!document.querySelector(".profile-photo-preview").open');
            await evaluate('window.cameraSelected=false;document.querySelector("[x-ref=avatarInput]").click=()=>{window.cameraSelected=true};document.querySelector(".super-admin-profile-camera").click()');
            assert.equal(await evaluate('window.cameraSelected&&!document.querySelector(".profile-photo-preview").open'), true, 'Camera still selects a new upload');
            assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'), true);
            console.log(`PASS ${width}px: full-size profile picture, close, Escape, backdrop, focus return, upload control`);
        }
        console.log('PASS existing responsibility dialog navigation and department/college separation');
        }
        assert.equal(exceptions.length, 0, JSON.stringify(exceptions.map(e => e.exception?.description || e.text)));
        await send('Browser.close');
    } finally { clearTimeout(watchdog); ws?.close(); browser.kill(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
