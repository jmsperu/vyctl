<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    logs: Array,
    error: String,
});

const entries = ref([...(props.logs ?? [])]);
const lineCount = ref(200);
const autoRefresh = ref(false);
const autoScroll = ref(true);
const serviceFilter = ref('');
const searchText = ref('');
const loading = ref(false);
const refreshError = ref(null);

let refreshInterval = null;
const logContainer = ref(null);

// Extract unique services from entries
const services = computed(() => {
    const set = new Set();
    entries.value.forEach(e => {
        if (e.service) set.add(e.service);
    });
    return Array.from(set).sort();
});

const filteredEntries = computed(() => {
    let result = entries.value;

    if (serviceFilter.value) {
        result = result.filter(e => e.service === serviceFilter.value);
    }

    if (searchText.value) {
        const q = searchText.value.toLowerCase();
        result = result.filter(e =>
            e.message.toLowerCase().includes(q) ||
            e.service.toLowerCase().includes(q) ||
            e.timestamp.toLowerCase().includes(q)
        );
    }

    return result;
});

function rowClass(level) {
    switch (level) {
        case 'error': return 'bg-red-50 text-red-900';
        case 'warning': return 'bg-yellow-50 text-yellow-900';
        case 'notice': return 'bg-blue-50 text-blue-900';
        case 'debug': return 'bg-gray-50 text-gray-500';
        default: return '';
    }
}

function levelBadgeClass(level) {
    switch (level) {
        case 'error': return 'bg-red-100 text-red-700';
        case 'warning': return 'bg-yellow-100 text-yellow-700';
        case 'notice': return 'bg-blue-100 text-blue-700';
        case 'debug': return 'bg-gray-100 text-gray-500';
        default: return 'bg-gray-100 text-gray-600';
    }
}

async function fetchLogs() {
    loading.value = true;
    refreshError.value = null;

    try {
        const response = await fetch(route('system.logs.refresh') + '?lines=' + lineCount.value);
        if (!response.ok) throw new Error('Failed to fetch logs');
        const data = await response.json();

        if (Array.isArray(data)) {
            entries.value = data;
        } else if (data.error) {
            refreshError.value = data.error;
        }

        if (autoScroll.value) {
            await nextTick();
            scrollToBottom();
        }
    } catch (e) {
        refreshError.value = e.message;
    } finally {
        loading.value = false;
    }
}

function scrollToBottom() {
    if (logContainer.value) {
        logContainer.value.scrollTop = logContainer.value.scrollHeight;
    }
}

function toggleAutoRefresh() {
    autoRefresh.value = !autoRefresh.value;
    if (autoRefresh.value) {
        refreshInterval = setInterval(fetchLogs, 5000);
    } else {
        clearInterval(refreshInterval);
        refreshInterval = null;
    }
}

onMounted(() => {
    if (autoScroll.value) {
        nextTick(() => scrollToBottom());
    }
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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">System Logs</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - Live syslog viewer</p>
            </div>
        </div>

        <!-- Error -->
        <div v-if="error || refreshError" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
            {{ error || refreshError }}
        </div>

        <!-- Controls -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 mb-4">
            <div class="flex flex-wrap items-center gap-4">
                <!-- Line count -->
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Lines:</label>
                    <select v-model="lineCount" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                        <option :value="50">50</option>
                        <option :value="100">100</option>
                        <option :value="200">200</option>
                        <option :value="500">500</option>
                    </select>
                </div>

                <!-- Service filter -->
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Service:</label>
                    <select v-model="serviceFilter" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                        <option value="">All</option>
                        <option v-for="svc in services" :key="svc" :value="svc">{{ svc }}</option>
                    </select>
                </div>

                <!-- Search -->
                <div class="flex items-center gap-2 flex-1 min-w-[200px]">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Search:</label>
                    <input
                        v-model="searchText"
                        type="text"
                        placeholder="Filter messages..."
                        class="flex-1 px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>

                <!-- Buttons -->
                <div class="flex items-center gap-2">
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

                    <button
                        @click="autoScroll = !autoScroll; if (autoScroll) scrollToBottom()"
                        :class="autoScroll
                            ? 'bg-blue-100 text-blue-700 hover:bg-blue-200'
                            : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg"
                    >
                        Scroll {{ autoScroll ? 'ON' : 'OFF' }}
                    </button>
                </div>
            </div>
            <div class="mt-2 text-xs text-gray-400">
                Showing {{ filteredEntries.length }} of {{ entries.length }} entries
            </div>
        </div>

        <!-- Log Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div ref="logContainer" class="overflow-auto max-h-[calc(100vh-320px)]">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900 sticky top-0 z-10">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-44">Timestamp</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-36">Service</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-20">Level</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Message</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(entry, idx) in filteredEntries"
                            :key="idx"
                            :class="rowClass(entry.level)"
                            class="border-t border-gray-100 dark:border-gray-700"
                        >
                            <td class="px-4 py-1.5 font-mono text-xs whitespace-nowrap text-gray-600">{{ entry.timestamp }}</td>
                            <td class="px-4 py-1.5 font-mono text-xs whitespace-nowrap">{{ entry.service }}</td>
                            <td class="px-4 py-1.5">
                                <span
                                    :class="levelBadgeClass(entry.level)"
                                    class="inline-block px-1.5 py-0.5 text-[10px] font-medium uppercase rounded"
                                >{{ entry.level }}</span>
                            </td>
                            <td class="px-4 py-1.5 font-mono text-xs break-all">{{ entry.message }}</td>
                        </tr>
                        <tr v-if="filteredEntries.length === 0">
                            <td colspan="4" class="px-4 py-8 text-center text-gray-400">No log entries found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
