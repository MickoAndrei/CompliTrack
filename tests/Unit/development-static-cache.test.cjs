const { test } = require('node:test');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { once } = require('node:events');
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');

test('development server caches public assets without changing their bytes', async t => {
    const reservation = http.createServer();
    reservation.listen(0, '127.0.0.1');
    await once(reservation, 'listening');
    const port = reservation.address().port;
    await new Promise(resolve => reservation.close(resolve));
    const root = path.resolve(__dirname, '../..');
    const file = path.join(root, 'public/css/sidebar.css');
    const child = spawn('php', ['-S', `127.0.0.1:${port}`, path.join(root, 'scripts/development-router.php')], {
        cwd: path.join(root, 'public'), windowsHide: true, stdio: 'ignore',
    });
    t.after(() => child.kill());
    const url = `http://127.0.0.1:${port}/css/sidebar.css`;
    let response;
    for (let i = 0; i < 50; i++) {
        try { response = await fetch(url); break; } catch { await new Promise(resolve => setTimeout(resolve, 50)); }
    }
    assert.ok(response, 'development server started');
    assert.equal(response.status, 200);
    assert.equal(response.headers.get('cache-control'), 'public, max-age=30');
    assert.match(response.headers.get('content-type'), /^text\/css/);
    assert.deepEqual(Buffer.from(await response.arrayBuffer()), fs.readFileSync(file));
    const cached = await fetch(url, { headers: { 'If-None-Match': response.headers.get('etag') } });
    assert.equal(cached.status, 304);
    const version = Math.floor(fs.statSync(file).mtimeMs / 1000);
    const versioned = await fetch(`${url}?v=${version}`);
    assert.equal(versioned.headers.get('cache-control'), 'public, max-age=31536000, immutable');
    const head = await fetch(`${url}?v=${version}`, { method: 'HEAD' });
    assert.equal(Number(head.headers.get('content-length')), fs.statSync(file).size);
    assert.equal((await head.arrayBuffer()).byteLength, 0);
});
