const ouiMap = {
    // Virtualization
    '00:50:56': 'VMware',
    '00:0c:29': 'VMware',
    '00:05:69': 'VMware',
    '08:00:27': 'VirtualBox',
    '52:54:00': 'QEMU/KVM',
    '00:15:5d': 'Hyper-V',
    '00:16:3e': 'Xen',
    // Dell
    'd0:67:e5': 'Dell',
    '3c:fd:fe': 'Dell',
    '24:6e:96': 'Dell',
    '48:21:0b': 'Dell',
    'f4:8e:38': 'Dell',
    'b8:ac:6f': 'Dell',
    'b8:ca:3a': 'Dell',
    '18:66:da': 'Dell',
    'd4:be:d9': 'Dell',
    // HP / HPE
    '00:25:b5': 'HP/HPE',
    '98:f2:b3': 'HP/HPE',
    '94:18:82': 'HP/HPE',
    '00:0a:cd': 'HP/HPE',
    '00:1a:4b': 'HP/HPE',
    '3c:d9:2b': 'HP/HPE',
    'ec:b1:d7': 'HP/HPE',
    '00:17:a4': 'HP/HPE',
    '00:23:7d': 'HP/HPE',
    '9c:8e:99': 'HP/HPE',
    '00:1c:c4': 'HP/HPE',
    'b4:99:ba': 'HP/HPE',
    '38:63:bb': 'HP/HPE',
    '5c:b9:01': 'HP/HPE',
    '2c:44:fd': 'HP/HPE',
    '00:08:02': 'HP/HPE',
    '80:e8:2c': 'HP/HPE',
    '00:1e:0b': 'HP/HPE',
    '00:24:81': 'HP/HPE',
    '78:48:59': 'HP/HPE',
    '00:26:55': 'HP/HPE',
    '00:22:64': 'HP/HPE',
    '30:e1:71': 'HP/HPE',
    'b0:5a:da': 'HP/HPE',
    '00:11:0a': 'HP/HPE',
    '68:b5:99': 'HP/HPE',
    '24:be:05': 'HP/HPE',
    '1c:98:ec': 'HP/HPE',
    '00:21:5a': 'HP/HPE',
    '00:14:38': 'HP/HPE',
    '00:15:60': 'HP/HPE',
    '1c:c1:de': 'HP/HPE',
    '2c:27:d7': 'HP/HPE',
    '00:1f:29': 'HP/HPE',
    '98:e7:f4': 'HP/HPE',
    '6c:c2:17': 'HP/HPE',
    'd8:9d:67': 'HP/HPE',
    '00:02:a5': 'HP/HPE',
    '00:16:35': 'HP/HPE',
    '00:19:bb': 'HP/HPE',
    '3c:52:82': 'HP/HPE',
    '00:1b:78': 'HP/HPE',
    '00:30:6e': 'HP/HPE',
    '58:20:b1': 'HP/HPE',
    // Super Micro
    '00:25:90': 'Super Micro',
    'ac:1f:6b': 'Super Micro',
    // Intel
    '00:1e:67': 'Intel',
    '6c:ae:8b': 'Intel',
    '00:1b:21': 'Intel',
    'a4:bf:01': 'Intel',
    // Cisco
    '00:00:0c': 'Cisco',
    '00:1a:2b': 'Cisco',
    '00:01:42': 'Cisco',
    '00:01:43': 'Cisco',
    '00:01:63': 'Cisco',
    '00:01:64': 'Cisco',
    '00:01:96': 'Cisco',
    '00:01:97': 'Cisco',
    '00:01:c7': 'Cisco',
    '00:01:c9': 'Cisco',
    '00:02:3d': 'Cisco',
    '00:02:4a': 'Cisco',
    '00:02:4b': 'Cisco',
    '00:02:7d': 'Cisco',
    '00:02:7e': 'Cisco',
    '00:02:b9': 'Cisco',
    '00:02:ba': 'Cisco',
    '00:02:fc': 'Cisco',
    '00:02:fd': 'Cisco',
    '00:03:31': 'Cisco',
    '00:03:32': 'Cisco',
    '00:03:6b': 'Cisco',
    '00:03:6c': 'Cisco',
    '00:03:9f': 'Cisco',
    '00:03:a0': 'Cisco',
    '00:03:e3': 'Cisco',
    '00:03:e4': 'Cisco',
    '00:03:fd': 'Cisco',
    '00:03:fe': 'Cisco',
    // Juniper
    '2c:c8:1b': 'Juniper',
    '00:05:85': 'Juniper',
    '00:10:db': 'Juniper',
    '00:12:1e': 'Juniper',
    '00:14:f6': 'Juniper',
    '00:17:cb': 'Juniper',
    '00:19:e2': 'Juniper',
    '00:1f:12': 'Juniper',
    '00:21:59': 'Juniper',
    '00:22:83': 'Juniper',
    '00:23:9c': 'Juniper',
    '00:24:dc': 'Juniper',
    '00:26:88': 'Juniper',
    // Aruba
    '00:1a:1e': 'Aruba',
    '00:0b:86': 'Aruba',
    '04:bd:88': 'Aruba',
    '18:64:72': 'Aruba',
    '20:4c:03': 'Aruba',
    '24:de:c6': 'Aruba',
    '40:e3:d6': 'Aruba',
    '6c:f3:7f': 'Aruba',
    '84:d4:7e': 'Aruba',
    '94:b4:0f': 'Aruba',
    'ac:a3:1e': 'Aruba',
    'd8:c7:c8': 'Aruba',
    // Arista
    '00:1c:73': 'Arista',
    '28:99:3a': 'Arista',
    '44:4c:a8': 'Arista',
    // MikroTik
    '00:0c:42': 'MikroTik',
    '00:1f:45': 'MikroTik',
    '28:c6:8e': 'MikroTik',
    '4c:5e:0c': 'MikroTik',
    '48:a9:8a': 'MikroTik',
    '6c:3b:6b': 'MikroTik',
    'b8:69:f4': 'MikroTik',
    'd4:01:c3': 'MikroTik',
    'e4:8d:8c': 'MikroTik',
    '74:4d:28': 'MikroTik',
    // Cumulus / NVIDIA
    '44:38:39': 'Cumulus/NVIDIA',
    // Ubiquiti
    'b4:96:91': 'Ubiquiti',
    '48:f8:b3': 'Ubiquiti',
    '00:15:6d': 'Ubiquiti',
    '00:27:22': 'Ubiquiti',
    '04:18:d6': 'Ubiquiti',
    '18:e8:29': 'Ubiquiti',
    '24:5a:4c': 'Ubiquiti',
    '44:d9:e7': 'Ubiquiti',
    '68:72:51': 'Ubiquiti',
    '78:8a:20': 'Ubiquiti',
    'b4:fb:e4': 'Ubiquiti',
    'dc:9f:db': 'Ubiquiti',
    'f0:9f:c2': 'Ubiquiti',
    'fc:ec:da': 'Ubiquiti',
    '80:2a:a8': 'Ubiquiti',
    // Extreme Networks
    '00:1b:44': 'Extreme Networks',
    '00:04:96': 'Extreme Networks',
    // D-Link
    '00:0d:88': 'D-Link',
    '40:16:7e': 'D-Link',
    '1c:7e:e5': 'D-Link',
    '28:10:7b': 'D-Link',
    '34:08:04': 'D-Link',
    '78:54:2e': 'D-Link',
    'b8:a3:86': 'D-Link',
    'c8:be:19': 'D-Link',
    'f0:7d:68': 'D-Link',
    // TP-Link
    '00:27:19': 'TP-Link',
    '14:cf:92': 'TP-Link',
    '30:b5:c2': 'TP-Link',
    '50:c7:bf': 'TP-Link',
    '54:c8:0f': 'TP-Link',
    '60:e3:27': 'TP-Link',
    'a4:2b:b0': 'TP-Link',
    'c0:25:e9': 'TP-Link',
    'c4:6e:1f': 'TP-Link',
    'ec:08:6b': 'TP-Link',
    'f4:f2:6d': 'TP-Link',
    // Huawei
    '00:18:82': 'Huawei',
    '00:1e:10': 'Huawei',
    '00:25:9e': 'Huawei',
    '00:46:4b': 'Huawei',
    '00:e0:fc': 'Huawei',
    '04:c0:6f': 'Huawei',
    '20:f3:a3': 'Huawei',
    '24:09:95': 'Huawei',
    '28:6e:d4': 'Huawei',
    '34:cd:be': 'Huawei',
    '48:46:fb': 'Huawei',
    '4c:1f:cc': 'Huawei',
    '54:a5:1b': 'Huawei',
    '5c:7d:5e': 'Huawei',
    '70:72:3c': 'Huawei',
    '78:f5:fd': 'Huawei',
    '80:b6:86': 'Huawei',
    '88:28:b3': 'Huawei',
    'ac:cf:85': 'Huawei',
    'c8:d1:5e': 'Huawei',
    'e0:24:7f': 'Huawei',
    'e8:cd:2d': 'Huawei',
    'f4:63:1f': 'Huawei',
    'f8:01:13': 'Huawei',
    'fc:48:ef': 'Huawei',
    // Sophos
    '7c:5a:1c': 'Sophos',
    // Fortinet
    '00:09:0f': 'Fortinet',
    '08:5b:0e': 'Fortinet',
    '70:4c:a5': 'Fortinet',
    '90:6c:ac': 'Fortinet',
    // Palo Alto
    '00:1b:17': 'Palo Alto',
    'b4:0c:25': 'Palo Alto',
    '08:30:6b': 'Palo Alto',
    'e4:a7:49': 'Palo Alto',
    // Apple
    '00:03:93': 'Apple',
    '00:0a:95': 'Apple',
    '00:0d:93': 'Apple',
    '00:11:24': 'Apple',
    '00:14:51': 'Apple',
    '00:16:cb': 'Apple',
    '00:17:f2': 'Apple',
    '00:19:e3': 'Apple',
    '00:1b:63': 'Apple',
    '00:1c:b3': 'Apple',
    '00:1d:4f': 'Apple',
    '00:1e:52': 'Apple',
    '00:1f:5b': 'Apple',
    '00:1f:f3': 'Apple',
    '00:21:e9': 'Apple',
    '00:22:41': 'Apple',
    '00:23:12': 'Apple',
    '00:23:32': 'Apple',
    '00:23:6c': 'Apple',
    '00:23:df': 'Apple',
    '00:24:36': 'Apple',
    '00:25:00': 'Apple',
    '00:25:4b': 'Apple',
    '00:25:bc': 'Apple',
    '00:26:08': 'Apple',
    '00:26:4a': 'Apple',
    '00:26:b0': 'Apple',
    '00:26:bb': 'Apple',
    '04:0c:ce': 'Apple',
    '04:15:52': 'Apple',
    '04:26:65': 'Apple',
    '04:f1:3e': 'Apple',
    '08:66:98': 'Apple',
    // Samsung
    '00:00:f0': 'Samsung',
    '00:07:ab': 'Samsung',
    '00:12:47': 'Samsung',
    '00:12:fb': 'Samsung',
    '00:13:77': 'Samsung',
    '00:15:99': 'Samsung',
    '00:16:32': 'Samsung',
    '00:16:6b': 'Samsung',
    '00:16:6c': 'Samsung',
    '00:16:db': 'Samsung',
    '00:17:d5': 'Samsung',
    '00:18:af': 'Samsung',
    '00:1a:8a': 'Samsung',
    '00:1b:98': 'Samsung',
    '00:1c:43': 'Samsung',
    '00:1d:25': 'Samsung',
    '00:1d:f6': 'Samsung',
    '00:1e:e1': 'Samsung',
    '00:1e:e2': 'Samsung',
    '00:1f:cc': 'Samsung',
    '00:1f:cd': 'Samsung',
    '00:21:19': 'Samsung',
    '00:21:d1': 'Samsung',
    '00:21:d2': 'Samsung',
    '00:23:39': 'Samsung',
    '00:23:3a': 'Samsung',
    '00:23:99': 'Samsung',
    '00:23:d6': 'Samsung',
    '00:23:d7': 'Samsung',
    '00:24:54': 'Samsung',
    '00:24:90': 'Samsung',
    '00:24:91': 'Samsung',
    '00:24:e9': 'Samsung',
    '00:25:66': 'Samsung',
    '00:25:67': 'Samsung',
    '00:26:37': 'Samsung',
    '00:26:5d': 'Samsung',
    '00:26:5f': 'Samsung',
    // Google
    '3c:5a:b4': 'Google',
    'f4:f5:d8': 'Google',
    '54:60:09': 'Google',
    // Amazon
    '00:fc:8b': 'Amazon',
    '0c:47:c9': 'Amazon',
    '10:ce:a9': 'Amazon',
    '18:74:2e': 'Amazon',
    '34:d2:70': 'Amazon',
    '40:b4:cd': 'Amazon',
    '44:65:0d': 'Amazon',
    '50:dc:e7': 'Amazon',
    '68:37:e9': 'Amazon',
    '74:c2:46': 'Amazon',
    '84:d6:d0': 'Amazon',
    'a0:02:dc': 'Amazon',
    'ac:63:be': 'Amazon',
    'b4:7c:9c': 'Amazon',
    'cc:f7:35': 'Amazon',
    'f0:27:2d': 'Amazon',
    'fc:65:de': 'Amazon',
    // Raspberry Pi
    'dc:a6:32': 'Raspberry Pi',
    'b8:27:eb': 'Raspberry Pi',
    'e4:5f:01': 'Raspberry Pi',
    'd8:3a:dd': 'Raspberry Pi',
    // Marvell
    '00:50:43': 'Marvell',
    // General/common
    '00:00:00': 'Unknown/Zero',
    'ff:ff:ff': 'Broadcast',
    '01:00:5e': 'IPv4 Multicast',
    '33:33:00': 'IPv6 Multicast',
    '00:00:5e': 'IANA (VRRP)',
};

