<script setup>
import { ref, computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
});

// Single lookup
const singleIp = ref('');
const singleResult = ref(null);
const singleLoading = ref(false);
const singleError = ref(null);

// Bulk lookup
const bulkText = ref('');
const bulkResults = ref([]);
const bulkLoading = ref(false);
const bulkError = ref(null);

// Scan public IPs from VyOS config
const scanResults = ref([]);
const scanLoading = ref(false);
const scanError = ref(null);
const scanTotal = ref(0);

// Active tab for bottom section
const activeTab = ref('bulk');

// Source labels for scanned IPs
const sourceLabels = {
    'interface': 'Interface',
    'nat-source': 'NAT Source',
    'nat-destination': 'NAT Dest',
    'bgp-neighbor': 'BGP Neighbor',
    'static-route': 'Static Route',
};

const sourceBadgeColors = {
    'interface': 'bg-blue-100 text-blue-700',
    'nat-source': 'bg-amber-100 text-amber-700',
    'nat-destination': 'bg-orange-100 text-orange-700',
    'bgp-neighbor': 'bg-purple-100 text-purple-700',
    'static-route': 'bg-green-100 text-green-700',
};

function countryFlag(code) {
    if (!code || code.length !== 2) return '';
    const codePoints = [...code.toUpperCase()].map(c => 0x1f1e6 - 65 + c.charCodeAt(0));
    return String.fromCodePoint(...codePoints);
}

async function doLookup(ips) {
    const response = await fetch(route('tools.ip-lookup.lookup'), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify({ ips }),
    });

    if (!response.ok) {
        const errorData = await response.json().catch(() => ({}));
        throw new Error(errorData.message || `HTTP ${response.status}`);
    }

    return response.json();
}

async function lookupSingle() {
    if (!singleIp.value.trim()) return;

    singleLoading.value = true;
    singleError.value = null;
    singleResult.value = null;

    try {
        const data = await doLookup([singleIp.value.trim()]);
        if (data.results?.length) {
            singleResult.value = data.results[0];
        }
    } catch (e) {
        singleError.value = e.message;
    } finally {
        singleLoading.value = false;
    }
}

async function lookupBulk() {
    if (!bulkText.value.trim()) return;

    // Extract IPs from text (one per line, skip empties)
    const ips = bulkText.value
        .split(/[\n,;\s]+/)
        .map(s => s.trim())
        .filter(s => /^\d+\.\d+\.\d+\.\d+$/.test(s))
        .slice(0, 20);

    if (!ips.length) {
        bulkError.value = 'No valid IP addresses found. Enter one per line.';
        return;
    }

    bulkLoading.value = true;
    bulkError.value = null;
    bulkResults.value = [];

    try {
        const data = await doLookup(ips);
        bulkResults.value = data.results || [];
        activeTab.value = 'bulk';
    } catch (e) {
        bulkError.value = e.message;
    } finally {
        bulkLoading.value = false;
    }
}

async function scanPublicIps() {
    scanLoading.value = true;
    scanError.value = null;
    scanResults.value = [];
    scanTotal.value = 0;

    try {
        const response = await fetch(route('tools.ip-lookup.scan'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
        });

        if (!response.ok) {
            const errorData = await response.json().catch(() => ({}));
            throw new Error(errorData.error || errorData.message || `HTTP ${response.status}`);
        }

        const data = await response.json();
        scanResults.value = data.results || [];
        scanTotal.value = data.total_found || 0;
        activeTab.value = 'scan';
    } catch (e) {
        scanError.value = e.message;
    } finally {
        scanLoading.value = false;
    }
}

function handleSingleKeydown(e) {
    if (e.key === 'Enter') {
        lookupSingle();
    }
}

// The currently visible results table
const activeResults = computed(() => {
    return activeTab.value === 'scan' ? scanResults.value : bulkResults.value;
});

