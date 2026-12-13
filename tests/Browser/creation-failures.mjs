import assert from 'node:assert/strict';
import { enhancedUserManagement } from '../../resources/js/user-management.js';

const notices = [];
globalThis.window = { notify: (...args) => notices.push(args) };
globalThis.Alpine = { raw: value => value };
await import('../../public/js/organization-registry.js');

const registry = window.organizationRegistry();
let closed = 0, refreshed = 0;
registry.$refs = { organizationEditor: { close() { closed++; } } };
registry.form = { level: 'unit', name: 'Department', code: 'DEPT', parentId: 'parent', kind: 'academic_department' };
registry.parentSearch = 'Selected college';
registry.load = async () => { refreshed++; };
registry.api = async () => { throw new Error('Organization code already exists in this campus.'); };
await registry.create();
assert.equal(closed, 0);
assert.equal(refreshed, 0);
assert.equal(notices.length, 0);
assert.equal(registry.form.name, 'Department');
assert.equal(registry.form.parentId, 'parent');
assert.match(registry.error, /already exists/);
assert.equal(registry.busy, false);

let releaseWrite, writes = 0;
registry.api = () => { writes++; return new Promise(resolve => { releaseWrite = resolve; }); };
registry.load = async () => { throw new Error('Refresh failed after save'); };
const saving = registry.create();
await registry.create();
assert.equal(writes, 1, 'a pending submission cannot be sent twice');
releaseWrite({ data: {} });
await saving;
assert.equal(closed, 1);
assert.equal(registry.error, '');
assert.match(registry.loadError, /change was saved/);
assert.deepEqual(notices, [['Saved.', 'success']]);
assert.equal(registry.busy, false);

const users = enhancedUserManagement({ enhancedUsers: true });
let userClosed = 0, userRefreshed = 0;
users.$refs = { userEditor: { close() { userClosed++; }, querySelector() { return null; } } };
users.$nextTick = callback => callback();
users.userForm.fullName = 'Test account'; users.userForm.email = 'test@example.test';
users.showSuccessPopup = (...args) => notices.push(args);
users.load = async () => { userRefreshed++; };
globalThis.axios = { post: async () => { throw { response: { data: { message: 'The account was not created.', errors: { email: ['Synthetic failure'] } } } }; } };
const randomUUID = crypto.randomUUID;
try { crypto.randomUUID = undefined; await users.saveUser(); }
finally { crypto.randomUUID = randomUUID; }
assert.match(users.creationRequestKey, /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/, 'UUID fallback uses secure random bytes');
assert.equal(userClosed, 0);
assert.equal(userRefreshed, 0);
assert.equal(notices.length, 1);
assert.equal(users.formError, 'The account was not created.');
assert.deepEqual(users.fieldErrors, { email: ['Synthetic failure'] });
assert.equal(users.userForm.email, 'test@example.test');
assert.equal(users.saving, false);

axios.post = () => { writes++; return new Promise(resolve => { releaseWrite = resolve; }); };
users.load = async () => { throw new Error('Refresh failed after save'); };
const savingUser = users.saveUser();
await users.saveUser();
assert.equal(writes, 2, 'only one user request is sent while saving');
releaseWrite({ data: { message: 'User created.' } });
await savingUser;
assert.equal(userClosed, 1);
assert.equal(users.formError, '');
assert.match(users.error, /user was saved/);
assert.deepEqual(notices.at(-1), ['User created.', 'success']);
assert.equal(users.saving, false);
// Exercise the real loader: it handles errors internally rather than throwing to saveUser.
users.load = enhancedUserManagement({ enhancedUsers: true }).load;
axios.get = async () => { throw { response: { status: 503, data: { message: 'Registry unavailable' } } }; };
axios.post = async () => ({ data: { message: 'User created.' } });
await users.saveUser();
assert.equal(userClosed, 2);
assert.match(users.error, /user was saved, but the list could not be refreshed/);
assert.equal(users.formError, '');
assert.deepEqual(notices.at(-1), ['User created.', 'success']);

const submissions = [];
axios.post = async (url, payload, options) => {
    submissions.push({payload:structuredClone(payload),key:options.headers['Idempotency-Key']});
    if (submissions.length === 1) throw new Error('Response lost');
    return {data:{message:'The original user creation succeeded.'}};
};
await users.saveUser();
assert.equal(users.creationOutcomeUnknown, true);
assert.match(users.formError, /could not be confirmed/);
assert.equal(userClosed, 2);
users.userForm.fullName = 'A later edit must not change the unconfirmed request';
await users.reviewUser();
assert.equal(userClosed, 3);
assert.equal(users.creationOutcomeUnknown, false);
assert.deepEqual(submissions[0], submissions[1], 'an unconfirmed request retries the original payload and identifier');
assert.match(submissions[0].key, /^[a-f0-9-]{36}$/);
console.log('PASS: failed writes preserve forms; duplicate clicks and response-loss retries are safe; real loader failures retain confirmed save status.');
