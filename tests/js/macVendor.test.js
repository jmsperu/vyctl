import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lookupVendor, getVendorCategory, ouiMap } from '../../resources/js/utils/macVendor.js';

test('lookupVendor accepts colon, dash and dot separated MAC addresses', () => {
    assert.equal(lookupVendor('00:50:56:aa:bb:cc'), 'VMware');
    assert.equal(lookupVendor('00-50-56-AA-BB-CC'), 'VMware');
    assert.equal(lookupVendor('0050.56aa.bbcc'), 'VMware');
    assert.equal(lookupVendor('52:54:00:12:34:56'), 'QEMU/KVM');
});

test('lookupVendor is case insensitive', () => {
    assert.equal(lookupVendor('D0:67:E5:00:00:01'), 'Dell');
});

test('lookupVendor recognises Docker addresses', () => {
    assert.equal(lookupVendor('02:42:ac:11:00:02'), 'Docker');
});

test('lookupVendor flags unknown locally administered addresses', () => {
    // Second-lowest bit of the first octet set, OUI not in the table.
    assert.equal(lookupVendor('0a:00:00:00:00:01'), 'Local/Virtual');
});

test('lookupVendor returns null for an unknown global OUI', () => {
    assert.equal(lookupVendor('00:00:01:00:00:01'), null);
});

test('lookupVendor rejects empty, short and non-string input', () => {
    assert.equal(lookupVendor(''), 'Unknown');
    assert.equal(lookupVendor(null), 'Unknown');
    assert.equal(lookupVendor(undefined), 'Unknown');
    assert.equal(lookupVendor(1234), 'Unknown');
    assert.equal(lookupVendor('00:50'), 'Unknown');
});

test('getVendorCategory groups vendors', () => {
    assert.equal(getVendorCategory('VMware'), 'virtualization');
    assert.equal(getVendorCategory('Dell'), 'server');
    assert.equal(getVendorCategory('MikroTik'), 'network');
    assert.equal(getVendorCategory(null), 'other');
    assert.equal(getVendorCategory('No Such Vendor'), 'other');
});

test('every OUI key is three lower-case hex octets', () => {
    for (const key of Object.keys(ouiMap)) {
        assert.match(key, /^[0-9a-f]{2}:[0-9a-f]{2}:[0-9a-f]{2}$/, `bad OUI key ${key}`);
    }
});
