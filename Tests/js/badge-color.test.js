// Test-tags: areas=co-objects risks=UI
// Assets/js/badge-color.js: meaning -> color, the twin of Service/BadgeColor.php (the PHP test BadgeColorTest checks the two maps agree).
const test = require('node:test');
const assert = require('node:assert');

global.window = global;
require('../../Assets/js/badge-color.js');

test('mpBadgeColor maps meanings to colors', () => {
    assert.strictEqual(global.mpBadgeColor('production'), 'green');
    assert.strictEqual(global.mpBadgeColor('failed'), 'red');
    assert.strictEqual(global.mpBadgeColor('draft'), 'cool-gray');
});

test('an unknown or empty meaning is gray', () => {
    assert.strictEqual(global.mpBadgeColor('nonsense'), 'gray');
    assert.strictEqual(global.mpBadgeColor(undefined), 'gray');
});

test('mpBadgeClass prefixes badge-', () => {
    assert.strictEqual(global.mpBadgeClass('test'), 'badge-purple');
    assert.strictEqual(global.mpBadgeClass('zzz'), 'badge-gray');
});
