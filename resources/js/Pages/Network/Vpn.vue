<script setup>
import { ref, computed, onUnmounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    wireguardInterfaces: Array,
    openvpnInterfaces: Array,
    ipsecPeers: Array,
    wgStatus: String,
    ipsecStatus: String,
    ovpnStatus: String,
    error: String,
});

const activeTab = ref('wireguard');

// Live WireGuard status
const wgLivePeers = ref([]);
const wgLiveLoading = ref(false);
const wgAutoRefresh = ref(false);
let wgAutoRefreshTimer = null;

// Live IPsec status
const ipsecLiveStatus = ref(null);
const ipsecLiveLoading = ref(false);

async function fetchWgLiveStatus() {
    wgLiveLoading.value = true;
    try {
        const res = await axios.get(route('network.vpn.wireguard-status'));
        wgLivePeers.value = res.data.peers || [];
    } catch (e) {
        // ignore
    } finally {
        wgLiveLoading.value = false;
    }
}

function toggleWgAutoRefresh() {
    wgAutoRefresh.value = !wgAutoRefresh.value;
    if (wgAutoRefresh.value) {
        fetchWgLiveStatus();
        wgAutoRefreshTimer = setInterval(fetchWgLiveStatus, 5000);
    } else {
        clearInterval(wgAutoRefreshTimer);
        wgAutoRefreshTimer = null;
    }
}

async function fetchIpsecLiveStatus() {
    ipsecLiveLoading.value = true;
    try {
        const res = await axios.get(route('network.vpn.ipsec-status'));
        ipsecLiveStatus.value = res.data.status;
    } catch (e) {
        // ignore
    } finally {
        ipsecLiveLoading.value = false;
    }
}

onUnmounted(() => {
    if (wgAutoRefreshTimer) clearInterval(wgAutoRefreshTimer);
});

function handshakeColor(handshake) {
    if (!handshake || handshake === '(none)') return 'text-red-600 dark:text-red-400';
    const match = handshake.match(/(\d+)\s*(second|minute|hour|day)/gi);
    if (!match) return 'text-gray-500';
    let totalSeconds = 0;
    for (const part of match) {
        const [, num, unit] = part.match(/(\d+)\s*(second|minute|hour|day)/i);
        const n = parseInt(num);
        if (unit.startsWith('second')) totalSeconds += n;
        else if (unit.startsWith('minute')) totalSeconds += n * 60;
        else if (unit.startsWith('hour')) totalSeconds += n * 3600;
        else if (unit.startsWith('day')) totalSeconds += n * 86400;
    }
    if (totalSeconds < 180) return 'text-green-600 dark:text-green-400';
    if (totalSeconds < 600) return 'text-yellow-600 dark:text-yellow-400';
    return 'text-red-600 dark:text-red-400';
}

function truncateKey(key) {
    if (!key) return '';
    return key.length > 20 ? key.substring(0, 20) + '...' : key;
}

const totalWgPeers = computed(() => {
    return props.wireguardInterfaces.reduce((sum, iface) => sum + iface.peers.length, 0);
});

