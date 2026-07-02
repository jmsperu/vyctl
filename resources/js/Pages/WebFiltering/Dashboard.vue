<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    node: Object,
});

const stats = ref(null);
const loading = ref(false);
const autoRefresh = ref(true);
const refreshInterval = ref(null);
const timeRange = ref(24);

const actionColors = {
    allow: 'bg-emerald-500 text-white',
    block: 'bg-red-500 text-white',
};

function formatBytes(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(1024));
    return (bytes / Math.pow(1024, i)).toFixed(1) + ' ' + sizes[i];
}

function formatNumber(n) {
    if (!n) return '0';
    return n.toLocaleString();
}

async function fetchStats() {
    loading.value = true;
    try {
        const params = new URLSearchParams({ hours: timeRange.value });
        const resp = await fetch(route('web-filtering.dashboard.stats') + '?' + params.toString());
        stats.value = await resp.json();
    } catch (e) {
        console.error('Failed to fetch web proxy stats:', e);
    } finally {
        loading.value = false;
    }
}

function startAutoRefresh() {
    stopAutoRefresh();
    if (autoRefresh.value) {
        refreshInterval.value = setInterval(fetchStats, 30000);
    }
}

function stopAutoRefresh() {
    if (refreshInterval.value) {
        clearInterval(refreshInterval.value);
        refreshInterval.value = null;
    }
}

const blockRate = computed(() => {
    if (!stats.value || !stats.value.total_requests) return '0%';
    return ((stats.value.blocked_requests / stats.value.total_requests) * 100).toFixed(1) + '%';
});

const maxTimelineValue = computed(() => {
    if (!stats.value?.timeline?.length) return 1;
    return Math.max(...stats.value.timeline.map(t => t.allowed + t.blocked), 1);
});

function formatHour(hourStr) {
    if (!hourStr) return '';
    const d = new Date(hourStr);
    return d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
}

