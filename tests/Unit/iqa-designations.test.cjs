const {test}=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs');
const source=fs.readFileSync('resources/js/user-management.js','utf8').replace(/^import .*;\r?\n/,'const portalDate=value=>value;\n').replace('export function enhancedUserManagement','function enhancedUserManagement');
function fixture(transport={}) {
    const make=new Function('axios',source+'\nreturn enhancedUserManagement;')(transport);
    // Match resourcePage's actual composition before the asynchronous catalog arrives.
    const vm={...make({enhancedUsers:true})};vm.options={university:{key:'registered-university',name:'Registered University'},clusters:[{id:'cluster',name:'Registered cluster'}],
        campuses:[{_id:'campus',name:'Registered campus'}],colleges:[],departments:[{_id:'unit',name:'Registered office',code:'OFF',unitType:'system_office',active:true,verified:true}]};
    vm.details={_id:'person',roleId:2};vm.notifications=[];vm.showSuccessPopup=text=>vm.notifications.push(text);vm.openDesignation();
    Object.assign(vm.designationForm,{clusterId:'cluster',unitIds:['unit'],issuer:'university:registered-university',referenceNumber:'REF',title:'Designation source',documentId:'doc',revisionId:'revision',effectiveDate:'2027-01-01'});
    return vm;
}
test('personnel designation options resolve the live registered catalog after resourcePage composition',()=>{
    const vm=fixture();assert.deepEqual(vm.designationClusterOptions(),[{id:'cluster',name:'Registered cluster'}]);
    assert.equal(vm.designationUnitOptions()[0].id,'unit');assert.equal(vm.designationIssuerOptions()[0].id,'university:registered-university');
    assert.ok(vm.designationIssuerOptions().some(i=>i.id==='unit:unit'),'Registered System office issuer has no invented campus');
    vm.options.clusters=[{id:'replacement',name:'Updated registered choice'}];assert.equal(vm.designationClusterOptions()[0].id,'replacement');
});
test('reactive metadata is submitted once with exact IDs and a subsequent refresh failure remains a successful recording',async()=>{
    let release;const calls=[];const vm=fixture({post:async(url,payload)=>{calls.push({url,payload});await new Promise(r=>release=r);},get:async()=>{throw Error('Subsequent refresh failed');}});
    vm.designationForm=new Proxy(vm.designationForm,{});
    const pending=vm.recordDesignation();await vm.recordDesignation();assert.equal(calls.length,1);release();await pending;
    assert.equal(vm.designationForm,null);assert.equal(vm.designationSaving,false);assert.equal(vm.notifications.length,1);
    assert.match(vm.designationNotice,/was recorded.*could not be refreshed/);
    assert.deepEqual(calls[0].payload.authorizedScopes,[{level:'unit',organizationId:'unit'}]);assert.equal(calls[0].payload.clusterId,'cluster');
    assert.equal(calls[0].payload.personId,'person');assert.equal(calls[0].payload.verificationStatus,undefined);
});
test('rejected designation metadata retains the form and never claims a successful recording',async()=>{
    const vm=fixture({post:async()=>{throw {response:{data:{message:'Record rejected'}}};}});await vm.recordDesignation();
    assert.equal(vm.designationError,'Record rejected');assert.equal(vm.designationSaving,false);assert.ok(vm.designationForm);assert.deepEqual(vm.notifications,[]);
});
