const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');

test('read-only registry loads organizations without requesting admin accounts', async () => {
    const context = { window: {} };
    runInNewContext(readFileSync('public/js/organization-registry.js', 'utf8'), context);
    const registry = context.window.organizationRegistry({ readOnly: true });
    const calls = [];
    registry.api = async path => { calls.push(path); return { campuses: [], colleges: [], units: [], clusters: [] }; };
    assert.equal(await registry.load(), true);
    assert.deepEqual(calls, ['organizations']);
    assert.equal(registry.loadError, '');
    assert.equal(registry.loading, false);
});
