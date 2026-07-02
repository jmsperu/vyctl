<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    nodes: Array,
    sources: Object,
    severities: Array,
});

const logs = ref([]);
const stats = ref({ severity: {}, sources: {}, timeline: [], total: 0, critical: 0 });
const loading = ref(false);
const collecting = ref(false);
const autoRefresh = ref(true);
const liveTail = ref(false);
let refreshTimer = null;

// Filters
const selectedNode = ref('');
const selectedSources = ref([]);
const selectedSeverities = ref([]);
const searchFilter = ref('');
const processFilter = ref('');
const srcIpFilter = ref('');
const destIpFilter = ref('');
const dateFrom = ref('');
const dateTo = ref('');
const currentPage = ref(1);
const lastPage = ref(1);
const total = ref(0);

// Expanded row
const expandedRow = ref(null);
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

const sourceColors = {
    suricata: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    crowdsec: 'bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-400',
    squid: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    auth: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400',
    syslog: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
    firewall: 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-400',
    kernel: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
};

const rowBgClass = (severity) => {
    if (['emerg', 'alert', 'crit', 'err'].includes(severity)) {
        return 'bg-red-50 dark:bg-red-900/10';
    }
    if (severity === 'warning') {
        return 'bg-yellow-50 dark:bg-yellow-900/10';
    }
    return '';
};

function toggleSource(source) {
    const idx = selectedSources.value.indexOf(source);
    if (idx >= 0) {
        selectedSources.value.splice(idx, 1);
    } else {
        selectedSources.value.push(source);
    }
}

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
        if (selectedSources.value.length) params.append('source', selectedSources.value.join(','));
        if (selectedSeverities.value.length) params.append('severity', selectedSeverities.value.join(','));
        if (searchFilter.value) params.append('search', searchFilter.value);
        if (processFilter.value) params.append('process', processFilter.value);
        if (srcIpFilter.value) params.append('src_ip', srcIpFilter.value);
        if (destIpFilter.value) params.append('dest_ip', destIpFilter.value);
        if (dateFrom.value) params.append('from', dateFrom.value);
        if (dateTo.value) params.append('to', dateTo.value);
        params.append('page', currentPage.value);
        params.append('limit', '200');

        const resp = await fetch(route('logs.data') + '?' + params.toString());
        const data = await resp.json();

        const oldIds = new Set(logs.value.map(l => l.id));
        const newEntries = data.data.filter(l => !oldIds.has(l.id));

        logs.value = data.data;
        lastPage.value = data.last_page;
        total.value = data.total;

        // Highlight new entries in live tail
        if (newEntries.length > 0 && liveTail.value) {
            newEntries.forEach(l => highlightedIds.value.add(l.id));
            setTimeout(() => {
                newEntries.forEach(l => highlightedIds.value.delete(l.id));
            }, 2000);
        }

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
        const params = new URLSearchParams();
        if (selectedNode.value) params.append('node_id', selectedNode.value);
        const resp = await fetch(route('logs.stats') + '?' + params.toString());
        stats.value = await resp.json();
    } catch (e) {
        console.error('Failed to fetch stats:', e);
    }
}

async function collectLogs() {
    collecting.value = true;
    try {
        const resp = await fetch(route('logs.collect'), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
        });
        const data = await resp.json();
        if (data.success) {
            await fetchLogs();
            await fetchStats();
        }
    } catch (e) {
        console.error('Failed to collect logs:', e);
    } finally {
        collecting.value = false;
    }
}

function exportLogs(format) {
    const params = new URLSearchParams();
    if (selectedNode.value) params.append('node_id', selectedNode.value);
    if (selectedSources.value.length) params.append('source', selectedSources.value.join(','));
    if (selectedSeverities.value.length) params.append('severity', selectedSeverities.value.join(','));
    if (searchFilter.value) params.append('search', searchFilter.value);
    if (dateFrom.value) params.append('from', dateFrom.value);
    if (dateTo.value) params.append('to', dateTo.value);
    params.append('format', format);

    if (format === 'json') {
        // Download as JSON via fetch
        fetch(route('logs.export') + '?' + params.toString())
            .then(r => r.json())
            .then(data => {
                const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'logs-' + new Date().toISOString().slice(0, 10) + '.json';
                a.click();
                URL.revokeObjectURL(url);
            });
    } else {
        // CSV — direct download
        window.location.href = route('logs.export') + '?' + params.toString();
    }
}

