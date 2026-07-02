<script setup>
import { ref, onMounted, onUnmounted } from 'vue';

const props = defineProps({
    nodeId: [Number, String],
});

const data = ref(null);
const loading = ref(true);
const error = ref(null);
const lastUpdated = ref(null);
const displayTime = ref('');
let pollInterval = null;
let displayInterval = null;

async function fetchData() {
    try {
        const response = await fetch(route('overview.system-health'));
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        data.value = await response.json();
        error.value = null;
        lastUpdated.value = new Date();
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

function timeAgo(date) {
    if (!date) return '';
    const seconds = Math.floor((new Date() - date) / 1000);
    if (seconds < 5) return 'just now';
    if (seconds < 60) return seconds + 's ago';
    return Math.floor(seconds / 60) + 'm ago';
}

function barColor(percent) {
    if (percent >= 80) return 'bg-red-500';
    if (percent >= 60) return 'bg-yellow-500';
    return 'bg-green-500';
}

function barBgColor(percent) {
    if (percent >= 80) return 'bg-red-100 dark:bg-red-900/30';
    if (percent >= 60) return 'bg-yellow-100 dark:bg-yellow-900/30';
    return 'bg-green-100 dark:bg-green-900/30';
}

function barTextColor(percent) {
    if (percent >= 80) return 'text-red-700 dark:text-red-400';
    if (percent >= 60) return 'text-yellow-700 dark:text-yellow-400';
    return 'text-green-700 dark:text-green-400';
}

function formatMem(mb) {
    if (!mb) return '0';
    if (mb >= 1024) return (mb / 1024).toFixed(1) + ' GB';
    return Math.round(mb) + ' MB';
}

onMounted(() => {
    fetchData();
    pollInterval = setInterval(fetchData, 10000);
    displayInterval = setInterval(() => {
        displayTime.value = timeAgo(lastUpdated.value);
    }, 1000);
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
    if (displayInterval) clearInterval(displayInterval);
});
</script>

<template>
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center">
                    <svg class="w-4 h-4 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-2.25-1.313M21 7.5v2.25m0-2.25l-2.25 1.313M3 7.5l2.25-1.313M3 7.5l2.25 1.313M3 7.5v2.25m9 3l2.25-1.313M12 12.75l-2.25-1.313M12 12.75V15m0 6.75l2.25-1.313M12 21.75V19.5m0 2.25l-2.25-1.313m0-16.875L12 2.25l2.25 1.313M21 14.25v2.25l-2.25 1.313m-13.5 0L3 16.5v-2.25" />
                    </svg>
                </div>
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">System Health</h2>
                <span class="inline-flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    <span class="relative flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
                    </span>
                    Live
                </span>
            </div>
            <span v-if="displayTime" class="text-xs text-gray-400 dark:text-gray-500">Updated {{ displayTime }}</span>
        </div>

        <!-- Loading -->
        <div v-if="loading && !data" class="p-8 text-center">
            <div class="inline-flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <svg class="animate-spin h-4 w-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                Loading system health...
            </div>
        </div>

        <!-- Error -->
        <div v-else-if="error && !data" class="p-6">
            <p class="text-sm text-red-600 dark:text-red-400">Failed to load: {{ error }}</p>
        </div>

        <!-- Content -->
        <div v-else-if="data" class="p-5">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">

                <!-- CPU -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 rounded-lg bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center">
                                <svg class="w-4 h-4 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 3v1.5M4.5 8.25H3m18 0h-1.5M4.5 12H3m18 0h-1.5M4.5 15.75H3m18 0h-1.5M8.25 19.5V21M12 3v1.5m0 15V21m3.75-18v1.5m0 15V21m-9-1.5h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 6 8.25v9A2.25 2.25 0 0 0 8.25 19.5Z" />
                                </svg>
                            </div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">CPU</span>
                        </div>
                        <span v-if="!data.cpu?.error" class="text-lg font-bold" :class="barTextColor(data.cpu?.percent || 0)">
                            {{ data.cpu?.percent || 0 }}%
                        </span>
                    </div>
                    <div v-if="!data.cpu?.error">
                        <div class="flex items-center justify-center">
                            <div class="relative w-24 h-24">
                                <svg class="w-24 h-24 transform -rotate-90" viewBox="0 0 100 100">
                                    <circle cx="50" cy="50" r="42" fill="none" stroke-width="8" class="stroke-gray-100 dark:stroke-gray-700" />
                                    <circle cx="50" cy="50" r="42" fill="none" stroke-width="8"
                                        stroke-linecap="round"
                                        :class="data.cpu?.percent >= 80 ? 'stroke-red-500' : data.cpu?.percent >= 60 ? 'stroke-yellow-500' : 'stroke-blue-500'"
                                        :stroke-dasharray="`${(data.cpu?.percent || 0) * 2.64} 264`"
                                    />
                                </svg>
                                <div class="absolute inset-0 flex flex-col items-center justify-center">
                                    <span class="text-xs text-gray-500 dark:text-gray-400">Load</span>
                                </div>
                            </div>
                        </div>
                        <div class="mt-2 grid grid-cols-3 gap-1 text-center">
                            <div>
                                <div class="text-xs font-mono text-gray-700 dark:text-gray-300">{{ data.cpu?.load1 || 0 }}%</div>
                                <div class="text-[10px] text-gray-400">1m</div>
                            </div>
                            <div>
                                <div class="text-xs font-mono text-gray-700 dark:text-gray-300">{{ data.cpu?.load5 || 0 }}%</div>
                                <div class="text-[10px] text-gray-400">5m</div>
                            </div>
                            <div>
                                <div class="text-xs font-mono text-gray-700 dark:text-gray-300">{{ data.cpu?.load15 || 0 }}%</div>
                                <div class="text-[10px] text-gray-400">15m</div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="text-xs text-gray-400 dark:text-gray-500 italic">Unavailable</p>
                </div>

                <!-- Memory -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 rounded-lg bg-purple-50 dark:bg-purple-900/30 flex items-center justify-center">
                                <svg class="w-4 h-4 text-purple-600 dark:text-purple-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25a2.25 2.25 0 0 1-2.25-2.25v-2.25Z" />
                                </svg>
                            </div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Memory</span>
                        </div>
                        <span v-if="!data.memory?.error" class="text-lg font-bold" :class="barTextColor(data.memory?.percent || 0)">
                            {{ data.memory?.percent || 0 }}%
                        </span>
                    </div>
                    <div v-if="!data.memory?.error" class="space-y-2">
                        <div class="w-full h-3 rounded-full" :class="barBgColor(data.memory?.percent || 0)">
                            <div
                                class="h-3 rounded-full transition-all duration-500"
                                :class="barColor(data.memory?.percent || 0)"
                                :style="{ width: (data.memory?.percent || 0) + '%' }"
                            ></div>
                        </div>
                        <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400">
                            <span>{{ formatMem(data.memory?.used) }} used</span>
                            <span>{{ formatMem(data.memory?.total) }} total</span>
                        </div>
                        <div v-if="data.memory?.cached" class="text-xs text-gray-400 dark:text-gray-500">
                            Buffers: {{ formatMem(data.memory?.buffers) }} / Cached: {{ formatMem(data.memory?.cached) }}
                        </div>
                    </div>
                    <p v-else class="text-xs text-gray-400 dark:text-gray-500 italic">Unavailable</p>
                </div>

                <!-- Disk -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 rounded-lg bg-amber-50 dark:bg-amber-900/30 flex items-center justify-center">
                                <svg class="w-4 h-4 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
                                </svg>
                            </div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Disk</span>
                        </div>
                        <span v-if="!data.storage?.error" class="text-lg font-bold" :class="barTextColor(data.storage?.percent || 0)">
                            {{ data.storage?.percent || 0 }}%
                        </span>
                    </div>
                    <div v-if="!data.storage?.error" class="space-y-2">
                        <div class="w-full h-3 rounded-full" :class="barBgColor(data.storage?.percent || 0)">
                            <div
                                class="h-3 rounded-full transition-all duration-500"
                                :class="barColor(data.storage?.percent || 0)"
                                :style="{ width: (data.storage?.percent || 0) + '%' }"
                            ></div>
                        </div>
                        <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400">
                            <span>{{ data.storage?.used || '?' }} used</span>
                            <span>{{ data.storage?.size || '?' }} total</span>
                        </div>
                        <div class="text-xs text-gray-400 dark:text-gray-500">
                            {{ data.storage?.available || '?' }} available ({{ data.storage?.mounted || '/' }})
                        </div>
                    </div>
                    <p v-else class="text-xs text-gray-400 dark:text-gray-500 italic">Unavailable</p>
                </div>

            </div>
        </div>
    </div>
</template>
