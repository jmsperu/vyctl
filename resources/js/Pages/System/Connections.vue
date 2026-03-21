<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import AppLayout from '../../Layouts/AppLayout.vue';
import IpInfo from '../../Components/IpInfo.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
});

const connections = ref([]);
const stats = ref({ total: 0, by_protocol: {}, by_state: {} });
const loading = ref(false);
const error = ref(null);
const autoRefresh = ref(false);
const refreshInterval = ref(null);

// Filters
const filterProtocol = ref('');
const filterIp = ref('');
const filterPort = ref('');

// Pagination
const currentPage = ref(1);
const perPage = 100;

// Sorting
const sortKey = ref('protocol');
const sortDir = ref('asc');

function toggleSort(key) {
    if (sortKey.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey.value = key;
        sortDir.value = 'asc';
    }
}

const filteredConnections = computed(() => {
    let result = connections.value;

    if (filterProtocol.value) {
        result = result.filter(c => c.protocol === filterProtocol.value);
    }
    if (filterIp.value) {
        const ip = filterIp.value.toLowerCase();
        result = result.filter(c =>
            c.src.toLowerCase().includes(ip) ||
            c.dst.toLowerCase().includes(ip) ||
            c.reply_src.toLowerCase().includes(ip) ||
            c.reply_dst.toLowerCase().includes(ip)
        );
    }
    if (filterPort.value) {
        const port = filterPort.value;
        result = result.filter(c =>
            c.sport === port || c.dport === port ||
            c.reply_sport === port || c.reply_dport === port
        );
    }

    // Sort
    result = [...result].sort((a, b) => {
        let aVal = a[sortKey.value] ?? '';
        let bVal = b[sortKey.value] ?? '';
        if (sortKey.value === 'timeout') {
            aVal = Number(aVal);
            bVal = Number(bVal);
        }
        if (aVal < bVal) return sortDir.value === 'asc' ? -1 : 1;
        if (aVal > bVal) return sortDir.value === 'asc' ? 1 : -1;
        return 0;
    });

    return result;
});

const totalPages = computed(() => Math.max(1, Math.ceil(filteredConnections.value.length / perPage)));

const paginatedConnections = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return filteredConnections.value.slice(start, start + perPage);
});

async function fetchConnections() {
    loading.value = true;
    error.value = null;
    try {
        const { data } = await axios.get(route('system.connections.refresh'));
        if (data.error) {
            error.value = data.error;
        }
        connections.value = data.connections ?? [];
        stats.value = data.stats ?? { total: 0, by_protocol: {}, by_state: {} };
        currentPage.value = 1;
    } catch (e) {
        error.value = e.response?.data?.error || e.message;
    } finally {
        loading.value = false;
    }
}

function toggleAutoRefresh() {
    autoRefresh.value = !autoRefresh.value;
    if (autoRefresh.value) {
        refreshInterval.value = setInterval(fetchConnections, 5000);
    } else {
        clearInterval(refreshInterval.value);
        refreshInterval.value = null;
    }
}

function stateColor(state) {
    switch (state) {
        case 'ESTABLISHED': return 'bg-green-100 text-green-700';
        case 'TIME_WAIT': return 'bg-yellow-100 text-yellow-700';
        case 'SYN_SENT': return 'bg-blue-100 text-blue-700';
        case 'CLOSE': return 'bg-gray-100 text-gray-500';
        case 'CLOSE_WAIT': return 'bg-orange-100 text-orange-700';
        case 'FIN_WAIT': return 'bg-purple-100 text-purple-700';
        default: return 'bg-gray-100 text-gray-600';
    }
}

function sortIndicator(key) {
    if (sortKey.value !== key) return '';
    return sortDir.value === 'asc' ? ' \u2191' : ' \u2193';
}

onMounted(() => {
    fetchConnections();
});

onUnmounted(() => {
    if (refreshInterval.value) clearInterval(refreshInterval.value);
});
</script>

