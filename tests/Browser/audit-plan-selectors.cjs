// Called by the rendered Audit Plans browser suite. Extra options are explicitly synthetic, intercepted fixtures.
const assert = require('node:assert/strict');
const fs = require('node:fs'), path = require('node:path');

module.exports = async function verifySelectors({evaluate, wait, send, delay, width, output}) {
    const measurements = [];
    const key = name => `.plan-selector[data-plan-selector="${name}"]`;
    const find = (name, index = 0) => `[...document.querySelectorAll(${JSON.stringify(key(name))})].filter(e=>e.getClientRects().length)[${index}]`;
    const state = (name, index = 0) => `Alpine.$data(${find(name,index)})`;
    const open = async (name, index = 0) => {
        await wait(`!!${find(name,index)}`);
        await evaluate(`window.selectorElement=${find(name,index)};window.selector=Alpine.$data(selectorElement);selector.$refs.input.scrollIntoView({block:'nearest'});selector.$refs.input.focus();selector.$refs.input.click()`);
        try { await wait('selector.open && !selector.$refs.results.hidden && selector.$refs.results.matches(":popover-open")'); }
        catch (error) { throw Error(`${width}/${name}: ${error.message}; ` + JSON.stringify(await evaluate('({step:vm.step,editor:vm.$refs.editor.open,schedule:vm.$refs.scheduleEntry.open,open:selector.open,hidden:selector.$refs.results.hidden,popover:selector.$refs.results.matches(":popover-open"),rect:selector.$refs.input.getBoundingClientRect().toJSON(),active:document.activeElement===selector.$refs.input})'))); }
    };
    const choose = async (name, id, index = 0) => {
        await open(name,index);
        await wait(`!!selector.$refs.results.querySelector('[role="option"][id="'+selector.optionId(${JSON.stringify(id)})+'"]')`);
        await evaluate(`selector.$refs.results.querySelector('[role="option"][id="'+selector.optionId(${JSON.stringify(id)})+'"]')?.click()`);
        await wait('!selector.open && selector.$refs.results.hidden && !selector.$refs.results.matches(":popover-open")');
    };
    const remove = async (name, id, index = 0) => {
        await wait(`!!${find(name,index)}`);
        await evaluate(`window.removePicker=${find(name,index)};window.removeVm=Alpine.$data(removePicker);window.selectorElement=removePicker;window.selector=removeVm;window.removeButton=[...removePicker.querySelectorAll('.plan-selector-chip button')][removeVm.ids.indexOf(${JSON.stringify(id)})];removeButton.scrollIntoView({block:'nearest'});removeButton.click()`);
        await wait(`!${state(name,index)}.ids.includes(${JSON.stringify(id)})`);
    };
    const escape = async () => {
        if (await evaluate('selector.open')) await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        await wait('!selector.open');
    };
    const assertPopup = async (label, mode) => {
        const geometry = await evaluate(`(()=>{const input=selector.$refs.input.getBoundingClientRect(),popup=selector.$refs.results.getBoundingClientRect();return {fits:popup.left>=0&&popup.right<=innerWidth&&popup.top>=0&&popup.bottom<=innerHeight,visible:document.elementFromPoint(popup.left+Math.min(20,popup.width/2),popup.top+Math.min(20,popup.height/2))?.closest('.plan-selector-results')===selector.$refs.results,options:[...selector.$refs.results.querySelectorAll('[role=option]')].every(e=>e.getBoundingClientRect().height>=44),label:!!selector.$refs.input.labels.length,focus:getComputedStyle(selector.$refs.input).outlineStyle};})()`);
        assert.equal(geometry.fits,true,`${width}/${mode}/${label} results fit viewport`);
        assert.equal(geometry.visible,true,`${width}/${mode}/${label} results escape modal clipping`);
        assert.equal(geometry.options,true,`${width}/${mode}/${label} 44px options`);
        assert.equal(geometry.label,true,`${width}/${mode}/${label} visible label association`);
        const measured = await evaluate('window.measurePlanContrast(".plan-selector-results:popover-open")');
        assert.deepEqual(measured.textFailures,[],`${width}/${mode}/${label} option text contrast`);
        const control = await evaluate('window.measurePlanContrast(".plan-selector[data-plan-selector="+selectorElement.dataset.planSelector+"]")');
        assert.deepEqual(control.textFailures,[],`${width}/${mode}/${label} selector text contrast`);
        assert.deepEqual(control.borderFailures,[],`${width}/${mode}/${label} selector input border contrast`);
        measurements.push({label,mode,geometry,optionText:measured,control});
    };
    await evaluate(`window.selectorOriginalData=JSON.stringify(vm.data);window.selectorOriginalDraft=JSON.stringify(vm.draft);
        window.testUnit=vm.draft.unitIds[0];window.testAuditor=vm.draft.teamMembers[0].auditorId;window.testReference=vm.draft.referenceRevisionIds[0];
        window.extraUnit='f00000000000000000000001';window.extraAuditor='f00000000000000000000002';window.extraReference='f00000000000000000000003';
        vm.data.units.push({id:extraUnit,name:'Synthetic standalone selector office',campusId:vm.draft.campusId,collegeId:null});
        vm.data.auditors.find(person=>person.id===testAuditor).unitIds.push(extraUnit);
        vm.data.auditors.push({id:extraAuditor,name:'Synthetic selector second auditor',unitIds:[extraUnit]});
        vm.data.references.push({revisionId:extraReference,documentId:'f00000000000000000000004',reference:'SYN-REF-V72',title:'Synthetic selector standard',revisionNumber:2,revisionKind:'official',revisionState:'active'});
        vm.draft.organizationGroupIds=vm.data.organizationGroups.slice(0,1).map(group=>group.id);`);
    const ids = await evaluate('({unit:testUnit,auditor:testAuditor,reference:testReference,extraUnit,extraAuditor,extraReference,group:vm.data.organizationGroups[0].id})');
    const specs = [
        {field:'organizationGroupIds',step:1,id:ids.group}, {field:'unitIds',step:1,id:ids.extraUnit},
        {field:'referenceRevisionIds',step:2,id:ids.extraReference}, {field:'teamMembers',step:3,id:ids.extraAuditor},
        {field:'secretaryId',step:4,id:ids.auditor},
        {field:'scheduleUnit',step:4,id:ids.unit,schedule:true}, {field:'scheduleAuditors',step:4,id:ids.auditor,schedule:true},
        {field:'controlledRevisionIds',step:4,id:ids.reference,schedule:true},
    ];
    for (const mode of ['light','dark','system']) {
        await evaluate(`document.querySelector('[data-appearance="${mode}"]').click();vm.goStep(1)`);
        // Add through the real picker. Existing selections remain selected and cannot be duplicated.
        await choose('unitIds',ids.extraUnit); await wait('vm.draft.unitIds.includes(extraUnit)'); await escape();
        await evaluate('vm.goStep(2)'); await choose('referenceRevisionIds',ids.extraReference); await wait('vm.draft.referenceRevisionIds.includes(extraReference)'); await escape();
        await evaluate('vm.goStep(3)'); await choose('teamMembers',ids.extraAuditor); await wait('vm.teamIds.includes(extraAuditor)'); await escape();
        for (const spec of specs) {
            await evaluate(`vm.goStep(${spec.step})`); await delay(30);
            if (spec.schedule) {
                await evaluate(`vm.editSchedule(vm.draft.scheduleEntries.find(entry=>entry.type==='audit_session'));vm.scheduleDraft.standardRevisionIds=[extraReference];vm.scheduleDraft.additionalUnitMappings=[{unitId:extraUnit,auditorIds:[extraAuditor]}]`);
                await wait('vm.$refs.scheduleEntry.open');
            }
            await open(spec.field); await assertPopup(spec.field,mode);
            assert.equal(await evaluate('selector.matches.length===selector.selectorOptions.length'),true,'Focus shows all authorized choices');
            const optionName = await evaluate(`selector.selectorOptions.find(option=>option.id===${JSON.stringify(spec.id)}).name`);
            await evaluate(`selector.$refs.input.value=${JSON.stringify(optionName.toUpperCase())};selector.$refs.input.dispatchEvent(new Event('input',{bubbles:true}))`);
            await wait('selector.matches.length>=1');
            assert.ok(await evaluate(`selector.matches.some(option=>option.id===${JSON.stringify(spec.id)})`),'Case-insensitive registered-name search');
            await evaluate('selector.$refs.input.value="No matching authorized selector fixture";selector.$refs.input.dispatchEvent(new Event("input",{bubbles:true}))');
            await wait('selector.matches.length===0');
            assert.equal(await evaluate('selector.$refs.results.querySelector("[role=status]").innerText'),'No matching results.');
            await escape(); assert.equal(await evaluate('vm.$refs.editor.open'),true,'Escape preserves plan editor');
            if (spec.schedule) assert.equal(await evaluate('vm.$refs.scheduleEntry.open'),true,'Escape first dismisses schedule selector');
            await open(spec.field);
            await evaluate('selector.$refs.input.value="";selector.$refs.input.dispatchEvent(new Event("input",{bubbles:true}))');
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowDown',code:'ArrowDown',windowsVirtualKeyCode:40});
            await wait('!!selector.$refs.input.getAttribute("aria-activedescendant")');
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowUp',code:'ArrowUp',windowsVirtualKeyCode:38});
            const before = await evaluate('selector.ids.slice()');
            const selectedId = await evaluate('selector.matches[selector.index].id');
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
            await wait(`selector.ids.includes(${JSON.stringify(selectedId)})`);
            await wait('!selector.open && selector.$refs.results.hidden && document.activeElement === selector.$refs.input');
            if (await evaluate('selector.multiple')) {
                assert.equal(await evaluate('selector.query'),'','Multi-selection clears the search');
                assert.equal(await evaluate('new Set(selector.ids).size===selector.ids.length'),true,'No duplicate selections');
                if (before.includes(selectedId)) assert.equal(await evaluate('selector.ids.length'),before.length,'Choosing a selected result is idempotent');
            } else assert.equal(await evaluate('selector.query'),await evaluate('selector.selectedName(selector.ids[0])'),'Single selector shows selected name');
            await open(spec.field);
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});await wait('!selector.open');
            await open(spec.field);
            await evaluate('selector.$refs.input.closest("form").querySelector("h2").click()');await wait('!selector.open');
            if (spec.schedule) await evaluate('vm.$refs.scheduleEntry.close()');
        }
        await evaluate('vm.goStep(2)');await open('referenceRevisionIds');
        assert.ok(await evaluate('selector.matches.every(option=>option.detail.includes("Official") && option.detail.includes("Active"))'),'Reference status is actual API metadata');
        const screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(output,`selectors-${mode}-${width}.png`),Buffer.from(screenshot.result.data,'base64'));
        await escape();
        console.log(`V72 selector interaction and modal checks passed: ${width}px/${mode}`);
    }
    // Previously saved mappings remain intact after editing the visible fields.
    await evaluate('vm.goStep(1)');await remove('organizationGroupIds',ids.group);await escape();
    await choose('organizationGroupIds',ids.group);await escape();
    await evaluate('vm.goStep(4);vm.editSchedule(vm.draft.scheduleEntries.find(entry=>entry.type==="audit_session"));vm.scheduleDraft.additionalUnitMappings=[{unitId:extraUnit,auditorIds:[extraAuditor]}];window.stableSessionId=vm.scheduleDraft.id');
    await wait('vm.$refs.scheduleEntry.open');
    assert.equal(await evaluate('!!document.querySelector(".plan-schedule-body") && getComputedStyle(vm.$refs.scheduleEntry).overflowY==="hidden"'),true,'Schedule popup scrolls within its rounded shell');
    assert.equal(await evaluate('document.querySelectorAll("[data-plan-selector=additionalUnit], [data-plan-selector=additionalAuditors]").length'),0);
    assert.equal(await evaluate('Alpine.$data(document.querySelector("[data-plan-selector=scheduleAuditors]")).multiple'),false,'Only one auditor can be chosen');
    await remove('controlledRevisionIds',ids.reference);await escape();
    await choose('controlledRevisionIds',ids.reference);await escape();
    await evaluate('document.querySelector("[x-model=\\"scheduleDraft.referenceStandards\\"]").value="ISO 9001:2015";document.querySelector("[x-model=\\"scheduleDraft.referenceStandards\\"]").dispatchEvent(new Event("input",{bubbles:true}))');
    await wait('vm.scheduleDraft.referenceStandards==="ISO 9001:2015"');
    await evaluate('vm.scheduleDraft.standardRevisionIds=[extraReference]');
    assert.ok(await evaluate('vm.scheduleDraft.standardRevisionIds.includes(extraReference)'),'Selected standard is present before dependent cleanup is tested');
    await evaluate('vm.saveSchedule()');await wait('!vm.$refs.scheduleEntry.open');
    assert.equal(await evaluate('vm.draft.scheduleEntries.find(entry=>entry.id===stableSessionId).referenceStandards'),'ISO 9001:2015');
    assert.equal(await evaluate('vm.draft.scheduleEntries.find(entry=>entry.id===stableSessionId).additionalUnitMappings[0].auditorIds[0]'),ids.extraAuditor);
    await evaluate('vm.goStep(4)');await choose('secretaryId',ids.extraAuditor);
    await wait('vm.secretaryFor(vm.draft.scheduleStart)===extraAuditor');
    await evaluate('document.querySelector(".plan-selector[data-plan-selector=secretaryId] .plan-selector-clear").click()');
    await wait('vm.secretaryFor(vm.draft.scheduleStart)===""');
    // Parent removals use the chip controls and explain every affected mapping.
    await evaluate('vm.goStep(2)');await remove('referenceRevisionIds',ids.extraReference);await escape();
    assert.equal(await evaluate('vm.draft.scheduleEntries.every(entry=>!(entry.standardRevisionIds||[]).includes(extraReference))'),true);
    await evaluate('vm.goStep(3)');await remove('teamMembers',ids.extraAuditor);await escape();
    assert.equal(await evaluate('vm.draft.scheduleEntries.every(entry=>(entry.additionalUnitMappings||[]).every(mapping=>!mapping.auditorIds.includes(extraAuditor)))'),true);
    await evaluate('vm.goStep(1)');await remove('unitIds',ids.unit);await escape();
    assert.equal(await evaluate('vm.draft.scheduleEntries.find(entry=>entry.id===stableSessionId).unitId'),'', 'Removed primary unit is cleared without deleting the session');
    assert.ok(await evaluate('vm.selectionChanges.some(message=>message.includes(stableSessionId))'),'Cleanup notice identifies affected sessions');
    await evaluate('vm.goStep(4)');await wait('document.querySelector(".plan-prepare-editor").innerText.includes("Mapping needs review")');
    // Actual registered IDs are present in payloads, with no typed search labels used as record values.
    await evaluate('window.selectorPayload=vm.buildPayload()');
    assert.ok(await evaluate('selectorPayload.unitIds.every(id=>vm.data.units.some(unit=>unit.id===id))'));
    await evaluate('vm.data=JSON.parse(window.selectorOriginalData);vm.draft=JSON.parse(window.selectorOriginalDraft);vm.selectionChanges=[];vm.goStep(2)');
    await open('referenceRevisionIds');
    const savedIds = await evaluate('vm.draft.referenceRevisionIds.slice()');
    assert.deepEqual(await evaluate('selector.ids.slice()'),savedIds,'Saved exact revisions restore into chips');await escape();
    await evaluate('window.selectorReferences=vm.data.references;vm.data.references=[]');await open('referenceRevisionIds');
    assert.equal(await evaluate('selector.$refs.results.querySelector("[role=status]").innerText'),'No authorized options are available.');
    assert.equal(await evaluate('selector.$refs.input.validity.valid'),false,'Unavailable saved IDs remain invalid');await escape();
    await evaluate('vm.data.references=window.selectorReferences;vm.goStep(1);vm.selectionChanges=[]');
    const validationMeasurements=[];
    for (const mode of ['light','dark','system']) {
        await evaluate(`document.querySelector('[data-appearance="${mode}"]').click();vm.showValidation({response:{data:{errors:{'unitIds.0':['Select a covered unit still available in your administrative scope.'],'unitIds.1':['Choose another eligible registered unit.']}}}})`);
        await wait('document.querySelector(".plan-selector[data-plan-selector=unitIds] input").getAttribute("aria-invalid")==="true"');
        assert.equal(await evaluate('(()=>{const input=document.querySelector(".plan-selector[data-plan-selector=unitIds] input");return document.getElementById(input.getAttribute("aria-describedby")).textContent.includes("administrative scope")})()'),true,'Server validation is linked to the searchable input');
        assert.equal(await evaluate('document.querySelectorAll("#plan-error-unitIds").length'),1,'Array errors share one uniquely identified field message');
        assert.equal(await evaluate('document.querySelector("#plan-error-unitIds").textContent.includes("another eligible registered unit")'),true,'Grouped array messages are retained');
        await delay(200);
        const errorColors=await evaluate('(()=>{const input=document.querySelector(".plan-selector[data-plan-selector=unitIds] input"),sample=document.createElement("span");sample.style.color="var(--plan-selector-error)";input.after(sample);const expected=getComputedStyle(sample).color;sample.remove();return {actual:getComputedStyle(input).borderTopColor,expected,theme:document.documentElement.dataset.theme}})()');
        assert.equal(errorColors.actual,errorColors.expected,'Invalid field keeps the semantic error border: '+JSON.stringify(errorColors));
        const control=await evaluate('window.measurePlanContrast(".plan-selector[data-plan-selector=unitIds]")');
        assert.deepEqual(control.textFailures,[],`${width}/${mode} validation text contrast`);assert.deepEqual(control.borderFailures,[],`${width}/${mode} validation border contrast`);
        validationMeasurements.push({mode,control});
        await evaluate('vm.clearPlanFieldErrors();vm.error=""');
    }
    fs.writeFileSync(path.join(output,`selector-errors-${width}.json`),JSON.stringify(validationMeasurements,null,2));
    if (width <= 390) {
        await send('Emulation.setDeviceMetricsOverride',{width,height:544,deviceScaleFactor:1,mobile:true});
        await open('unitIds');await assertPopup('unitIds/reduced-height','system');await escape();
        await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:true});
    }
    if (width === 320) {
        await evaluate('window.originalSelectorUnits=vm.data.units.slice();vm.data.units.push(...Array.from({length:32},(_,i)=>({id:"synthetic-scroll-"+i,name:"Synthetic scroll option "+i,campusId:vm.draft.campusId,collegeId:null})))');
        await open('unitIds');
        const beforeScroll=await evaluate('[vm.$refs.editor.scrollTop,document.querySelector(".plan-prepare-body").scrollTop]');
        for(let index=0;index<36;index++)await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowDown',code:'ArrowDown',windowsVirtualKeyCode:40});
        await wait('selector.index===selector.matches.length-1 && selector.$refs.results.scrollTop>0');
        assert.deepEqual(await evaluate('[vm.$refs.editor.scrollTop,document.querySelector(".plan-prepare-body").scrollTop]'),beforeScroll,'Long-list keyboard navigation scrolls results without moving the editor');
        await escape();await evaluate('vm.data.units=window.originalSelectorUnits');
    }
    fs.writeFileSync(path.join(output,`selector-checks-${width}.json`),JSON.stringify(measurements,null,2));
    console.log(`V72 shared selectors: 11 bindings × 3 modes, exact IDs, chips, cleanup and saved selections passed at ${width}px`);
};
