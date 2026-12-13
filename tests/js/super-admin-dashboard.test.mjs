import test from 'node:test';
import assert from 'node:assert/strict';

let init;
globalThis.document = { addEventListener: (event, callback) => { if (event === 'alpine:init') init = callback; } };
let dashboard;
globalThis.window = { Alpine: { data: (name, factory) => { if (name === 'superAdminDashboard') dashboard = factory; } } };
const { healthExplanation, serviceExplanation } = await import('../../resources/js/super-admin-dashboard.js');
init();

test('accounts not active uses the existing included account totals and handles missing data', () => {
    const vm = dashboard();
    assert.equal(vm.inactiveAccounts, 'Unknown');
    vm.data = { stats: { totalUsers: 12, activeUsers: 10 } };
    assert.equal(vm.inactiveAccounts, 2);
    vm.data.stats.activeUsers = 13;
    assert.equal(vm.inactiveAccounts, 'Unknown');
});

test('health explanation names failing services and distinguishes missing evidence', () => {
    const components = [{ name: 'MongoDB', status: 'Operational' }, { name: 'ONLYOFFICE', status: 'Unavailable' }];
    assert.match(healthExplanation('Degraded', components), /ONLYOFFICE/);
    assert.doesNotMatch(healthExplanation('Degraded', components), /MongoDB/);
    assert.match(healthExplanation('Unknown', components), /cannot be confirmed/);
    assert.match(serviceExplanation(components[1], 'Unavailable'), /editor service/);
    assert.match(serviceExplanation(components[1], 'Unknown'), /could not be confirmed/);
    assert.match(serviceExplanation(components[1], 'Not monitored'), /configured/);
    const vm = dashboard();
    vm.health = { overall: 'Degraded', components, checkedAt: new Date().toISOString() };
    vm.clock = Date.now() + 180000;
    assert.equal(vm.overallStatus, 'Unknown');
    assert.doesNotMatch(vm.healthExplanation, /ONLYOFFICE/);
});
