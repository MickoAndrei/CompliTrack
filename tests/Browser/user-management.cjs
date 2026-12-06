const {spawn, execFileSync} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {pathToFileURL} = require('node:url');
const root = path.resolve(__dirname, '../..');
const directory = path.join(root, 'storage/framework/testing/super-admin-browser');
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
(async () => {
    execFileSync('php', ['tests/Fixtures/super-admin-dashboard.php'], {cwd:root, windowsHide:true});
    const browser = spawn(process.env.EDGE_BINARY || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
        ['--headless','--disable-gpu','--allow-file-access-from-files','--remote-debugging-port=9355',`--user-data-dir=${path.join(directory,'users-edge-profile')}`,'about:blank'], {windowsHide:true, stdio:'ignore'});
    let ws;
    const watchdog = setTimeout(()=>{ws?.close(); browser.kill(); process.exitCode=1;},120000);
    try {
        let tabs;
        for(let i=0;i<60;i++){try{tabs=await(await fetch('http://127.0.0.1:9355/json')).json();break;}catch{await delay(200);}}
        assert.ok(tabs);
        ws = new WebSocket(tabs.find(tab=>tab.type==='page').webSocketDebuggerUrl);
        await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
        let sequence=0; const pending=new Map(), exceptions=[];
        ws.addEventListener('message',event=>{const value=JSON.parse(event.data);if(value.method==='Runtime.exceptionThrown')exceptions.push(value.params.exceptionDetails);if(pending.has(value.id)){pending.get(value.id)(value);pending.delete(value.id);}});
        const send=(method,params={})=>new Promise(resolve=>{const id=++sequence;pending.set(id,resolve);ws.send(JSON.stringify({id,method,params}));});
        const evaluate=async expression=>{const response=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(response.result.exceptionDetails)throw Error(JSON.stringify(response.result.exceptionDetails));return response.result.result.value;};
        const waitFor=async expression=>{for(let i=0;i<100;i++){if(await evaluate(expression))return;await delay(50);}throw Error('Timed out: '+expression);};
        await send('Page.enable'); await send('Runtime.enable');
        await send('Page.addScriptToEvaluateOnNewDocument',{source:`
            const id=n=>String(n).padStart(24,'0');
            const names=['Agricultural and Biosystem Engineering','Environmental Engineering','Food Processing and Technology','Hospitality Management','Information Technology'];
            const units=names.map((name,i)=>({_id:id(100+i),name,code:['CET-ABE','CET-ENV','CET-FPT','CET-HM','CET-IT'][i],collegeId:id(200),campusId:id(300),unitType:'academic_department',active:true,verified:true,authorizedCet:true,auditEligible:true}));
            units.push({_id:id(110),name:'Office of the Dean',code:'CET-DEAN',collegeId:id(200),unitType:'college_office',active:true,verified:true,authorizedCet:false});
            const options={clusters:[{id:'cluster_a',name:'Cluster A (Claveria Group)'},{id:'cluster_b',name:'Cluster B (Cagayan de Oro/Main Group)'}],campuses:[{_id:id(300),name:'Claveria'},{_id:id(301),name:'Other Campus'}],departments:units,colleges:[{_id:id(200),name:'College of Engineering and Technology',code:'CET',campusId:id(300)},{_id:id(201),name:'Other College',code:'OTHER',campusId:id(301)}],responsibilities:['department_head','college_dean','college_secretary','cluster_administrator','faculty_staff']};
            window.fixturePicker=label=>[...document.querySelectorAll('[x-ref=userEditor] .um-org-picker')].find(node=>node.querySelector('label > span').textContent.replaceAll('*','').trim()===label);
            window.fixturePickerInput=label=>window.fixturePicker(label).querySelector('input');
            const users=Array.from({length:12},(_,i)=>({_id:id(i+1),fullName:'Test Person '+i,email:'person'+i+'@example.test',userCode:'ATE-'+i,roleId:i%4,isActive:i!==11,departmentId:units[i%5]._id,departmentName:units[i%5].name,assignedDepartmentIds:[],archiveResponsibility:i%4===3?'department_head':null,archiveUnitIds:i%4===3?[units[i%5]._id]:[],archiveCollegeIds:[],organizationalUnits:i%4===3?[units[i%5].name]:[],organizationalColleges:[],isAuditTeamLeader:i===1,canDeactivate:i%4!==0&&i!==1}));
            users[3].fullName='<script>Unsafe name</script>';
            window.fixtureUsers=users;window.calls=[];window.failSave=false;window.failList=false;window.holdList=true;window.pendingList=[];window.creationMode='';window.creationReceipts={};
            Object.defineProperty(window,'axios',{configurable:true,get(){return this.fixtureAxios},set(client){
                client.defaults.adapter=async config=>{
                    let body={data:[]};const payload=typeof config.data==='string'?JSON.parse(config.data):config.data;
                    window.calls.push({url:config.url,method:config.method,params:config.params,payload,creationKey:config.headers['Idempotency-Key']});
                    if(config.url==='/api/v1/users'&&config.method==='get'){
                        if(window.holdList)await new Promise(resolve=>window.pendingList.push(resolve));
                        if(window.failList)throw Error('Fixture list outage');
                        const p=config.params||{};let filtered=users.filter(u=>(p.roleId===undefined||u.roleId===Number(p.roleId))&&(!p.departmentId||u.departmentId===p.departmentId)&&(!p.responsibility||u.archiveResponsibility===p.responsibility)&&(!p.status||u.isActive===(p.status==='active'))&&(!p.search||[u.fullName,u.email,u.userCode].some(v=>v.toLowerCase().includes(p.search.toLowerCase()))));
                        const perPage=Number(p.perPage||10),page=Number(p.page||1);
                        body={data:filtered.slice((page-1)*perPage,page*perPage),meta:{total:filtered.length,currentPage:page,lastPage:Math.max(1,Math.ceil(filtered.length/perPage)),perPage},options,summary:{total:users.length,active:users.filter(u=>u.isActive).length,auditors:users.filter(u=>u.roleId===2).length,auditees:users.filter(u=>u.roleId===3).length}};
                    }else if(config.url==='/api/v1/users/options'){
                        body={options};
                    }else if(config.url==='/api/v1/users'&&config.method==='post'){
                        if(window.failSave)throw {response:{status:422,data:{message:'The email has already been taken.',errors:{email:['Use another email address.']}}}};
                        if(window.creationMode==='failed')throw {response:{status:503,data:{code:'INVITATION_DELIVERY_FAILED',message:'The setup email could not be sent. The account was not created. Please try again.'}}};
                        const key=config.headers['Idempotency-Key'];
                        let row=window.creationReceipts[key];
                        if(!row){row={...payload,_id:id(90+Object.keys(window.creationReceipts).length),userCode:'ATE-NEW',canDeactivate:true,organizationalUnits:[],organizationalColleges:[],departmentName:units[0].name};users.push(row);window.creationReceipts[key]=row;}
                        body={data:row,message:'User created. The account setup email was submitted for delivery.'};
                        if(window.creationMode==='lost'){window.creationMode='';throw Error('Synthetic lost response after commit');}
                    }else if(config.url.startsWith('/api/v1/users/')){
                        const key=config.url.split('/')[4],row=users.find(u=>u._id===key);
                        if(config.method==='get')body={data:{...row,scope:{primaryRole:'Auditee',policy:'Only authorized assigned records.',active:row.isActive,rolePermissions:[]},activity:Array.from({length:20},()=>({action:'Updated user',actor:'Super Admin',at:'2026-11-10T01:00:00Z'}))}};
                        else if(config.method==='patch'){Object.assign(row,payload);body={data:row};}
                        else if(config.method==='delete'){row.isActive=false;body={message:'Deactivated'};}
                        else if(config.url.endsWith('/reactivate')){row.isActive=true;body={message:'Reactivated'};}
                        else body={message:'Password reset link sent'};
                    }
                    return {data:structuredClone(body),status:200,statusText:'OK',headers:{},config};
                };this.fixtureAxios=client;
            }});
        `});
        const state='Alpine.$data(document.querySelector(".um-page"))';
        for(const width of [1440,1024,768,390,320]){
            await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<600});
            await send('Page.navigate',{url:pathToFileURL(path.join(directory,'users.html')).href});
            await waitFor('window.pendingList.length===1');
            assert.equal(await evaluate('document.querySelector(".um-loading").getClientRects().length>0'),true);
            assert.equal(await evaluate('document.querySelector(".um-table-wrap").getClientRects().length'),0);
            await evaluate('window.holdList=false;window.pendingList.splice(0).forEach(resolve=>resolve())');
            await waitFor('document.querySelectorAll(".um-table tbody tr").length===10');
            assert.equal(await evaluate('document.querySelector(".attention-pagination > span").textContent'),'12 records · Page 1 of 2');
            assert.equal(await evaluate('[...document.querySelectorAll(".um-page select")].some(select=>select.getAttribute("x-model.number")==="perPage")'),true,'Users have a page-size selector');
            assert.equal(await evaluate('document.querySelector(".um-summary strong").textContent'),'12');
            await evaluate(`(()=>{const select=document.querySelector('.app-page-size select');select.value='5';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
            await waitFor(`${state}.perPage===5 && !${state}.loading && document.querySelectorAll('.um-table tbody tr').length===5`);
            assert.equal(await evaluate(`${state}.meta.lastPage`),3);
            await evaluate(`${state}.load(2)`); await waitFor(`!${state}.loading && ${state}.page===2`);
            await evaluate(`(()=>{const select=document.querySelector('.app-page-size select');select.value='20';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
            await waitFor(`!${state}.loading && ${state}.page===1 && document.querySelectorAll('.um-table tbody tr').length===12`);
            await evaluate(`(()=>{const select=document.querySelector('.app-page-size select');select.value='10';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
            await waitFor(`!${state}.loading && document.querySelectorAll('.um-table tbody tr').length===10`);
            assert.equal(await evaluate('document.querySelector(".um-table td strong").textContent'),'Test Person 0');
            assert.equal(await evaluate('document.querySelector(".um-table td small").textContent'),'ATE-0');
            await waitFor('document.querySelector(".um-table-wrap").getClientRects().length>0');
            if (width >= 641) {
                const gap = await evaluate(`document.querySelector('.um-table-wrap').getBoundingClientRect().top - document.querySelector('.um-filters').getBoundingClientRect().bottom`);
                assert.ok(Math.abs(gap) <= 1, 'Toolbar and table form one continuous card');
            }
            if (width > 640) {
                await evaluate(`(() => {
                    const body = document.querySelector('.um-table tbody');
                    for (let i = 0; i < 30; i++) {
                        const row = body.querySelector('tr').cloneNode(true);
                        row.setAttribute('x-ignore', '');
                        row.dataset.stickyProbe = ''; body.append(row);
                    }
                    document.querySelector('#main-content').scrollTop = 500;
                })()`);
                await delay(100);
                await waitFor(`(()=>{const main=document.querySelector('#main-content');const filters=document.querySelector('.um-filters').getBoundingClientRect();return Math.abs(filters.top-(main.getBoundingClientRect().top+parseFloat(getComputedStyle(main).paddingTop)))<=2;})()`);
                const sticky = await evaluate(`(() => {
                    const main = document.querySelector('#main-content').getBoundingClientRect();
                    const filters = document.querySelector('.um-filters').getBoundingClientRect();
                    const headings = [...document.querySelectorAll('.um-table th')].map(el => el.getBoundingClientRect().top);
                    return { top: main.top + parseFloat(getComputedStyle(document.querySelector('#main-content')).paddingTop), filtersTop: filters.top, filtersBottom: filters.bottom, headings };
                })()`);
                assert.ok(Math.abs(sticky.filtersTop - sticky.top) <= 2, 'Filters and actions remain at the top of the scrolling area: '+JSON.stringify(sticky));
                assert.ok(sticky.headings.every(top => Math.abs(top - sticky.filtersBottom) <= 2), 'All column headings stay directly below the filters');
                await evaluate(`document.querySelectorAll('[data-sticky-probe]').forEach(el => el.remove());document.querySelector('#main-content').scrollTop=0`);
                await waitFor(`document.querySelector('#main-content').scrollTop<1`);
            }
            assert.equal(await evaluate('(()=>{const main=document.querySelector("#main-content"),header=document.querySelector(".app-header"),top=header.getBoundingClientRect().top;main.scrollTop=main.scrollHeight;const valid=main.scrollTop>0&&main.getBoundingClientRect().top>=header.getBoundingClientRect().bottom&&header.getBoundingClientRect().top===top&&document.documentElement.scrollHeight<=innerHeight;main.scrollTop=0;return valid;})()'),true,'User Management scrolls below the fixed page header');
            assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true,'Page fits '+width+' '+JSON.stringify(await evaluate('({document:document.documentElement.scrollWidth,viewport:innerWidth,wrap:[...document.querySelectorAll(".um-table-wrap,.um-loading")].map(el=>({width:el.clientWidth,scroll:el.scrollWidth,overflow:getComputedStyle(el).overflowX,display:getComputedStyle(el).display}))})')));
            await evaluate('document.querySelectorAll(".attention-pagination button")[1].click()');
            await waitFor(`${state}.page===2 && !${state}.loading`);
            assert.equal(await evaluate('document.querySelectorAll(".um-table tbody tr").length'),2);
            await evaluate(`${state}.filters.roleId='3';${state}.filters.status='active';${state}.load(1)`);
            await waitFor(`${state}.meta.total===2 && !${state}.loading`);
            await evaluate(`${state}.clearUserFilters()`);await waitFor(`${state}.meta.total===12 && !${state}.loading`);
            for(const term of ['person7@','ATE-7','Unsafe name']){
                await evaluate(`${state}.search=${JSON.stringify(term)};${state}.load(1)`);await waitFor(`${state}.meta.total===1 && !${state}.loading`);
            }
            assert.equal(await evaluate('document.querySelectorAll(".um-table script").length'),0,'User strings are escaped');
            await evaluate(`${state}.filters.departmentId='000000000000000000000103';${state}.filters.responsibility='department_head';${state}.load(1)`);
            await waitFor(`${state}.meta.total===1 && !${state}.loading`);
            await evaluate('document.querySelector(".um-menu-trigger").click()');
            await waitFor('document.querySelector(".um-menu").matches(":popover-open")');
            assert.equal(await evaluate('document.activeElement.textContent'),'View User Details');
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowDown',code:'ArrowDown',windowsVirtualKeyCode:40});
            assert.equal(await evaluate('document.activeElement.textContent'),'Edit user');
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
            await waitFor('!document.querySelector(".um-menu").matches(":popover-open")');
            await evaluate(`${state}.viewUser(${state}.rows[0])`);await waitFor(`${state}.details && !${state}.detailLoading`);
            assert.equal(await evaluate('document.querySelector("[x-ref=userDetails]").textContent.includes("Updated user")'),true);
            assert.equal(await evaluate(`(()=>{const list=document.querySelector('.um-activity');list.scrollTop=list.scrollHeight;return list.scrollHeight>list.clientHeight&&list.scrollTop>0&&list.tabIndex===0&&getComputedStyle(list).scrollbarWidth==='none';})()`),true,'Account activity scrolls without a visible scrollbar');
            await evaluate('document.querySelector("[x-ref=userDetails]").close()');
            await evaluate(`${state}.startUserCreate()`);await waitFor('document.querySelector("[x-ref=userEditor]").open');
            await waitFor(`[...document.querySelectorAll('[x-ref=userEditor] fieldset')].filter(node=>getComputedStyle(node).display!=='none').length===3`);
            await waitFor(`!${state}.userOptionsLoading`);
            if (width === 1440) {
                const choose = async (label, name) => {
                    await evaluate(`window.fixturePickerInput(${JSON.stringify(label)}).focus()`);
                    await waitFor(`[...window.fixturePicker(${JSON.stringify(label)}).querySelectorAll('button[role=option]')].some(node => node.textContent === ${JSON.stringify(name)} && node.getClientRects().length)`);
                    await evaluate(`[...window.fixturePicker(${JSON.stringify(label)}).querySelectorAll('button[role=option]')].find(node => node.textContent === ${JSON.stringify(name)}).click()`);
                };
                await choose('Campus', 'Claveria');
                await choose('College (if applicable)', 'College of Engineering and Technology');
                await choose('Home department / office', 'Office of the Dean');
                assert.equal(await evaluate(`${state}.userForm.departmentId`), '000000000000000000000110', 'College office inherits its parent campus');
                await evaluate(`(()=>{const input=window.fixturePickerInput('Campus');input.value='Other';input.dispatchEvent(new Event('input',{bubbles:true}));})()`);
                await waitFor(`${state}.orgCampusFilter === '' && ${state}.orgCollegeFilter === '' && ${state}.userForm.departmentId === ''`);
                assert.equal(await evaluate(`window.fixturePickerInput('College (if applicable)').value`), '', 'Editing a campus clears the previous college');
                await waitFor(`[...window.fixturePicker('Campus').querySelectorAll('button[role=option]')].some(node => node.textContent === 'Other Campus' && node.getClientRects().length)`);
                await evaluate(`[...window.fixturePicker('Campus').querySelectorAll('button[role=option]')].find(node => node.textContent === 'Other Campus').click()`);
                await choose('College (if applicable)', 'Other College');
                await evaluate(`window.fixturePickerInput('Home department / office').focus()`);
                assert.equal(await evaluate(`Alpine.$data(window.fixturePicker('Home department / office')).results().length`), 0, 'Another campus cannot display the first college’s units');
                assert.equal(await evaluate(`window.fixturePicker('Home department / office').textContent.includes('Check the selected campus and college.')`), true);
                await evaluate(`${state}.resetOrganizationFilters(); window.fixturePickerInput('Home department / office').blur()`);
            }
            await delay(250); // Let native dialog autofocus and the shared scroll lock finish before measuring wheel movement.
            assert.equal(await evaluate('(()=>{const el=document.querySelector("[x-ref=userEditor]");return el.getBoundingClientRect().width<=innerWidth&&el.scrollWidth<=el.clientWidth;})()'),true,'Responsive modal');
            const wheelTarget=await evaluate(`(()=>{const body=document.querySelector('[x-ref=userEditor] .um-dialog-body');body.scrollTop=body.scrollHeight;const role=[...body.querySelectorAll('select')].find(el=>el.getAttribute('x-model.number')==='userForm.roleId').getBoundingClientRect();return {x:role.x+role.width/2,y:role.y+role.height/2,pageY:scrollY,tableTop:document.querySelector('.um-table').getBoundingClientRect().top};})()`);
            assert.equal(await evaluate('getComputedStyle(document.documentElement).overflowY'), 'hidden', 'Editor locks background scrolling');
            await send('Input.dispatchMouseEvent',{type:'mouseWheel',x:wheelTarget.x,y:wheelTarget.y,deltaX:0,deltaY:600});
            await delay(150);
            assert.deepEqual(await evaluate('({pageY:scrollY,tableTop:document.querySelector(".um-table").getBoundingClientRect().top})'),{pageY:wheelTarget.pageY,tableTop:wheelTarget.tableTop},'Wheel over role dropdown cannot scroll background table');
            await evaluate('document.querySelector("[x-ref=userEditor] .um-dialog-body").scrollTop=0');
            await evaluate(`${state}.userForm.archiveResponsibility='college_dean';${state}.changeResponsibility()`);
            await waitFor(`${state}.collegeResponsibility()`);
            await waitFor(`window.fixturePickerInput('College').required`);
            await waitFor(`!${state}.userOptionsLoading`);
            for(const responsibility of ['department_head','college_secretary','cluster_administrator','faculty_staff','']){
                await evaluate(`(()=>{const select=document.querySelector('[x-model="userForm.archiveResponsibility"]');select.value=${JSON.stringify(responsibility)};select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
                const label=responsibility==='department_head'?'Department / office':responsibility==='college_secretary'?'College':'Home department / office';
                const control=responsibility==='cluster_administrator'?`document.querySelector('[x-model="userForm.archiveCluster"]')`:`window.fixturePickerInput(${JSON.stringify(label)})`;
                await waitFor(`${control}.getClientRects().length>0`);
                const dropdown=await evaluate(`(()=>{const input=${control};return {visible:input.getClientRects().length>0,disabled:input.disabled,options:input.options?.length ?? Alpine.$data(input.closest('.um-org-picker')).results().length};})()`);
                assert.ok(dropdown.visible&&!dropdown.disabled&&dropdown.options>(responsibility==='cluster_administrator'?1:0),'Dependent organization control available for '+responsibility+' '+JSON.stringify(dropdown));
                if(responsibility==='cluster_administrator'){
                    assert.deepEqual(await evaluate(`Array.from(document.querySelector('[x-model="userForm.archiveCluster"]').options).map(option=>option.textContent)`),['Choose a cluster','Cluster A (Claveria Group)','Cluster B (Cagayan de Oro/Main Group)']);
                    assert.equal(await evaluate(`window.fixturePicker('College').getClientRects().length`),0);
                }
            }
            await evaluate(`(()=>{const select=[...document.querySelectorAll('[x-ref=userEditor] select')].find(el=>el.getAttribute('x-model.number')==='userForm.roleId');select.value='2';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
            assert.equal(await evaluate(`document.querySelector('[x-model="userForm.archiveResponsibility"]').disabled`),false,'Auditors can select a position');
            await waitFor(`window.fixturePickerInput('Eligible audit departments / offices').getClientRects().length>0`);
            for(const name of ['Agricultural and Biosystem Engineering','Environmental Engineering']){
                await evaluate(`window.fixturePickerInput('Eligible audit departments / offices').focus()`);
                await waitFor(`window.fixturePicker('Eligible audit departments / offices').querySelector('[role=listbox]').getClientRects().length>0`);
                await evaluate(`(()=>{const option=[...window.fixturePicker('Eligible audit departments / offices').querySelectorAll('button[role=option]')].find(node=>node.textContent===${JSON.stringify(name)});option.focus();option.click();})()`);
            }
            await waitFor(`${state}.userForm.assignedDepartmentIds.length===2 && document.querySelectorAll('.um-selected-unit').length===2`);
            await evaluate("document.querySelector('.um-selected-unit button').click()");
            await waitFor(`${state}.userForm.assignedDepartmentIds.length===1 && ${state}.userForm.assignedDepartmentIds[0]==='000000000000000000000101'`);
            assert.equal(await evaluate(`document.querySelectorAll('[x-ref=userEditor] input[x-model="userForm.isActive"]').length`),0,'Account activation stays in the protected account action menu');

            await evaluate(`${state}.userForm.departmentId='000000000000000000000100';${state}.userForm.assignedDepartmentIds=['000000000000000000000100'];${state}.userForm.archiveResponsibility='college_dean';${state}.changeResponsibility()`);
            assert.equal(await evaluate(`${state}.userForm.departmentId`),'000000000000000000000100','Position changes preserve the auditor home department');
            await waitFor(`window.fixturePickerInput('College').getClientRects().length>0`);
            await evaluate(`${state}.changePrimaryRole()`);
            assert.equal(await evaluate(`${state}.userForm.archiveResponsibility`),'college_dean','Selecting Auditor preserves the position');
            await evaluate(`${state}.startUserEdit(window.fixtureUsers[1]);${state}.userForm.archiveResponsibility='faculty_staff';${state}.changeResponsibility()`);
            assert.equal(await evaluate(`${state}.userForm.departmentId===window.fixtureUsers[1].departmentId`),true,'Changing ATL responsibility preserves locked department');
            await waitFor(`window.fixturePickerInput('Home department / office').disabled && !window.fixturePickerInput('Home department / office').required`);
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await waitFor('!document.querySelector("[x-ref=userEditor]").open');
            assert.notEqual(await evaluate('getComputedStyle(document.documentElement).overflowY'),'hidden','Closing editor restores background scrolling');
            if([1440,390].includes(width)){
                await evaluate(`${state}.clearUserFilters()`);await waitFor(`!${state}.loading`);
                await evaluate('window.scrollTo(0,0)'); await delay(60);
                const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});fs.writeFileSync(path.join(directory,'users-'+width+'.png'),Buffer.from(shot.result.data,'base64'));
            }
            console.log('PASS '+width+'px: users, skeleton, search, all filters, pagination, escaped text, keyboard menu, details and responsive editor');
        }
        await evaluate(`${state}.startUserCreate();Object.assign(${state}.userForm,{fullName:'New User',email:'new@example.test',roleId:3,departmentId:'000000000000000000000100',archiveResponsibility:'department_head',archiveUnitIds:['000000000000000000000100']});window.failSave=true;${state}.saveUser()`);
        await waitFor(`${state}.formError && !${state}.saving`);
        assert.equal(await evaluate('document.querySelector("[x-ref=userEditor]").open'),true,'Validation errors keep editor open');
        await evaluate(`window.failSave=false;${state}.saveUser()`);await waitFor(`!${state}.saving && !document.querySelector('[x-ref=userEditor]').open && ${state}.summary.total===13`);
        await evaluate(`${state}.startUserEdit(window.fixtureUsers.find(u=>u._id==='000000000000000000000090'));${state}.userForm.fullName='Edited User';${state}.saveUser()`);
        await waitFor(`!${state}.saving && window.fixtureUsers.find(u=>u._id==='000000000000000000000090').fullName==='Edited User'`);
        const patch=await evaluate('window.calls.filter(call=>call.method==="patch").at(-1).payload');assert.deepEqual(patch,{fullName:'Edited User'},'Unchanged fields are not rewritten');
        for(const action of ['reset','deactivate','reactivate']){
            await evaluate(`${state}.requestUserAction('${action}',window.fixtureUsers.find(u=>u._id==='000000000000000000000090'));${state}.confirmUserAction()`);
            await waitFor(`!${state}.saving && !document.querySelector('[x-ref=userAction]').open && !${state}.loading`);
        }
        await evaluate(`window.failList=true;${state}.load()`);await waitFor(`${state}.error && !${state}.loading`);
        await waitFor('document.querySelector(".um-table-wrap").getClientRects().length===0 && [...document.querySelectorAll(".page-notification.is-error")].some(node=>node.getClientRects().length>0 && node.textContent.includes("Users could not be loaded"))');
        await evaluate(`window.failList=false;[...document.querySelectorAll('.page-notification.is-error')].find(node=>node.textContent.includes('Users could not be loaded')).querySelector('.page-notification-actions button').click()`);await waitFor(`!${state}.loading && !${state}.error`);
        assert.equal(exceptions.length,0,JSON.stringify(exceptions));
        console.log('PASS create, atomic edit payload, validation errors, reset confirmation, deactivate/reactivate, failure and retry');
        for(const width of [1440,1024,768,390,320]){
            await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<600});
            for(const appearance of ['light','dark','system']){
                await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'}]});
                await evaluate(`document.querySelector('.appearance-controls--header button[data-appearance="${appearance}"]').click()`);
                await waitFor(`document.documentElement.dataset.theme==='${appearance==='light'?'light':'dark'}'`);
                await evaluate(`${state}.startUserCreate();Object.assign(${state}.userForm,{fullName:'Creation recovery fixture',email:'recovery-'+window.fixtureUsers.length+'@example.test',roleId:3,departmentId:'000000000000000000000100',archiveResponsibility:'faculty_staff'});window.creationMode='failed';${state}.saveUser()`);
                await waitFor(`${state}.formError && !${state}.saving`);
                assert.equal(await evaluate(`${state}.creationOutcomeUnknown`),false,'Confirmed rollback stays distinct from an unknown result');
                assert.match(await evaluate(`${state}.formError`),/account was not created/);
                const count=await evaluate('window.fixtureUsers.length');
                await evaluate(`window.creationMode='lost';${state}.saveUser()`);
                await waitFor(`${state}.creationOutcomeUnknown && !${state}.saving && document.querySelector('.user-create-submit').textContent==='Check creation result'`);
                assert.equal(await evaluate('document.querySelector("[x-ref=userEditor]").open'),true);
                assert.equal(await evaluate(`document.querySelector('[x-model="userForm.fullName"]').matches(':disabled')`),true,'Unconfirmed payload stays frozen');
                assert.equal(await evaluate('window.fixtureUsers.length'),count+1);
                assert.equal(await evaluate('(()=>{const node=document.querySelector("[x-ref=userEditor]");return node.scrollWidth<=node.clientWidth && node.getBoundingClientRect().width<=innerWidth;})()'),true,'Recovery editor fits '+width);
                assert.equal(await evaluate('document.querySelector(".user-create-submit").getBoundingClientRect().height>=44'),true);
                const readability=await evaluate(`(()=>{
                    const context=document.createElement('canvas').getContext('2d');
                    const rgb=value=>{context.clearRect(0,0,1,1);context.fillStyle=value;context.fillRect(0,0,1,1);return [...context.getImageData(0,0,1,1).data];};
                    const background=node=>{while(node){const value=rgb(getComputedStyle(node).backgroundColor);if(value[3])return value;node=node.parentElement;}return [255,255,255,255];};
                    return [...document.querySelectorAll('[x-ref=userEditor] legend,[x-ref=userEditor] label,[x-ref=userEditor] .um-field-hint,[x-ref=userEditor] .um-required-note,[x-ref=userEditor] .um-required')]
                        .filter(node=>node.getClientRects().length&&node.textContent.trim()).map(node=>({label:node.textContent.trim().slice(0,40),foreground:rgb(getComputedStyle(node).color),background:background(node)}));
                })()`);
                const luminance=rgb=>rgb.slice(0,3).map(channel=>channel/255).map(channel=>channel<=0.04045?channel/12.92:((channel+0.055)/1.055)**2.4).reduce((sum,value,index)=>sum+value*[0.2126,0.7152,0.0722][index],0);
                for(const sample of readability){
                    const foreground=luminance(sample.foreground),background=luminance(sample.background);
                    const contrast=(Math.max(foreground,background)+0.05)/(Math.min(foreground,background)+0.05);
                    assert.ok(contrast>=4.5,appearance+' '+width+'px '+sample.label+' text contrast '+contrast.toFixed(2));
                }
                const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});
                fs.writeFileSync(path.join(directory,`users-creation-${appearance}-${width}.png`),Buffer.from(shot.result.data,'base64'));
                await evaluate(`window.failList=true;document.querySelector('.user-create-submit').click()`);
                await waitFor(`!${state}.saving && !document.querySelector('[x-ref=userEditor]').open && ${state}.error`);
                assert.match(await evaluate(`${state}.error`),/user was saved, but the list could not be refreshed/);
                assert.equal(await evaluate(`${state}.formError`),'');
                assert.equal(await evaluate('window.fixtureUsers.length'),count+1,'Retry reuses the committed creation');
                const requests=await evaluate('window.calls.filter(call=>call.method==="post"&&call.url==="/api/v1/users").slice(-2)');
                assert.ok(requests[0].creationKey);
                assert.deepEqual(requests[0],requests[1],'Retry sends the same request identifier and payload');
                await evaluate(`window.failList=false;${state}.load()`);await waitFor(`!${state}.loading`);
                if(appearance==='system'){
                    await send('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'}]});
                    await waitFor('document.documentElement.dataset.theme==="light"');
                }
            }
            console.log('PASS '+width+'px: Light/Dark/System creation failure, unknown response, safe retry and confirmed-save/refresh-failure states');
        }
        assert.equal(exceptions.length,0,JSON.stringify(exceptions));
        await send('Browser.close');
    }finally{clearTimeout(watchdog);ws?.close();browser.kill();}
})().catch(error=>{console.error(error);process.exitCode=1;});
