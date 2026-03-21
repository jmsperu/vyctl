<script setup>
import { ref, computed, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    wgConfig: Object,
    wgStatus: String,
    error: String,
});

const showAddPeer = ref(false);
const selectedInterface = ref('');
const editingPeer = ref(null);

// Live status
const liveStatus = ref([]);
const liveStatusLoading = ref(false);
const liveStatusError = ref(null);
const autoRefresh = ref(false);
let autoRefreshTimer = null;

async function fetchLiveStatus() {
    liveStatusLoading.value = true;
    liveStatusError.value = null;
    try {
        const res = await axios.get(route('vpn.wireguard.status'));
        liveStatus.value = res.data.peers || [];
    } catch (e) {
        liveStatusError.value = e.response?.data?.error || e.message;
    } finally {
        liveStatusLoading.value = false;
    }
}

function toggleAutoRefresh() {
    autoRefresh.value = !autoRefresh.value;
    if (autoRefresh.value) {
        fetchLiveStatus();
        autoRefreshTimer = setInterval(fetchLiveStatus, 5000);
    } else {
        clearInterval(autoRefreshTimer);
        autoRefreshTimer = null;
    }
}

function handshakeColor(handshake) {
    if (!handshake || handshake === '(none)') return 'text-red-600';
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
    if (totalSeconds < 180) return 'text-green-600';
    if (totalSeconds < 600) return 'text-yellow-600';
    return 'text-red-600';
}

function truncateKey(key) {
    if (!key) return '';
    return key.length > 16 ? key.substring(0, 16) + '...' : key;
}

onUnmounted(() => {
    if (autoRefreshTimer) clearInterval(autoRefreshTimer);
});

const interfaces = computed(() => {
    if (!props.wgConfig || typeof props.wgConfig !== 'object') return [];
    return Object.entries(props.wgConfig).map(([name, config]) => {
        const peers = [];
        if (config.peer) {
            for (const [peerName, peerConfig] of Object.entries(config.peer)) {
                peers.push({
                    name: peerName,
                    public_key: peerConfig['public-key'] || '',
                    allowed_ips: peerConfig['allowed-ips']
                        ? (typeof peerConfig['allowed-ips'] === 'string'
                            ? [peerConfig['allowed-ips']]
                            : (Array.isArray(peerConfig['allowed-ips'])
                                ? peerConfig['allowed-ips']
                                : Object.keys(peerConfig['allowed-ips'])))
                        : [],
                    endpoint: peerConfig.endpoint || (peerConfig.address ? `${peerConfig.address}:${peerConfig.port || '51820'}` : ''),
                    persistent_keepalive: peerConfig['persistent-keepalive'] || '',
                    preshared_key: peerConfig['preshared-key'] || '',
                });
            }
        }
        return {
            name,
            address: config.address || '',
            port: config.port || '',
            private_key: config['private-key'] ? '********' : '',
            peers,
        };
    });
});

const newPeer = ref({
    name: '',
    public_key: '',
    allowed_ips: [''],
    endpoint: '',
    persistent_keepalive: '',
    preshared_key: '',
});

function openAddPeer(ifName) {
    selectedInterface.value = ifName;
    newPeer.value = { name: '', public_key: '', allowed_ips: [''], endpoint: '', persistent_keepalive: '', preshared_key: '' };
    showAddPeer.value = true;
    editingPeer.value = null;
}

function openEditPeer(ifName, peer) {
    selectedInterface.value = ifName;
    newPeer.value = {
        name: peer.name,
        public_key: peer.public_key,
        allowed_ips: peer.allowed_ips.length ? [...peer.allowed_ips] : [''],
        endpoint: peer.endpoint,
        persistent_keepalive: peer.persistent_keepalive,
        preshared_key: peer.preshared_key,
    };
    editingPeer.value = peer.name;
    showAddPeer.value = true;
}

function addAllowedIp() {
    newPeer.value.allowed_ips.push('');
}

function removeAllowedIp(idx) {
    newPeer.value.allowed_ips.splice(idx, 1);
}

function savePeer() {
    const data = {
        public_key: newPeer.value.public_key,
        allowed_ips: newPeer.value.allowed_ips.filter(v => v),
        endpoint: newPeer.value.endpoint || null,
        persistent_keepalive: newPeer.value.persistent_keepalive ? parseInt(newPeer.value.persistent_keepalive) : null,
        preshared_key: newPeer.value.preshared_key || null,
    };

    if (editingPeer.value) {
        router.put(route('vpn.wireguard.peers.update', { interface: selectedInterface.value, peer: editingPeer.value }), data);
    } else {
        data.name = newPeer.value.name;
        router.post(route('vpn.wireguard.peers.store', { interface: selectedInterface.value }), data);
    }
    showAddPeer.value = false;
}

