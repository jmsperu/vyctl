<script setup>
import { ref, watch, onMounted, onUnmounted } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    node: Object,
});

const logs = ref([]);
const loading = ref(false);
const autoRefresh = ref(false);
const refreshInterval = ref(null);

// Filters
const clientIpFilter = ref('');
const domainFilter = ref('');
const actionFilter = ref('');
const categoryFilter = ref('');
const searchFilter = ref('');
const dateFrom = ref('');
const dateTo = ref('');

// Pagination
const currentPage = ref(1);
const lastPage = ref(1);
const total = ref(0);

// Expanded row
const expandedRow = ref(null);

const actionColors = {
    allow: 'bg-emerald-500 text-white',
    block: 'bg-red-500 text-white',
};

const statusColors = (status) => {
    if (!status) return 'text-gray-400 dark:text-gray-500';
    if (status >= 200 && status < 300) return 'text-emerald-600 dark:text-emerald-400';
    if (status >= 300 && status < 400) return 'text-blue-600 dark:text-blue-400';
    if (status >= 400 && status < 500) return 'text-orange-600 dark:text-orange-400';
    if (status >= 500) return 'text-red-600 dark:text-red-400';
    return 'text-gray-600 dark:text-gray-400';
};

function formatBytes(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(1024));
    return (bytes / Math.pow(1024, i)).toFixed(1) + ' ' + sizes[i];
}

function formatTime(dt) {
    if (!dt) return '';
    return new Date(dt).toLocaleString(undefined, {
        month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit',
    });
}

function formatDuration(ms) {
    if (!ms) return '-';
    if (ms < 1000) return ms + 'ms';
    return (ms / 1000).toFixed(1) + 's';
}

async function fetchLogs() {
    loading.value = true;
    try {
        const params = new URLSearchParams();
        if (clientIpFilter.value) params.append('client_ip', clientIpFilter.value);
        if (domainFilter.value) params.append('domain', domainFilter.value);
        if (actionFilter.value) params.append('action', actionFilter.value);
        if (categoryFilter.value) params.append('category', categoryFilter.value);
        if (searchFilter.value) params.append('search', searchFilter.value);
        if (dateFrom.value) params.append('from', dateFrom.value);
        if (dateTo.value) params.append('to', dateTo.value);
        params.append('page', currentPage.value);
        params.append('limit', '50');

        const resp = await fetch(route('web-filtering.logs.data') + '?' + params.toString());
        const data = await resp.json();

        logs.value = data.data;
        lastPage.value = data.last_page;
        total.value = data.total;
    } catch (e) {
        console.error('Failed to fetch web filtering logs:', e);
    } finally {
        loading.value = false;
    }
}

function startAutoRefresh() {
    stopAutoRefresh();
    if (autoRefresh.value) {
        refreshInterval.value = setInterval(fetchLogs, 10000);
    }
}

function stopAutoRefresh() {
    if (refreshInterval.value) {
        clearInterval(refreshInterval.value);
        refreshInterval.value = null;
    }
}

function clearFilters() {
    clientIpFilter.value = '';
    domainFilter.value = '';
    actionFilter.value = '';
    categoryFilter.value = '';
    searchFilter.value = '';
    dateFrom.value = '';
    dateTo.value = '';
}

