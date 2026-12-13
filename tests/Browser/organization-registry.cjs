const {spawn, execFileSync} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {pathToFileURL} = require('node:url');
const root = path.resolve(__dirname, '../..');
const directory = path.join(root, 'storage/framework/testing/super-admin-browser');
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
(async () => {
    execFileSync('php', ['tests/Fixtures/super-admin-dashboard.php'], {cwd:root,windowsHide:true,env:{...process.env,CT_BROWSER_VIEWS:'organizations'}});
    const browser = spawn(process.env.EDGE_BINARY || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
        ['--headless','--disable-gpu','--allow-file-access-from-files','--remote-debugging-port=9363',`--user-data-dir=${path.join(directory,'registry-edge-profile')}`,'about:blank'], {windowsHide:true,stdio:'ignore'});
    let ws;
    const watchdog = setTimeout(() => { ws?.close(); browser.kill(); process.exitCode=1; }, 120000);
    try {
        let tabs;
        for(let i=0;i<60;i++){try{tabs=await(await fetch('http://127.0.0.1:9363/json')).json();break;}catch{await delay(200);}}
        assert.ok(tabs,'Browser starts');
        ws = new WebSocket(tabs.find(tab=>tab.type==='page').webSocketDebuggerUrl);
        await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
        let id=0; const pending=new Map(), exceptions=[];
        ws.addEventListener('message',event=>{const message=JSON.parse(event.data);if(message.method==='Runtime.exceptionThrown')exceptions.push(message.params.exceptionDetails.exception?.description);if(pending.has(message.id)){pending.get(message.id)(message);pending.delete(message.id);}});
        const send=(method,params={})=>new Promise(resolve=>{const key=++id;pending.set(key,resolve);ws.send(JSON.stringify({id:key,method,params}));});
        const evaluate=async expression=>{const response=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(response.result.exceptionDetails)throw Error(JSON.stringify(response.result.exceptionDetails));return response.result.result.value;};
        const waitFor=async expression=>{for(let i=0;i<100;i++){if(await evaluate(expression))return;await delay(50);}throw Error('Timed out: '+expression);};
        await send('Page.enable');await send('Runtime.enable');
        await send('Page.addScriptToEvaluateOnNewDocument',{source:`
            window.calls=[];window.failRegistry=false;window.failCreate=false;window.blockImpact=false;window.confirm=()=>true;
            const id=n=>String(n).padStart(24,'0');
            const registry={university:{key:'ustp',name:'Synthetic University'},campuses:[{_id:id(1),campusName:'Synthetic Campus',campusKey:'SYN',isActive:true}],colleges:[{_id:id(2),collegeName:'Synthetic College',collegeCode:'COL',campusId:id(1),isActive:true,pilotEnabled:false}],units:Array.from({length:12},(_,i)=>({_id:id(10+i),departmentName:'Department '+i,departmentCode:'UNIT-'+i,collegeId:id(2),campusId:id(1),unitType:i===11?'college_office':'academic_department',isActive:i!==11}))};
            window.registryFixture=registry;
            window.fetch=()=>Promise.reject(Error('Unexpected live request in fixture'));
            Object.defineProperty(window,'axios',{configurable:true,get(){return this.fixtureAxios},set(client){client.defaults.adapter=async config=>({data:{data:[],meta:{unreadCount:0,total:0}},status:200,statusText:'OK',headers:{},config});this.fixtureAxios=client;}});
            const api=async(path,method='GET',payload)=>{
                calls.push({path,method,payload});
                if(path==='organizations'&&method==='POST'&&window.failCreate)throw Error('Organization code already exists in this campus.');
                if(path==='organizations'){if(window.failRegistry)throw Error('Registry fixture outage');if(method==='POST'){const row={_id:id(90),departmentName:payload.name,departmentCode:payload.code,collegeId:payload.parentId,campusId:id(1),unitType:payload.kind||'organizational_unit',isActive:true};registry.units.push(row);return {data:row};}return structuredClone(registry);}
                if(path.startsWith('users?'))return {data:[{_id:id(3),fullName:'Synthetic Admin',roleId:1,administrativeScopes:[]}],meta:{lastPage:1}};
                if(path.startsWith('organizations/search?')){const level=new URLSearchParams(path.split('?')[1]).get('level');return {data:(level==='campus'?registry.campuses:registry.colleges).map(row=>({id:row._id,name:row.campusName||row.collegeName}))};}
                if(path.endsWith('/impact'))return {data:{affectedAccounts:window.blockImpact?1:0,dependentOrganizations:0}};
                if(path.startsWith('organizations/')&&method==='PATCH'){const [,level,key]=path.split('/');const row=(level==='unit'?registry.units:level==='college'?registry.colleges:registry.campuses).find(row=>row._id===key);if(payload.name)row[level==='unit'?'departmentName':level==='college'?'collegeName':'campusName']=payload.name;if('isActive'in payload)row.isActive=payload.isActive;if('pilotEnabled'in payload)row.pilotEnabled=payload.pilotEnabled;return {data:row};}
                if(path.startsWith('users/')&&method==='PATCH')return payload;
                throw Error('Unhandled fixture API: '+path);
            };
            Object.defineProperty(window,'organizationRegistry',{configurable:true,get(){return this.registryFactory},set(make){this.registryFactory=()=>{const vm=make();vm.api=api;return vm;};}});
        `});
        const vm='Alpine.$data(document.querySelector(".or-registry"))';
        for(const width of [1440,1024,768,390,320]){
            await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<600});
            await send('Page.navigate',{url:pathToFileURL(path.join(directory,'organizations.html')).href});
            await waitFor('window.Alpine && document.querySelector(".or-registry")?._x_dataStack?.length');
            await waitFor(`${vm}.loading===false`);
            assert.equal(await evaluate(`${vm}.filteredRows().length`),14);
            assert.equal(await evaluate('document.querySelectorAll(".or-table tbody tr").length'),5);
            await evaluate('document.querySelector(".or-table tbody .or-menu-trigger").click()');
            await waitFor('document.querySelector("[x-ref=organizationMenu]").matches(":popover-open")');
            assert.equal(await evaluate('document.activeElement.textContent.trim()'), 'View organization details');
            await evaluate(`document.activeElement.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))`);
            await waitFor('!document.querySelector("[x-ref=organizationMenu]").matches(":popover-open")');
            assert.equal(await evaluate('document.activeElement.classList.contains("or-menu-trigger")'), true, 'Escape returns focus to the action button');
            await evaluate('document.querySelector(".or-table tbody .or-menu-trigger").click()');
            await waitFor('document.querySelector("[x-ref=organizationMenu]").matches(":popover-open")');
            await evaluate('document.querySelector("[x-ref=organizationMenu] button").click()');
            await waitFor('document.querySelector("[x-ref=organizationDetails]").open');
            await evaluate('document.querySelector("[x-ref=organizationDetails]").close()');
            assert.equal(await evaluate(`document.querySelector('a[href="/super-admin/departments"]')===null`),true);
            assert.equal(await evaluate(`document.querySelector('a[href="/super-admin/organizations"]').getAttribute('aria-current')`),'page');
            assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true,'No viewport overflow');
            if (width >= 641) {
                await evaluate(`(()=>{const body=document.querySelector('.or-table tbody');for(let i=0;i<20;i++){const row=body.querySelector('tr').cloneNode(true);row.dataset.stickyProbe='';body.append(row)}document.querySelector('#main-content').scrollTop=400})()`);
                await waitFor(`(()=>{const main=document.querySelector('#main-content').getBoundingClientRect();const toolbar=document.querySelector('.or-toolbar').getBoundingClientRect();return Math.abs(toolbar.top-main.top)<=2})()`);
                const sticky = await evaluate(`(()=>{const toolbar=document.querySelector('.or-toolbar').getBoundingClientRect();return [...document.querySelectorAll('.or-table thead th')].map(th=>Math.abs(th.getBoundingClientRect().top-toolbar.bottom))})()`);
                assert.ok(sticky.every(gap=>gap<=2),'Column headings remain below the toolbar: '+JSON.stringify(sticky));
                await evaluate(`document.querySelectorAll('[data-sticky-probe]').forEach(row=>row.remove());document.querySelector('#main-content').scrollTop=0`);
            }
            await evaluate(`${vm}.levelFilter='unit';${vm}.campusFilter='000000000000000000000001';${vm}.statusFilter='inactive'`);
            await waitFor(`${vm}.pageRows().length===1`);
            assert.equal(await evaluate(`${vm}.pageRows()[0].label`),'Department 11');
            await evaluate(`${vm}.statusFilter='';document.querySelector('.or-table th button').click()`);
            assert.equal(await evaluate(`${vm}.pageRows()[0].code`),'UNIT-0');
            await evaluate(`${vm}.page=3`);await waitFor(`${vm}.pageRows().length===2`);
            await evaluate(`${vm}.search='UNIT-10'`);await waitFor(`${vm}.page===1&&${vm}.pageRows().length===1`);
            await evaluate(`${vm}.resetFilters();${vm}.openDetails(${vm}.rows().find(row=>row.level==='unit'))`);
            await waitFor('document.querySelector("[x-ref=organizationDetails]").open');
            assert.equal(await evaluate('document.querySelector("[x-ref=organizationDetails]").scrollWidth<=document.querySelector("[x-ref=organizationDetails]").clientWidth'),true);
            await evaluate('document.querySelector("[x-ref=organizationDetails]").close()');
            await evaluate(`${vm}.openCreate()`);await waitFor('document.querySelector("[x-ref=organizationEditor]").open');
            await evaluate(`${vm}.form.name='Registered Department';${vm}.form.code='NEW';${vm}.form.kind='academic_department';${vm}.searchParents()`);
            await evaluate(`${vm}.chooseParent(${vm}.parentResults[0])`);
            assert.equal(await evaluate('document.querySelector("[x-ref=organizationEditor]").getBoundingClientRect().width<=innerWidth'),true);
            assert.equal(await evaluate('[...document.querySelectorAll(".or-field-label")].every(label=>label.getBoundingClientRect().height<28&&Math.abs(label.getBoundingClientRect().bottom-label.querySelector(".or-required").getBoundingClientRect().bottom)<3)'),true,'Required asterisks share a single label line');
            const formShot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});fs.writeFileSync(path.join(directory,'registry-create-'+width+'.png'),Buffer.from(formShot.result.data,'base64'));
            await evaluate(`window.failCreate=true;${vm}.create()`);
            await waitFor('document.querySelector("dialog[open] .page-notification.is-error")?.matches(":popover-open")');
            assert.equal(await evaluate('document.querySelector("[x-ref=organizationEditor]").open'),true,'Failed creation keeps the editor open');
            assert.equal(await evaluate(`${vm}.form.name`),'Registered Department','Failed creation preserves the form');
            assert.equal(await evaluate('registryFixture.units.length'),12,'Failed creation inserts no fixture record');
            assert.equal(await evaluate('document.querySelectorAll(".page-notification.is-success").length'),0,'Failed creation never reports success');
            assert.equal(await evaluate('[...document.querySelectorAll(".or-error, .or-notice")].every(source=>source.getClientRects().length===0)'),true,'Errors and notices never leave inline residual banners');
            await evaluate('window.failCreate=false;document.querySelector(".page-notification.is-error .page-notification-close").click()');
            await evaluate(`${vm}.create()`);await waitFor('!document.querySelector("[x-ref=organizationEditor]").open');
            assert.equal(await evaluate('[...document.querySelectorAll("body > .page-notification.is-success")].some(popup=>popup.textContent.includes("Saved.")&&popup.matches(":popover-open"))'),true,'Saved appears in the shared popup after the dialog closes');
            assert.equal(await evaluate('document.querySelector(".or-notice").getClientRects().length'),0,'No inline notice adds space below the KPI cards');
            assert.equal(await evaluate(`${vm}.rows().find(row=>row.code==='NEW').label`),'Registered Department');
            await evaluate(`${vm}.openEdit(${vm}.rows().find(row=>row.code==='NEW'));${vm}.editName='Renamed Department';${vm}.saveName()`);
            await waitFor('!document.querySelector("[x-ref=organizationRename]").open');
            assert.equal(await evaluate('[...document.querySelectorAll("body > .page-notification.is-success")].some(popup=>popup.matches(":popover-open"))'),true,'Edit success remains visible outside the closed dialog');
            const updates=await evaluate('calls.filter(call=>call.method==="PATCH"&&call.payload?.name)');assert.deepEqual(updates.at(-1).payload,{name:'Renamed Department'});
            await evaluate(`window.blockImpact=true;${vm}.update(${vm}.rows().find(row=>row.code==='NEW'),{isActive:false})`);
            assert.match(await evaluate(`${vm}.message`),/Resolve dependencies/);
            assert.equal(await evaluate(`${vm}.rows().find(row=>row.code==='NEW').isActive`),true);
            await evaluate(`window.blockImpact=false;${vm}.update(${vm}.rows().find(row=>row.code==='NEW'),{isActive:false})`);
            assert.equal(await evaluate(`${vm}.rows().find(row=>row.code==='NEW').isActive`),false);
            await evaluate(`${vm}.update(${vm}.rows().find(row=>row.code==='NEW'),{isActive:true})`);
            await evaluate(`document.querySelector('.or-scope').open=true;${vm}.selectedUser='000000000000000000000003';${vm}.selectUser();${vm}.selectedScopes=['unit:000000000000000000000090'];${vm}.saveScopes()`);
            assert.deepEqual(await evaluate('calls.findLast(call=>call.path.includes("organizational-scopes")).payload'),{administrativeScopes:[{level:'unit',organizationId:'000000000000000000000090'}]});
            await evaluate(`document.querySelector('.or-scope').open=false;window.failRegistry=true;${vm}.load()`);
            await waitFor(`${vm}.loadError.length>0`);
            await waitFor('document.querySelector(".page-notification.is-error .page-notification-actions button")');
            await evaluate('window.failRegistry=false;document.querySelector(".page-notification.is-error .page-notification-actions button").click()');
            await waitFor(`${vm}.loading===false&&!${vm}.loadError`);
            await evaluate(`${vm}.openEdit(${vm}.rows().find(row=>row.code==='NEW'));${vm}.editName='Saved before refresh outage';window.failRegistry=true;${vm}.saveName()`);
            await waitFor(`${vm}.loadError.includes('change was saved')`);
            assert.equal(await evaluate('document.querySelector("[x-ref=organizationRename]").open'),false,'A saved edit stays closed when the refresh fails');
            assert.equal(await evaluate(`${vm}.error`),'','Refresh outage does not become a write failure');
            assert.equal(await evaluate('registryFixture.units.find(row=>row.departmentCode==="NEW").departmentName'),'Saved before refresh outage');
            assert.equal(await evaluate('[...document.querySelectorAll(".or-error, .or-notice")].every(source=>source.getClientRects().length===0)'),true,'No residual banner after refresh failure');
            await evaluate(`window.failRegistry=false;${vm}.load()`);
            await waitFor(`${vm}.loading===false&&!${vm}.loadError`);
            await evaluate('window.scrollTo(0,0)');
            const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});fs.writeFileSync(path.join(directory,'registry-'+width+'.png'),Buffer.from(shot.result.data,'base64'));
            console.log('PASS '+width+'px: registry navigation, department filters, sorting, pagination, create/edit, dependency protection, scopes, retry');
        }
        assert.deepEqual(exceptions,[],'No browser runtime exceptions');
        await send('Browser.close');
    } finally {clearTimeout(watchdog);ws?.close();browser.kill();}
})().catch(error=>{console.error(error);process.exitCode=1;});
