// Uses rendered synthetic fixture HTML and mocked HTTP; does not prove signed-in browser persistence.
const {spawn}=require('node:child_process');
const fs=require('node:fs'),path=require('node:path'),http=require('node:http'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..'),dir=path.join(root,'storage/framework/testing/audit-plan-v66');
const output=process.env.PLAN_BROWSER_OUTPUT_DIRECTORY ? path.resolve(root,process.env.PLAN_BROWSER_OUTPUT_DIRECTORY) : dir;
assert.ok(output.startsWith(path.join(root,'storage/framework/testing')+path.sep));fs.mkdirSync(output,{recursive:true});
const rendered=fs.readFileSync(path.join(dir,'page.html'),'utf8');
const section=rendered.match(/<section class="plan-page[\s\S]*?<\/section>\s*<\/main>/)?.[0].replace(/<\/main>\s*$/,'');
assert.ok(section,'Rendered audit-plan section is required');
const context=JSON.parse(fs.readFileSync(path.join(dir,'context.json'),'utf8'));
const source=fs.readFileSync(path.join(root,'resources/js/audit-plans.js'),'utf8').replace(/^import .*;$/gm,'const portalDate = value => value;');
const manifest=JSON.parse(fs.readFileSync(path.join(root,'public/build/manifest.json'),'utf8'));
const appCss=Object.values(manifest).find(item=>item.file.endsWith('.css')).file;
const existing=context.plans[0];existing.canEdit=true;existing.canExport=true;existing.documentEligible=true;existing.plan.status='draft';
context.archives=[{id:existing.id,eligible:true,title:existing.title,code:existing.reference,version:1}];
context.canPrepare=true;
const server=http.createServer((req,res)=>{
 const url=new URL(req.url,'http://localhost');
 if(url.pathname==='/print'){res.setHeader('Content-Type','text/html; charset=utf-8');res.end(fs.readFileSync(path.join(dir,'v67-print.html')));return;}
 if(url.pathname==='/') {res.setHeader('Content-Type','text/html; charset=utf-8');res.end('<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/'+appCss+'"><link rel="stylesheet" href="/css/admin-portal.css"><link rel="stylesheet" href="/css/admin-ui.css"><link rel="stylesheet" href="/css/audit-plans.css"><style>[x-cloak]{display:none!important}body{margin:0;font-family:Arial,sans-serif}*{box-sizing:border-box}.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}.plan-prepare-body{background:white}button{font-family:inherit}</style><script>window.axios={get:async()=>({data:'+JSON.stringify(context)+'}),post:async()=>({data:{version:5}})};</script><script>'+source+'</script><script src="/alpine.js" defer></script></head><body data-user-id="'+context.currentPreparer.id+'">'+section+'</body></html>');return;}
 const file=url.pathname==='/alpine.js'?path.join(root,'node_modules/alpinejs/dist/cdn.min.js'):path.join(root,'public',url.pathname);
 if(!file.startsWith(root+path.sep)||!fs.existsSync(file)){res.writeHead(404);res.end();return;}
 res.setHeader('Content-Type',url.pathname.endsWith('.js')?'text/javascript':'text/css');res.end(fs.readFileSync(file));
});
const delay=ms=>new Promise(r=>setTimeout(r,ms));
const widths=process.env.PLAN_BROWSER_WIDTH ? [Number(process.env.PLAN_BROWSER_WIDTH)] : [1440,768,390,320];
(async()=>{let browser,ws;const timer=setTimeout(()=>{console.error('V66 browser timeout');browser?.kill();server.close();process.exit(1)},60000);
try {
 await new Promise(r=>server.listen(9386,'127.0.0.1',r));
 browser=spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless','--disable-gpu','--remote-debugging-port=9387','--user-data-dir='+path.join(output,'edge'),'about:blank'],{windowsHide:true,stdio:'ignore'});
 let browserExit=null;browser.on('exit',code=>{browserExit=code});
 let tabs;for(let i=0;i<120;i++){try{tabs=await(await fetch('http://127.0.0.1:9387/json')).json();break}catch{if(browserExit!==null)throw Error('Headless Edge exited before debugging startup: '+browserExit);await delay(200)}}assert.ok(tabs,'Headless Edge debugging unavailable after bounded startup');
 ws=new WebSocket(tabs.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise(r=>ws.addEventListener('open',r,{once:true}));
 let seq=0;const pending=new Map(),errors=[];ws.addEventListener('message',e=>{const m=JSON.parse(e.data);if(pending.has(m.id)){pending.get(m.id)(m);pending.delete(m.id)}if(m.method==='Runtime.exceptionThrown')errors.push(m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text)});
 const send=(method,params={})=>new Promise(r=>{const id=++seq;pending.set(id,r);ws.send(JSON.stringify({id,method,params}))});
 const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.result.exceptionDetails)throw Error(r.result.exceptionDetails.exception?.description||r.result.exceptionDetails.text);return r.result.result.value};
 const wait=async expression=>{for(let i=0;i<60;i++){if(await evaluate(expression))return;await delay(50)}throw Error('Timeout: '+expression)};
 await send('Page.enable');await send('Runtime.enable');
 for(const width of widths) {
  await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
  await send('Page.navigate',{url:'http://127.0.0.1:9386/?width='+width});
  await wait('document.readyState === "complete" && location.search === "?width='+width+'" && !!document.querySelector(".plan-page")?._x_dataStack?.[0]?.data?.plans?.length');
  await evaluate('window.vm=Alpine.$data(document.querySelector(".plan-page"));vm.edit(vm.data.plans[0])');
  await wait('document.querySelector(".plan-prepare-editor").open');
  for(let step=1;step<=5;step++){
   await evaluate('vm.goStep('+step+')');await delay(120);
   if(process.env.PLAN_BROWSER_WIDTH) console.log(await evaluate('JSON.stringify({inner:innerWidth,visual:visualViewport.width,modal:document.querySelector(".plan-prepare-editor").getBoundingClientRect().toJSON(),styles:getComputedStyle(document.querySelector(".plan-prepare-editor")).width,wide:[...document.querySelectorAll(".plan-prepare-editor *")].filter(e=>e.getBoundingClientRect().width>320).map(e=>({tag:e.tagName,cls:e.className,width:e.getBoundingClientRect().width,min:getComputedStyle(e).minWidth}))})'));
   assert.equal(await evaluate('vm.step'),step);
   assert.ok(await evaluate('(()=>{const r=document.querySelector(".plan-prepare-editor").getBoundingClientRect();return r.left>=0&&r.right<='+width+'&&r.bottom<=innerHeight})()'),'Modal fits '+width);
   assert.equal(await evaluate('document.querySelector(".plan-prepare-body").scrollWidth>document.querySelector(".plan-prepare-body").clientWidth'),false,'Step '+step+' fits '+width);
   const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(output,'step-'+step+'-'+width+'.png'),Buffer.from(shot.result.data,'base64'));
  }
  assert.equal(await evaluate('vm.draft.scheduleEntries.length'),4,'Steps preserve schedule');
  await evaluate('vm.goStep(4);vm.openSchedule(vm.draft.scheduleStart)');await wait('document.querySelector(".plan-schedule-editor").open');
  assert.ok(await evaluate('(()=>{const r=document.querySelector(".plan-schedule-editor").getBoundingClientRect();return r.left>=0&&r.right<=innerWidth&&r.bottom<=innerHeight})()'),'Schedule dialog fits '+width);
  const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(output,'schedule-entry-'+width+'.png'),Buffer.from(shot.result.data,'base64'));
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await wait('!document.querySelector(".plan-schedule-editor").open');
  assert.equal(await evaluate('document.querySelector(".plan-prepare-editor").open'),true);
 }
 if(process.env.PLAN_VERIFY_PRINT==='1'){
  await send('Page.navigate',{url:'http://127.0.0.1:9386/print'});await wait('document.title === "Audit Plan Preparation Draft" && document.readyState === "complete"');
  assert.ok(await evaluate('document.body.innerText.includes("10.01.21") && document.body.innerText.includes("Synthetic Joint Office") && document.body.innerText.includes("end not specified")'));
  assert.ok(await evaluate('[...document.styleSheets[0].cssRules].some(rule=>rule.cssText.includes("@bottom-right") && rule.cssText.includes("counter(page)"))'),'Print engine parses page margin counters');
  const pdf=await send('Page.printToPDF',{printBackground:true,preferCSSPageSize:true});assert.ok(pdf.result?.data);
  const bytes=Buffer.from(pdf.result.data,'base64');fs.writeFileSync(path.join(output,'v67-readable-draft.pdf'),bytes);
  const pages=(bytes.toString('latin1').match(/\/Type \/Page\b/g)||[]).length;assert.ok(pages>0);console.log('Readable draft PDF generated: '+pages+' pages; page-counter CSS parsed. Visual footer verification remains manual.');
 }
 assert.deepEqual(errors,[]);console.log('V66 rendered synthetic browser checks passed at '+widths.join('/')+' px; '+(widths.length*6)+' screenshots. HTTP behavior mocked.');
}catch(e){console.error(e);process.exitCode=1}finally{clearTimeout(timer);ws?.close();browser?.kill();server.close()}
})();
