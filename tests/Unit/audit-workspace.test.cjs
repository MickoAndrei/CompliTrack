const test = require('node:test');
const assert = require('node:assert/strict');
const { setImmediate } = require('node:timers/promises');

test('workspace deep links constrain sections, items, and panels', async () => {
    const { workspaceLocation } = await import('../../resources/js/audit-workspace.js');
    assert.deepEqual(workspaceLocation('#checklist/2/evidence', 4), { tab: 'checklist', requestId: null, selected: 2, panel: 'evidence' });
    assert.deepEqual(workspaceLocation('#review/999/invalid', 4), { tab: 'review', requestId: null, selected: 3, panel: 'evaluation' });
    assert.deepEqual(workspaceLocation('#bad/-8/evidence', 0), { tab: 'checklist', requestId: null, selected: 0, panel: 'evidence' });
    assert.deepEqual(workspaceLocation('', 2), { tab: 'checklist', requestId: null, selected: 0, panel: 'evaluation' });
    assert.equal(workspaceLocation('#evidence-requests', 2).tab, 'requests');
});

test('the evidence viewer opens requests for the selected item and reloads newly submitted files', async (t) => {
    const { auditWorkspace } = await import('../../resources/js/audit-workspace.js');
    const hash = '#checklist/1/evidence';
    const requestsTab = { focus() { this.focused = true; } };
    const relatedItem = { value: 'first-item' };
    const form = { elements: { namedItem: () => relatedItem } };
    const evidenceDialog = {
        id: 'workspace-evidence-dialog',
        close() { this.open = false; },
        showModal() { this.open = true; },
        querySelector: () => null,
    };
    const requestDialog = { showModal() { this.open = true; } };
    const controls = {
        '#aw-tab-requests': requestsTab,
        '#workspace-evidence-dialog': evidenceDialog,
        '#workspace-request-dialog': requestDialog,
        '#workspace-request-dialog form': form,
    };
    const original = { window: global.window, document: global.document, fetch: global.fetch };
    t.after(() => Object.assign(global, original));
    global.window = { location: { hash } };
    global.document = { activeElement: { focus() {} } };
    const workspace = auditWorkspace(2);
    workspace.root = { querySelector: selector => controls[selector] };
    workspace.$nextTick = callback => callback();
    workspace.auditId = 'audit-123';
    workspace.itemIds = ['first-item', 'second-item'];

    const evaluationForm = {};
    workspace.dirty.add(evaluationForm);
    let files = [];
    global.fetch = async url => {
        assert.equal(url, '/audits/audit-123/items/second-item/auditee-evidence');
        return { ok: true, json: async () => ({ data: { item: { id: 'second-item' }, files } }) };
    };

    workspace.openModal('evidence');
    await setImmediate();
    assert.equal(evidenceDialog.open, true);
    assert.equal(workspace.evidenceLoaded, true);
    assert.deepEqual(workspace.evidenceFiles, []);

    workspace.goToEvidenceRequests({ target: { closest: () => evidenceDialog } });
    assert.equal(evidenceDialog.open, false);
    assert.equal(window.location.hash, '#requests/1/evidence');
    assert.equal(requestsTab.focused, true);
    assert.equal(workspace.dirty.has(evaluationForm), true);
    workspace.openEvidenceRequest();
    assert.equal(relatedItem.value, 'second-item');
    assert.equal(requestDialog.open, true);

    files = [{ id: 'file-123', filename: 'evidence.pdf', previewUrl: '/api/v1/documents/file-123/preview' }];
    await workspace.loadEvidence();
    assert.deepEqual(workspace.evidenceFiles, files);
});
