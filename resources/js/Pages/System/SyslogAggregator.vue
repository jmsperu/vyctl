<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    nodes: Array,
});

const logs = ref([]);
const stats = ref({ severity: {}, nodes: [] });
const loading = ref(false);
const autoRefresh = ref(true);
const liveTail = ref(false);
const refreshInterval = ref(null);

// Filters
const selectedNode = ref('');
const selectedSeverities = ref([]);
const processFilter = ref('');
const searchFilter = ref('');
const dateFrom = ref('');
const dateTo = ref('');
const currentPage = ref(1);
const lastPage = ref(1);
const total = ref(0);

// Expanded row
const expandedRow = ref(null);

// Highlight new entries
const highlightedIds = ref(new Set());

const severityColors = {
    emerg: 'bg-red-600 text-white',
    alert: 'bg-red-500 text-white',
    crit: 'bg-red-400 text-white',
    err: 'bg-orange-500 text-white',
    warning: 'bg-yellow-500 text-gray-900',
    notice: 'bg-blue-500 text-white',
    info: 'bg-gray-500 text-white',
    debug: 'bg-gray-400 text-white',
};

const severityStatColors = {
    emerg: 'bg-red-600',
    alert: 'bg-red-500',
    crit: 'bg-red-400',
    err: 'bg-orange-500',
    warning: 'bg-yellow-500',
    notice: 'bg-blue-500',
    info: 'bg-gray-400',
    debug: 'bg-gray-300',
};

const rowBgClass = (severity) => {
    if (['emerg', 'alert', 'crit', 'err'].includes(severity)) {
        return 'bg-red-50 dark:bg-red-900/10';
    }
    return '';
};

const allSeverities = ['emerg', 'alert', 'crit', 'err', 'warning', 'notice', 'info', 'debug'];

function toggleSeverity(sev) {
    const idx = selectedSeverities.value.indexOf(sev);
    if (idx >= 0) {
        selectedSeverities.value.splice(idx, 1);
    } else {
        selectedSeverities.value.push(sev);
    }
}

async function fetchLogs() {
    loading.value = true;
    try {
        const params = new URLSearchParams();
        if (selectedNode.value) params.append('node_id', selectedNode.value);
        if (selectedSeverities.value.length) params.append('severity', selectedSeverities.value.join(','));
        if (processFilter.value) params.append('process', processFilter.value);
        if (searchFilter.value) params.append('search', searchFilter.value);
        if (dateFrom.value) params.append('from', dateFrom.value);
        if (dateTo.value) params.append('to', dateTo.value);
        params.append('page', currentPage.value);
        params.append('limit', '200');

        const resp = await fetch(route('system.syslog-aggregator.logs') + '?' + params.toString());
        const data = await resp.json();

        const oldIds = new Set(logs.value.map(l => l.id));
        const newEntries = data.data.filter(l => !oldIds.has(l.id));

        logs.value = data.data;
        lastPage.value = data.last_page;
        total.value = data.total;

        // Highlight new entries
        if (newEntries.length > 0 && liveTail.value) {
            newEntries.forEach(l => highlightedIds.value.add(l.id));
            setTimeout(() => {
                newEntries.forEach(l => highlightedIds.value.delete(l.id));
            }, 2000);
        }

        // Auto-scroll in live tail mode
        if (liveTail.value) {
            setTimeout(() => {
                const el = document.getElementById('log-table-end');
                el?.scrollIntoView({ behavior: 'smooth' });
            }, 100);
        }
    } catch (e) {
        console.error('Failed to fetch logs:', e);
    } finally {
        loading.value = false;
    }
}

async function fetchStats() {
    try {
        const resp = await fetch(route('system.syslog-aggregator.stats'));
        stats.value = await resp.json();
    } catch (e) {
        console.error('Failed to fetch stats:', e);
    }
}

function startAutoRefresh() {
    stopAutoRefresh();
    if (autoRefresh.value) {
        refreshInterval.value = setInterval(() => {
            fetchLogs();
            fetchStats();
        }, 5000);
    }
}

function stopAutoRefresh() {
    if (refreshInterval.value) {
        clearInterval(refreshInterval.value);
        refreshInterval.value = null;
    }
}

watch(autoRefresh, (val) => {
    if (val) {
        startAutoRefresh();
    } else {
        stopAutoRefresh();
    }
});

watch([selectedNode, selectedSeverities, processFilter, searchFilter, dateFrom, dateTo], () => {
    currentPage.value = 1;
    fetchLogs();
}, { deep: true });

