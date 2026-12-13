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
    vm.detailId = '0123456789abcdef01234567';
    return vm;
}
const result = id => ({data: {data: [{id}], summary: {total: 1}, filters: {units: [], auditors: []}, meta: {page: 1, lastPage: 1, total: 1}}});
test('a slower previous plan/filter response cannot replace the current register', async () => {
    const pending = [];
    const vm = fixture((url, options) => new Promise(resolve => pending.push({url, options, resolve})));
    const first = vm.loadAssignments(); vm.detailId = 'abcdef0123456789abcdef01'; const second = vm.loadAssignments();
    assert.equal(pending[0].options.signal.aborted, true);
    pending[1].resolve(result('current')); await second;
    pending[0].resolve(result('previous')); await first;
    assert.equal(vm.assignmentData.data[0].id, 'current');
    assert.match(pending[1].url, /abcdef0123456789abcdef01\/assignments$/);
});
test('closing the dialog invalidates a response even if transport cancellation is ignored', async () => {
    let resolve;
    const vm = fixture(() => new Promise(done => resolve = done));
    const pending = vm.loadAssignments(); vm.cancelAssignmentLoad(); resolve(result('closed')); await pending;
    assert.deepEqual(vm.assignmentData.data, []); assert.equal(vm.assignmentsLoading, false);
});
test('selecting assignments loads the selected plan once and does not duplicate an in-flight request', async () => {
    const pending = [];
    const vm = fixture((url, options) => new Promise(resolve => pending.push({url, options, resolve})));
    const first = vm.openAssignmentsTab();
    assert.equal(vm.detailTab, 'assignments'); assert.equal(pending.length, 1);
    assert.equal(vm.openAssignmentsTab(), undefined); assert.equal(pending.length, 1);
    pending[0].resolve(result('active')); await first;
    assert.equal(vm.assignmentLoadedTarget, '0123456789abcdef01234567');
});
test('an unauthorized response clears retained records and does not offer a misleading retry', async () => {
    let calls = 0;
    const vm = fixture(async () => {calls++; throw {response: {status: 403, data: {message: 'Current scope does not permit this register.'}}};});
    vm.assignmentData = result('previous').data;
    await vm.loadAssignments();
    assert.deepEqual(vm.assignmentData.data, []); assert.deepEqual(vm.assignmentData.summary, {});
    assert.match(vm.assignmentsError, /not authorized/); assert.equal(vm.assignmentsAccessDenied, true);
    assert.equal(vm.assignmentsRetryable, false); assert.equal(vm.assignmentsLoading, false);
    await vm.retryAssignments(); assert.equal(calls, 1);
});
test('a valid retry clears a server error, reloads the same plan and restores the register', async () => {
    let fail = true, requestUrl;
    const vm = fixture(async url => {requestUrl = url; if (fail) throw {response: {status: 500}}; return result('restored');});
    await vm.loadAssignments();
    assert.equal(vm.assignmentsError, 'Unable to load assignments. Please try again.');
    assert.equal(vm.assignmentsLoading, false); assert.equal(vm.assignmentData.data.length, 0);
    fail = false; await vm.retryAssignments();
    assert.equal(requestUrl, '/api/v1/audit-plans/0123456789abcdef01234567/assignments');
    assert.equal(vm.assignmentData.data[0].id, 'restored'); assert.equal(vm.assignmentsError, '');
});
test('an absent or malformed plan ID never reaches the API', async () => {
    let calls = 0;
    const vm = fixture(async () => {calls++; return result('unexpected');});
    vm.detailId = null; await vm.loadAssignments();
    assert.equal(calls, 0); assert.equal(vm.assignmentsLoading, false);
    assert.deepEqual(vm.assignmentData.data, []); assert.match(vm.assignmentsError, /selected audit plan is unavailable/);
});
test('historical reads use the dedicated scoped endpoint and preserve filters and pagination', async () => {
    let request;
    const vm = fixture(async (url, options) => {request = {url, options}; return result('legacy');});
    vm.historicalView = true; vm.assignmentFilters.search = 'Legacy auditor'; await vm.loadAssignments(2);
    assert.equal(request.url, '/api/v1/audit-plans/historical-assignments');
    assert.equal(request.options.params.search, 'Legacy auditor'); assert.equal(request.options.params.page, 2);
    assert.equal(request.options.params.perPage, 10);
});