const hasResults = computed(() => {
    return bulkResults.value.length > 0 || scanResults.value.length > 0;
});
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">IP Intelligence</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Look up ASN, organization, and geolocation for public IP addresses</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Single IP Lookup -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Single IP Lookup</h2>

                <div class="flex gap-2 mb-4">
                    <input
                        v-model="singleIp"
                        type="text"
                        placeholder="e.g. 8.8.8.8"
                        @keydown="handleSingleKeydown"
                        class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 font-mono"
                    />
                    <button
                        @click="lookupSingle"
                        :disabled="singleLoading || !singleIp.trim()"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ singleLoading ? 'Looking up...' : 'Lookup' }}
                    </button>
                </div>

                <div v-if="singleError" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                    {{ singleError }}
                </div>

                <!-- Single Result Card -->
                <div v-if="singleResult" class="bg-gray-50 rounded-lg p-4">
                    <div v-if="singleResult.private" class="text-center text-gray-500 py-4">
                        <div class="text-lg font-mono font-medium text-gray-900 mb-1">{{ singleResult.ip }}</div>
                        <div class="text-sm">Private / Reserved IP Address</div>
                    </div>
                    <div v-else class="space-y-3">
                        <div class="text-center mb-4">
                            <div class="text-lg font-mono font-medium text-gray-900">{{ singleResult.ip }}</div>
                            <div v-if="singleResult.hostname" class="text-xs text-gray-500 font-mono mt-0.5">{{ singleResult.hostname }}</div>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div v-if="singleResult.asn" class="bg-white rounded-lg p-2.5 border border-gray-100">
                                <div class="text-xs text-gray-500 mb-0.5">ASN</div>
                                <div class="font-mono font-medium text-purple-700">{{ singleResult.asn }}</div>
                            </div>
                            <div v-if="singleResult.org" class="bg-white rounded-lg p-2.5 border border-gray-100">
                                <div class="text-xs text-gray-500 mb-0.5">Organization</div>
                                <div class="font-medium text-gray-900 truncate" :title="singleResult.org">{{ singleResult.org }}</div>
                            </div>
                            <div v-if="singleResult.isp && singleResult.isp !== singleResult.org" class="bg-white rounded-lg p-2.5 border border-gray-100">
                                <div class="text-xs text-gray-500 mb-0.5">ISP</div>
                                <div class="text-gray-900 truncate" :title="singleResult.isp">{{ singleResult.isp }}</div>
                            </div>
                            <div v-if="singleResult.country" class="bg-white rounded-lg p-2.5 border border-gray-100">
                                <div class="text-xs text-gray-500 mb-0.5">Location</div>
                                <div class="text-gray-900">{{ countryFlag(singleResult.country) }} {{ singleResult.city ? singleResult.city + ', ' : '' }}{{ singleResult.country }}</div>
                            </div>
                            <div v-if="singleResult.loc" class="bg-white rounded-lg p-2.5 border border-gray-100 col-span-2">
                                <div class="text-xs text-gray-500 mb-0.5">Coordinates</div>
                                <div class="font-mono text-xs text-gray-700">{{ singleResult.loc }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bulk IP Lookup -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Bulk Lookup</h2>
                <p class="text-xs text-gray-500 mb-3">Enter up to 20 IP addresses, one per line</p>

                <textarea
                    v-model="bulkText"
                    rows="5"
                    placeholder="8.8.8.8&#10;1.1.1.1&#10;9.9.9.9"
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 font-mono mb-3"
                ></textarea>

                <button
                    @click="lookupBulk"
                    :disabled="bulkLoading || !bulkText.trim()"
                    class="w-full px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"
                >
                    {{ bulkLoading ? 'Looking up...' : 'Lookup All' }}
                </button>

                <div v-if="bulkError" class="mt-3 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                    {{ bulkError }}
                </div>
            </div>

            <!-- Scan Public IPs from VyOS Config -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Scan VyOS Config</h2>
                <p class="text-xs text-gray-500 mb-3">
                    Find all public IPs in the active node's configuration: interfaces, NAT rules, BGP neighbors, and static routes.
                </p>

                <div v-if="node" class="mb-3 p-2.5 bg-gray-50 rounded-lg border border-gray-100">
                    <div class="text-xs text-gray-500">Active Node</div>
                    <div class="text-sm font-medium text-gray-900">{{ node.name }}</div>
                    <div class="text-xs font-mono text-gray-500">{{ node.host }}</div>
                </div>
                <div v-else class="mb-3 p-2.5 bg-amber-50 rounded-lg border border-amber-200">
                    <div class="text-xs text-amber-700">No active node selected. Select a node first.</div>
                </div>

                <button
                    @click="scanPublicIps"
                    :disabled="scanLoading || !node"
                    class="w-full px-4 py-2 bg-emerald-600 text-white text-sm font-medium rounded-lg hover:bg-emerald-700 disabled:opacity-50 transition-colors"
                >
                    <span v-if="scanLoading" class="inline-flex items-center gap-2">
                        <svg class="animate-spin h-4 w-4" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        Scanning config...
                    </span>
                    <span v-else>Scan Public IPs</span>
                </button>

                <div v-if="scanError" class="mt-3 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                    {{ scanError }}
                </div>

                <div v-if="scanResults.length" class="mt-3 p-2.5 bg-emerald-50 rounded-lg border border-emerald-200">
                    <div class="text-xs text-emerald-700">
                        Found <strong>{{ scanTotal }}</strong> public IP{{ scanTotal !== 1 ? 's' : '' }} in config
                    </div>
                </div>
            </div>
        </div>

        <!-- Results Table -->
        <div v-if="hasResults" class="mt-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <button
                        v-if="bulkResults.length"
                        @click="activeTab = 'bulk'"
                        :class="[
                            'text-sm font-medium px-3 py-1.5 rounded-lg transition-colors',
                            activeTab === 'bulk' ? 'bg-primary-100 text-primary-700' : 'text-gray-500 hover:text-gray-700'
                        ]"
                    >
                        Bulk Results ({{ bulkResults.length }})
                    </button>
                    <button
                        v-if="scanResults.length"
                        @click="activeTab = 'scan'"
                        :class="[
                            'text-sm font-medium px-3 py-1.5 rounded-lg transition-colors',
                            activeTab === 'scan' ? 'bg-emerald-100 text-emerald-700' : 'text-gray-500 hover:text-gray-700'
                        ]"
                    >
                        Config Scan ({{ scanResults.length }})
                    </button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">IP Address</th>
                            <th v-if="activeTab === 'scan'" class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Source</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">ASN</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Organization</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">ISP</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Country</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">City</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Hostname</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="(r, idx) in activeResults" :key="idx" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-4 py-2.5 font-mono text-sm font-medium text-gray-900 whitespace-nowrap">{{ r.ip }}</td>
                            <td v-if="activeTab === 'scan'" class="px-4 py-2.5">
                                <span
                                    :class="[
                                        'inline-block text-xs font-medium px-2 py-0.5 rounded-full',
                                        sourceBadgeColors[r.source] || 'bg-gray-100 text-gray-600'
                                    ]"
                                >
                                    {{ sourceLabels[r.source] || r.source }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5">
                                <span v-if="r.private" class="text-xs text-gray-400 italic">Private</span>
                                <span v-else-if="r.asn" class="text-xs font-mono text-purple-700 font-medium">{{ r.asn }}</span>
                                <span v-else class="text-xs text-gray-400">-</span>
                            </td>
                            <td class="px-4 py-2.5 text-sm text-gray-700 max-w-[200px] truncate">{{ r.org || '-' }}</td>
                            <td class="px-4 py-2.5 text-sm text-gray-700 max-w-[200px] truncate">
                                {{ r.isp && r.isp !== r.org ? r.isp : '-' }}
                            </td>
                            <td class="px-4 py-2.5 text-sm whitespace-nowrap">
                                <span v-if="r.country">{{ countryFlag(r.country) }} {{ r.countryName || r.country }}</span>
                                <span v-else class="text-gray-400">-</span>
                            </td>
                            <td class="px-4 py-2.5 text-sm text-gray-700">{{ r.city || '-' }}</td>
                            <td class="px-4 py-2.5 font-mono text-xs text-gray-500 max-w-[180px] truncate">{{ r.hostname || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
