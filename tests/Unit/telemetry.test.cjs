const { test } = require('node:test');
const assert = require('node:assert/strict');

test('telemetry keeps initial loading separate from refreshes and cleans up its timer', async () => {
    const { installTelemetry } = await import('../../resources/js/telemetry.js');
    let tick, listener, cleared = false, calls = 0, finish;
    global.window = { setInterval: fn => { tick = fn; return 1; }, clearInterval: () => { cleared = true; } };
    global.document = { hidden: false, activeElement: null, querySelector: () => null,
        addEventListener: (_event, fn) => { listener = fn; }, removeEventListener: (_event, fn) => { assert.equal(fn, listener); } };
    const factories = {};
    const Alpine = { data: (name, factory) => { factories[name] = factory; } };
    installTelemetry(Alpine);
    Alpine.data('atlWorkspace', () => ({ loading: true, async load() { calls++; this.loading = true; await new Promise(resolve => { finish = resolve; }); this.loading = false; } }));
    const component = factories.atlWorkspace(); component.init();
    const first = component.load(); assert.equal(component.initialLoading, true);
    finish(); await first; assert.equal(component.initialLoading, false);
    const refresh = tick(); assert.equal(component.loading, true); assert.equal(component.initialLoading, false);
    await tick(); assert.equal(calls, 2);
    finish(); await refresh;
    global.document.hidden = true; await tick(); assert.equal(calls, 2);
    global.document.hidden = false; global.document.querySelector = () => ({}); await tick(); assert.equal(calls, 2);
    component.destroy(); assert.equal(cleared, true);
    delete global.window; delete global.document;
});
