const test = require('node:test');
const assert = require('node:assert/strict');

test('workspace deep links constrain sections, items, and panels', async () => {
    const { workspaceLocation } = await import('../../resources/js/audit-workspace.js');
    assert.deepEqual(workspaceLocation('#checklist/2/evidence', 4), { tab: 'checklist', selected: 2, panel: 'evidence' });
    assert.deepEqual(workspaceLocation('#review/999/invalid', 4), { tab: 'review', selected: 3, panel: 'evaluation' });
    assert.deepEqual(workspaceLocation('#bad/-8/evidence', 0), { tab: 'checklist', selected: 0, panel: 'evidence' });
    assert.deepEqual(workspaceLocation('', 2), { tab: 'checklist', selected: 0, panel: 'evaluation' });
    assert.equal(workspaceLocation('#evidence-requests', 2).tab, 'requests');
});

test('item dialog returns to its checklist and preserves unsaved evaluation state', async (t) => {
    const { auditWorkspace } = await import('../../resources/js/audit-workspace.js');
    const original = { window: global.window, document: global.document, history: global.history };
    t.after(() => Object.assign(global, original));
    const opener = { isConnected: true, focus() { this.focused = true; } };
    const itemDialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; } };
    const form = {};
    global.window = { location: { hash: '' }, confirm: () => false };
    global.document = { activeElement: opener };
    global.history = { replaceState(_state, _title, hash) { window.location.hash = hash; } };
    const workspace = auditWorkspace(1);
    workspace.group = 'dpm'; workspace.groupOpen = true;
    workspace.groups = { dpm: {} }; workspace.itemGroups = ['dpm'];
    workspace.root = { querySelector(selector) { return selector === '#workspace-item-dialog' ? itemDialog : selector === '#aw-evaluation-form-0' ? form : null; } };

    workspace.openItem(0, 'evidence');
    assert.equal(itemDialog.open, true);
    assert.equal(workspace.panel, 'evidence');
    workspace.dirty.add(form);
    workspace.closeItem();
    assert.equal(itemDialog.open, true);
    assert.equal(workspace.selected, 0);
    window.confirm = () => true;
    workspace.closeItem();
    assert.equal(itemDialog.open, false);
    assert.equal(workspace.selected, -1);
    assert.equal(workspace.dirty.has(form), true);
    assert.equal(window.location.hash, '#checklist');
    assert.equal(opener.focused, true);
});