<template>
    <div>
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Active Connections</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <div class="flex gap-2">
                <button
                    @click="toggleAutoRefresh"
                    class="px-4 py-2 text-sm font-medium rounded-lg"
                    :class="autoRefresh ? 'bg-green-100 text-green-700 hover:bg-green-200' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                >
                    {{ autoRefresh ? 'Auto-Refresh ON' : 'Auto-Refresh OFF' }}
                </button>
                <button
                    @click="fetchConnections"
                    :disabled="loading"
                    class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600 disabled:opacity-50"
                >
                    {{ loading ? 'Loading...' : 'Refresh' }}
                </button>
            </div>
        </div>

        <!-- Error -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-4">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Total</div>
                <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ stats.total }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">TCP</div>
                <div class="mt-1 text-2xl font-bold text-blue-600">{{ stats.by_protocol?.TCP ?? 0 }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">UDP</div>
                <div class="mt-1 text-2xl font-bold text-green-600">{{ stats.by_protocol?.UDP ?? 0 }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">ICMP</div>
                <div class="mt-1 text-2xl font-bold text-orange-600">{{ stats.by_protocol?.ICMP ?? 0 }}</div>
            </div>
        </div>

        <!-- Filters -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 mb-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Protocol</label>
                    <select v-model="filterProtocol" class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm bg-white">
                        <option value="">All</option>
                        <option value="TCP">TCP</option>
                        <option value="UDP">UDP</option>
                        <option value="ICMP">ICMP</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">IP Address</label>
                    <input v-model="filterIp" type="text" placeholder="Search IP..." class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Port</label>
                    <input v-model="filterPort" type="text" placeholder="Search port..." class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm" />
                </div>
                <div class="flex items-end">
                    <span class="text-sm text-gray-500 dark:text-gray-400">
                        {{ filteredConnections.length }} of {{ connections.length }} connections
                    </span>
                </div>
            </div>
        </div>

        <!-- Connection Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                            <th @click="toggleSort('protocol')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700">
                                Proto{{ sortIndicator('protocol') }}
                            </th>
                            <th @click="toggleSort('state')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700">
                                State{{ sortIndicator('state') }}
                            </th>
                            <th @click="toggleSort('src')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700">
                                Source{{ sortIndicator('src') }}
                            </th>
                            <th @click="toggleSort('dst')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700">
                                Destination{{ sortIndicator('dst') }}
                            </th>
                            <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                                Reply Src
                            </th>
                            <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                                Reply Dst
                            </th>
                            <th @click="toggleSort('timeout')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700">
                                Timeout{{ sortIndicator('timeout') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="(conn, idx) in paginatedConnections" :key="idx" class="hover:bg-gray-50 dark:bg-gray-900 dark:hover:bg-gray-700">
                            <td class="px-3 py-2 font-mono text-xs font-medium text-gray-900">{{ conn.protocol }}</td>
                            <td class="px-3 py-2">
                                <span
                                    v-if="conn.state"
                                    class="px-2 py-0.5 text-xs rounded-full font-medium"
                                    :class="stateColor(conn.state)"
                                >
                                    {{ conn.state }}
                                </span>
                                <span v-else class="text-gray-400 text-xs">-</span>
                            </td>
                            <td class="px-3 py-2 font-mono text-xs text-gray-700">
                                {{ conn.src }}:{{ conn.sport }}
                                <IpInfo :ip="conn.src" />
                            </td>
                            <td class="px-3 py-2 font-mono text-xs text-gray-700">
                                {{ conn.dst }}:{{ conn.dport }}
                                <IpInfo :ip="conn.dst" />
                            </td>
                            <td class="px-3 py-2 font-mono text-xs text-gray-500">{{ conn.reply_src }}:{{ conn.reply_sport }}</td>
                            <td class="px-3 py-2 font-mono text-xs text-gray-500">{{ conn.reply_dst }}:{{ conn.reply_dport }}</td>
                            <td class="px-3 py-2 font-mono text-xs text-gray-500">{{ conn.timeout }}s</td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="!paginatedConnections.length && !loading" class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                    No connections found.
                </div>
                <div v-if="loading && !connections.length" class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                    Loading connections...
                </div>
            </div>

            <!-- Pagination -->
            <div v-if="totalPages > 1" class="px-5 py-3 border-t border-gray-200 flex items-center justify-between">
                <span class="text-xs text-gray-500">
                    Page {{ currentPage }} of {{ totalPages }}
                </span>
                <div class="flex gap-1">
                    <button
                        @click="currentPage = Math.max(1, currentPage - 1)"
                        :disabled="currentPage <= 1"
                        class="px-3 py-1 text-xs rounded-lg border border-gray-200 hover:bg-gray-50 dark:bg-gray-900 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        Previous
                    </button>
                    <button
                        @click="currentPage = Math.min(totalPages, currentPage + 1)"
                        :disabled="currentPage >= totalPages"
                        class="px-3 py-1 text-xs rounded-lg border border-gray-200 hover:bg-gray-50 dark:bg-gray-900 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        Next
                    </button>
                </div>
            </div>
        </div>

        <!-- State Breakdown -->
        <div v-if="Object.keys(stats.by_state || {}).length" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Connection States</h2>
            </div>
            <div class="p-5">
                <div class="flex flex-wrap gap-3">
                    <div
                        v-for="(count, state) in stats.by_state"
                        :key="state"
                        class="px-3 py-2 rounded-lg border border-gray-200"
                    >
                        <span class="px-2 py-0.5 text-xs rounded-full font-medium" :class="stateColor(state)">
                            {{ state || 'NONE' }}
                        </span>
                        <span class="ml-2 text-sm font-medium text-gray-700">{{ count }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