const tabClasses = (tab) => {
    return activeTab.value === tab
        ? 'px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white'
        : 'px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600';
};
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">VPN Status</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/30 p-6 mb-6">
            <h3 class="font-medium text-red-800 dark:text-red-300">Error</h3>
            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ error }}</p>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">WireGuard Interfaces</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ wireguardInterfaces.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">WireGuard Peers</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ totalWgPeers }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">OpenVPN Tunnels</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ openvpnInterfaces.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">IPsec Peers</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ ipsecPeers.length }}</div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex gap-2 mb-6 flex-wrap">
            <button @click="activeTab = 'wireguard'" :class="tabClasses('wireguard')">WireGuard</button>
            <button @click="activeTab = 'openvpn'" :class="tabClasses('openvpn')">OpenVPN</button>
            <button @click="activeTab = 'ipsec'" :class="tabClasses('ipsec')">IPsec</button>
        </div>

        <!-- WireGuard Tab -->
        <div v-if="activeTab === 'wireguard'">
            <div v-if="!wireguardInterfaces.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
                No WireGuard interfaces configured.
            </div>

            <!-- Config per interface -->
            <div v-for="iface in wireguardInterfaces" :key="iface.name" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <div>
                        <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ iface.name }}</h2>
                        <div class="flex gap-4 mt-1 text-xs text-gray-500 dark:text-gray-400">
                            <span>Address: <span class="font-mono">{{ iface.address || '---' }}</span></span>
                            <span>Port: <span class="font-mono">{{ iface.port || '---' }}</span></span>
                            <span v-if="iface.description">{{ iface.description }}</span>
                        </div>
                    </div>
                    <Link
                        :href="route('vpn.wireguard')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                    >
                        Manage
                    </Link>
                </div>
                <div v-if="iface.peers.length" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Peer</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Public Key</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Allowed IPs</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Endpoint</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Keepalive</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="peer in iface.peers" :key="peer.name" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ peer.name }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 font-mono text-xs" :title="peer.public_key">{{ truncateKey(peer.public_key) }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 font-mono text-xs">{{ peer.allowed_ips.join(', ') || '---' }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 font-mono text-xs">{{ peer.endpoint || '---' }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ peer.persistent_keepalive || '---' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="p-5 text-center text-xs text-gray-400">No peers configured.</div>
            </div>

            <!-- Live Status -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Live Peer Status</h2>
                    <div class="flex items-center gap-3">
                        <button
                            @click="fetchWgLiveStatus"
                            :disabled="wgLiveLoading"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-50 transition-colors"
                        >
                            {{ wgLiveLoading ? 'Loading...' : 'Refresh' }}
                        </button>
                        <label class="flex items-center gap-1.5 text-xs text-gray-600 dark:text-gray-400 cursor-pointer">
                            <input type="checkbox" :checked="wgAutoRefresh" @change="toggleWgAutoRefresh" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Auto (5s)
                        </label>
                    </div>
                </div>
                <div v-if="!wgLivePeers.length && !wgLiveLoading" class="p-5 text-center text-xs text-gray-400">
                    No live peer data. Click Refresh to fetch.
                </div>
                <div v-else-if="wgLiveLoading && !wgLivePeers.length" class="p-8 text-center text-gray-400">
                    <div class="inline-block w-6 h-6 border-2 border-primary-500 border-t-transparent rounded-full animate-spin mb-2"></div>
                    <p class="text-sm">Loading...</p>
                </div>
                <div v-if="wgLivePeers.length" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Interface</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Peer Key</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Endpoint</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Last Handshake</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">RX</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">TX</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Allowed IPs</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="(peer, idx) in wgLivePeers" :key="idx" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ peer.interface || '---' }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 font-mono text-xs" :title="peer.public_key">{{ truncateKey(peer.public_key) }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 font-mono text-xs">{{ peer.endpoint || '---' }}</td>
                                <td class="px-5 py-3 font-medium text-xs" :class="handshakeColor(peer.latest_handshake)">
                                    {{ peer.latest_handshake || 'never' }}
                                </td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 text-xs">{{ peer.transfer_rx || '---' }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 text-xs">{{ peer.transfer_tx || '---' }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 font-mono text-xs">{{ peer.allowed_ips || '---' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- OpenVPN Tab -->
        <div v-if="activeTab === 'openvpn'">
            <div v-if="!openvpnInterfaces.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
                No OpenVPN tunnels configured.
            </div>

            <div v-else class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">OpenVPN Tunnels</h2>
                    <Link
                        :href="route('vpn.openvpn')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        Manage
                    </Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Interface</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Mode</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Protocol</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Local</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Remote</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Device</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Status</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Description</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="iface in openvpnInterfaces" :key="iface.name" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ iface.name }}</td>
                                <td class="px-5 py-3">
                                    <span class="px-2 py-0.5 text-xs rounded-full font-medium bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300">{{ iface.mode }}</span>
                                </td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 text-xs">{{ iface.protocol }}</td>
                                <td class="px-5 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">
                                    {{ iface.local_address || '---' }}{{ iface.local_port ? ':' + iface.local_port : '' }}
                                </td>
                                <td class="px-5 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">
                                    {{ iface.remote_host || '---' }}{{ iface.remote_port ? ':' + iface.remote_port : '' }}
                                </td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 text-xs">{{ iface.device_type }}</td>
                                <td class="px-5 py-3">
                                    <span v-if="iface.disabled" class="px-2 py-0.5 text-xs rounded-full font-medium bg-red-100 dark:bg-red-900 text-red-700 dark:text-red-300">Disabled</span>
                                    <span v-else class="px-2 py-0.5 text-xs rounded-full font-medium bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-300">Enabled</span>
                                </td>
                                <td class="px-5 py-3 text-xs text-gray-500 dark:text-gray-400">{{ iface.description || '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- OpenVPN Status -->
            <div v-if="ovpnStatus" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">OpenVPN Status</h2>
                </div>
                <div class="p-5">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto">{{ ovpnStatus }}</pre>
                </div>
            </div>
        </div>

        <!-- IPsec Tab -->
        <div v-if="activeTab === 'ipsec'">
            <div v-if="!ipsecPeers.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
                No IPsec peers configured.
            </div>

            <div v-else class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">IPsec Site-to-Site Peers</h2>
                    <Link
                        :href="route('vpn.ipsec')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        Manage
                    </Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Peer</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Remote Address</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Local Address</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">IKE Group</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Auth Mode</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Tunnels</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="peer in ipsecPeers" :key="peer.name" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ peer.name }}</td>
                                <td class="px-5 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ peer.remote_address || '---' }}</td>
                                <td class="px-5 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ peer.local_address || '---' }}</td>
                                <td class="px-5 py-3 text-xs text-gray-600 dark:text-gray-300">{{ peer.ike_group || '---' }}</td>
                                <td class="px-5 py-3 text-xs text-gray-600 dark:text-gray-300">{{ peer.authentication_mode || '---' }}</td>
                                <td class="px-5 py-3">
                                    <div v-for="t in peer.tunnels" :key="t.number" class="text-xs text-gray-600 dark:text-gray-300">
                                        <span class="font-mono">tun{{ t.number }}</span>:
                                        <span class="font-mono text-blue-600 dark:text-blue-400">{{ t.local_prefix || '---' }}</span>
                                        &rarr;
                                        <span class="font-mono text-purple-600 dark:text-purple-400">{{ t.remote_prefix || '---' }}</span>
                                        <span class="text-gray-400 ml-1">({{ t.esp_group }})</span>
                                    </div>
                                    <span v-if="!peer.tunnels.length" class="text-xs text-gray-400">No tunnels</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- IPsec SA Status -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">IPsec Security Associations</h2>
                    <button
                        @click="fetchIpsecLiveStatus"
                        :disabled="ipsecLiveLoading"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-50 transition-colors"
                    >
                        {{ ipsecLiveLoading ? 'Loading...' : 'Refresh' }}
                    </button>
                </div>
                <div class="p-5">
                    <pre v-if="ipsecLiveStatus || ipsecStatus" class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto">{{ ipsecLiveStatus || ipsecStatus }}</pre>
                    <p v-else class="text-sm text-gray-400">No IPsec SA data available. Click Refresh to fetch.</p>
                </div>
            </div>
        </div>
    </div>
</template>
