<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    ipsecConfig: Object,
    ipsecStatus: String,
    error: String,
});

const activeTab = ref('overview');

const liveStatus = ref(null);
const statusLoading = ref(false);

async function refreshStatus() {
    statusLoading.value = true;
    try {
        const res = await fetch(route('vpn.ipsec.status'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json();
        liveStatus.value = data.status;
    } catch (e) {
        liveStatus.value = null;
    } finally {
        statusLoading.value = false;
    }
}

const espGroups = computed(() => {
    if (!props.ipsecConfig?.['esp-group']) return [];
    return Object.entries(props.ipsecConfig['esp-group']).map(([name, config]) => {
        const proposals = config.proposal
            ? Object.entries(config.proposal).map(([num, p]) => ({
                number: num,
                encryption: p.encryption || '',
                hash: p.hash || '',
            }))
            : [];
        return { name, lifetime: config.lifetime || '', pfs: config.pfs || '', proposals };
    });
});

const ikeGroups = computed(() => {
    if (!props.ipsecConfig?.['ike-group']) return [];
    return Object.entries(props.ipsecConfig['ike-group']).map(([name, config]) => {
        const proposals = config.proposal
            ? Object.entries(config.proposal).map(([num, p]) => ({
                number: num,
                encryption: p.encryption || '',
                hash: p.hash || '',
                dh_group: p['dh-group'] || '',
            }))
            : [];
        return { name, lifetime: config.lifetime || '', key_exchange: config['key-exchange'] || '', proposals };
    });
});

const peers = computed(() => {
    const s2s = props.ipsecConfig?.['site-to-site']?.peer;
    if (!s2s) return [];
    return Object.entries(s2s).map(([name, config]) => {
        const tunnels = config.tunnel
            ? Object.entries(config.tunnel).map(([num, t]) => ({
                number: num,
                esp_group: t['esp-group'] || '',
                local_prefix: t?.local?.prefix || '',
                remote_prefix: t?.remote?.prefix || '',
            }))
            : [];
        return {
            name,
            remote_address: config['remote-address'] || '',
            local_address: config['local-address'] || '',
            ike_group: config['ike-group'] || '',
            auth_mode: config?.authentication?.mode || '',
            tunnels,
        };
    });
});
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">IPSec VPN</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Tabs -->
        <div class="border-b border-gray-200 dark:border-gray-700 mb-4">
            <nav class="flex gap-4">
                <button
                    v-for="tab in ['overview', 'esp', 'ike', 'peers']"
                    :key="tab"
                    @click="activeTab = tab"
                    class="pb-2 text-sm font-medium border-b-2 transition-colors capitalize"
                    :class="activeTab === tab ? 'border-primary-600 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                >
                    {{ tab === 'esp' ? 'ESP Groups' : tab === 'ike' ? 'IKE Groups' : tab === 'peers' ? 'Site-to-Site Peers' : 'Overview' }}
                </button>
            </nav>
        </div>

        <!-- Overview -->
        <div v-if="activeTab === 'overview'" class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">ESP Groups</div>
                <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ espGroups.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">IKE Groups</div>
                <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ ikeGroups.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Site-to-Site Peers</div>
                <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ peers.length }}</div>
            </div>
        </div>

        <!-- ESP Groups -->
        <div v-if="activeTab === 'esp'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Lifetime</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">PFS</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Proposals</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="esp in espGroups" :key="esp.name" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ esp.name }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ esp.lifetime || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ esp.pfs || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600 text-xs">
                            <div v-for="p in esp.proposals" :key="p.number">
                                #{{ p.number }}: {{ p.encryption }} / {{ p.hash }}
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!espGroups.length">
                        <td colspan="4" class="px-5 py-8 text-center text-gray-400">No ESP groups configured.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- IKE Groups -->
        <div v-if="activeTab === 'ike'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Lifetime</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Key Exchange</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Proposals</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="ike in ikeGroups" :key="ike.name" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ ike.name }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ ike.lifetime || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ ike.key_exchange || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600 text-xs">
                            <div v-for="p in ike.proposals" :key="p.number">
                                #{{ p.number }}: {{ p.encryption }} / {{ p.hash }} / DH{{ p.dh_group }}
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!ikeGroups.length">
                        <td colspan="4" class="px-5 py-8 text-center text-gray-400">No IKE groups configured.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Site-to-Site Peers -->
        <div v-if="activeTab === 'peers'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Peer</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Remote Address</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Local Address</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">IKE Group</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Auth</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Tunnels</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="peer in peers" :key="peer.name" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ peer.name }}</td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ peer.remote_address || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ peer.local_address || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ peer.ike_group || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ peer.auth_mode || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600 text-xs">
                            <div v-for="t in peer.tunnels" :key="t.number">
                                #{{ t.number }}: {{ t.local_prefix }} &rarr; {{ t.remote_prefix }} ({{ t.esp_group }})
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!peers.length">
                        <td colspan="6" class="px-5 py-8 text-center text-gray-400">No site-to-site peers configured.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- SA Status -->
        <div class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">IPSec SA Status</h2>
                <button
                    @click="refreshStatus"
                    :disabled="statusLoading"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600 disabled:opacity-50"
                >
                    {{ statusLoading ? 'Refreshing...' : 'Refresh Status' }}
                </button>
            </div>
            <div class="p-5">
                <pre v-if="liveStatus || ipsecStatus" class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ liveStatus || ipsecStatus }}</pre>
                <div v-else class="text-sm text-gray-400">No SA status available. IPSec may not be active.</div>
            </div>
        </div>

        <!-- Raw Config -->
        <div v-if="ipsecConfig && Object.keys(ipsecConfig).length" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(ipsecConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
