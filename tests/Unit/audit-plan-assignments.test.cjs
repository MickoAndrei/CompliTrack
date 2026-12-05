const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const source = fs.readFileSync('resources/js/audit-plans.js', 'utf8').replace(/^import .*;\r?\n/, 'const portalDate = value => value;\n');
function fixture(get) {
    let factory;
    const document = {addEventListener: (event, callback) => callback()};
    const window = {axios: {get}, location: {search: ''}};
    new Function('document', 'window', 'Alpine', source)(document, window, {data: (name, value) => factory = value});
    const vm = factory();
    vm.detailId = 'selected-plan';
    return vm;
}
const result = id => ({data: {data: [{id}], summary: {total: 1}, filters: {units: [], auditors: []}, meta: {page: 1, lastPage: 1, total: 1}}});
test('a slower previous plan/filter response cannot replace the current register', async () => {
    const pending = [];
    const vm = fixture((url, options) => new Promise(resolve => pending.push({url, options, resolve})));
    const first = vm.loadAssignments(); vm.detailId = 'next-plan'; const second = vm.loadAssignments();
    assert.equal(pending[0].options.signal.aborted, true);
    pending[1].resolve(result('current')); await second;
    pending[0].resolve(result('previous')); await first;
    assert.equal(vm.assignmentData.data[0].id, 'current');
    assert.match(pending[1].url, /next-plan\/assignments$/);
});
test('closing the dialog invalidates a response even if transport cancellation is ignored', async () => {
    let resolve;
    const vm = fixture(() => new Promise(done => resolve = done));
    const pending = vm.loadAssignments(); vm.cancelAssignmentLoad(); resolve(result('closed')); await pending;
    assert.deepEqual(vm.assignmentData.data, []); assert.equal(vm.assignmentsLoading, false);
});
test('authorization failure clears retained records, filter names and counts, and retry recovers', async () => {
    let denied = true;
    const vm = fixture(async () => {if (denied) throw {response: {status: 403, data: {message: 'Current scope does not permit this register.'}}}; return result('restored');});
    vm.assignmentData = result('previous').data;
    await vm.loadAssignments();
    assert.deepEqual(vm.assignmentData.data, []); assert.deepEqual(vm.assignmentData.summary, {});
    assert.match(vm.assignmentsError, /Current scope/); assert.equal(vm.assignmentsLoading, false);
    denied = false; await vm.loadAssignments(); assert.equal(vm.assignmentData.data[0].id, 'restored');
});
test('historical reads use the dedicated scoped endpoint and preserve filters and pagination', async () => {
    let request;
    const vm = fixture(async (url, options) => {request = {url, options}; return result('legacy');});
    vm.historicalView = true; vm.assignmentFilters.search = 'Legacy auditor'; await vm.loadAssignments(2);
    assert.equal(request.url, '/api/v1/audit-plans/historical-assignments');
    assert.equal(request.options.params.search, 'Legacy auditor'); assert.equal(request.options.params.page, 2);
    assert.equal(request.options.params.perPage, 10);
});
