const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const source=fs.readFileSync('resources/js/audit-plans.js','utf8').replace(/^import .*;\r?\n/,'const portalDate=value=>value;\n');
function fixture(get) {
    let make;
    new Function('document','window','Alpine',source)({addEventListener:(_,fn)=>fn()},{axios:{get}},{data:(name,factory)=>{if(name==='auditPlans')make=factory;}});
    const vm=make();vm.$refs={editor:{open:true}};
    vm.data={iqaRegistryVersion:1,currentPreparer:{id:'atl',name:'Preparing ATL'},reviewers:[],references:[],campuses:[{id:'campus'}],organizationGroups:[],
        units:[{id:'u1',name:'Primary',campusId:'campus'},{id:'u2',name:'Joint office',campusId:'campus'}],
        auditors:[{id:'a1',name:'First',unitIds:['u1']},{id:'a2',name:'Second',unitIds:['u2']}]};
    vm.draft={...vm.blank(),campusId:'campus',unitIds:['u1','u2'],scheduleStart:'2027-01-02',scheduleEnd:'2027-01-02',
        teamMembers:[{auditorId:'a1',independenceNotes:'Retain valid note'},{auditorId:'a2',independenceNotes:'Removed eligibility'}],
        dailySecretaries:[{date:'2027-01-02',userId:'a2'}],scheduleEntries:[{id:'stable-joint',date:'2027-01-02',startTime:'08:00',endTime:'09:00',type:'audit_session',processArea:'Retain process',unitId:'u1',auditorIds:['a1'],additionalUnitMappings:[{unitId:'u2',auditorIds:['a2']}],controlledRevisionIds:[],standardRevisionIds:[]}]};
    return vm;
}
const response=()=>({data:{auditors:[{id:'a1',name:'First',unitIds:['u1'],designations:[],detail:'Synthetic cluster / Home office'}],
    preparerUnitIds:['u1','u2'],unitContexts:{u1:{recorded:null,authorization:null},u2:{recorded:null,authorization:null}},campusContext:{recorded:{clusterName:'Synthetic Alpha',verificationStatus:'unverified'}},iqaContext:null}});

test('server campus eligibility clears incompatible team, secretary and exact unit mappings while retaining stable joint session information',async()=>{
    const vm=fixture(async()=>response());await vm.refreshTeamOptions();
    assert.equal(vm.dirty,true);assert.deepEqual(vm.teamIds,['a1']);assert.deepEqual(vm.draft.dailySecretaries,[]);
    const entry=vm.draft.scheduleEntries[0];assert.equal(entry.id,'stable-joint');assert.equal(entry.processArea,'Retain process');assert.equal(entry.date,'2027-01-02');
    assert.deepEqual(entry.auditorIds,['a1']);assert.deepEqual(entry.additionalUnitMappings,[{unitId:'u2',auditorIds:[]}]);
    assert.equal(vm.draft.teamMembers[0].independenceNotes,'Retain valid note');assert.equal(vm.scheduledAuditorOptions('u2').length,0);
    assert.ok(vm.selectionChanges.some(s=>s.includes('stable-joint')));assert.equal(vm.campusClusterLabel,'Synthetic Alpha · unverified');
});
test('eligibility lookup failure preserves proposed records but offers no stale selectable auditors',async()=>{
    const vm=fixture(async()=>{throw {response:{data:{message:'Scope denied'}}};});const before=JSON.stringify(vm.draft);
    await vm.refreshTeamOptions();assert.equal(JSON.stringify(vm.draft),before);assert.equal(vm.teamOptionsError,'Scope denied');assert.deepEqual(vm.eligibleTeamOptions,[]);
    await vm.save();assert.equal(vm.error,'Scope denied');
});
test('late eligibility reads cannot replace a newer campus result or alter a closed editor',async()=>{
    const pending=[];const vm=fixture(()=>new Promise(resolve=>pending.push(resolve)));
    const first=vm.refreshTeamOptions();const second=vm.refreshTeamOptions();pending[1](response());await second;
    const latest=vm.teamOptionsResult;pending[0]({data:{...response().data,auditors:[]}});await first;assert.equal(vm.teamOptionsResult,latest);
    const third=vm.refreshTeamOptions();vm.$refs.editor.open=false;pending[2](response());await third;assert.equal(vm.teamOptionsResult,null);
});
test('membership changes are announced on an editable draft and do not replace stable session identities',async()=>{
    const vm=fixture(async()=>response());vm.draft.iqaContext={unitMemberships:{u1:{id:'old'}},designations:{}};
    await vm.refreshTeamOptions();assert.equal(vm.draft.iqaContext,undefined);assert.equal(vm.dirty,true);
    assert.ok(vm.selectionChanges.some(s=>s.includes('IQA Cluster relationship changed')));assert.equal(vm.draft.scheduleEntries[0].id,'stable-joint');
});
test('invalid preparing ATL designation removes incompatible proposals without enabling save or additional unit assignments',async()=>{
    const vm=fixture(async()=>({data:{...response().data,preparerUnitIds:[],auditors:[]}}));await vm.refreshTeamOptions();
    assert.match(vm.teamOptionsError,/preparing ATL/);assert.deepEqual(vm.teamIds,[]);assert.deepEqual(vm.draft.scheduleEntries[0].auditorIds,[]);
    assert.equal(vm.draft.scheduleEntries[0].id,'stable-joint');await vm.save();assert.match(vm.error,/preparing ATL/);
});

test('pending parent revalidation retains valid team choices and immediately clears only removed unit mappings',()=>{
    const vm=fixture(async()=>response());vm.teamOptionsResult={...response().data,key:vm.teamOptionsKey};
    vm.setPlanSelection('unitIds',['u1']);
    assert.deepEqual(vm.teamIds,['a1','a2']);assert.deepEqual(vm.draft.scheduleEntries[0].additionalUnitMappings,[]);
    assert.deepEqual(vm.draft.scheduleEntries[0].auditorIds,['a1']);assert.equal(vm.draft.scheduleEntries[0].id,'stable-joint');
});

test('reopening an unchanged draft ignores object-key order and retains its membership snapshot without false change notices',async()=>{
    const one={id:'m1',clusterName:'One'},two={id:'m2',clusterName:'Two'};
    const data={...response().data,auditors:[{id:'a1',name:'First',unitIds:['u1'],designations:[]},{id:'a2',name:'Second',unitIds:['u2'],designations:[]}],
        unitContexts:{u1:{recorded:one},u2:{recorded:two}},iqaContext:{designations:{}}};
    const vm=fixture(async()=>({data}));vm.draft.iqaContext={unitMemberships:{u2:{clusterName:'Two',id:'m2'},u1:{clusterName:'One',id:'m1'}},designations:{}};
    vm.dirty=false;await vm.refreshTeamOptions();assert.ok(vm.draft.iqaContext);assert.equal(vm.dirty,false);
    assert.deepEqual(vm.selectionChanges,[]);assert.deepEqual(vm.teamIds,['a1','a2']);
});