function deletePeer(ifName, peerName) {
    if (confirm(`Delete peer "${peerName}" from ${ifName}?`)) {
        router.delete(route('vpn.wireguard.peers.destroy', { interface: ifName, peer: peerName }));
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">WireGuard VPN</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div v-if="!interfaces.length && !error" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
            No WireGuard interfaces configured.
        </div>

        <!-- Interfaces -->
        <div v-for="iface in interfaces" :key="iface.name" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ iface.name }}</h2>
                    <div class="flex gap-4 mt-1 text-xs text-gray-500">
                        <span>Address: <span class="font-mono">{{ iface.address || '—' }}</span></span>
                        <span>Port: <span class="font-mono">{{ iface.port || '—' }}</span></span>
                        <span>Private Key: {{ iface.private_key || '—' }}</span>
                    </div>
                </div>
                <button
                    @click="openAddPeer(iface.name)"
                    class="px-3 py-1.5 bg-primary-600 text-white text-xs font-medium rounded-lg hover:bg-primary-700"
                >
                    Add Peer
                </button>
            </div>

            <table v-if="iface.peers.length" class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Peer</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Public Key</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Allowed IPs</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Endpoint</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Keepalive</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="peer in iface.peers" :key="peer.name" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ peer.name }}</td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ peer.public_key.substring(0, 20) }}...</td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ peer.allowed_ips.join(', ') }}</td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ peer.endpoint || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ peer.persistent_keepalive || '—' }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <button @click="openEditPeer(iface.name, peer)" class="text-xs text-primary-600 hover:text-primary-800">Edit</button>
                                <button @click="deletePeer(iface.name, peer.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-else class="p-5 text-center text-xs text-gray-400">
                No peers configured for this interface.
            </div>
        </div>

        <!-- Add/Edit Peer Modal -->
        <div v-if="showAddPeer" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-lg mx-4 p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">
                    {{ editingPeer ? 'Edit Peer' : 'Add Peer' }} on {{ selectedInterface }}
                </h3>

                <div class="space-y-4">
                    <div v-if="!editingPeer">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Peer Name</label>
                        <input v-model="newPeer.name" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="PEER-NAME" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Public Key</label>
                        <input v-model="newPeer.public_key" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" />
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Allowed IPs</label>
                            <button @click="addAllowedIp" class="text-xs text-primary-600">+ Add</button>
                        </div>
                        <div v-for="(ip, idx) in newPeer.allowed_ips" :key="idx" class="flex gap-2 mb-2">
                            <input v-model="newPeer.allowed_ips[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="10.0.0.0/24" />
                            <button v-if="newPeer.allowed_ips.length > 1" @click="removeAllowedIp(idx)" class="text-red-500 text-xs">X</button>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Endpoint (optional)</label>
                        <input v-model="newPeer.endpoint" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="203.0.113.1:51820" />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Persistent Keepalive</label>
                            <input v-model="newPeer.persistent_keepalive" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="25" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Preshared Key (optional)</label>
                            <input v-model="newPeer.preshared_key" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" />
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <button @click="showAddPeer = false" class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                    <button @click="savePeer" class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700">
                        {{ editingPeer ? 'Update' : 'Add' }} Peer
                    </button>
                </div>
            </div>
        </div>

        <!-- Live Peer Status -->
        <div class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Live Peer Status</h2>
                <div class="flex items-center gap-3">
                    <button
                        @click="fetchLiveStatus"
                        :disabled="liveStatusLoading"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 disabled:opacity-50"
                    >
                        {{ liveStatusLoading ? 'Loading...' : 'Refresh' }}
                    </button>
                    <label class="flex items-center gap-1.5 text-xs text-gray-600 cursor-pointer">
                        <input type="checkbox" :checked="autoRefresh" @change="toggleAutoRefresh" class="rounded border-gray-300 text-primary-600" />
                        Auto (5s)
                    </label>
                </div>
            </div>

            <div v-if="liveStatusError" class="px-5 py-3 text-sm text-red-600">{{ liveStatusError }}</div>

            <div v-if="!liveStatus.length && !liveStatusLoading && !liveStatusError" class="p-5 text-center text-xs text-gray-400">
                No peer status available. Click Refresh to fetch.
            </div>

            <table v-if="liveStatus.length" class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Interface</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Peer Key</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Endpoint</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Handshake</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">RX</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">TX</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Allowed IPs</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="(peer, idx) in liveStatus" :key="idx" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-medium text-gray-900">{{ peer.interface || '-' }}</td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs" :title="peer.public_key">{{ truncateKey(peer.public_key) }}</td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ peer.endpoint || '-' }}</td>
                        <td class="px-5 py-3 font-medium text-xs" :class="handshakeColor(peer.latest_handshake)">
                            {{ peer.latest_handshake || 'never' }}
                        </td>
                        <td class="px-5 py-3 text-gray-600 text-xs">{{ peer.transfer_rx || '-' }}</td>
                        <td class="px-5 py-3 text-gray-600 text-xs">{{ peer.transfer_tx || '-' }}</td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ peer.allowed_ips || '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Raw Status -->
        <div v-if="wgStatus" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw WireGuard Status</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ wgStatus }}</pre>
            </div>
        </div>
    </div>
</template>