onMounted(() => {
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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Web Proxy Dashboard</h1>
                <div class="flex items-center gap-3">
                    <select
                        v-model="timeRange"
                        @change="fetchStats"
                        class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300"
                    >
                        <option :value="1">Last 1 hour</option>
                        <option :value="6">Last 6 hours</option>
                        <option :value="24">Last 24 hours</option>
                        <option :value="168">Last 7 days</option>
                    </select>
                    <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                        <input type="checkbox" v-model="autoRefresh" @change="autoRefresh ? startAutoRefresh() : stopAutoRefresh()" class="rounded border-gray-300 dark:border-gray-600" />
                        Auto-refresh
                    </label>
                    <button
                        @click="fetchStats"
                        :disabled="loading"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-50"
                    >
                        Refresh
                    </button>
                </div>
            </div>

            <!-- Loading -->
            <div v-if="loading && !stats" class="flex items-center justify-center py-12">
                <div class="text-gray-400 dark:text-gray-500">Loading proxy statistics...</div>
            </div>

            <template v-if="stats">
                <!-- Summary Cards -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                        <div class="text-sm text-gray-500 dark:text-gray-400">Total Requests</div>
                        <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ formatNumber(stats.total_requests) }}</div>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                        <div class="text-sm text-gray-500 dark:text-gray-400">Blocked Requests</div>
                        <div class="text-2xl font-bold text-red-600 dark:text-red-400 mt-1">{{ formatNumber(stats.blocked_requests) }}</div>
                        <div class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ blockRate }} of total</div>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                        <div class="text-sm text-gray-500 dark:text-gray-400">Bandwidth Used</div>
                        <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ formatBytes(stats.total_bandwidth) }}</div>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                        <div class="text-sm text-gray-500 dark:text-gray-400">Unique Clients</div>
                        <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ formatNumber(stats.unique_clients) }}</div>
                    </div>
                </div>

                <!-- Timeline Chart -->
                <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                    <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">Request Timeline</h2>
                    <div class="flex items-end gap-1 h-32" v-if="stats.timeline?.length">
                        <div
                            v-for="(point, idx) in stats.timeline"
                            :key="idx"
                            class="flex-1 flex flex-col items-stretch gap-0"
                            :title="formatHour(point.hour) + ' - Allowed: ' + point.allowed + ', Blocked: ' + point.blocked"
                        >
                            <div
                                class="bg-red-400 dark:bg-red-500 rounded-t-sm min-h-[1px]"
                                :style="{ height: Math.max(1, (point.blocked / maxTimelineValue) * 120) + 'px' }"
                            ></div>
                            <div
                                class="bg-emerald-400 dark:bg-emerald-500 rounded-b-sm min-h-[1px]"
                                :style="{ height: Math.max(1, (point.allowed / maxTimelineValue) * 120) + 'px' }"
                            ></div>
                        </div>
                    </div>
                    <div class="flex justify-between text-xs text-gray-400 dark:text-gray-500 mt-1" v-if="stats.timeline?.length">
                        <span>{{ formatHour(stats.timeline[0]?.hour) }}</span>
                        <span class="flex items-center gap-3">
                            <span class="flex items-center gap-1"><span class="w-2 h-2 rounded bg-emerald-400"></span> Allowed</span>
                            <span class="flex items-center gap-1"><span class="w-2 h-2 rounded bg-red-400"></span> Blocked</span>
                        </span>
                        <span>{{ formatHour(stats.timeline[stats.timeline.length - 1]?.hour) }}</span>
                    </div>
                </div>

                <div class="grid lg:grid-cols-2 gap-4">
                    <!-- Top Domains -->
                    <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
                        <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                            <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Top Domains</h2>
                        </div>
                        <div class="divide-y divide-gray-100 dark:divide-gray-700">
                            <div
                                v-for="(d, i) in stats.top_domains"
                                :key="d.domain"
                                class="flex items-center justify-between px-4 py-2"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="text-xs text-gray-400 dark:text-gray-500 w-5 text-right">{{ i + 1 }}</span>
                                    <span class="text-sm text-gray-800 dark:text-gray-200 truncate">{{ d.domain }}</span>
                                </div>
                                <div class="flex items-center gap-4 text-sm shrink-0">
                                    <span class="text-gray-600 dark:text-gray-400">{{ formatNumber(d.requests) }} req</span>
                                    <span class="text-gray-400 dark:text-gray-500 w-20 text-right">{{ formatBytes(d.bytes) }}</span>
                                </div>
                            </div>
                            <div v-if="!stats.top_domains?.length" class="px-4 py-6 text-center text-gray-400 dark:text-gray-500 text-sm">
                                No domain data available.
                            </div>
                        </div>
                    </div>

                    <!-- Top Clients -->
                    <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
                        <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                            <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Top Users / Clients</h2>
                        </div>
                        <div class="divide-y divide-gray-100 dark:divide-gray-700">
                            <div
                                v-for="(c, i) in stats.top_clients"
                                :key="c.client_ip"
                                class="flex items-center justify-between px-4 py-2"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="text-xs text-gray-400 dark:text-gray-500 w-5 text-right">{{ i + 1 }}</span>
                                    <div class="min-w-0">
                                        <div class="text-sm text-gray-800 dark:text-gray-200 font-mono">{{ c.client_ip }}</div>
                                        <div v-if="c.username" class="text-xs text-gray-400 dark:text-gray-500">{{ c.username }}</div>
                                    </div>
                                </div>
                                <div class="flex items-center gap-4 text-sm shrink-0">
                                    <span class="text-gray-600 dark:text-gray-400">{{ formatNumber(c.requests) }} req</span>
                                    <span class="text-gray-400 dark:text-gray-500 w-20 text-right">{{ formatBytes(c.bytes) }}</span>
                                </div>
                            </div>
                            <div v-if="!stats.top_clients?.length" class="px-4 py-6 text-center text-gray-400 dark:text-gray-500 text-sm">
                                No client data available.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Blocked Categories -->
                <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
                    <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Blocked by Category</h2>
                    </div>
                    <div class="p-4">
                        <div v-if="stats.blocked_categories?.length" class="space-y-3">
                            <div v-for="cat in stats.blocked_categories" :key="cat.category" class="flex items-center gap-3">
                                <span class="text-sm text-gray-700 dark:text-gray-300 w-28 capitalize">{{ cat.category?.replace('_', ' ') }}</span>
                                <div class="flex-1 bg-gray-100 dark:bg-gray-700 rounded-full h-4 overflow-hidden">
                                    <div
                                        class="bg-red-500 h-full rounded-full transition-all"
                                        :style="{ width: Math.max(2, (cat.count / Math.max(...stats.blocked_categories.map(c => c.count))) * 100) + '%' }"
                                    ></div>
                                </div>
                                <span class="text-sm font-mono text-gray-600 dark:text-gray-400 w-16 text-right">{{ formatNumber(cat.count) }}</span>
                            </div>
                        </div>
                        <div v-else class="text-center text-gray-400 dark:text-gray-500 text-sm py-4">
                            No blocked requests in this time range.
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
