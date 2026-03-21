<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import IpInfo from '../../Components/IpInfo.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
});

const entries = ref([]);
const lineCount = ref(100);
const autoRefresh = ref(false);
const loading = ref(false);
const refreshError = ref(null);

// Filters
const protocolFilter = ref('');
const actionFilter = ref('');
const sourceSearch = ref('');
const destSearch = ref('');

let refreshInterval = null;

const filteredEntries = computed(() => {
    let result = entries.value;

    if (protocolFilter.value) {
        result = result.filter(e => e.protocol === protocolFilter.value);
    }

    if (actionFilter.value) {
        result = result.filter(e => e.action === actionFilter.value);
    }

    if (sourceSearch.value) {
        const q = sourceSearch.value.toLowerCase();
        result = result.filter(e =>
            e.source_ip.toLowerCase().includes(q) ||
            e.source_port.toLowerCase().includes(q)
        );
    }

    if (destSearch.value) {
        const q = destSearch.value.toLowerCase();
        result = result.filter(e =>
            e.dest_ip.toLowerCase().includes(q) ||
            e.dest_port.toLowerCase().includes(q)
        );
    }

    return result;
});

function actionBadgeClass(action) {
    switch (action) {
        case 'accept': return 'bg-green-100 text-green-700';
        case 'drop': return 'bg-red-100 text-red-700';
        case 'reject': return 'bg-orange-100 text-orange-700';
        default: return 'bg-gray-100 text-gray-600';
    }
}

function actionLabel(action) {
    switch (action) {
        case 'accept': return 'ACCEPT';
        case 'drop': return 'DROP';
        case 'reject': return 'REJECT';
        default: return action.toUpperCase();
    }
}

async function fetchLogs() {
    loading.value = true;
    refreshError.value = null;

    try {
        const response = await fetch(route('firewall.live-log.refresh') + '?lines=' + lineCount.value);
        if (!response.ok) throw new Error('Failed to fetch firewall logs');
        const data = await response.json();

        if (Array.isArray(data)) {
            entries.value = data;
        } else if (data.error) {
            refreshError.value = data.error;
        }
    } catch (e) {
        refreshError.value = e.message;
    } finally {
        loading.value = false;
    }
}

function toggleAutoRefresh() {
    autoRefresh.value = !autoRefresh.value;
    if (autoRefresh.value) {
        refreshInterval = setInterval(fetchLogs, 3000);
    } else {
        clearInterval(refreshInterval);
        refreshInterval = null;
    }
}

onMounted(() => {
    fetchLogs();
});

onUnmounted(() => {
    if (refreshInterval) {
        clearInterval(refreshInterval);
    }
});
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Firewall Live Log</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - Real-time firewall log viewer</p>
            </div>
        </div>

        <!-- Error -->
        <div v-if="refreshError" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
            {{ refreshError }}
        </div>

        <!-- Controls -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 mb-4">
            <div class="flex flex-wrap items-center gap-4">
                <!-- Line count -->
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700">Lines:</label>
                    <select v-model="lineCount" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                        <option :value="50">50</option>
                        <option :value="100">100</option>
                        <option :value="200">200</option>
                        <option :value="500">500</option>
                    </select>
                </div>

                <!-- Protocol filter -->
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700">Protocol:</label>
                    <select v-model="protocolFilter" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                        <option value="">All</option>
                        <option value="TCP">TCP</option>
                        <option value="UDP">UDP</option>
                        <option value="ICMP">ICMP</option>
                    </select>
                </div>

                <!-- Action filter -->
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700">Action:</label>
                    <select v-model="actionFilter" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                        <option value="">All</option>
                        <option value="accept">Accept</option>
                        <option value="drop">Drop</option>
                        <option value="reject">Reject</option>
                    </select>
                </div>

                <!-- Source IP search -->
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700">Source:</label>
                    <input
                        v-model="sourceSearch"
                        type="text"
                        placeholder="IP or port..."
                        class="w-36 px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>

                <!-- Dest IP search -->
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700">Dest:</label>
                    <input
                        v-model="destSearch"
                        type="text"
                        placeholder="IP or port..."
                        class="w-36 px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>

                <!-- Buttons -->
                <div class="flex items-center gap-2 ml-auto">
                    <button
                        @click="fetchLogs"
                        :disabled="loading"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50"
                    >
                        <span v-if="loading">Loading...</span>
                        <span v-else>Refresh</span>
                    </button>

                    <button
                        @click="toggleAutoRefresh"
                        :class="autoRefresh
                            ? 'bg-green-100 text-green-700 hover:bg-green-200'
                            : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg"
                    >
                        Auto {{ autoRefresh ? 'ON' : 'OFF' }}
                    </button>
                </div>
            </div>
            <div class="mt-2 text-xs text-gray-400">
                Showing {{ filteredEntries.length }} of {{ entries.length }} entries
                <span v-if="autoRefresh" class="ml-2 text-green-600 font-medium">Refreshing every 3s</span>
            </div>
        </div>

        <!-- Log Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="overflow-auto max-h-[calc(100vh-320px)]">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900 sticky top-0 z-10">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase w-36">Time</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase w-20">Action</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase w-40">Chain</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase w-16">Rule</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase w-16">Proto</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Source</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Destination</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase w-20">In</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase w-20">Out</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(entry, idx) in filteredEntries"
                            :key="idx"
                            class="border-t border-gray-100 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700"
                        >
                            <td class="px-3 py-1.5 font-mono text-xs whitespace-nowrap text-gray-600">{{ entry.timestamp }}</td>
                            <td class="px-3 py-1.5">
                                <span
                                    :class="actionBadgeClass(entry.action)"
                                    class="inline-block px-1.5 py-0.5 text-[10px] font-bold uppercase rounded"
                                >{{ actionLabel(entry.action) }}</span>
                            </td>
                            <td class="px-3 py-1.5 font-mono text-xs text-gray-700">{{ entry.chain_name }}</td>
                            <td class="px-3 py-1.5 font-mono text-xs text-gray-600">{{ entry.rule_number }}</td>
                            <td class="px-3 py-1.5">
                                <span class="font-mono text-xs font-medium text-gray-700">{{ entry.protocol }}</span>
                                <span v-if="entry.flags && entry.flags.length" class="ml-1 text-[10px] text-gray-400">{{ entry.flags.join(',') }}</span>
                            </td>
                            <td class="px-3 py-1.5">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs text-gray-900">{{ entry.source_ip }}<span v-if="entry.source_port" class="text-gray-400">:{{ entry.source_port }}</span></span>
                                    <IpInfo v-if="entry.source_ip" :ip="entry.source_ip" />
                                </div>
                            </td>
                            <td class="px-3 py-1.5">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs text-gray-900">{{ entry.dest_ip }}<span v-if="entry.dest_port" class="text-gray-400">:{{ entry.dest_port }}</span></span>
                                    <IpInfo v-if="entry.dest_ip" :ip="entry.dest_ip" />
                                </div>
                            </td>
                            <td class="px-3 py-1.5 font-mono text-xs text-gray-600">{{ entry.interface_in }}</td>
                            <td class="px-3 py-1.5 font-mono text-xs text-gray-600">{{ entry.interface_out }}</td>
                        </tr>
                        <tr v-if="filteredEntries.length === 0">
                            <td colspan="9" class="px-4 py-8 text-center text-gray-400">
                                <span v-if="loading">Loading firewall logs...</span>
                                <span v-else>No firewall log entries found.</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
