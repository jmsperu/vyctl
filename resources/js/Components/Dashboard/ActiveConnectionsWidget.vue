<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Link } from '@inertiajs/vue3';

const data = ref(null);
const loading = ref(true);
const error = ref(null);
let pollInterval = null;

async function fetchData() {
    try {
        const response = await fetch(route('overview.active-connections'));
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        data.value = await response.json();
        error.value = null;
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

const maxSourceConnections = computed(() => {
    if (!data.value?.topSources?.length) return 1;
    return Math.max(...data.value.topSources.map(s => s.connections));
});

const maxDestConnections = computed(() => {
    if (!data.value?.topDestinations?.length) return 1;
    return Math.max(...data.value.topDestinations.map(d => d.connections));
});

function protocolColor(proto) {
    switch (proto.toLowerCase()) {
        case 'tcp': return 'bg-blue-500';
        case 'udp': return 'bg-green-500';
        case 'icmp': return 'bg-yellow-500';
        default: return 'bg-gray-500';
    }
}

function protocolBadge(proto) {
    switch (proto.toLowerCase()) {
        case 'tcp': return 'bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400';
        case 'udp': return 'bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-400';
        case 'icmp': return 'bg-yellow-50 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-400';
        default: return 'bg-gray-50 dark:bg-gray-700 text-gray-700 dark:text-gray-400';
    }
}

onMounted(() => {
    fetchData();
    pollInterval = setInterval(fetchData, 15000);
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
});
</script>

<template>
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-900/30 flex items-center justify-center">
                    <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                    </svg>
                </div>
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Active Connections</h2>
                <span v-if="data?.totalConnections" class="text-xs font-medium text-gray-500 dark:text-gray-400">
                    {{ data.totalConnections.toLocaleString() }} total
                </span>
            </div>
            <Link :href="route('system.conntrack')" class="text-xs font-medium text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300">
                View Conntrack
            </Link>
        </div>

        <!-- Loading -->
        <div v-if="loading && !data" class="p-8 text-center">
            <div class="inline-flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <svg class="animate-spin h-4 w-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                Loading connections...
            </div>
        </div>

        <!-- Error -->
        <div v-else-if="error && !data" class="p-6">
            <p class="text-sm text-red-600 dark:text-red-400">Failed to load: {{ error }}</p>
        </div>

        <!-- Content -->
        <div v-else-if="data" class="p-5">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                <!-- Protocol Breakdown -->
                <div>
                    <h3 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-3">Protocol Breakdown</h3>
                    <div v-if="data.protocolBreakdown?.length" class="space-y-2">
                        <div v-for="proto in data.protocolBreakdown" :key="proto.protocol" class="flex items-center gap-3">
                            <span
                                class="inline-flex items-center justify-center w-12 px-2 py-0.5 rounded text-xs font-medium"
                                :class="protocolBadge(proto.protocol)"
                            >
                                {{ proto.protocol.toUpperCase() }}
                            </span>
                            <div class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700">
                                <div
                                    class="h-2 rounded-full transition-all duration-500"
                                    :class="protocolColor(proto.protocol)"
                                    :style="{ width: data.totalConnections > 0 ? ((proto.count / data.totalConnections) * 100) + '%' : '0%' }"
                                ></div>
                            </div>
                            <span class="text-xs font-mono text-gray-600 dark:text-gray-400 w-10 text-right">
                                {{ proto.count }}
                            </span>
                        </div>
                    </div>
                    <p v-else class="text-xs text-gray-400 dark:text-gray-500 italic">No data available</p>
                </div>

                <!-- Top Sources -->
                <div>
                    <h3 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-3">Top Sources</h3>
                    <div v-if="data.topSources?.length" class="space-y-2">
                        <div v-for="source in data.topSources.slice(0, 5)" :key="source.ip" class="flex items-center gap-2">
                            <span class="text-xs font-mono text-gray-700 dark:text-gray-300 w-28 truncate" :title="source.ip">
                                {{ source.ip }}
                            </span>
                            <div class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700">
                                <div
                                    class="h-2 rounded-full bg-blue-400 transition-all duration-500"
                                    :style="{ width: ((source.connections / maxSourceConnections) * 100) + '%' }"
                                ></div>
                            </div>
                            <span class="text-xs font-mono text-gray-500 dark:text-gray-400 w-8 text-right">
                                {{ source.connections }}
                            </span>
                        </div>
                    </div>
                    <p v-else class="text-xs text-gray-400 dark:text-gray-500 italic">No data available</p>
                </div>

                <!-- Top Destinations -->
                <div>
                    <h3 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-3">Top Destinations</h3>
                    <div v-if="data.topDestinations?.length" class="space-y-2">
                        <div v-for="dest in data.topDestinations.slice(0, 5)" :key="dest.ip" class="flex items-center gap-2">
                            <span class="text-xs font-mono text-gray-700 dark:text-gray-300 w-28 truncate" :title="dest.ip">
                                {{ dest.ip }}
                            </span>
                            <div class="flex-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700">
                                <div
                                    class="h-2 rounded-full bg-purple-400 transition-all duration-500"
                                    :style="{ width: ((dest.connections / maxDestConnections) * 100) + '%' }"
                                ></div>
                            </div>
                            <span class="text-xs font-mono text-gray-500 dark:text-gray-400 w-8 text-right">
                                {{ dest.connections }}
                            </span>
                        </div>
                    </div>
                    <p v-else class="text-xs text-gray-400 dark:text-gray-500 italic">No data available</p>
                </div>
            </div>
        </div>
    </div>
</template>
