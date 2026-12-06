const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const source = fs.readFileSync('resources/js/audit-plans.js', 'utf8').replace(/^import .*;\r?\n/, 'const portalDate = value => value;\n');
function factories(fakeWindow = {}) {
    const components = {};
    new Function('document', 'window', 'Alpine', source)({addEventListener: (event, callback) => callback()}, fakeWindow, {data: (name, factory) => components[name] = factory});
    return components;
}
function plan(fakeWindow = {}) {
    const vm = factories(fakeWindow).auditPlans();
    vm.data = {currentPreparer: {id: 'atl', name: 'Preparing ATL'}, campuses: [{id: 'c1'}, {id: 'c2'}],
        organizationGroups: [{id: 'g1', name: 'Group one', campusId: 'c1'}, {id: 'g2', name: 'Group two', campusId: 'c2'}],
        units: [{id: 'u1', name: 'Unit one', campusId: 'c1', collegeId: 'g1'}, {id: 'u2', name: 'Standalone office', campusId: 'c1', collegeId: null}, {id: 'u3', name: 'Unit three', campusId: 'c2', collegeId: 'g2'}],
        auditors: [{id: 'a1', name: 'Auditor one', unitIds: ['u1','u2']}, {id: 'a2', name: 'Auditor two', unitIds: ['u2']}, {id: 'a3', name: 'Auditor three', unitIds: ['u3']}],
        reviewers: [], references: [{revisionId: 'r1', documentId: 'canonical-one', reference: 'DPM-ONE', title: 'Controlled process', revisionNumber: 3, revisionKind: 'official', revisionState: 'active'}, {revisionId: 'r2', documentId: 'canonical-two', reference: 'REF-TWO', title: 'Reference standard', revisionNumber: 2, revisionKind: 'official', revisionState: 'active'}]};
    vm.draft = {...vm.blank(), campusId: 'c1', organizationGroupIds: ['g1'], unitIds: ['u1','u2'], referenceRevisionIds: ['r1','r2'],
        teamMembers: [{auditorId: 'a1', independenceNotes: 'Preserve these review notes.'}, {auditorId: 'a2', independenceNotes: 'Independent additional office.'}],
        secretaryId: 'a1', dailySecretaries: [], scheduleEntries: [{id: 'stable-joint', type: 'audit_session', date: '2027-01-02', startTime: '08:00', endTime: '09:00', processArea: 'Preserve descriptive process', unitId: 'u1', auditorIds: ['a1'], additionalUnitMappings: [{unitId: 'u2', auditorIds: ['a1','a2']}], controlledRevisionIds: ['r1'], standardRevisionIds: ['r1','r2']}, {id: 'meeting', type: 'meeting', participantGroups: ['top_management'], processArea: 'Opening'}, {id: 'break', type: 'break', endTime: '', processArea: 'Break'}]};
    return vm;
}
test('uploading a reference selects its exact working revision and requires an authorized covered unit', async () => {
    let posted;
    const vm = plan({axios:{post:async (url, data) => {posted = {url, data}; return {data:{data:{_id:'new-revision', canonicalDocumentId:'new-document',
        title:'Reference title', documentReference:'DPM-1', versionNumber:1, revisionKind:'working', revisionState:'draft', referenceKind:'dpm'}}};}}});
    vm.$refs = {referenceFile:{value:'file'}};
    vm.referenceUpload = {kind:'dpm', unitId:'u3', code:'DPM-1', title:'Reference title', file:new Blob(['x']), authorized:true};
    await vm.uploadPlanReference();
    assert.equal(posted, undefined); assert.match(vm.referenceUploadError, /covered department/);
    vm.referenceUpload.unitId = 'u1'; await vm.uploadPlanReference();
    assert.equal(posted.url, '/api/v1/documents/upload');
    assert.equal(posted.data.get('referenceKind'), 'dpm'); assert.equal(posted.data.get('repositoryArea'), 'reference_standards');
    assert.equal(posted.data.get('documentReference'), 'DPM-1');
    assert.ok(vm.draft.referenceRevisionIds.includes('new-revision')); assert.match(vm.referenceName('new-revision'), /Working draft/);
    assert.equal(vm.referenceUploadOpen, false); assert.equal(vm.dirty, true);
});
test('registering an external reference requires attestation and selects the returned official revision', async () => {
    let posted;
    const registration = {status:'atl_attested', source:'Source', sourceRevision:'2025', approvalReference:'APP-1'};
    const vm = plan({axios:{post:async (url, data) => {posted = {url, data}; return {data:{data:{_id:'official-revision', canonicalDocumentId:'doc', title:'Standard', documentReference:'STD-1', versionNumber:1, revisionKind:'official', revisionState:'active', referenceKind:'standard', externalReferenceRegistration:registration}}};}}});
    vm.$refs = {referenceFile:{value:'file'}};
    vm.referenceUpload = {kind:'standard', unitId:'u1', code:'STD-1', title:'Standard', file:new Blob(['x']), authorized:true,
        registrationMode:'external_approved', source:'Source', sourceRevision:'2025', approvalAuthority:'Authority', approvalReference:'APP-1', approvalDate:'2025-01-01', effectiveDate:'2025-01-02', approvalAttested:false};
    await vm.uploadPlanReference(); assert.equal(posted, undefined); assert.match(vm.referenceUploadError, /attest/);
    vm.referenceUpload.approvalAttested = true; await vm.uploadPlanReference();
    assert.equal(posted.data.get('registrationMode'), 'external_approved'); assert.equal(posted.data.get('approvalReference'), 'APP-1');
    assert.equal(posted.data.get('approvalAttested'), '1'); assert.ok(vm.draft.referenceRevisionIds.includes('official-revision'));
    assert.match(vm.referenceName('official-revision'), /ATL-attested external approval/);
});
function selector(multiple = true) {
    const vm = factories().auditPlanSelector({multiple, required: false, clearable: !multiple, label: 'Fixture options'});
    vm.$refs = {input: {setCustomValidity(message) {this.validation = message;}, focus() {}}, results: {style: {}}};
    vm.$nextTick = callback => callback();
    vm.$dispatch = (event, detail) => {vm.events.push(detail.value); vm.sync(vm.selectorOptions, detail.value);};
    vm.events = []; vm.sync([{id: 'registered-one', name: 'Registered name', detail: 'DPM-01 R3 Official Active'}, {id: 'registered-two', name: 'Second name'}], multiple ? [] : '');
    return vm;
}
test('shared selector filters names and exact-revision details without accepting typed labels or duplicate additions', () => {
    const vm = selector(); vm.reveal(); vm.query = 'dpm-01'; vm.term = vm.query;
    assert.equal(vm.matches[0].id, 'registered-one'); vm.choose(vm.matches[0].id);
    assert.deepEqual(vm.ids, ['registered-one']); assert.equal(vm.query, '');
    vm.choose('registered-one'); assert.equal(vm.events.length, 1);
    vm.choose('Manually entered name'); assert.equal(vm.events.length, 1);
    vm.choose('registered-two'); assert.deepEqual(vm.ids, ['registered-one','registered-two']);
    vm.remove('registered-one'); assert.deepEqual(vm.ids, ['registered-two']);
});
test('single selections restore their saved names after dismissed searches and support the existing optional clear', () => {
    const vm = selector(false); vm.choose('registered-one'); vm.reveal(); vm.query = 'Uncommitted name'; vm.term = vm.query; vm.dismiss();
    assert.equal(vm.query, 'Registered name'); assert.deepEqual(vm.ids, ['registered-one']);
    vm.clear(); assert.deepEqual(vm.ids, []); assert.equal(vm.query, '');
});
test('unavailable saved IDs remain visible and invalid until deliberately removed', () => {
    const vm = selector(); vm.sync(vm.selectorOptions, ['unavailable-one','unavailable-two']);
    assert.equal(vm.unavailable, true); assert.match(vm.$refs.input.validation, /unavailable/);
    vm.remove('unavailable-one'); assert.deepEqual(vm.ids, ['unavailable-two']);
    vm.remove('unavailable-two'); assert.deepEqual(vm.ids, []); assert.equal(vm.unavailable, false);
});
test('removing a unit clears its primary selection without deleting or promoting a stable joint session', () => {
    const vm = plan(), original = JSON.parse(JSON.stringify(vm.draft.scheduleEntries));
    vm.setPlanSelection('unitIds', ['u2']);
    const entry = vm.draft.scheduleEntries[0];
    assert.equal(vm.draft.scheduleEntries.length, 3); assert.equal(entry.id, 'stable-joint'); assert.equal(entry.unitId, ''); assert.deepEqual(entry.auditorIds, []);
    assert.equal(entry.startTime, '08:00'); assert.equal(entry.processArea, 'Preserve descriptive process');
    assert.deepEqual(entry.additionalUnitMappings, [{unitId: 'u2', auditorIds: ['a1','a2']}]);
    assert.deepEqual(vm.draft.organizationGroupIds, []); assert.equal(vm.scheduleNeedsReview(entry), true);
    assert.ok(vm.selectionChanges.some(message => message.includes('stable-joint') && message.includes('Unit one')));
    assert.deepEqual(vm.draft.scheduleEntries.slice(1), original.slice(1));
});
test('team removal cleans primary and additional auditor choices and daily secretary while retaining other notes', () => {
    const vm = plan(); vm.setTeamSelection(['a2']);
    assert.deepEqual(vm.draft.scheduleEntries[0].auditorIds, []);
    assert.deepEqual(vm.draft.scheduleEntries[0].additionalUnitMappings[0].auditorIds, ['a2']);
    assert.deepEqual(vm.draft.dailySecretaries, []);
    assert.equal(vm.draft.secretaryId, '');
    assert.equal(vm.draft.teamMembers[0].independenceNotes, 'Independent additional office.');
    assert.ok(vm.selectionChanges.some(message => message.includes('Secretary')));
});
test('changing campus removes incompatible groups, units, auditors and mappings with notices and retains meeting/break records', () => {
    const vm = plan(), protectedEntries = JSON.parse(JSON.stringify(vm.draft.scheduleEntries.slice(1)));
    vm.selectAllUnits = false;
    vm.draft.campusId = 'c2'; vm.changeCampus();
    assert.deepEqual(vm.draft.unitIds, []); assert.deepEqual(vm.draft.organizationGroupIds, []); assert.deepEqual(vm.teamIds, ['a1', 'a2']);
    assert.deepEqual(vm.draft.scheduleEntries[0].additionalUnitMappings, []);
    assert.deepEqual(vm.draft.scheduleEntries.slice(1), protectedEntries);
    assert.ok(vm.selectionChanges.length > 0);
});
test('removing an exact reference prunes both schedule reference categories and keeps descriptive process text', () => {
    const vm = plan(); vm.setPlanSelection('referenceRevisionIds', ['r2']);
    const entry = vm.draft.scheduleEntries[0];
    assert.deepEqual(entry.controlledRevisionIds, []); assert.deepEqual(entry.standardRevisionIds, ['r2']);
    assert.equal(entry.id, 'stable-joint'); assert.equal(entry.processArea, 'Preserve descriptive process');
    assert.ok(vm.selectionChanges.some(message => message.includes('DPM-ONE')));
});
test('registered parent rules keep standalone offices available and exclude duplicate explicit unit mappings', () => {
    const vm = plan(); vm.scheduleDraft = JSON.parse(JSON.stringify(vm.draft.scheduleEntries[0]));
    assert.deepEqual(vm.mappingUnitOptions().map(unit => unit.id), ['u1']);
    assert.deepEqual(vm.mappingUnitOptions(vm.scheduleDraft.additionalUnitMappings[0]).map(unit => unit.id), ['u2']);
    vm.setPlanSelection('organizationGroupIds', []); assert.ok(vm.campusUnits.some(unit => unit.id === 'u2'));
    vm.setScheduleUnit('u2'); assert.equal(vm.scheduleDraft.unitId, 'u1'); assert.match(vm.error, /distinct covered unit/);
});
test('schedule entry needs an auditee and auditor but no process text, and editing preserves older mappings', () => {
    const vm=plan();vm.$refs={scheduleForm:{reportValidity:()=>true},scheduleEntry:{close(){}}};
    vm.scheduleEditIndex=-1;vm.scheduleDraft={...vm.newScheduleEntry('2027-01-02'),startTime:'09:00',endTime:'10:00',unitId:'u1',auditorIds:['a1'],referenceStandards:'ISO 9001:2015'};
    vm.saveSchedule();assert.equal(vm.draft.scheduleEntries.at(-1).processArea,'');
    assert.equal(vm.buildPayload().scheduleEntries.at(-1).referenceStandards,'ISO 9001:2015');
    vm.scheduleEditIndex=0;vm.scheduleDraft=JSON.parse(JSON.stringify(vm.draft.scheduleEntries[0]));
    vm.saveSchedule();assert.equal(vm.draft.scheduleEntries[0].processArea,'Preserve descriptive process');
    assert.deepEqual(vm.draft.scheduleEntries[0].additionalUnitMappings,[{unitId:'u2',auditorIds:['a1','a2']}]);
    vm.scheduleEditIndex=-1;vm.scheduleDraft={...vm.newScheduleEntry('2027-01-02'),startTime:'10:00',endTime:'11:00',unitId:'u1',auditorIds:[]};
    const count=vm.draft.scheduleEntries.length;vm.saveSchedule();
    assert.equal(vm.draft.scheduleEntries.length,count);assert.match(vm.error,/auditee.*auditor/);
    vm.scheduleDraft.auditorIds=['a1','a2'];vm.saveSchedule();assert.equal(vm.draft.scheduleEntries.length,count);
    assert.match(vm.error,/exactly one/);
});
test('forged IDs and duplicate selections cannot enter new plan, team, secretary or schedule selections', () => {
    const vm = plan(); vm.setPlanSelection('unitIds', ['u1','u1']); assert.deepEqual(vm.draft.unitIds, ['u1','u2']);
    vm.setPlanSelection('referenceRevisionIds', ['canonical-one']); assert.deepEqual(vm.draft.referenceRevisionIds, ['r1','r2']);
    vm.setTeamSelection(['forged']); assert.deepEqual(vm.teamIds, ['a1','a2']);
    vm.setSecretary('a3'); assert.equal(vm.secretaryFor('2027-01-02'), 'a1');
    vm.scheduleDraft = JSON.parse(JSON.stringify(vm.draft.scheduleEntries[0]));
    vm.setScheduleSelection('auditorIds', ['forged']); assert.deepEqual(vm.scheduleDraft.auditorIds, ['a1']);
    vm.setScheduleSelection('controlledRevisionIds', ['canonical-one']); assert.deepEqual(vm.scheduleDraft.controlledRevisionIds, ['r1']);
});
test('schedule lists only selected team auditors and does not add auditors to the team', () => {
    const vm = plan(); vm.$refs = {scheduleForm: {reportValidity: () => true}, scheduleEntry: {close() {}}};
    vm.scheduleEditIndex = -1;
    vm.scheduleDraft = {...vm.newScheduleEntry('2027-01-02'), startTime: '09:00', endTime: '10:00', unitId: 'u1'};
    assert.deepEqual(vm.scheduledAuditorOptions('u1').map(person => person.id), ['a1', 'a2']);
    vm.setScheduleSelection('auditorIds', ['a3']);
    assert.deepEqual(vm.scheduleDraft.auditorIds, []);
    assert.deepEqual(vm.teamIds, ['a1', 'a2']);
    vm.setScheduleSelection('auditorIds', ['a2']);
    vm.saveSchedule();
    assert.deepEqual(vm.teamIds, ['a1', 'a2']);
    assert.deepEqual(vm.draft.scheduleEntries.at(-1).auditorIds, ['a2']);
    vm.setTeamSelection([]);
    assert.deepEqual(vm.scheduledAuditorOptions('u1'), []);
});