function startAutoRefresh() {
    stopAutoRefresh();
    if (autoRefresh.value) {
        refreshTimer = setInterval(() => {
            fetchLogs();
            fetchStats();
        }, 5000);
    }
}

function stopAutoRefresh() {
    if (refreshTimer) {
        clearInterval(refreshTimer);
        refreshTimer = null;
    }
}

watch(autoRefresh, (val) => {
    if (val) startAutoRefresh();
    else stopAutoRefresh();
});

watch([selectedNode, selectedSources, selectedSeverities, searchFilter, processFilter, srcIpFilter, destIpFilter, dateFrom, dateTo], () => {
    currentPage.value = 1;
    fetchLogs();
}, { deep: true });

function formatTime(dt) {
    if (!dt) return '';
    return new Date(dt).toLocaleString(undefined, {
        month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit',
    });
}

function clearFilters() {
    selectedNode.value = '';
    selectedSources.value = [];
    selectedSeverities.value = [];
    searchFilter.value = '';
    processFilter.value = '';
    srcIpFilter.value = '';
    destIpFilter.value = '';
    dateFrom.value = '';
    dateTo.value = '';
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
    <div class="space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Unified Log Viewer</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - All log sources in one place</p>
            </div>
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
                    @click="collectLogs"
                    :disabled="collecting"
                    class="px-3 py-1.5 text-sm font-medium rounded-lg bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 hover:bg-blue-200 dark:hover:bg-blue-900/50 disabled:opacity-50"
                >
                    {{ collecting ? 'Collecting...' : 'Collect Now' }}
                </button>
                <div class="relative group">
                    <button class="px-3 py-1.5 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600">
                        Export
                    </button>
                    <div class="absolute right-0 mt-1 w-32 bg-white dark:bg-gray-800 rounded-lg shadow-xl border border-gray-200 dark:border-gray-700 py-1 hidden group-hover:block z-20">
                        <button @click="exportLogs('csv')" class="block w-full text-left px-3 py-1.5 text-sm hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300">CSV</button>
                        <button @click="exportLogs('json')" class="block w-full text-left px-3 py-1.5 text-sm hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300">JSON</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                <div class="text-xs text-gray-500 dark:text-gray-400">Total (24h)</div>
                <div class="text-xl font-bold text-gray-900 dark:text-white mt-1">{{ stats.total?.toLocaleString() || 0 }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                <div class="text-xs text-gray-500 dark:text-gray-400">Critical</div>
                <div class="text-xl font-bold text-red-600 dark:text-red-400 mt-1">{{ stats.critical?.toLocaleString() || 0 }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                <div class="text-xs text-gray-500 dark:text-gray-400">Sources Active</div>
                <div class="text-xl font-bold text-gray-900 dark:text-white mt-1">{{ Object.keys(stats.sources || {}).length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                <div class="text-xs text-gray-500 dark:text-gray-400">Matched</div>
                <div class="text-xl font-bold text-gray-900 dark:text-white mt-1">{{ total?.toLocaleString() || 0 }}</div>
            </div>
        </div>

        <!-- Severity Bar -->
        <div class="flex flex-wrap gap-2">
            <button
                v-for="sev in severities"
                :key="sev"
                @click="toggleSeverity(sev)"
                class="flex items-center gap-2 px-3 py-1.5 rounded-lg border text-sm transition-colors"
                :class="selectedSeverities.includes(sev)
                    ? severityColors[sev] + ' border-transparent'
                    : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700'"
            >
                <span class="w-2.5 h-2.5 rounded-full" :class="severityStatColors[sev]"></span>
                <span class="capitalize">{{ sev }}</span>
                <span class="font-bold">{{ stats.severity?.[sev] || 0 }}</span>
            </button>
        </div>

        <!-- Source Filter Chips -->
        <div class="flex flex-wrap gap-2">
            <button
                v-for="(label, key) in sources"
                :key="key"
                @click="toggleSource(key)"
                class="px-3 py-1.5 rounded-lg border text-sm transition-colors"
                :class="selectedSources.includes(key)
                    ? sourceColors[key] + ' border-transparent font-semibold'
                    : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-gray-700'"
            >
                {{ label }}
                <span class="ml-1 font-bold">{{ stats.sources?.[key] || 0 }}</span>
            </button>
        </div>

        <!-- Filters Row -->
        <div class="flex flex-wrap gap-3 p-3 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
            <select
                v-model="selectedNode"
                class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300"
            >
                <option value="">All Nodes</option>
                <option v-for="n in nodes" :key="n.id" :value="n.id">{{ n.name }}</option>
            </select>

            <input
                v-model="searchFilter"
                type="text"
                placeholder="Search message..."
                class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 flex-1 min-w-36"
            />

            <input
                v-model="processFilter"
                type="text"
                placeholder="Process..."
                class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 w-28"
            />

            <input
                v-model="srcIpFilter"
                type="text"
                placeholder="Src IP..."
                class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 w-28"
            />

            <input
                v-model="destIpFilter"
                type="text"
                placeholder="Dest IP..."
                class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 w-28"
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

            <button
                @click="clearFilters"
                class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700"
            >
                Clear
            </button>
        </div>

        <!-- Log Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="overflow-x-auto max-h-[calc(100vh-520px)] overflow-y-auto">
                <table class="w-full text-sm font-mono">
                    <thead class="sticky top-0 bg-gray-50 dark:bg-gray-700 z-10">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-36">Time</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-24">Node</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-20">Source</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-20">Severity</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-24">Process</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-28">Src IP</th>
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
                            <td class="px-3 py-1.5 text-gray-500 dark:text-gray-400 whitespace-nowrap text-xs">{{ formatTime(log.logged_at) }}</td>
                            <td class="px-3 py-1.5 text-gray-700 dark:text-gray-300 whitespace-nowrap text-xs">{{ log.node?.name || '' }}</td>
                            <td class="px-3 py-1.5">
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold" :class="sourceColors[log.source]">
                                    {{ log.source }}
                                </span>
                            </td>
                            <td class="px-3 py-1.5">
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold" :class="severityColors[log.severity]">
                                    {{ log.severity }}
                                </span>
                            </td>
                            <td class="px-3 py-1.5 text-gray-600 dark:text-gray-400 whitespace-nowrap text-xs">{{ log.process || '-' }}</td>
                            <td class="px-3 py-1.5 text-gray-600 dark:text-gray-400 whitespace-nowrap text-xs">{{ log.src_ip || '-' }}</td>
                            <td class="px-3 py-1.5 text-gray-800 dark:text-gray-200 text-xs" :class="expandedRow === log.id ? '' : 'truncate max-w-md'">
                                {{ log.message }}
                            </td>
                        </tr>

                        <!-- Expanded detail row -->
                        <tr v-if="expandedRow" v-for="log in logs.filter(l => l.id === expandedRow)" :key="'detail-' + log.id" class="bg-gray-50 dark:bg-gray-900">
                            <td colspan="7" class="px-3 py-3">
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                                    <div>
                                        <span class="text-gray-500">Source:</span>
                                        <span class="ml-1 text-gray-900 dark:text-white font-medium">{{ log.source }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500">Facility:</span>
                                        <span class="ml-1 text-gray-900 dark:text-white">{{ log.facility || '-' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500">Source IP:</span>
                                        <span class="ml-1 text-gray-900 dark:text-white font-mono">{{ log.src_ip || '-' }}{{ log.src_port ? ':' + log.src_port : '' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500">Dest IP:</span>
                                        <span class="ml-1 text-gray-900 dark:text-white font-mono">{{ log.dest_ip || '-' }}{{ log.dest_port ? ':' + log.dest_port : '' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500">Protocol:</span>
                                        <span class="ml-1 text-gray-900 dark:text-white">{{ log.protocol || '-' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500">Action:</span>
                                        <span class="ml-1 text-gray-900 dark:text-white">{{ log.action || '-' }}</span>
                                    </div>
                                </div>
                                <div class="mt-2 p-2 bg-gray-100 dark:bg-gray-800 rounded text-xs text-gray-800 dark:text-gray-200 break-all">
                                    {{ log.message }}
                                </div>
                                <pre v-if="log.raw" class="mt-2 p-2 bg-gray-100 dark:bg-gray-800 rounded text-[10px] text-gray-600 dark:text-gray-400 overflow-auto max-h-32">{{ typeof log.raw === 'string' ? log.raw : JSON.stringify(log.raw, null, 2) }}</pre>
                            </td>
                        </tr>

                        <tr v-if="logs.length === 0">
                            <td colspan="7" class="px-3 py-8 text-center text-gray-400 dark:text-gray-500">
                                {{ loading ? 'Loading...' : 'No log entries found. Click "Collect Now" to fetch logs from the active node.' }}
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
</template>