/**
 * Vendor category classification for color-coding.
 */
const vendorCategories = {
    virtualization: new Set([
        'VMware', 'VirtualBox', 'QEMU/KVM', 'Hyper-V', 'Xen', 'Docker', 'Local/Virtual',
    ]),
    network: new Set([
        'Cisco', 'Juniper', 'Aruba', 'Arista', 'MikroTik', 'Cumulus/NVIDIA',
        'Ubiquiti', 'Extreme Networks', 'D-Link', 'TP-Link', 'Huawei',
        'Fortinet', 'Palo Alto', 'Sophos',
    ]),
    server: new Set([
        'Dell', 'HP/HPE', 'Super Micro', 'Intel',
    ]),
};

/**
 * Get the category for a vendor name.
 * @param {string} vendor
 * @returns {'virtualization'|'network'|'server'|'other'}
 */
export function getVendorCategory(vendor) {
    if (!vendor) return 'other';
    if (vendorCategories.virtualization.has(vendor)) return 'virtualization';
    if (vendorCategories.network.has(vendor)) return 'network';
    if (vendorCategories.server.has(vendor)) return 'server';
    return 'other';
}

/**
 * Look up the vendor for a given MAC address using the first 3 octets (OUI).
 * Also handles Docker prefix (02:42:xx).
 * @param {string} mac - MAC address in any common format (colon, dash, or dot separated)
 * @returns {string|null} Vendor name, "Unknown" for empty or too-short input, or null when the OUI is not known
 */
export function lookupVendor(mac) {
    if (!mac || typeof mac !== 'string') return 'Unknown';

    // Normalize: remove all separators, lowercase
    const cleaned = mac.toLowerCase().replace(/[:.-]/g, '');

    if (cleaned.length < 6) return 'Unknown';

    // Docker uses locally-administered addresses starting with 02:42
    if (cleaned.startsWith('0242')) return 'Docker';

    // Extract first 3 octets and format as xx:xx:xx
    const oui = cleaned.substring(0, 2) + ':' + cleaned.substring(2, 4) + ':' + cleaned.substring(4, 6);

    if (ouiMap[oui]) return ouiMap[oui];

    // Check if locally-administered (bit 1 of first octet is set)
    const firstByte = parseInt(cleaned.substring(0, 2), 16);
    if (firstByte & 0x02) {
        return 'Local/Virtual';
    }

    return null;
}

export { ouiMap };
