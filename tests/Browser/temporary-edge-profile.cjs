const fs = require('node:fs');
const path = require('node:path');

// Each run owns only the unique directory returned by mkdtempSync.
module.exports = function temporaryEdgeProfile(directory, prefix = 'edge-') {
    const parent = fs.realpathSync(directory);
    const profile = fs.mkdtempSync(path.join(parent, prefix));
    return {
        profile,
        async remove() {
            const resolved = await fs.promises.realpath(profile);
            if (resolved !== profile || path.dirname(resolved) !== parent) {
                throw Error('Unexpected browser test profile path: ' + resolved);
            }
            await fs.promises.rm(resolved, { recursive: true, maxRetries: 12, retryDelay: 250 });
        },
    };
};
