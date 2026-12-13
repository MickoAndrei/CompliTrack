const { test } = require('node:test'), assert = require('node:assert/strict'), fs = require('node:fs'), vm = require('node:vm');
function fixture() {
    let factory; const pending = [];
    const context = {Intl, Date, AbortController, document:{addEventListener:(_,fn)=>fn()}, window:{Alpine:{data:(_,fn)=>{factory=fn;}},axios:{get:(url,config)=>new Promise((resolve,reject)=>pending.push({url,config,resolve,reject}))}}};
    const source = fs.readFileSync('resources/js/qms-archives.js','utf8').replace(/^import .*;\r?\n/gm,'');
    vm.runInNewContext(fs.readFileSync('resources/js/portal-date.js','utf8').replace('export function','function')+'\n'+source,context);
    const app=factory(), dialog=()=>({open:false,showModal(){this.open=true;}});
    app.$refs={details:dialog(),folderDetails:dialog()};
    return {app,pending};
}

function workspaceFixture() {
    const {app} = fixture();
    app.collegeId = 'college'; app.unitId = 'unit';
    app.tree.colleges = [{_id:'college',name:'College',code:'CET'}];
    app.tree.units = [{_id:'unit',collegeId:'college',unitType:'department',name:'Department'}];
    const folder = (_id,parentId,userManaged=false,extra={}) => ({_id,parentId,userManaged,collegeId:'college',unitType:'department',name:_id,...extra});
    app.tree.categories = [folder('system',null),folder('system-child','system'),folder('workspace','system-child',true),
        folder('direct',null,true),folder('nested','workspace',true),folder('hidden-nested','workspace'),folder('deep','hidden-nested',true)];
    return {app,folder};
}

test('Workspace browsing exposes user folders through hidden categories without flattening user folders',()=>{
    const {app} = workspaceFixture();
    assert.equal(app.categories.map(folder=>folder._id).join(','),'workspace,direct');
    app.categoryId = 'workspace';
    assert.equal(app.categories.map(folder=>folder._id).join(','),'nested,deep');
    app.categoryId = 'system';
    assert.equal(app.categories.map(folder=>folder._id).join(','),'workspace','Legacy category links retain their visible descendants');
    app.categoryId = ''; app.search = 'workspace';
    assert.equal(app.categories.map(folder=>folder._id).join(','),'workspace');
});

test('Breadcrumbs and Up use visible workspace ancestors while legacy category links remain usable',async()=>{
    const {app} = workspaceFixture();
    app.categoryId = 'deep'; app.load = async()=>{};
    assert.equal(app.breadcrumbs.map(crumb=>crumb.name).join('/'),'My Drive/CET/Department/workspace/deep');
    await app.navigateUp();
    assert.equal(app.categoryId,'workspace');
    await app.navigateUp();
    assert.equal(app.categoryId,'');
    app.categoryId = 'system-child';
    assert.equal(app.breadcrumbs.map(crumb=>crumb.name).join('/'),'My Drive/CET/Department/system-child');
    await app.navigateUp();
    assert.equal(app.categoryId,'');
});

test('Hidden-category traversal stops at repository, scope, missing-parent and cycle boundaries',()=>{
    const {app,folder} = workspaceFixture();
    app.tree.categories = [
        folder('repository',null,false,{folderPolicy:'notes'}),folder('under-repository','repository',true),
        folder('other-unit',null,false,{departmentId:'other'}),folder('under-other-unit','other-unit',true),
        folder('other-college',null,false,{collegeId:'other'}),folder('under-other-college','other-college',true),
        folder('other-type',null,false,{unitType:'office'}),folder('under-other-type','other-type',true),
        folder('missing-parent','missing',true),folder('loop-a','loop-b'),folder('loop-b','loop-a'),folder('under-loop','loop-a',true),
    ];
    assert.equal(app.categories.length,0);
});

test('Super Admin sees the current cycle in My Drive and all cycle roots in Audit Records', async()=>{
    const {app,pending}=fixture();
    app.tree={canViewDocuments:false,units:[{_id:'department',name:'Department'}],categories:[],repositoryFolders:[
        {_id:'current',parentId:null,name:'Internal Quality Audit August 2026',currentCycle:true,auditRelated:true},
        {_id:'past',parentId:null,name:'Internal Quality Audit August 2025',currentCycle:false,auditRelated:true},
        {_id:'campus',parentId:'current',name:'USTP Claveria',auditRelated:true},
    ]};
    assert.equal(app.repositoryChildren.map(f=>f._id).join(','),'current');
    assert.equal(app.folders.length,0);assert.equal(app.categories.length,0);
    await app.switchView('cycles');
    assert.equal(app.repositoryChildren.map(f=>f._id).join(','),'current,past');
    await app.openRepositoryFolder(app.tree.repositoryFolders[0]);
    assert.equal(app.repositoryChildren.map(f=>f._id).join(','),'campus');
    assert.equal(app.breadcrumbs.map(f=>f.name).join('/'),'Audit Records/Internal Quality Audit August 2026');
    assert.equal(pending.length,0);assert.equal(app.documents.length,0);
});
test('Assigned Audits shows only the current auditor’s assignment folders', async()=>{
    const {app,pending}=fixture();
    app.tree={actorId:'me',units:[],categories:[],assignedAudits:[{_id:'audit'}],repositoryFolders:[
        {_id:'cycle',parentId:null,name:'Internal Quality Audit August 2026',cycleRoot:true,auditRelated:true,navigationOnly:true},
        {_id:'workspace',parentId:'campus',name:'02 Auditor Workspaces',workspaceArea:true,workspaceRoot:true,navigationOnly:true},
        {_id:'me',parentId:'workspace',name:'My name',workspaceArea:true,auditorId:'me',navigationOnly:true},
        {_id:'other',parentId:'workspace',name:'Other auditor',workspaceArea:true,auditorId:'other'},
        {_id:'assigned',parentId:'me',name:'My department',folderPolicy:'notes',auditAssignmentId:'audit',navigationOnly:true},
        {_id:'child',parentId:'assigned',name:'Working notes',folderPolicy:'notes',auditAssignmentId:'audit',navigationOnly:true},
        {_id:'foreign',parentId:'other',name:'Other department',folderPolicy:'notes',auditAssignmentId:'other-audit'},
    ]};
    await app.switchView('assigned');
    assert.equal(app.repositoryChildren.map(folder=>folder._id).join(','),'assigned');
    await app.openRepositoryFolder(app.tree.repositoryFolders[4]);
    assert.equal(app.repositoryChildren.map(folder=>folder._id).join(','),'child');
    assert.equal(pending.length,0,'Navigation containers do not request files');
    app.tree.assignedAudits = [];
    await app.switchView('assigned');
    assert.equal(app.repositoryChildren.length, 0, 'No workspace or department is shown without an active assignment');
});