function exportLogs() {
    const params = new URLSearchParams();
    if (clientIpFilter.value) params.append('client_ip', clientIpFilter.value);
    if (domainFilter.value) params.append('domain', domainFilter.value);
    if (actionFilter.value) params.append('action', actionFilter.value);
    if (categoryFilter.value) params.append('category', categoryFilter.value);
    if (searchFilter.value) params.append('search', searchFilter.value);
    if (dateFrom.value) params.append('from', dateFrom.value);
    if (dateTo.value) params.append('to', dateTo.value);
    params.append('limit', '5000');

    fetch(route('web-filtering.logs.data') + '?' + params.toString())
        .then(r => r.json())
        .then(data => {
            const rows = data.data.map(l => [
                l.logged_at,
                l.client_ip || '',
                l.username || '',
                l.domain || '',
                l.url || '',
                l.http_method || '',
                l.http_status || '',
                l.bytes || 0,
                l.action || '',
                l.category || '',
                l.duration_ms || '',
            ].join(','));
            const csv = 'Time,Client IP,Username,Domain,URL,Method,Status,Bytes,Action,Category,Duration(ms)\n' + rows.join('\n');
            const blob = new Blob([csv], { type: 'text/csv' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'web-filtering-logs-' + new Date().toISOString().slice(0, 10) + '.csv';
            a.click();
            URL.revokeObjectURL(url);
        });
}

watch(autoRefresh, (val) => {
    if (val) startAutoRefresh();
    else stopAutoRefresh();
});

watch([clientIpFilter, domainFilter, actionFilter, categoryFilter, searchFilter, dateFrom, dateTo], () => {
    currentPage.value = 1;
    fetchLogs();
}, { deep: true });

onMounted(() => {
    fetchLogs();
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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Web Filtering Logs</h1>
                <div class="flex items-center gap-3">
                    <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                        <input type="checkbox" v-model="autoRefresh" class="rounded border-gray-300 dark:border-gray-600" />
                        Auto-refresh (10s)
                    </label>
                    <button
                        @click="exportLogs"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
                    >
                        Export CSV
                    </button>
                </div>
            </div>

            <!-- Filters -->
            <div class="flex flex-wrap gap-3 p-3 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
                <input
                    v-model="clientIpFilter"
                    type="text"
                    placeholder="Client IP..."
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 w-36"
                />
                <input
                    v-model="domainFilter"
                    type="text"
                    placeholder="Domain..."
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 w-40"
                />
                <select
                    v-model="actionFilter"
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300"
                >
                    <option value="">All Actions</option>
                    <option value="allow">Allow</option>
                    <option value="block">Block</option>
                </select>
                <input
                    v-model="categoryFilter"
                    type="text"
                    placeholder="Category..."
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 w-32"
                />
                <input
                    v-model="searchFilter"
                    type="text"
                    placeholder="Search URL/domain..."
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
                <button
                    @click="clearFilters"
                    class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700"
                >
                    Clear
                </button>
            </div>

            <!-- Log Table -->
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="overflow-x-auto max-h-[calc(100vh-380px)] overflow-y-auto">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-40">Time</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-20">Action</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-32">Client</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Domain / URL</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-16">Status</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-20">Size</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase w-24">Category</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr
                                v-for="log in logs"
                                :key="log.id"
                                @click="expandedRow = expandedRow === log.id ? null : log.id"
                                class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                                :class="log.action === 'block' ? 'bg-red-50/50 dark:bg-red-900/5' : ''"
                            >
                                <td class="px-3 py-1.5 text-gray-500 dark:text-gray-400 whitespace-nowrap font-mono text-xs">{{ formatTime(log.logged_at) }}</td>
                                <td class="px-3 py-1.5">
                                    <span class="px-2 py-0.5 rounded text-xs font-semibold uppercase" :class="actionColors[log.action] || 'bg-gray-400 text-white'">
                                        {{ log.action }}
                                    </span>
                                </td>
                                <td class="px-3 py-1.5 whitespace-nowrap">
                                    <div class="text-gray-800 dark:text-gray-200 font-mono text-xs">{{ log.client_ip }}</div>
                                    <div v-if="log.username" class="text-xs text-gray-400 dark:text-gray-500">{{ log.username }}</div>
                                </td>
                                <td class="px-3 py-1.5">
                                    <div class="text-gray-800 dark:text-gray-200 text-sm font-medium">{{ log.domain }}</div>
                                    <div
                                        v-if="expandedRow === log.id"
                                        class="text-xs text-gray-400 dark:text-gray-500 font-mono break-all mt-0.5"
                                    >
                                        {{ log.http_method }} {{ log.url }}
                                    </div>
                                </td>
                                <td class="px-3 py-1.5 font-mono text-xs" :class="statusColors(log.http_status)">
                                    {{ log.http_status || '-' }}
                                </td>
                                <td class="px-3 py-1.5 text-gray-500 dark:text-gray-400 text-xs whitespace-nowrap">
                                    {{ formatBytes(log.bytes) }}
                                </td>
                                <td class="px-3 py-1.5">
                                    <span
                                        v-if="log.category"
                                        class="px-2 py-0.5 rounded text-xs capitalize"
                                        :class="log.action === 'block' ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400'"
                                    >{{ log.category?.replace('_', ' ') }}</span>
                                    <span v-else class="text-gray-400 dark:text-gray-500 text-xs">-</span>
                                </td>
                            </tr>
                            <!-- Expanded Detail Row -->
                            <tr v-for="log in logs" :key="'detail-' + log.id" v-show="expandedRow === log.id">
                                <td colspan="7" class="px-4 py-2 bg-gray-50 dark:bg-gray-900/30 text-xs">
                                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                        <div>
                                            <span class="text-gray-400 dark:text-gray-500">Method:</span>
                                            <span class="ml-1 text-gray-700 dark:text-gray-300 font-mono">{{ log.http_method || '-' }}</span>
                                        </div>
                                        <div>
                                            <span class="text-gray-400 dark:text-gray-500">Content-Type:</span>
                                            <span class="ml-1 text-gray-700 dark:text-gray-300 font-mono">{{ log.content_type || '-' }}</span>
                                        </div>
                                        <div>
                                            <span class="text-gray-400 dark:text-gray-500">Duration:</span>
                                            <span class="ml-1 text-gray-700 dark:text-gray-300">{{ formatDuration(log.duration_ms) }}</span>
                                        </div>
                                        <div>
                                            <span class="text-gray-400 dark:text-gray-500">Full URL:</span>
                                            <span class="ml-1 text-gray-700 dark:text-gray-300 font-mono break-all">{{ log.url }}</span>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="logs.length === 0">
                                <td colspan="7" class="px-3 py-8 text-center text-gray-400 dark:text-gray-500">
                                    {{ loading ? 'Loading...' : 'No log entries found.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="lastPage > 1 || total > 0" class="flex items-center justify-between px-4 py-2 border-t border-gray-200 dark:border-gray-700 text-sm text-gray-600 dark:text-gray-400">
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
