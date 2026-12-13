import assert from 'node:assert/strict';
import { enhancedUserManagement } from '../../resources/js/user-management.js';

const raw = { _id: 'one', fullName: 'Test', email: 'user@example.test', roleId: 1,
  administrativeScopes: [{level: 'unit', organizationId: '0123456789abcdef01234567'}] };
const reactiveScopes = new Proxy(raw.administrativeScopes, {});
const reactiveRow = new Proxy(raw, { get(target, key) {
  return key === 'administrativeScopes' ? reactiveScopes : target[key];
}});
globalThis.Alpine = {raw: value => value === reactiveRow ? raw : value};
const vm = enhancedUserManagement({enhancedUsers: true});
let opened = 0;
vm.refreshUserOptions = async () => {};
vm.closeUserMenu = () => {};
vm.$refs = {userEditor: {showModal() { opened++; }}};
vm.startUserEdit(reactiveRow);
vm.startUserEdit(reactiveRow);
assert.equal(opened, 2, 'the edit dialog reopens with reactive administrative scopes');
assert.deepEqual(vm.userForm.administrativeScopes, raw.administrativeScopes);
console.log('Edit dialog opened twice with reactive scope data.');
