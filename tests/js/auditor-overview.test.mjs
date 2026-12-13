import assert from 'node:assert/strict';
import test from 'node:test';
import { installTelemetry } from '../../resources/js/telemetry.js';

test('auditor keeps the last dashboard counts when a refresh fails or returns incomplete data', async () => {
    let register;
    let createOverview;
    let response;
    const stats = {
        assignedAudits: 3,
        pendingChecks: 0,
        openCars: 1,
        closedCars: 0,
        assignmentStatuses: { ready: 3 },
        checklistResults: { N: 0, C: 0, O: 0 },
    };
    globalThis.document = { addEventListener: (_, callback) => { register = callback; } };
    globalThis.window = {
        Alpine: { data: (_, factory) => { createOverview = factory; } },
        axios: { get: () => response() },
    };

    try {
        installTelemetry(window.Alpine);
        await import('../../resources/js/auditor-overview.js');
        register();
        const overview = createOverview();
        overview.$nextTick = () => {};

        response = async () => ({ data: { data: stats } });
        await overview.load();
        assert.equal(overview.telemetryHasData, true);
        assert.equal(overview.stats.pendingChecks, 0);

        response = async () => { throw new Error('Request failed'); };
        await overview.load();
        assert.match(overview.error, /Unable to load/);
        assert.deepEqual(overview.stats, stats);

        response = async () => ({ data: { data: { assignedAudits: 0 } } });
        await overview.load();
        assert.match(overview.error, /Unable to load/);
        assert.deepEqual(overview.stats, stats);
    } finally {
        delete globalThis.document;
        delete globalThis.window;
    }
});
