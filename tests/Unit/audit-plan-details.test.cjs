const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const source = fs.readFileSync('resources/js/audit-plans.js','utf8').replace(/^import .*;\r?\n/, 'const portalDate = value => value;\n');
function fixture(axios = {}, browser = {}) {
    let make; const notifications=[];
    new Function('document','window','Alpine',source)({addEventListener: (_, fn) => fn()}, {axios,notify:(message,type)=>notifications.push({message,type}), ...browser}, {data: (name, factory) => {if(name === 'auditPlans') make = factory;}});
    const vm = make(); vm.draft = vm.blank(); vm.$nextTick = fn => fn();
    vm.notifications=notifications;
    vm.data.earliestStartDate = '2027-01-01';
    const input = () => ({value:'MM/DD/YYYY',selectionStart:0,selectionEnd:0,setCustomValidity(error){this.error=error;},setSelectionRange(start,end){this.selectionStart=start;this.selectionEnd=end;}});
    vm.$refs = {startText: input(),endText:input(),objectivesText:input(),scopeText:input()};
    return vm;
}
function edit(vm, data, type = 'insertText', field = 'scheduleStart') {
    vm.editDate(field, {target:field === 'scheduleStart' ? vm.$refs.startText : vm.$refs.endText, inputType:type, data, preventDefault(){}});
}
test('dirty audit plans confirm discarding or reloading while keeping edits on cancel', () => {
    let reloads = 0;
    const vm = fixture({}, {location: {reload() { assert.equal(vm.dirty, false); reloads++; }}});
    const dialog = open => ({open, showModal() { this.open = true; }, close() { this.open = false; }});
    vm.$refs.editor = dialog(true);
    vm.$refs.exitConfirmation = dialog(false);
    const shortcut = (key, modifiers = {}) => ({
        key, ...modifiers, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; },
    });

    const cleanRefresh = shortcut('F5');
    vm.confirmReloadShortcut(cleanRefresh);
    assert.equal(cleanRefresh.defaultPrevented, false);
    vm.closeEditor();
    assert.equal(vm.$refs.editor.open, false);

    vm.$refs.editor.showModal();
    vm.dirty = true;
    vm.closeEditor();
    assert.equal(vm.$refs.editor.open, true);
    assert.equal(vm.$refs.exitConfirmation.open, true);
    assert.equal(vm.exitAction, 'discard');
    vm.$refs.exitConfirmation.close();
    assert.equal(vm.dirty, true);

    const refresh = shortcut('r', {ctrlKey: true});
    vm.confirmReloadShortcut(refresh);
    assert.equal(refresh.defaultPrevented, true);
    assert.equal(vm.$refs.exitConfirmation.open, true);
    assert.equal(vm.exitAction, 'reload');
    vm.confirmEditorExit();
    assert.equal(vm.$refs.exitConfirmation.open, false);
    assert.equal(reloads, 1);

    vm.dirty = true;
    vm.closeEditor();
    vm.confirmEditorExit();
    assert.equal(vm.dirty, false);
    assert.equal(vm.$refs.editor.open, false);
    assert.equal(reloads, 1);
});
test('audit teams and schedule choices stay with their own plan when switching editors', () => {
    const vm = fixture();
    vm.data.currentPreparer = {id: 'atl'};
    vm.data.campuses = [{id: 'campus'}];
    vm.data.units = [{id: 'unit', campusId: 'campus'}];
    vm.data.auditors = [{id: 'a', name: 'Auditor A'}, {id: 'b', name: 'Auditor B'}];
    vm.$refs.editor = {open: false, showModal() { this.open = true; }, close() { this.open = false; }};
    const row = (id, auditor) => ({id, canEdit: true, plan: {header: {
        campusId: 'campus', unitIds: ['unit'], teamMembers: [{auditorId: auditor, independenceNotes: id}],
        scheduleEntries: [{id: `session-${id}`, type: 'audit_session', unitId: 'unit', auditorIds: [auditor]}],
    }}});
    const first = row('plan-one', 'a'), second = row('plan-two', 'b');
    vm.edit(first);
    const firstKey = vm.teamOptionsKey;
    vm.setTeamSelection(['b']);
    assert.equal(first.plan.header.teamMembers[0].auditorId, 'a');
    assert.deepEqual(vm.scheduledAuditorOptions().map(person => person.id), ['b']);
    vm.scheduleDraft = {auditorIds: ['b']};
    vm.edit(second);
    assert.notEqual(vm.teamOptionsKey, firstKey);
    assert.deepEqual(vm.teamIds, ['b']);
    assert.deepEqual(vm.draft.scheduleEntries[0].auditorIds, ['b']);
    assert.deepEqual(vm.scheduleDraft, {});
    vm.edit(first);
    assert.deepEqual(vm.teamIds, ['a']);
    assert.deepEqual(vm.draft.scheduleEntries[0].auditorIds, ['a']);
    vm.edit();
    assert.deepEqual(vm.teamIds, []);
    assert.deepEqual(vm.scheduledAuditorOptions(), []);
    assert.equal(second.plan.header.teamMembers[0].auditorId, 'b');
});
test('a late team-options response cannot change another plan with the same coverage and dates', async () => {
    const pending = [];
    const vm = fixture({get: () => new Promise(resolve => pending.push(resolve))});
    vm.data.currentPreparer = {id: 'atl'};
    vm.data.campuses = [{id: 'campus'}];
    vm.data.units = [{id: 'unit', campusId: 'campus'}];
    vm.data.auditors = [{id: 'a', name: 'Auditor A'}, {id: 'b', name: 'Auditor B'}];
    vm.$refs.editor = {open: false, showModal() { this.open = true; }};
    const row = (id, auditor) => ({id, canEdit: true, plan: {header: {
        campusId: 'campus', unitIds: ['unit'], scheduleStart: '2027-01-02', scheduleEnd: '2027-01-02',
        teamMembers: [{auditorId: auditor, independenceNotes: ''}],
    }}});
    vm.edit(row('first', 'a'));
    vm.data.iqaRegistryVersion = 1;
    const firstRequest = vm.refreshTeamOptions();
    vm.edit(row('second', 'b'));
    assert.equal(pending.length, 2);
    const response = auditors => ({data: {auditors, preparerUnitIds: ['unit'], unitContexts: {}, iqaContext: null}});
    pending[0](response([{id: 'a', name: 'Auditor A'}]));
    await firstRequest;
    assert.equal(vm.teamOptionsResult, null);
    assert.deepEqual(vm.teamIds, ['b']);
    pending[1](response([{id: 'b', name: 'Auditor B'}]));
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(vm.teamIds, ['b']);
    assert.deepEqual(vm.scheduledAuditorOptions().map(person => person.id), ['b']);
});
test('digit entry, slash advancement, arrows/caret, selected replacement, Backspace and Delete preserve fixed date slots', () => {
    const vm = fixture(), input = vm.$refs.startText;
    vm.$nextTick = () => {}; // Rapid input must not depend on a deferred caret callback.
    edit(vm,'0'); assert.equal(input.value,'0M/DD/YYYY');
    edit(vm,'2'); assert.equal(input.selectionStart,3);
    for(const digit of '292028') edit(vm,digit);
    assert.equal(input.value,'02/29/2028'); assert.equal(vm.draft.scheduleStart,'2028-02-29');
    input.setSelectionRange(9,10);edit(vm,'7'); assert.match(input.error,/real date/); assert.equal(vm.draft.scheduleStart,'');
    input.setSelectionRange(9,10);edit(vm,'8'); assert.equal(input.error,'');
    input.setSelectionRange(3,5);edit(vm,'28'); assert.equal(input.value,'02/28/2028');
    input.setSelectionRange(3,3);edit(vm,null,'deleteContentBackward'); assert.equal(input.value,'0M/28/2028'); assert.equal(input.selectionStart,1);
    edit(vm,'2');input.setSelectionRange(2,2);edit(vm,null,'deleteContentForward'); assert.equal(input.value,'02/D8/2028');
    input.setSelectionRange(0,10);edit(vm,null,'deleteContentBackward'); assert.equal(input.value,'MM/DD/YYYY'); assert.equal(vm.draft.scheduleStart,'');
});
test('paste, leap years, impossible/incomplete values and calendar changes never roll dates or retain stale persisted values', () => {
    const vm = fixture(), input=vm.$refs.startText;
    const paste=text=>vm.pasteDate('scheduleStart',{target:input,clipboardData:{getData:()=>text}});
    paste('2028-02-29');assert.equal(input.value,'02/29/2028');assert.equal(vm.draft.scheduleStart,'2028-02-29');
    paste('2/29/2027');assert.match(input.error,/real date/);assert.equal(vm.draft.scheduleStart,'');
    paste('04/31/2028');assert.match(input.error,/real date/);
    paste('12/31/2026');assert.match(input.error,/tomorrow/);
    paste('01022028');assert.equal(vm.draft.scheduleStart,'2028-01-02');
    vm.calendarDate('scheduleEnd',{value:'2028-01-03'});assert.equal(vm.$refs.endText.value,'01/03/2028');
    vm.calendarDate('scheduleEnd',{value:'2028-01-01'});assert.match(vm.$refs.endText.error,/after start/);assert.equal(vm.draft.scheduleEnd,'');
    paste('2028-01-02 extra');assert.match(input.error,/real date/);assert.equal(vm.draft.scheduleStart,'');
    input.setSelectionRange(0,input.value.length);edit(vm,null,'deleteContentBackward');assert.equal(input.value,'MM/DD/YYYY');
});
test('plan list schedules use month/day/year without changing recorded dates', () => {
    const vm=fixture();
    const row={plan:{header:{scheduleStart:'2026-12-06',scheduleEnd:'2027-01-07'}}};
    assert.equal(vm.schedule(row),'12/06/2026 to 01/07/2027');
    assert.equal(row.plan.header.scheduleStart,'2026-12-06');
    row.plan.header.scheduleEnd=''; assert.equal(vm.schedule(row), '\u2014');
    row.plan.header.scheduleEnd='legacy value'; assert.equal(vm.schedule(row),'12/06/2026 to legacy value');
});
test('daily schedule labels and automatic lunch are ordered without changing saved entries', () => {
    const vm = fixture();
    const header = {scheduleStart: '2026-12-07', scheduleEnd: '2026-12-08', scheduleEntries: [
        {id: 'afternoon', date: '2026-12-07', startTime: '13:00', type: 'audit_session'},
        {id: 'morning', date: '2026-12-07', startTime: '08:00', type: 'meeting', meetingTitle: 'Opening meeting'},
    ]};
    assert.deepEqual(vm.scheduleDaysFor(header), ['2026-12-07', '2026-12-08']);
    assert.equal(vm.scheduleDayLabel('2026-12-07', header), 'Day 1: December 7, 2026 Monday');
    assert.equal(vm.scheduleDayLabel('2026-12-08', header), 'Day 2: December 8, 2026 Tuesday');
    assert.deepEqual(vm.scheduleRows('2026-12-07', header).map(entry => entry.id), ['morning', 'lunch-2026-12-07', 'afternoon']);
    assert.equal(header.scheduleEntries.length, 2);
    assert.equal(vm.meetingTitle(header.scheduleEntries[1]), 'Opening meeting');
    assert.equal(vm.meetingTitle({type: 'meeting', participantNotes: 'Legacy context'}), 'Legacy context');
    header.scheduleEntries.push({id: 'legacy-break', date: '2026-12-07', startTime: '12:00', type: 'break'});
    assert.equal(vm.scheduleRows('2026-12-07', header).filter(entry => entry.startTime === '12:00').length, 1);
    assert.equal(vm.meetingTitle(header.scheduleEntries[2]), 'Lunch Break');
});
test('meeting title is required and saved without creating an audit assignment', () => {
    const vm = fixture();
    vm.$refs.scheduleForm = {reportValidity: () => true};
    vm.$refs.scheduleEntry = {close() {}};
    vm.scheduleEditIndex = -1;
    vm.scheduleDraft = {...vm.newScheduleEntry('2026-12-07'), type: 'meeting', meetingTitle: ''};
    vm.saveSchedule(); assert.match(vm.error, /meeting title/i); assert.equal(vm.draft.scheduleEntries.length, 0);
    vm.scheduleDraft.meetingTitle = 'Opening meeting'; vm.saveSchedule();
    assert.equal(vm.buildPayload().scheduleEntries[0].meetingTitle, 'Opening meeting');
    assert.deepEqual(vm.draft.scheduleEntries[0].auditorIds, []);
    assert.deepEqual(vm.draft.assignments, []);
});
test('one plan secretary applies to every day and old per-day assignments remain readable', () => {
    const vm = fixture();
    vm.data.currentPreparer = {id: 'atl', name: 'ATL'};
    vm.data.auditors = [{id: 'a', name: 'Auditor A', unitIds: ['unit']}];
    vm.draft.teamMembers = [{auditorId: 'a', independenceNotes: ''}];
    vm.setSecretary('a');
    assert.equal(vm.secretaryFor('2026-12-07'), 'a');
    assert.equal(vm.secretaryFor('2026-12-08'), 'a');
    assert.equal(vm.buildPayload().secretaryId, 'a');
    assert.deepEqual(vm.draft.dailySecretaries, []);
    const historical = {dailySecretaries: [{date: '2026-12-07', userId: 'a'}, {date: '2026-12-08', userId: 'atl'}]};
    assert.equal(vm.secretaryFor('2026-12-07', historical), 'a');
    assert.equal(vm.secretaryFor('2026-12-08', historical), 'atl');
    vm.setSecretary(''); assert.equal(vm.secretaryFor('2026-12-07'), '');
});
test('editing a legacy plan with different daily secretaries requires an explicit single choice', async () => {
    const vm = fixture();
    vm.data.currentPreparer = {id: 'atl', name: 'ATL'};
    vm.data.auditors = [{id: 'a', name: 'Auditor A', unitIds: ['unit']}];
    vm.draft.teamMembers = [{auditorId: 'a', independenceNotes: ''}];
    delete vm.draft.secretaryId;
    vm.draft.dailySecretaries = [{date: '2026-12-07', userId: 'a'}, {date: '2026-12-08', userId: 'atl'}];
    assert.equal(vm.legacySecretaryConflict, true);
    await vm.save(); assert.equal(vm.step, 4); assert.match(vm.error, /one secretary/);
    assert.equal(vm.secretaryFor('2026-12-07'), 'a');
    assert.equal(vm.secretaryFor('2026-12-08'), 'atl');
    vm.setSecretary('a'); assert.equal(vm.legacySecretaryConflict, false);
    assert.equal(vm.secretaryFor('2026-12-08'), 'a');
});
test('start and end time choices update together and allow either time to be cleared', () => {
    const vm = fixture();
    vm.scheduleDraft = {...vm.newScheduleEntry(''), date: '', startTime: '08:00', endTime: '09:00'};
    assert.equal(vm.timeOptionDisabled('08:00', 'endTime'), true);
    assert.equal(vm.timeOptionDisabled('09:00', 'startTime'), true);
    assert.equal(vm.timeOptionDisabled('10:00', 'startTime'), true);
    assert.equal(vm.timeOptionDisabled('10:00', 'endTime'), false);
    vm.scheduleDraft.endTime = '11:00';
    assert.equal(vm.timeOptionDisabled('10:00', 'startTime'), false);
    vm.scheduleDraft.startTime = '10:00';
    assert.equal(vm.timeOptionDisabled('09:00', 'endTime'), true);
    vm.scheduleDraft.endTime = '';
    assert.equal(vm.timeOptionDisabled('13:00', 'startTime'), false);
    vm.scheduleDraft.startTime = '';
    assert.equal(vm.timeOptionDisabled('09:00', 'endTime'), false);
});
test('used times are unavailable only on their date, allow adjacent entries, and preserve unchanged legacy overlaps', () => {
    const vm = fixture();
    vm.draft.scheduleEntries = [{id: 'busy', date: '2026-12-07', startTime: '09:00', endTime: '10:00', type: 'meeting'}];
    vm.scheduleDraft = {...vm.newScheduleEntry('2026-12-07'), startTime: '08:00', endTime: '09:00'};
    vm.scheduleEditIndex = -1;
    assert.equal(vm.timeOptionDisabled('09:30', 'startTime'), true);
    assert.equal(vm.timeOptionDisabled('09:00', 'endTime'), false);
    assert.equal(vm.timeOptionDisabled('09:30', 'endTime'), true);
    assert.equal(vm.timeOptionDisabled('10:00', 'endTime'), true);
    assert.equal(vm.timeOptionDisabled('11:00', 'endTime'), true);
    vm.scheduleDraft.endTime = '';
    assert.equal(vm.timeOptionDisabled('10:00', 'startTime'), false);
    vm.scheduleDraft.startTime = '10:00';
    assert.equal(vm.timeOptionDisabled('11:00', 'endTime'), false);
    vm.scheduleDraft.date = '2026-12-08';
    vm.scheduleDraft.startTime = '08:00';
    assert.equal(vm.timeOptionDisabled('11:00', 'endTime'), false);
    vm.scheduleDraft = {...vm.draft.scheduleEntries[0]}; vm.scheduleEditIndex = 0;
    vm.draft.scheduleEntries.push({id: 'legacy-overlap', date: '2026-12-07', startTime: '08:30', endTime: '09:30'});
    assert.equal(vm.timeOptionDisabled('09:00', 'startTime'), false);
    assert.equal(vm.timeOptionDisabled('10:00', 'endTime'), false);
    vm.draft.scheduleEntries.pop();
    vm.$refs.scheduleForm = {reportValidity: () => true}; vm.$refs.scheduleEntry = {close() {}};
    vm.scheduleEditIndex = -1; vm.scheduleDraft = {...vm.newScheduleEntry('2026-12-07'), type: 'meeting', meetingTitle: 'Conflict', startTime: '08:30', endTime: '09:30'};
    vm.saveSchedule(); assert.match(vm.error, /overlaps/); assert.equal(vm.draft.scheduleEntries.length, 1);
    vm.scheduleDraft.endTime = '09:00'; vm.saveSchedule(); assert.equal(vm.draft.scheduleEntries.length, 2);
});
test('time choices use hourly slots from 8 AM to 4 PM and preserve existing times when editing', () => {
    const vm = fixture();
    const options = vm.scheduleTimeOptions('startTime');
    assert.deepEqual(options.map(option => option.value), ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00']);
    assert.equal(options[0].label, '8:00 AM');
    assert.equal(options[options.length - 1].label, '4:00 PM');
    assert.equal(options.some(option => option.value === '08:30'), false);
    vm.draft.scheduleEntries = [{id: 'legacy', date: '2026-12-07', startTime: '07:15', endTime: '08:45'}];
    vm.scheduleEditIndex = 0;
    assert.equal(vm.scheduleTimeOptions('startTime').find(option => option.value === '07:15').label, '7:15 AM (existing)');
    assert.equal(vm.scheduleTimeOptions('startTime').some(option => option.value === '08:45'), false);
    assert.equal(vm.scheduleTimeOptions('endTime').find(option => option.value === '08:45').label, '8:45 AM (existing)');
    vm.draft.scheduleEntries.push({id: 'outside', date: '2026-12-07', startTime: '07:00', endTime: '17:00'});
    vm.scheduleEditIndex = 1;
    assert.equal(vm.scheduleTimeOptions('startTime').find(option => option.value === '07:00').label, '7:00 AM (existing)');
    assert.equal(vm.scheduleTimeOptions('endTime').find(option => option.value === '17:00').label, '5:00 PM (existing)');
    vm.scheduleEditIndex = -1;
    assert.equal(vm.scheduleTimeOptions('startTime').some(option => option.value === '07:15'), false);
});
test('numbered objectives and scopes create, renumber, merge and save items without numbering in stored text', () => {
    const vm=fixture();
    const input={value:'1. First',selectionStart:8,selectionEnd:8,
        setSelectionRange(start,end){this.selectionStart=start;this.selectionEnd=end;},
        setRangeText(text,start,end){this.value=this.value.slice(0,start)+text+this.value.slice(end);this.setSelectionRange(start+text.length,start+text.length);}};
    vm.syncNumberedItems('objectiveItems',input);
    input.setSelectionRange(0,0);vm.protectNumberedPrefix({target:input});assert.equal(input.selectionStart,3);
    input.setSelectionRange(input.value.length,input.value.length);
    vm.insertNumberedItem('objectiveItems',input);assert.equal(input.value,'1. First\n2. ');
    input.setRangeText('Second',input.selectionStart,input.selectionEnd);vm.syncNumberedItems('objectiveItems',input);
    assert.deepEqual(vm.draft.objectiveItems,['First','Second']);
    input.setSelectionRange(8,8);vm.insertNumberedItem('objectiveItems',input);
    assert.equal(input.value,'1. First\n2. \n3. Second');
    input.setRangeText('Middle',input.selectionStart,input.selectionEnd);vm.syncNumberedItems('objectiveItems',input);
    assert.deepEqual(vm.buildPayload().objectiveItems,['First','Middle','Second']);
    let prevented=false;input.setSelectionRange(input.value.indexOf('3. ')+3,input.value.indexOf('3. ')+3);
    vm.mergeNumberedItem('objectiveItems',{target:input,preventDefault(){prevented=true;}});
    assert.equal(prevented,true);assert.equal(input.value,'1. First\n2. MiddleSecond');
    input.value='One\nTwo';input.setSelectionRange(input.value.length,input.value.length);vm.syncNumberedItems('scopeItems',input);
    assert.equal(input.value,'1. One\n2. Two');assert.deepEqual(vm.buildPayload().scopeItems,['One','Two']);
    assert.equal(vm.numberedItemsText(['Legacy one','Legacy two']),'1. Legacy one\n2. Legacy two');
    vm.draft.applicableProcesses=['Existing process'];assert.deepEqual(vm.buildPayload().applicableProcesses,['Existing process']);
});
test('plan list searches IQA numbers and displays and sorts audit titles with a legacy fallback', () => {
    const vm=fixture();
    vm.data.plans=[
        {title:'Legacy document',reference:'REF-1',plan:{status:'draft',header:{cycle:'Zebra audit',iqaNumber:'IQA-2026-01',unitIds:[]}}},
        {title:'Older document',reference:'REF-2',plan:{status:'draft',header:{unitIds:[]}}},
        {title:'Another document',reference:'REF-3',plan:{status:'draft',header:{cycle:'Alpha audit',iqaNumber:'IQA-2026-02',unitIds:[]}}},
    ];
    vm.sortBy='title';
    assert.deepEqual(vm.filteredPlans.map(row=>vm.planTitle(row)),['Alpha audit','Older document','Zebra audit']);
    vm.search='iqa-2026-01';assert.deepEqual(vm.filteredPlans.map(row=>vm.planTitle(row)),['Zebra audit']);
    vm.search='alpha audit';assert.equal(vm.filteredPlans.length,1);
});
test('college filtering retains standalone offices and explicitly selected units without auto selecting campus coverage', () => {
    const vm=fixture();vm.data.units=[{id:'a',campusId:'campus',collegeId:'college'},{id:'b',campusId:'campus',collegeId:'other'},{id:'office',campusId:'campus',collegeId:null}];
    assert.deepEqual(vm.campusUnits,[]);vm.draft.campusId='campus';vm.draft.organizationGroupIds=['college'];
    assert.deepEqual(vm.discoverableUnits.map(u=>u.id),['a','office']);assert.deepEqual(vm.draft.unitIds,[]);
    vm.draft.unitIds=['b'];assert.deepEqual(vm.discoverableUnits.map(u=>u.id),['a','b','office']);
});
test('multiple campuses retain covered units until their campus is removed and round-trip legacy single campus', () => {
    const vm=fixture();
    vm.data.campuses=[{id:'a',name:'First campus'},{id:'b',name:'Second campus'}];
    vm.data.units=[{id:'unit-a',campusId:'a'},{id:'unit-b',campusId:'b'}];
    vm.data.organizationGroups=[];vm.data.auditors=[];vm.data.reviewers=[];
    vm.setCampuses(['a','b']);vm.draft.unitIds=['unit-a','unit-b'];
    assert.deepEqual(vm.campusUnits.map(unit=>unit.id),['unit-a','unit-b']);
    assert.deepEqual(vm.buildPayload().campusIds,['a','b']);
    vm.setCampuses(['b']);
    assert.equal(vm.draft.campusId,'b');assert.deepEqual(vm.draft.unitIds,['unit-b']);
    assert.equal('campusIds' in vm.buildPayload(),false);
    vm.setCampuses(['b','foreign']);assert.deepEqual(vm.selectedCampusIds,['b']);
});
test('default coverage selects eligible units across campuses and manual coverage remains under user control', () => {
    const vm=fixture();vm.data.campuses=[{id:'a',name:'First'},{id:'b',name:'Second'}];
    vm.data.units=[{id:'a1',campusId:'a'},{id:'a2',campusId:'a'},{id:'b1',campusId:'b'}];
    vm.data.organizationGroups=[];vm.data.auditors=[];vm.data.reviewers=[];
    vm.setCampuses(['a']);assert.deepEqual(vm.draft.unitIds,['a1','a2']);
    vm.setCampuses(['a','b']);assert.deepEqual(vm.draft.unitIds,['a1','a2','b1']);
    vm.setSelectAllUnits(false);vm.setPlanSelection('unitIds',['a1']);
    vm.setCampuses(['a']);assert.deepEqual(vm.draft.unitIds,['a1']);
    vm.setCampuses(['a','b']);assert.deepEqual(vm.draft.unitIds,['a1']);
    assert.equal(vm.buildPayload().selectAllUnits,false);
    vm.setSelectAllUnits(true);assert.deepEqual(vm.draft.unitIds,['a1','a2','b1']);
    assert.equal(vm.buildPayload().selectAllUnits,true);
});
test('reopening custom or changed coverage never adds units without user action', () => {
    const vm=fixture();vm.data.units=[{id:'a1',campusId:'a'},{id:'a2',campusId:'a'}];
    vm.$refs.editor={showModal(){}};
    const open=header=>vm.edit({canEdit:true,id:'saved',plan:{header:{...vm.blank(),campusId:'a',...header}}});
    open({unitIds:['a1'],selectAllUnits:true});assert.equal(vm.selectAllUnits,false);assert.deepEqual(vm.draft.unitIds,['a1']);
    open({unitIds:['a1','a2'],selectAllUnits:false});assert.equal(vm.selectAllUnits,false);
    open({unitIds:['a1','a2']});assert.equal(vm.selectAllUnits,true);
});
test('upload transport failure retries the exact request identity and draft version without creating another draft', async () => {
    const calls=[];let failures=1;
    const vm=fixture({post:async(url,body,options)=>{calls.push({url,body});options.onUploadProgress({loaded:10,total:10});if(failures--)throw Error('Lost response');return {data:{id:'plan',version:3,attachment:{revisionId:'revision',filename:'plan.pdf'}}};}});
    let saves=0;vm.persistDraft=async()=>{saves++;vm.selected='plan';vm.editing={plan:{version:2}};};
    vm.draft.campusId='campus';vm.draft.unitIds=['unit'];
    vm.uploadFile=new Blob(['%PDF-1.4 fixture']);
    await vm.uploadAttachment();assert.match(vm.uploadError,/Lost response/);assert.equal(saves,1);
    assert.deepEqual(vm.notifications,[{message:'Lost response',type:'error'}]);
    const attempt={...vm.uploadAttempt};vm.draft.cycle='New unsaved cycle after failed response';await vm.uploadAttachment();
    assert.equal(saves,1);assert.equal(calls[0].body.get('requestId'),calls[1].body.get('requestId'));assert.equal(calls[1].body.get('version'),String(attempt.version));
    assert.equal(vm.attachment.revisionId,'revision');assert.equal(vm.uploadProgress,100);assert.equal(vm.uploadFile,null);
    assert.equal(vm.dirty,true);assert.equal(vm.draft.cycle,'New unsaved cycle after failed response');
});

test('missing upload coverage notifies without an HTTP write and retains the file for a corrected retry', async () => {
    let saves=0,uploads=0;
    const vm=fixture({post:async()=>{uploads++;return {data:{id:'plan',version:2,attachment:{revisionId:'revision'}}};}});
    vm.data.attachmentPolicy={extensions:['pdf'],maxKilobytes:20480};
    vm.persistDraft=async()=>{saves++;vm.selected='plan';vm.editing={plan:{version:1}};};
    const file=new File(['%PDF-1.4 fixture'],'plan.pdf',{type:'application/pdf'});
    await vm.selectAttachment(file);
    assert.equal(saves,0);assert.equal(uploads,0);assert.equal(vm.uploading,false);
    assert.equal(vm.uploadFile,file);assert.equal(vm.uploadAttempt,null);
    assert.match(vm.notifications[0].message,/Select a campus and at least one covered unit/);
    assert.equal(vm.notifications[0].type,'error');
    vm.draft.campusId='campus';await vm.uploadAttachment();
    assert.equal(saves,0);assert.equal(vm.notifications.length,2,'Repeated attempts can notify again after dismissal');
    vm.draft.unitIds=['unit'];await vm.uploadAttachment();
    assert.equal(saves,1);assert.equal(uploads,1);assert.equal(vm.uploadError,'');assert.equal(vm.attachment.revisionId,'revision');
});

test('rejected file, draft-save failure and removal failure all use the shared popup without losing confirmed attachment state', async () => {
    const vm=fixture({post:async()=>{throw {response:{status:403,data:{message:'Coverage is no longer authorized.'}}};},delete:async()=>{throw Error('Offline');}});
    vm.data.attachmentPolicy={extensions:['pdf'],maxKilobytes:1};
    await vm.selectAttachment(new File(['text'],'plan.txt'));
    assert.match(vm.notifications.at(-1).message,/permitted file/);assert.equal(vm.uploadFile,null);
    await vm.selectAttachment(new File(['a'.repeat(1025)],'plan.pdf'));
    assert.equal(vm.notifications.length,2);assert.equal(vm.uploadFile,null);
    vm.draft.campusId='campus';vm.draft.unitIds=['unit'];
    await vm.selectAttachment(new File(['%PDF-1.4'],'plan.pdf'));
    assert.equal(vm.notifications.at(-1).message,'Coverage is no longer authorized.');assert.equal(vm.uploadAttempt,null);
    vm.attachment={revisionId:'confirmed'};vm.editing={plan:{version:1}};vm.selected='plan';
    await vm.removeAttachment();assert.equal(vm.notifications.at(-1).type,'error');assert.equal(vm.attachment.revisionId,'confirmed');
});