function exportLogs() {
    const params = new URLSearchParams();
    if (selectedNode.value) params.append('node_id', selectedNode.value);
    if (selectedSeverities.value.length) params.append('severity', selectedSeverities.value.join(','));
    if (processFilter.value) params.append('process', processFilter.value);
    if (searchFilter.value) params.append('search', searchFilter.value);
    if (dateFrom.value) params.append('from', dateFrom.value);
    if (dateTo.value) params.append('to', dateTo.value);
    params.append('limit', '5000');

    fetch(route('system.syslog-aggregator.logs') + '?' + params.toString())
        .then(r => r.json())
        .then(data => {
            const rows = data.data.map(l => [
                l.logged_at,
                l.node?.name || '',
                l.severity,
                l.facility || '',
                l.process || '',
                '"' + (l.message || '').replace(/"/g, '""') + '"',
            ].join(','));
            const csv = 'Time,Node,Severity,Facility,Process,Message\n' + rows.join('\n');
            const blob = new Blob([csv], { type: 'text/csv' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'syslog-export-' + new Date().toISOString().slice(0, 10) + '.csv';
            a.click();
            URL.revokeObjectURL(url);
        });
}

function formatTime(dt) {
    if (!dt) return '';
    return new Date(dt).toLocaleString(undefined, {
        month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit',
    });
}

onMounted(() => {
    fetchLogs();
    fetchStats();
    startAutoRefresh();
});

onUnmounted(() => {
    stopAutoRefresh();
});
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <!-- Header -->
            <div class="flex items-center justify-between flex-wrap gap-3">
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Centralized Syslog</h1>
                <div class="flex items-center gap-3">
                    <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                        <input type="checkbox" v-model="liveTail" class="rounded border-gray-300 dark:border-gray-600" />
                        Live Tail
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                        <input type="checkbox" v-model="autoRefresh" class="rounded border-gray-300 dark:border-gray-600" />
                        Auto-refresh (5s)
                    </label>
                    <button
                        @click="exportLogs"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
                    >
                        Export CSV
                    </button>
                </div>
            </div>

            <!-- Stats Bar -->
            <div class="flex flex-wrap gap-2">
                <div
                    v-for="sev in allSeverities"
                    :key="sev"
                    class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-sm"
                >
                    <span class="w-3 h-3 rounded-full" :class="severityStatColors[sev]"></span>
                    <span class="capitalize text-gray-700 dark:text-gray-300">{{ sev }}</span>
                    <span class="font-bold text-gray-900 dark:text-white">{{ stats.severity?.[sev] || 0 }}</span>
                </div>
            </div>

            <!-- Filters -->
            <div class="flex flex-wrap gap-3 p-3 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
                <select
                    v-model="selectedNode"
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300"
                >
                    <option value="">All Nodes</option>
                    <option v-for="node in nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                </select>

                <!-- Severity multi-select buttons -->
                <div class="flex flex-wrap gap-1">
                    <button
                        v-for="sev in allSeverities"
                        :key="sev"
                        @click="toggleSeverity(sev)"
                        class="px-2 py-1 text-xs rounded-md border transition-colors"
                        :class="selectedSeverities.includes(sev)
                            ? severityColors[sev] + ' border-transparent'
                            : 'border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700'"
                    >
                        {{ sev }}
                    </button>
                </div>

                <input
                    v-model="processFilter"
                    type="text"
                    placeholder="Process..."
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 w-32"
                />

                <input
                    v-model="searchFilter"
                    type="text"
                    placeholder="Search message..."
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 flex-1 min-w-48"
                />

                <input
                    v-model="dateFrom"
                    type="datetime-local"
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300"
                />
                <input
                    v-model="dateTo"
                    type="datetime-local"
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300"
                />
            </div>

            <!-- Log Table -->
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="overflow-x-auto max-h-[calc(100vh-400px)] overflow-y-auto">
                    <table class="w-full text-sm font-mono">
                        <thead class="sticky top-0 bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-40">Time</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-28">Node</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-24">Severity</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-28">Process</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Message</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr
                                v-for="log in logs"
                                :key="log.id"
                                @click="expandedRow = expandedRow === log.id ? null : log.id"
                                class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                                :class="[
                                    rowBgClass(log.severity),
                                    highlightedIds.has(log.id) ? 'animate-pulse bg-yellow-50 dark:bg-yellow-900/20' : ''
                                ]"
                            >
                                <td class="px-3 py-1.5 text-gray-500 dark:text-gray-400 whitespace-nowrap">{{ formatTime(log.logged_at) }}</td>
                                <td class="px-3 py-1.5 text-gray-700 dark:text-gray-300 whitespace-nowrap">{{ log.node?.name || '' }}</td>
                                <td class="px-3 py-1.5">
                                    <span class="px-2 py-0.5 rounded text-xs font-semibold" :class="severityColors[log.severity]">
                                        {{ log.severity }}
                                    </span>
                                </td>
                                <td class="px-3 py-1.5 text-gray-600 dark:text-gray-400 whitespace-nowrap">{{ log.process || '-' }}</td>
                                <td class="px-3 py-1.5 text-gray-800 dark:text-gray-200" :class="expandedRow === log.id ? '' : 'truncate max-w-md'">
                                    {{ log.message }}
                                </td>
                            </tr>
                            <tr v-if="logs.length === 0">
                                <td colspan="5" class="px-3 py-8 text-center text-gray-400 dark:text-gray-500">
                                    {{ loading ? 'Loading...' : 'No log entries found.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div id="log-table-end"></div>
                </div>

                <!-- Pagination -->
                <div v-if="lastPage > 1" class="flex items-center justify-between px-4 py-2 border-t border-gray-200 dark:border-gray-700 text-sm text-gray-600 dark:text-gray-400">
                    <span>{{ total }} entries</span>
                    <div class="flex items-center gap-2">
                        <button
                            @click="currentPage = Math.max(1, currentPage - 1); fetchLogs()"
                            :disabled="currentPage <= 1"
                            class="px-2 py-1 rounded border border-gray-300 dark:border-gray-600 disabled:opacity-50"
                        >
                            Prev
                        </button>
                        <span>{{ currentPage }} / {{ lastPage }}</span>
                        <button
                            @click="currentPage = Math.min(lastPage, currentPage + 1); fetchLogs()"
                            :disabled="currentPage >= lastPage"
                            class="px-2 py-1 rounded border border-gray-300 dark:border-gray-600 disabled:opacity-50"
                        >
                            Next
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
