// Actual built application, production Blade, intercepted synthetic data. No institutional UAT is implied.
const {spawn,execFileSync}=require('node:child_process');
const fs=require('node:fs'),path=require('node:path'),http=require('node:http'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..'),dir=path.join(root,'storage/framework/testing/clusters-v74-20261204');
const output=process.env.IQA_BROWSER_OUTPUT || path.join(dir,'browser');fs.mkdirSync(output,{recursive:true});
execFileSync('php',['tests/Fixtures/iqa-clusters.php'],{cwd:root,windowsHide:true});
const manifest=JSON.parse(fs.readFileSync(path.join(root,'public/build/manifest.json'),'utf8'));
const app=manifest['resources/js/app.js'].file,css=manifest['resources/css/app.css'].file;
const context=JSON.parse(fs.readFileSync(path.join(root,'storage/framework/testing/audit-plan-v66/context.json'),'utf8'));
const governance=process.env.IQA_BROWSER_GOVERNANCE === '1';
const fixtures=()=>{
    const id=n=>'f740'+String(n).padStart(20,'0');
    const clusters=[{_id:id(1),code:'SYN-ALPHA',name:'Synthetic Alpha',isActive:true},{_id:id(2),code:'SYN-BETA',name:'Synthetic Beta',isActive:true}];
    const registry={university:{key:'synthetic-university',name:'Synthetic University'},clusters,
        campuses:[{_id:id(3),campusName:'Synthetic Campus',campusKey:'SYN',isActive:true}],colleges:[{_id:id(4),collegeName:'Synthetic College',collegeCode:'SYN-COL',campusId:id(3),isActive:true,pilotEnabled:true}],
        units:[{_id:id(5),departmentName:'Synthetic Office',departmentCode:'SYN-U',collegeId:id(4),campusId:id(3),unitType:'office',isActive:true,ownershipVerified:true}]};
    const account={_id:id(6),fullName:'Synthetic Auditor',email:'synthetic@example.invalid',roleId:2,isActive:true,departmentId:id(5),departmentName:'Synthetic Home',assignedDepartmentIds:[],administrativeScopes:[]};
    const options={university:registry.university,clusters:clusters.map(c=>({id:c._id,name:c.name})),campuses:[{_id:id(3),name:'Synthetic Campus'}],colleges:[{_id:id(4),name:'Synthetic College',campusId:id(3)}],
        departments:[{_id:id(5),name:'Synthetic Office',code:'SYN-U',unitType:'office',active:true,verified:true,auditEligible:true,campusId:id(3),collegeId:id(4)}],responsibilities:[]};
    return {id,registry,account,options};
};
const transport=`(()=>{
 const governance=${governance};const make=${fixtures.toString()},f=make();f.registry.governanceEnforced=governance;f.options.governanceEnforced=governance;window.f=f;window.calls=[];window.metadata=[];window.teamScenario='valid';window.confirm=()=>true;window.failMetadata=false;window.failDetails=false;
 window.fetch=()=>Promise.reject(Error('Unexpected live fixture request'));
 const plans=${JSON.stringify(context)};plans.iqaRegistryVersion=1;
 // Build the directory explicitly: saved diagnostic contexts may contain no current coverage.
 const header=plans.plans[0].plan.header;
 plans.units=header.unitIds.map((id,i)=>({id,name:'Synthetic covered unit '+i,campusId:header.campusId,collegeId:null}));
 plans.campuses=[{id:header.campusId,name:'Synthetic campus'}];plans.organizationGroups=[];
 plans.auditors=[80,81].map(n=>({id:f.id(n),name:'Synthetic auditor '+n,unitIds:plans.units.map(u=>u.id)}));
 const relation={id:f.id(20),clusterId:f.id(1),clusterName:'Synthetic Alpha',verificationStatus:'verified',effectiveDate:'2020-01-01',expirationDate:null};
 const api=async(url,method='GET',payload,params={})=>{
  calls.push({url,method,payload,params});
  if(url==='/api/v1/audit-plans')return structuredClone(plans);
  if(url==='/api/v1/audit-plans/team-options'){
    if(window.teamScenario==='denied')throw {response:{status:403,data:{message:'Synthetic scope denied'}}};
    const units=params.unitIds || [],people=plans.auditors.filter((p,i)=>window.teamScenario!=='stale' || i>0).map(p=>({...p,unitIds:[...units],detail:'Synthetic Alpha · Synthetic home affiliation',designations:[]}));
    return {auditors:people,preparerUnitIds:units,unitContexts:Object.fromEntries(units.map(id=>[id,{recorded:relation,authorization:relation,governed:true,governanceEnforced:governance}])),campusContext:{recorded:relation,authorization:relation,governed:true,governanceEnforced:governance},iqaContext:{unitMemberships:Object.fromEntries(units.map(id=>[id,relation])),designations:{}}};
  }
  if(url.startsWith('/api/v1/users?'))return {data:[],meta:{lastPage:1}};
  if(url==='/api/v1/users')return {data:[f.account],summary:{total:1,active:1,auditors:1,auditees:0},meta:{total:1,currentPage:1,lastPage:1,perPage:10},options:f.options};
  if(url==='/api/v1/users/options')return {options:f.options};
  if(url==='/api/v1/users/'+f.account._id){if(window.failDetails)throw Error('Synthetic details refresh failure');return {data:{...f.account,homeAffiliation:'Synthetic Home',iqaDesignations:structuredClone(metadata),scope:{primaryRole:'Auditor',active:true},activity:[]}};}
  if(url==='/api/v1/designation-references'&&method==='POST'){
    if(window.failMetadata)throw {response:{status:422,data:{message:'Synthetic metadata rejection'}}};
    metadata.push({...payload,_id:f.id(30+metadata.length),verificationStatus:'unverified',clusterName:f.registry.clusters.find(c=>c._id===payload.clusterId).name});return {id:metadata.at(-1)._id,verificationStatus:'unverified'};
  }
  if(url==='/api/v1/organizations'&&method==='GET')return structuredClone(f.registry);
  if(url.endsWith('/impact'))return {data:{affectedAccounts:1,dependentOrganizations:1,reviewToken:'synthetic-current-impact'}};
  if(url.startsWith('/api/v1/organizations/')&&method==='PATCH'){
    const row=f.registry.campuses.find(c=>url.endsWith(c._id));
    if(row&&'clusterId'in payload){if(governance&&!payload.membershipReviewToken){const error=Error('Review relationship change');error.membershipImpact={affectedAccounts:1,dependentOrganizations:1,reviewToken:'synthetic-current-impact'};throw error;}const m={...relation,id:f.id(40),clusterId:payload.clusterId,clusterName:f.registry.clusters.find(c=>c._id===payload.clusterId)?.name || null,verificationStatus:'unverified',sourceReference:payload.sourceReference,effectiveDate:payload.effectiveDate || null,recordedAt:'2026-12-04T08:00:00+08:00'};row.iqaCluster={recorded:m,authorization:null,history:[m,...(row.iqaCluster?.history || [])]};}if(row&&payload.name){row.campusName=payload.name;}
    return {data:row};
  }
  if(url==='/api/v1/organizations'&&method==='POST'){
    if(payload.level==='campus'){const m={id:f.id(70),clusterId:payload.clusterId,clusterName:'Synthetic Alpha',verificationStatus:'unverified',effectiveDate:null,recordedAt:'2026-12-04T08:00:00+08:00'};f.registry.campuses.push({_id:f.id(71),campusName:payload.name,campusKey:payload.code,isActive:true,iqaCluster:{recorded:m,history:[m]}});}if(payload.level==='unit')f.registry.units.push({_id:f.id(50),departmentName:payload.name,departmentCode:payload.code,unitType:payload.kind,campusId:null,collegeId:null,isActive:true});return {data:{}};
  }
  return {data:[],meta:{total:0,unreadCount:0}};
 };
 Object.defineProperty(window,'axios',{configurable:true,get(){return this.fixtureAxios},set(client){client.defaults.adapter=async config=>{let payload=config.data;if(typeof payload==='string')payload=JSON.parse(payload);const data=await api(config.url,config.method.toUpperCase(),payload,config.params || {});return {data,status:200,statusText:'OK',headers:{},config};};this.fixtureAxios=client;}});
 Object.defineProperty(window,'organizationRegistry',{configurable:true,get(){return this.registryFactory},set(make){this.registryFactory=()=>{const vm=make();vm.api=(p,m,b)=>api('/api/v1/'+p,m || 'GET',b).then(r=>r);return vm;};}});
})();`;
const server=http.createServer((req,res)=>{
    res.setHeader('Cache-Control','no-store');const url=new URL(req.url,'http://localhost');
    if(['/registry','/users','/plans'].includes(url.pathname)) {
        const page=url.pathname.slice(1),body=fs.readFileSync(path.join(dir,page+'.html'),'utf8');
        res.setHeader('Content-Type','text/html; charset=utf-8');res.end(`<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="fixture"><script src="/js/appearance.js"></script>${['/build/'+css,'/css/fonts.css','/css/admin-portal.css','/css/admin-ui.css','/css/user-management.css','/css/organization-registry.css','/css/audit-plans.css','/css/appearance.css','/css/page-notices.css'].map(h=>'<link rel="stylesheet" href="'+h+'">').join('')}<style>body{margin:0;padding:16px}*{box-sizing:border-box}[x-cloak]{display:none!important}</style><script>${transport}</script>${page==='registry'?'<script src="/js/organization-registry.js"></script>':''}<script type="module" src="/build/${app}"></script></head><body data-portal-role="${page==='plans'?1:0}"><nav aria-label="Appearance"><button data-appearance="light">Light</button><button data-appearance="dark">Dark</button><button data-appearance="system">System</button></nav><main>${body}</main></body></html>`);return;
    }
    const file=path.resolve(root,'public','.'+url.pathname);if(!file.startsWith(path.join(root,'public')+path.sep)||!fs.existsSync(file)){res.writeHead(404);res.end();return;}
    res.setHeader('Content-Type',file.endsWith('.js')?'text/javascript':file.endsWith('.woff2')?'font/woff2':'text/css');res.end(fs.readFileSync(file));
});
const delay=ms=>new Promise(r=>setTimeout(r,ms));
(async()=>{let browser,ws;const timer=setTimeout(()=>{browser?.kill();server.close();process.exit(1)},600000);
try {
    await new Promise(r=>server.listen(9394,'127.0.0.1',r));
    browser=process.env.IQA_BROWSER_EXTERNAL ? null : spawn(process.env.EDGE_BINARY || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless','--disable-gpu','--no-first-run','--disable-background-networking','--remote-debugging-port=9395','--user-data-dir='+path.join(output,'edge'),'about:blank'],{windowsHide:true,stdio:'ignore'});
    let tabs;for(let i=0;i<200;i++){try{tabs=await(await fetch('http://127.0.0.1:9395/json',{signal:AbortSignal.timeout(1000)})).json();break}catch{await delay(200)}}assert.ok(tabs,"Headless Edge debugging startup (40 second bound)");
    ws=new WebSocket(tabs.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise(r=>ws.addEventListener('open',r,{once:true}));
    let seq=0;const pending=new Map(),exceptions=[],reports=[];let activeCase;
    ws.addEventListener('message',e=>{const m=JSON.parse(e.data);if(pending.has(m.id)){pending.get(m.id)(m);pending.delete(m.id)}if(m.method==='Runtime.exceptionThrown')exceptions.push(m.params.exceptionDetails.exception?.description || m.params.exceptionDetails.text)});
    const send=(method,params={})=>new Promise(r=>{const id=++seq;pending.set(id,r);ws.send(JSON.stringify({id,method,params}))});
    const evaluate=async expression=>{const m=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(m.result.exceptionDetails)throw Error(m.result.exceptionDetails.exception?.description || m.result.exceptionDetails.text);return m.result.result.value};
    const wait=async expression=>{for(let i=0;i<100;i++){if(await evaluate(expression))return;await delay(50)}throw Error('Timeout: '+expression)};
    const contrastFunction=()=>{
        const canvas=document.createElement('canvas');canvas.width=canvas.height=1;const ctx=canvas.getContext('2d',{willReadFrequently:true});
        const rgba=color=>{ctx.clearRect(0,0,1,1);ctx.fillStyle=color;ctx.fillRect(0,0,1,1);return [...ctx.getImageData(0,0,1,1).data]};
        const background=el=>{for(let p=el;p;p=p.parentElement){const c=rgba(getComputedStyle(p).backgroundColor);if(c[3]===255)return c;}return [255,255,255,255]};
        const lum=c=>c.slice(0,3).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);
        const ratio=(a,b)=>(Math.max(lum(a),lum(b))+.05)/(Math.min(lum(a),lum(b))+.05);
        window.measureIqa=scope=>{
            const text=[...scope.querySelectorAll('label,p,span,small,strong,legend,button,dd,dt,h3')].filter(e=>e.getClientRects().length && e.innerText.trim() && !e.disabled)
                .map(e=>({text:e.innerText.trim().slice(0,90),ratio:ratio(rgba(getComputedStyle(e).color),background(e))}));
            const inputs=[...scope.querySelectorAll('.plan-selector input')].filter(e=>e.getClientRects().length&&!e.disabled)
                .map(e=>({field:e.dataset.planField,height:e.getBoundingClientRect().height,ratio:ratio(rgba(getComputedStyle(e).borderTopColor),background(e))}));
            return {textFailures:text.filter(x=>x.ratio<4.5),borderFailures:inputs.filter(x=>x.ratio<3 || x.height<44),minimumText:text.length?Math.min(...text.map(x=>x.ratio)):null,minimumBorder:inputs.length?Math.min(...inputs.map(x=>x.ratio)):null};
        };
    };
    const choose=async(field,id)=>{
        // Selecting a team member can start revalidation; capture the identity before
        // reactive options temporarily become unavailable.
        id=JSON.stringify(await evaluate(id));
        const query=`[...document.querySelectorAll('[data-plan-selector="${field}"]')].find(e=>e.getClientRects().length)`;
        await wait(`!!(${query})`);await evaluate(`window.picker=Alpine.$data(${query});picker.$refs.input.scrollIntoView({block:'nearest'});picker.$refs.input.focus();picker.$refs.input.click()`);
        await wait('picker.open && picker.$refs.results.matches(":popover-open")');
        assert.ok(await evaluate('(()=>{const r=picker.$refs.results.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth&&r.top>=0&&r.bottom<=innerHeight&&[...picker.$refs.results.querySelectorAll("[role=option]")].every(e=>e.getBoundingClientRect().height>=44)})()'),'Unclipped results and 44px targets');
        await wait(`!!picker.$refs.results.querySelector('[id="'+picker.optionId(${id})+'"]')`);
        const openColors=await evaluate('measureIqa(picker.$el)');assert.deepEqual(openColors.textFailures,[],field+' results text contrast');assert.deepEqual(openColors.borderFailures,[],field+' open control contrast');
        reports.push({...activeCase,field,stage:'results',colors:openColors});
        await evaluate(`picker.$refs.results.querySelector('[id="'+picker.optionId(${id})+'"]')?.click()`);
        await wait(`picker.ids.includes(${id})`);
        const colors=await evaluate('measureIqa(picker.$el)');
        if(colors.textFailures.length || colors.borderFailures.length) console.log('Dialog contrast details: '+JSON.stringify(await evaluate('measureIqa(document.querySelector("dialog[open]"))')));
        assert.deepEqual(colors.textFailures,[],field+' text contrast');assert.deepEqual(colors.borderFailures,[],field+' control contrast and height');
        reports.push({...activeCase,field,stage:'selected',colors});
    };
    await send('Page.enable');await send('Runtime.enable');
    const widths=process.env.IQA_BROWSER_WIDTHS?.split(',').map(Number) || [1440,1024,768,390,320];
    for(const width of widths)for(const mode of ['light','dark','system'])for(const page of (process.env.IQA_BROWSER_PAGES?.split(',') || ['registry','users','plans'])) {
        activeCase={width,mode,page};
        await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<600});
        await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'}]});
        await send('Page.navigate',{url:'http://127.0.0.1:9394/'+page+'?width='+width+'&mode='+mode});
        await wait('document.readyState==="complete" && !!window.Alpine');await evaluate(`document.querySelector('[data-appearance="${mode}"]').click()`);
        await evaluate('('+contrastFunction.toString()+')()');
        await wait(`document.documentElement.dataset.theme==='${mode==='light'?'light':'dark'}'`);
        if(page==='registry') {
            await wait('document.querySelector(".or-registry")?._x_dataStack?.length && !Alpine.$data(document.querySelector(".or-registry")).loading');
            await evaluate('window.vm=Alpine.$data(document.querySelector(".or-registry"));vm.levelFilter="campus";vm.openCreate();vm.form.name="Initial campus";vm.form.code="INITIAL"');
            await choose('registryCluster','f.id(1)');
            if(governance) assert.equal(await evaluate('vm.$refs.organizationEditor.querySelector(".or-membership-advanced").open'),false);
            else assert.equal(await evaluate('vm.$refs.organizationEditor.querySelector(".or-membership-advanced")'),null,'Governance form omitted');
            assert.equal(await evaluate('vm.$refs.organizationEditor.querySelector("form").reportValidity()'),true,'Initial assignment needs no source date or justification');
            assert.equal(await evaluate('vm.$refs.organizationEditor.querySelectorAll(".or-membership-fields input[type=checkbox]").length'),0,'No manual version checkbox');
            await evaluate('vm.create()');await wait('!vm.busy && !vm.$refs.organizationEditor.open');
            assert.equal(await evaluate('calls.findLast(c=>c.method==="POST").payload.effectiveDate'),governance?'':undefined);
            await evaluate('vm.openEdit(vm.rows().find(r=>r.code==="INITIAL"));vm.editName="Renamed campus";vm.saveName()');await wait('!vm.busy && !vm.$refs.organizationRename.open');
            assert.deepEqual(await evaluate('calls.findLast(c=>c.method==="PATCH").payload'),{name:'Renamed campus'},'Name-only edit contains no relationship fields');
            await evaluate('vm.openEdit(vm.rows().find(r=>r.code==="INITIAL"))');
            await choose('registryCluster','f.id(2)');
            await choose('registryCluster','f.id(1)');
            assert.equal(await evaluate('vm.membershipChanged'),false,'Changing selection back is a no-op');
            await choose('registryCluster','f.id(2)');
            if(governance) {
            await evaluate('vm.$refs.organizationRename.querySelector(".or-membership-advanced summary").click()');
            assert.equal(await evaluate('vm.$refs.organizationRename.querySelector(".or-membership-advanced").open'),true);
            await evaluate('vm.$refs.organizationRename.querySelector(".or-membership-advanced summary").click()');
            await evaluate('vm.saveName()');await wait('vm.membershipNeedsConfirmation && !vm.busy');
            await wait('document.activeElement===vm.$refs.membershipJustification');
            assert.equal(await evaluate('vm.$refs.organizationRename.querySelector("form").checkValidity()'),false,'Consequential change requires justification');
            await evaluate('vm.membership.justification="Synthetic institution relationship review."');
            const reviewColors=await evaluate('measureIqa(vm.$refs.organizationRename)');assert.deepEqual(reviewColors.textFailures,[]);
            const reviewShot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(output,`review-${mode}-${width}.png`),Buffer.from(reviewShot.result.data,'base64'));
            assert.equal(await evaluate('vm.$refs.organizationRename.querySelector("form").reportValidity()'),true);
            await evaluate('vm.saveName()');await wait('!vm.busy && !vm.$refs.organizationRename.open');
            } else {
                await evaluate('vm.saveName()');await wait('!vm.busy && !vm.$refs.organizationRename.open');
                assert.equal(await evaluate('vm.membershipNeedsConfirmation'),false);
                assert.deepEqual(await evaluate('Object.keys(calls.findLast(c=>c.method==="PATCH").payload).sort()'),['clusterId','name']);
            }
            assert.equal(await evaluate('calls.filter(c=>c.method==="PATCH").at(-1).payload.clusterId'),await evaluate('f.id(2)'));
            await evaluate('vm.clusterFilter=f.id(2);vm.openDetails(vm.rows().find(r=>r.code==="INITIAL"))');
            await wait('vm.$refs.organizationDetails.open');assert.match(await evaluate('vm.$refs.organizationDetails.innerText'),governance?/Synthetic Beta.*unverified.*Institutional effective date: Not recorded.*Recorded:/s:/Synthetic Beta.*Recorded:/s);
            assert.ok(await evaluate('(()=>{const r=vm.$refs.organizationDetails.querySelector("footer").getBoundingClientRect();return r.top>=0 && r.bottom<=innerHeight})()'),'Details footer stays reachable with membership history');
            await evaluate('vm.$refs.organizationDetails.querySelector(".um-dialog-body").scrollTop=10000');
            assert.ok(await evaluate('(()=>{const body=vm.$refs.organizationDetails.querySelector(".um-dialog-body"),last=body.querySelector(".or-membership-history li:last-child").getBoundingClientRect();return last.bottom<=body.getBoundingClientRect().bottom+1})()'),'All membership history can be scrolled into view');

        } else if(page==='users') {
            await wait('document.querySelector("[x-data^=resourcePage]")?._x_dataStack?.length && !Alpine.$data(document.querySelector("[x-data^=resourcePage]")).loading');
            await evaluate('window.vm=Alpine.$data(document.querySelector("[x-data^=resourcePage]"));vm.viewUser(f.account)');await wait('!!vm.details && !vm.detailLoading');
            if(governance) {
            await evaluate('document.querySelector(".um-iqa-designations button").click()');
            await choose('designationCluster','f.id(1)');await choose('designationCoverage','f.id(5)');
            assert.equal(await evaluate('picker.query'),'','Multiple selection clears search');
            await choose('designationIssuer','"university:synthetic-university"');await choose('designationExceptions','f.id(2)');
            await evaluate('Object.assign(vm.designationForm,{crossClusterReference:"Synthetic explicit exception assertion",referenceNumber:"SYN-74",title:"Synthetic designation metadata",documentId:f.id(60),revisionId:f.id(61),effectiveDate:"2026-01-01"})');
            await evaluate('new Promise(resolve=>vm.$nextTick(resolve))');
            assert.equal(await evaluate('document.querySelector(".um-designation-form").reportValidity()'),true, JSON.stringify(await evaluate('[...document.querySelectorAll(".um-designation-form input:invalid")].map(i=>({value:i.value,message:i.validationMessage,field:i.dataset.planField,label:i.closest("label")?.textContent}))')));
            await evaluate('vm.recordDesignation()');await wait('!vm.designationSaving && !vm.designationForm');
            assert.equal(await evaluate('metadata[0].clusterId'),await evaluate('f.id(1)'));assert.equal(await evaluate('metadata[0].verificationStatus'),'unverified');
            assert.deepEqual(await evaluate('metadata[0].authorizedScopes'),[{level:'unit',organizationId:await evaluate('f.id(5)')}]);
            assert.match(await evaluate('document.querySelector(".um-iqa-designations").innerText'),/unverified/);
            } else {
                assert.equal(await evaluate('document.querySelector(".um-iqa-designations")'),null,'Designation forms deferred');
                assert.equal(await evaluate('calls.filter(c=>c.url==="/api/v1/designation-references").length'),0);
            }
        } else {
            await wait('document.querySelector(".plan-page")?._x_dataStack?.length && !Alpine.$data(document.querySelector(".plan-page")).loading');
            await evaluate('window.vm=Alpine.$data(document.querySelector(".plan-page"));vm.edit({...vm.data.plans[0],canEdit:true,plan:{...vm.data.plans[0].plan,status:"draft"}})');
            await wait('!vm.teamOptionsLoading && !!vm.teamOptionsResult');await evaluate('vm.goStep(3)');
            assert.match(await evaluate('document.querySelector(".plan-preparer").innerText'),/Synthetic Alpha/);
            assert.equal(await evaluate('vm.campusClusterLabel'),governance?'Synthetic Alpha · verified':'Synthetic Alpha','Cluster label respects governance setting');
            if(width<=390) await send('Emulation.setDeviceMetricsOverride',{width,height:480,deviceScaleFactor:1,mobile:true});
            await wait('!vm.teamOptionsLoading && vm.teamOptionsResult?.key===vm.teamOptionsKey');
            if(!await evaluate('vm.eligibleTeamOptions.length')) console.log('Team fixture diagnostic: '+await evaluate('JSON.stringify({units:vm.draft.unitIds,key:vm.teamOptionsKey,result:vm.teamOptionsResult,error:vm.teamOptionsError})'));
            const teamField='teamMembers';await choose(teamField,'vm.eligibleTeamOptions[0].id');
            if(width<=390) await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:true});
            assert.ok(await evaluate('picker.selectorOptions.every(p=>p.detail.includes("Synthetic home affiliation"))'));
            await evaluate('picker.dismiss();window.stable=vm.draft.scheduleEntries.filter(e=>e.type==="audit_session").map(e=>({id:e.id,date:e.date,startTime:e.startTime,processArea:e.processArea}));vm.draft.iqaContext={unitMemberships:{old:{id:"old-membership"}},designations:{}};window.teamScenario="stale";vm.refreshTeamOptions()');
            await wait('!vm.teamOptionsLoading');assert.ok(await evaluate('vm.selectionChanges.some(s=>s.includes("IQA Cluster relationship changed"))'));
            assert.deepEqual(await evaluate('vm.draft.scheduleEntries.filter(e=>e.type==="audit_session").map(e=>({id:e.id,date:e.date,startTime:e.startTime,processArea:e.processArea}))'),await evaluate('stable'));
            assert.ok(await evaluate('vm.draft.scheduleEntries.filter(e=>e.type==="audit_session").every(e=>e.auditorIds.every(id=>vm.scheduledAuditorOptions(e.unitId).some(p=>p.id===id)))'));
        }
        await evaluate('document.querySelectorAll(".page-notification-close").forEach(button=>button.click())');
        const colors=await evaluate('measureIqa(document.querySelector("dialog[open]"))');
        assert.deepEqual(colors.textFailures,[],page+'/'+width+'/'+mode+' visible dialog text contrast');assert.deepEqual(colors.borderFailures,[],page+'/'+width+'/'+mode+' visible selector borders');
        const geometry=await evaluate('({viewport:innerWidth,pageWidth:document.documentElement.scrollWidth,dialog:[...document.querySelectorAll("dialog[open]")].map(d=>({width:d.getBoundingClientRect().width,scroll:d.scrollWidth,client:d.clientWidth}))})');
        assert.ok(geometry.pageWidth<=width,`${page}/${width}/${mode} page reflow`);assert.ok(geometry.dialog.every(d=>d.width<=width && d.scroll<=d.client),`${page}/${width}/${mode} dialog reflow`);
        reports.push({page,width,mode,geometry,colors});
        const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(output,`${page}-${mode}-${width}.png`),Buffer.from(shot.result.data,'base64'));
        console.log(`PASS ${page}: ${width} / ${mode}`);
    }
    assert.deepEqual(exceptions,[]);fs.writeFileSync(path.join(output,'results.json'),JSON.stringify({reports,exceptions},null,2));console.log('PASS requested IQA browser matrix: '+(process.env.IQA_BROWSER_PAGES || 'registry,users,plans'));
} catch(error){console.error(error.stack);process.exitCode=1;}
finally {clearTimeout(timer);if(ws?.readyState===WebSocket.OPEN){ws.send(JSON.stringify({id:999999,method:'Browser.close'}));ws.close()}browser?.kill();await new Promise(r=>server.close(r));}
})();