test('ATL auditor view groups only authorized assignment folders beneath auditor names', async()=>{
    const {app,pending}=fixture();
    app.tree={canViewDocuments:true,canManageOrganization:true,units:[],categories:[],auditorWorkspaces:[
        {_id:'person',name:'Auditor One',assignmentIds:['audit']}, {_id:'empty',name:'Auditor Two',assignmentIds:[]}],repositoryFolders:[
        {_id:'person-old',name:'Old container',parentId:'workspace',auditorId:'person',workspaceArea:true,navigationOnly:true},
        {_id:'person-other-cycle',name:'Old container again',parentId:'other-workspace',auditorId:'person',workspaceArea:true,navigationOnly:true},
        {_id:'assignment',name:'Department',parentId:'person-old',auditorId:'person',auditAssignmentId:'audit',folderPolicy:'notes',navigationOnly:true},
        {_id:'child',name:'Working notes',parentId:'assignment',auditorId:'person',auditAssignmentId:'audit',folderPolicy:'notes',permissions:{view:true}},
        {_id:'wrong-audit',name:'Outside scope',auditorId:'person',auditAssignmentId:'other',folderPolicy:'notes'},
        {_id:'other-person',name:'Other auditor',auditorId:'other',auditAssignmentId:'audit',folderPolicy:'notes'}]};
    await app.switchView('auditors');
    assert.equal(app.repositoryChildren.map(folder=>folder.name).join(','),'Auditor One,Auditor Two');
    assert.equal(!!app.canNew,false);
    const rootLoad = app.openRepositoryFolder(app.repositoryChildren[0]);
    assert.equal(pending[0].config.params.workspaceAuditorId,'person');
    assert.equal(pending[0].config.params.categoryId,undefined);
    pending[0].resolve({data:{data:[{_id:'root-file',title:'Direct file'}],meta:{currentPage:1,lastPage:1,total:1}}}); await rootLoad;
    assert.equal(app.documents[0]._id,'root-file');
    assert.equal(app.repositoryChildren.map(folder=>folder._id).join(','),'assignment');
    assert.equal(app.breadcrumbs.map(folder=>folder.name).join('/'),'Auditors/Auditor One');
    await app.openRepositoryFolder(app.repositoryChildren[0]);
    assert.equal(app.repositoryChildren.map(folder=>folder._id).join(','),'child');
    const load=app.openRepositoryFolder(app.repositoryChildren[0]);
    assert.equal(pending[1].config.params.workspaceAuditorId,'person');
    assert.equal(pending[1].config.params.view,'auditors');
    pending[1].resolve({data:{data:[],meta:{currentPage:1,lastPage:1,total:0}}}); await load;
    await app.navigateUp();
    assert.equal(app.repositoryFolder._id,'assignment');
});

test('Recent always requests five files from the first page', async()=>{
    const {app,pending}=fixture();
    const request=app.switchView('recent');
    assert.equal(pending[0].config.params.perPage,5);assert.equal(pending[0].config.params.page,1);
    pending[0].resolve({data:{data:[],meta:{currentPage:1,lastPage:1,total:0}}});await request;
    assert.equal(app.emptyMessage,'No recently opened files yet.');
});

test('Document details open immediately; late results cannot replace the newer selection', async()=>{
    const {app,pending}=fixture();
    const first=app.inspect({_id:'old'});
    assert.equal(app.$refs.details.open,true);assert.equal(app.detailLoading,true);assert.equal(app.detail,null);
    const second=app.inspect({_id:'new'});
    pending[1].resolve({data:{data:{_id:'new'},versions:[],activity:[]}});await second;
    pending[0].resolve({data:{data:{_id:'old'},versions:[],activity:[]}});await first;
    assert.equal(app.detail._id,'new');assert.equal(app.detailLoading,false);
});
test('Folder failure is visible in the open dialog and retry replaces the error',async()=>{
    const {app,pending}=fixture();const folder={_id:'folder'};
    const first=app.inspectFolder(folder);assert.equal(app.$refs.folderDetails.open,true);assert.equal(app.folderDetailLoading,true);
    pending[0].reject({response:{data:{message:'Folder access changed'}}});await first;
    assert.equal(app.folderDetailError,'Folder access changed');assert.equal(app.folderDetailLoading,false);
    const retry=app.inspectFolder(app.folderDetailTarget);pending[1].resolve({data:{data:{name:'Current folder'}}});await retry;
    assert.equal(app.folderDetail.name,'Current folder');assert.equal(app.folderDetailError,'');
});
