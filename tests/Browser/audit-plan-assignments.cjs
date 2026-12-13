// Rendered guarded-test fixtures and intercepted HTTP. No live-service or institutional approval is implied.
const {spawn}=require('node:child_process');
const fs=require('node:fs'),path=require('node:path'),http=require('node:http'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..'),fixtures=path.join(root,'storage/framework/testing/audit-plan-v66');
const output=path.resolve(process.env.PLAN_BROWSER_OUTPUT||path.join(root,'storage/framework/testing/assignment-consolidation-v71-20261204/browser'));fs.mkdirSync(output,{recursive:true});
const rendered=fs.readFileSync(process.env.PLAN_BROWSER_PAGE||path.join(fixtures,'page.html'),'utf8');
const section=rendered.match(/<section class="plan-page[\s\S]*?<\/section>\s*<\/main>/)?.[0].replace(/<\/main>\s*$/,'');assert.ok(section);
const context=JSON.parse(fs.readFileSync(path.join(fixtures,'context.json'),'utf8'));
// This matrix retains the V72 legacy-scope fixture. V74 registry enforcement has its own rendered matrix.
context.iqaRegistryVersion=0;
// The persisted legacy fixture deliberately has no verified registry discovery. Supply explicit
// synthetic UI options here; server scope enforcement is covered by guarded MongoDB tests.
if (!context.campuses.length) {
 const header=context.plans[0].plan.header;
 context.campuses=[{id:header.campusId,name:'Synthetic rendered campus'}];
 context.organizationGroups=(header.organizationGroupIds?.length?header.organizationGroupIds:['f00000000000000000000099']).map(id=>({id,name:'Synthetic registered college',campusId:header.campusId}));
 context.units=header.unitIds.map(id=>({id,name:'Synthetic covered unit',campusId:header.campusId,collegeId:context.organizationGroups[0].id}));
 context.auditors=(header.teamMembers||[]).map(person=>({id:person.auditorId,name:'Synthetic selected auditor',unitIds:header.unitIds}));
}

const records=JSON.parse(fs.readFileSync(path.join(fixtures,'assignments.json'),'utf8'));
assert.equal(records.data.length,2,'Persisted publication fixture is required');
const source=fs.readFileSync(path.join(root,'resources/js/audit-plans.js'),'utf8').replace(/^import .*;$/gm,'const portalDate = value => value;');
const manifest=JSON.parse(fs.readFileSync(path.join(root,'public/build/manifest.json'),'utf8'));
const appCss=Object.values(manifest).find(item=>item.file.endsWith('.css')).file;
const planAsset=manifest['resources/js/audit-plans.js']?.file;
const appAsset=manifest['resources/js/app.js']?.file;
if(process.env.PLAN_BROWSER_BUILT==='1')assert.ok(planAsset&&appAsset,'Built application and audit plan entries are required');
const noticeSource=fs.readFileSync(path.join(root,'resources/js/page-notices.js'),'utf8').replace('export function notify','function notify');
const scripts=process.env.PLAN_BROWSER_BUILT==='1'
 ? `<script>const transport=window.axios;let installed=transport;Object.defineProperty(window,'axios',{configurable:true,get(){return installed},set(value){value.get=transport.get;installed=value}});</script><script type="module" src="/build/${appAsset}"></script>`
 : '<script>'+noticeSource+'</script><script>'+source+'</script><script src="/alpine.js" defer></script>';
const mock=`window.axios={get:async(url,options={})=>{if(url==='/api/v1/audit-plans')return {data:${JSON.stringify(context)}};if(window.denyAssignments)throw {response:{status:403,data:{message:'Current scope does not permit this register.'}}};const result=${JSON.stringify(records)};window.lastAssignmentRequest={url,params:options.params};if(url.endsWith('/historical-assignments')){result.historical=true;result.data=result.data.map(row=>({...row,planId:null,readOnly:true,canReassign:false,changeRestriction:'Historical assignment — read only. No plan relationship was recorded.'}));}const q=(options.params?.search||'').toLowerCase();result.data=result.data.filter(row=>(!q||[row.code,row.process,row.auditor].join(' ').toLowerCase().includes(q))&&(!options.params?.status||row.status===options.params.status));result.meta.total=result.data.length;return {data:result};}};`;
const server=http.createServer((req,res)=>{
 res.setHeader('Cache-Control','no-store');
 const url=new URL(req.url,'http://localhost');
 if(url.pathname==='/'){res.setHeader('Content-Type','text/html; charset=utf-8');res.end('<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><script src="/js/appearance.js"></script><link rel="stylesheet" href="/build/'+appCss+'"><link rel="stylesheet" href="/css/fonts.css"><link rel="stylesheet" href="/css/admin-portal.css"><link rel="stylesheet" href="/css/admin-ui.css"><link rel="stylesheet" href="/css/audit-plans.css"><link rel="stylesheet" href="/css/page-notices.css"><link rel="stylesheet" href="/css/appearance.css"><style>[x-cloak]{display:none!important}body{margin:0;padding:16px;font-family:Inter,Arial,sans-serif}*{box-sizing:border-box}button{font-family:inherit}</style><script>'+mock+'</script>'+scripts+'</head><body data-portal-role="1"><div aria-label="Appearance"><button data-appearance="light">Light</button><button data-appearance="dark">Dark</button><button data-appearance="system">System</button></div>'+section+'</body></html>');return;}
 const file=url.pathname==='/alpine.js'?path.join(root,'node_modules/alpinejs/dist/cdn.min.js'):path.join(root,'public',url.pathname);
 if(!file.startsWith(root+path.sep)||!fs.existsSync(file)){res.writeHead(404);res.end();return;}
 res.setHeader('Content-Type',url.pathname.endsWith('.js')?'text/javascript':url.pathname.endsWith('.woff2')?'font/woff2':'text/css');res.end(fs.readFileSync(file));
});
const delay=ms=>new Promise(resolve=>setTimeout(resolve,ms));
(async()=>{let browser,ws;const timer=setTimeout(()=>{console.error('Plan register browser timeout');browser?.kill();server.close();process.exit(1)},600000);
try{
 await new Promise(resolve=>server.listen(9388,'127.0.0.1',resolve));
 if(process.env.PLAN_BROWSER_EXTERNAL!=='1') browser=spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless','--disable-gpu','--no-first-run','--remote-debugging-port=9389','--user-data-dir='+path.join(output,'edge'),'about:blank'],{windowsHide:true,stdio:['ignore','ignore',fs.openSync(path.join(output,'edge-stderr.txt'),'a')]});
 let tabs;for(let i=0;i<200;i++){try{tabs=await(await fetch('http://127.0.0.1:9389/json',{signal:AbortSignal.timeout(1000)})).json();break}catch{await delay(200)}}assert.ok(tabs,'Edge debugging startup');
 ws=new WebSocket(tabs.find(tab=>tab.type==='page').webSocketDebuggerUrl);await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
 let seq=0;const pending=new Map(),errors=[];
 ws.addEventListener('message',event=>{const item=JSON.parse(event.data);if(pending.has(item.id)){pending.get(item.id)(item);pending.delete(item.id)}if(item.method==='Runtime.exceptionThrown')errors.push(item.params.exceptionDetails.exception?.description||item.params.exceptionDetails.text)});
 const send=(method,params={})=>new Promise(resolve=>{const id=++seq;pending.set(id,resolve);ws.send(JSON.stringify({id,method,params}))});
 const evaluate=async expression=>{const item=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(item.result.exceptionDetails)throw Error(item.result.exceptionDetails.exception?.description||item.result.exceptionDetails.text);return item.result.result.value};
 const wait=async expression=>{for(let i=0;i<100;i++){if(await evaluate(expression))return;await delay(50)}throw Error('Timeout: '+expression)};
 const fits=selector=>evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)}),r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth&&r.bottom<=innerHeight&&e.scrollWidth<=e.clientWidth})()`);
 await send('Page.enable');await send('Runtime.enable');
 const widths=process.env.PLAN_BROWSER_WIDTHS ? process.env.PLAN_BROWSER_WIDTHS.split(',').map(Number) : [1440,1024,768,390,320];
 for(const width of widths){
  await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
  await send('Page.navigate',{url:'http://127.0.0.1:9388/?width='+width});
  await wait('document.readyState==="complete" && location.search==="?width='+width+'" && !!document.querySelector(".plan-page")?._x_dataStack?.[0]?.data?.plans?.length');
  await evaluate('window.vm=Alpine.$data(document.querySelector(".plan-page"));window.detailsOpener=document.querySelector(".audit-plans-table .plan-menu-trigger");detailsOpener.focus();detailsOpener.click()');
  await wait('!!document.querySelector(".plan-row-menu:popover-open")');
  assert.equal(await evaluate('document.activeElement.textContent.trim()'),'View plan details');
  await evaluate('document.activeElement.dispatchEvent(new KeyboardEvent("keydown",{key:"Escape",bubbles:true}))');
  await wait('!document.querySelector(".plan-row-menu:popover-open")');
  assert.equal(await evaluate('document.activeElement===window.detailsOpener'),true,'Escape restores the menu trigger');
  await evaluate('detailsOpener.click()');
  await wait('!!document.querySelector(".plan-row-menu:popover-open")');
  await evaluate('document.querySelector(".plan-row-menu:popover-open [role=menuitem]").click()');
  await wait('!vm.assignmentsLoading && vm.assignmentData.data.length===2');
  for(const mode of ['light','dark','system']){
   await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'}]});
   // Appearance controls are outside the modal's inert background; exercise the actual preference script.
   await evaluate(`document.querySelector('[data-appearance="${mode}"]').click()`);
   await wait(`document.documentElement.dataset.appearance==='${mode}' && document.documentElement.dataset.theme==='${mode==='light'?'light':'dark'}'`);
   for(const tab of ['overview','schedule','assignments','history']){
    await evaluate(`document.getElementById('plan-tab-${tab}').click()`);await delay(80);
    assert.equal(await evaluate(`document.getElementById('plan-tab-${tab}').getAttribute('aria-selected')`),'true');
    assert.ok(await fits('.plan-details[x-ref="details"]'),`${width}/${mode}/${tab} dialog fits`);
    assert.equal(await evaluate('document.querySelector(".plan-details[x-ref=details] .plan-details-body").scrollWidth>document.querySelector(".plan-details[x-ref=details] .plan-details-body").clientWidth'),false,`${width}/${mode}/${tab} no content overflow`);
    if(tab==='schedule')assert.ok(await evaluate('document.getElementById("plan-panel-schedule").innerText.includes("Synthetic V66 process one") && document.getElementById("plan-panel-schedule").innerText.includes("Audit session")'),'Schedule uses persisted canonical type and process fields');
   }
   await evaluate('vm.detailTab="assignments"');await delay(80);
   assert.equal(await evaluate('document.querySelector("#plan-panel-assignments").innerText.includes("Synthetic V66 process one")'),true);
   assert.ok(await evaluate('[...document.querySelectorAll(".plan-details-tabs button")].every(e=>e.getBoundingClientRect().height>=44)'));
   const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(output,`assignments-${mode}-${width}.png`),Buffer.from(shot.result.data,'base64'));
   const contrast=await evaluate(`((measure)=>{window.measurePlanContrast=measure;return measure('#plan-panel-assignments');})((selector)=>{
    const canvas=document.createElement('canvas');canvas.width=canvas.height=1;const ctx=canvas.getContext('2d',{willReadFrequently:true});
    const rgb=color=>{ctx.clearRect(0,0,1,1);ctx.fillStyle=color;ctx.fillRect(0,0,1,1);return [...ctx.getImageData(0,0,1,1).data];};
    const lum=color=>color.slice(0,3).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
    const text=[...document.querySelectorAll(selector+' :is(h2,h3,h4,p,dt,dd,label,button,summary,small,.plan-required)')].filter(e=>e.getClientRects().length&&e.innerText.trim()&&!e.disabled).map(e=>{
     let parent=e,bg=[255,255,255,255];while(parent){const value=rgb(getComputedStyle(parent).backgroundColor);if(value[3]===255){bg=value;break;}parent=parent.parentElement;}
     const a=lum(rgb(getComputedStyle(e).color)),b=lum(bg);return {text:e.innerText.slice(0,65),ratio:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
    });
    const borders=[...document.querySelectorAll(selector+' :is(input:not([type="checkbox"]):not([type="radio"]),select,textarea)')].filter(e=>e.getClientRects().length).map(e=>{
     const style=getComputedStyle(e),a=lum(rgb(style.borderTopColor)),b=lum(rgb(style.backgroundColor));return {control:e.tagName,ratio:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
    });
    return {textFailures:text.filter(sample=>sample.ratio<4.5),borderFailures:borders.filter(sample=>sample.ratio<3),minimumText:Math.min(...text.map(sample=>sample.ratio)),minimumBorder:Math.min(...borders.map(sample=>sample.ratio)),textSamples:text.length};
   })`);
   assert.deepEqual(contrast.textFailures,[],`${width}/${mode} assignment text contrast`);assert.deepEqual(contrast.borderFailures,[],`${width}/${mode} input border contrast`);
   fs.writeFileSync(path.join(output,`contrast-${mode}-${width}.json`),JSON.stringify(contrast,null,2));
   await evaluate('document.querySelector("#plan-panel-assignments .plan-assignment-record").scrollIntoView({block:"start"})');await delay(60);
   const recordShot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(output,`assignment-record-${mode}-${width}.png`),Buffer.from(recordShot.result.data,'base64'));
   if(mode==='system'){
    await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'}]});await wait('document.documentElement.dataset.theme==="light"');
    await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'}]});await wait('document.documentElement.dataset.theme==="dark"');
   }
  }
  await evaluate('document.getElementById("plan-tab-overview").click();document.getElementById("plan-tab-overview").focus()');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});await wait('vm.detailTab==="schedule" && document.activeElement.id==="plan-tab-schedule"');
  for(const [key,code,expected] of [['Home',36,'overview'],['End',35,'history'],['ArrowLeft',37,'assignments']]){await send('Input.dispatchKeyEvent',{type:'keyDown',key,code:key,windowsVirtualKeyCode:code});await wait(`vm.detailTab==='${expected}' && document.activeElement.id==='plan-tab-${expected}'`);}
  await evaluate('vm.detailTab="assignments";vm.assignmentFilters.search="no matching record";vm.loadAssignments(1)');await wait('!vm.assignmentsLoading && vm.assignmentData.data.length===0');
  await evaluate('vm.clearAssignmentFilters()');await wait('!vm.assignmentsLoading && vm.assignmentData.data.length===2');
  await evaluate('window.denyAssignments=true;vm.loadAssignments()');await wait('!vm.assignmentsLoading && !!vm.assignmentsError');assert.equal(await evaluate('vm.assignmentData.data.length'),0);
  await evaluate('window.denyAssignments=false;vm.loadAssignments()');await wait('!vm.assignmentsLoading && vm.assignmentData.data.length===2');
  await evaluate('vm.selectedAssignment=vm.assignmentData.data[0]');await delay(60);assert.ok(await fits('.plan-details[x-ref="details"]'));
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await wait('!vm.$refs.details.open');
  assert.equal(await evaluate('document.activeElement===window.detailsOpener'),true,'Escape restores the actual details opener');
  await evaluate('vm.openHistorical()');await wait('!vm.assignmentsLoading && vm.assignmentData.data.length===2');
  assert.ok(await fits('.plan-historical-dialog'),`${width} historical dialog fits`);assert.equal(await evaluate('vm.assignmentData.data.every(row=>row.readOnly && !row.canReassign && row.planId===null)'),true);
  await evaluate('vm.$refs.historical.close();vm.edit({...vm.data.plans[0],canEdit:true,plan:{...vm.data.plans[0].plan,status:"draft"}})');await wait('vm.$refs.editor.open');
  if(process.env.PLAN_BROWSER_DETAILS_ONLY==='1') {
   await require('./audit-plan-details.cjs')({evaluate,wait,send,delay,width,output});
   await evaluate('vm.dirty=false;vm.closeEditor()');console.log(`V76 focused matrix passed: ${width}px`);continue;
  }
  await evaluate('vm.goStep(1);window.campusInput=document.querySelector("[data-plan-field=campusIds]");window.originalCampus=vm.draft.campusId;window.originalDraft=JSON.stringify(vm.draft);vm.data.campuses.push({id:"campus-search-fixture",name:"Synthetic alternate campus"})');
  assert.equal(await evaluate('document.querySelectorAll("[data-plan-field=campusIds]").length'),1,'One campus search control');
  for(const mode of ['light','dark','system']){
   await evaluate(`document.querySelector('[data-appearance="${mode}"]').click();campusInput.focus();campusInput.click()`);
   await wait('campusInput.getAttribute("aria-expanded")==="true" && !!document.querySelector("[data-plan-selector=campusIds] .plan-selector-results:popover-open")');
   assert.equal(await evaluate('document.querySelectorAll("[data-plan-selector=campusIds] [role=option]").length'),context.campuses.length+1,'All scoped campuses are available');
   await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
   await wait('campusInput.getAttribute("aria-expanded")==="false"');
  }
  await evaluate('campusInput.focus();campusInput.click();campusInput.value="ALTERNATE";campusInput.dispatchEvent(new Event("input",{bubbles:true}))');
  await wait('document.querySelectorAll("[data-plan-selector=campusIds] [role=option]").length===1');
  await evaluate('document.querySelector("[data-plan-selector=campusIds] [role=option]").click()');
  await wait('vm.selectedCampusIds.includes("campus-search-fixture")');
  assert.equal(await evaluate('vm.selectedCampusIds.includes(window.originalCampus)'),true,'Adding a campus retains the existing selection');
  assert.equal(await evaluate('vm.draft.unitIds.length'),JSON.parse(await evaluate('window.originalDraft')).unitIds.length,'Adding a campus retains covered units');
  await evaluate(`document.querySelector('[data-plan-selector="campusIds"] .plan-selector-chip:last-child button').click()`);
  await wait('!vm.selectedCampusIds.includes("campus-search-fixture")');
  await evaluate('vm.draft=JSON.parse(window.originalDraft);vm.data.campuses=vm.data.campuses.filter(campus=>campus.id!=="campus-search-fixture")');
  await evaluate('document.querySelector(\'[data-appearance="dark"]\').click()');
  await evaluate('vm.setSelectAllUnits(false)');
  await require('./audit-plan-selectors.cjs')({evaluate,wait,send,delay,width,output});
  await require('./audit-plan-details.cjs')({evaluate,wait,send,delay,width,output});
  for(let step=1;step<=5;step++){
   await evaluate('vm.goStep('+step+')');await delay(60);assert.ok(await fits('.plan-prepare-editor'),`${width} editor step ${step} fits`);assert.equal(await evaluate('document.querySelector(".plan-prepare-body").scrollWidth>document.querySelector(".plan-prepare-body").clientWidth'),false);
   const measured=await evaluate('window.measurePlanContrast(".plan-prepare-editor")');assert.deepEqual(measured.textFailures,[],`${width}/dark editor step ${step} text contrast`);assert.deepEqual(measured.borderFailures,[],`${width}/dark editor step ${step} borders`);
  }
  const editorShot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(output,`editor-dark-${width}.png`),Buffer.from(editorShot.result.data,'base64'));
  await evaluate('vm.dirty=false;vm.closeEditor()');
  await evaluate('document.querySelector(".plan-prepare-button").click()');
  await wait('vm.$refs.editor.open && !vm.editing && campusInput.value===""');
  await evaluate('campusInput.focus();campusInput.click()');
  await wait('document.querySelectorAll("[data-plan-selector=campusIds] [role=option]").length===vm.data.campuses.length');
  await evaluate('document.querySelector("[data-plan-selector=campusIds] [role=option]").click()');
  await wait('vm.selectedCampusIds.includes(window.originalCampus)');
  await evaluate('vm.dirty=false;vm.closeEditor()');
  console.log(`Plan Details, five editor steps and campus search in new/reopened drafts passed: ${width}px`);
 }
 await send('Page.navigate',{url:'http://127.0.0.1:9388/?plan='+context.plans[0].id+'&tab=assignments'});await wait('!!document.querySelector(".plan-details[x-ref=details]")?.open');
 await wait('Alpine.$data(document.querySelector(".plan-page")).detailTab==="assignments"');
 await send('Page.navigate',{url:'http://127.0.0.1:9388/?history=1'});await wait('!!document.querySelector(".plan-historical-dialog")?.open');
 assert.deepEqual(errors,[]);console.log(`V72 rendered fixture checks passed in Light, Dark and System at ${widths.join('/')} px, including legacy deep links. ${process.env.PLAN_BROWSER_BUILT==='1'?'Built audit-plan module.':'Source module.'} HTTP intercepted.`);
}catch(error){console.error(error);process.exitCode=1}finally{
 clearTimeout(timer);
 if(ws?.readyState===WebSocket.OPEN){ws.send(JSON.stringify({id:2147483647,method:'Browser.close'}));await delay(250);ws.close();}
 browser?.kill();server.closeAllConnections();server.close();
 setTimeout(()=>process.exit(process.exitCode||0),250);
}
})();
