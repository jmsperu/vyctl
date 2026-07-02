<script setup>
import { ref, onMounted, onUnmounted } from 'vue';

const props = defineProps({
    nodeName: String,
    nodeHost: String,
});

const data = ref(null);
const loading = ref(true);
const error = ref(null);
let pollInterval = null;

async function fetchData() {
    try {
        const response = await fetch(route('overview.uptime-version'));
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        data.value = await response.json();
        error.value = null;
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    fetchData();
    pollInterval = setInterval(fetchData, 30000);
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
});
</script>

<template>
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-green-50 dark:bg-green-900/30 flex items-center justify-center">
                <svg class="w-4 h-4 text-green-600 dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
            </div>
            <h2 class="font-semibold text-gray-900 dark:text-gray-100">Uptime & Version</h2>
        </div>

        <!-- Loading -->
        <div v-if="loading && !data" class="p-8 text-center">
            <div class="inline-flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <svg class="animate-spin h-4 w-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                Loading...
            </div>
        </div>

        <!-- Error -->
        <div v-else-if="error && !data" class="p-6">
            <p class="text-sm text-red-600 dark:text-red-400">Failed to load: {{ error }}</p>
        </div>

        <!-- Content -->
        <div v-else-if="data" class="p-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">

                <!-- Uptime Section -->
                <div class="space-y-4">
                    <div>
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Uptime</div>
                        <div class="text-xl font-bold text-gray-900 dark:text-gray-100">
                            {{ data.uptime?.display || 'N/A' }}
                        </div>
                    </div>

                    <!-- Load Averages -->
                    <div v-if="data.uptime && !data.uptime.error">
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Load Averages</div>
                        <div class="grid grid-cols-3 gap-3">
                            <div class="bg-gray-50 dark:bg-gray-900 rounded-lg p-2.5 text-center">
                                <div class="text-sm font-mono font-bold text-gray-900 dark:text-gray-100">{{ data.uptime.load1 || 0 }}%</div>
                                <div class="text-[10px] text-gray-400 dark:text-gray-500">1 min</div>
                            </div>
                            <div class="bg-gray-50 dark:bg-gray-900 rounded-lg p-2.5 text-center">
                                <div class="text-sm font-mono font-bold text-gray-900 dark:text-gray-100">{{ data.uptime.load5 || 0 }}%</div>
                                <div class="text-[10px] text-gray-400 dark:text-gray-500">5 min</div>
                            </div>
                            <div class="bg-gray-50 dark:bg-gray-900 rounded-lg p-2.5 text-center">
                                <div class="text-sm font-mono font-bold text-gray-900 dark:text-gray-100">{{ data.uptime.load15 || 0 }}%</div>
                                <div class="text-[10px] text-gray-400 dark:text-gray-500">15 min</div>
                            </div>
                        </div>
                    </div>

                    <!-- Node info -->
                    <div v-if="nodeName" class="pt-2 border-t border-gray-100 dark:border-gray-700">
                        <div class="text-xs text-gray-500 dark:text-gray-400">
                            <span class="font-medium">Node:</span> {{ nodeName }}
                        </div>
                        <div v-if="nodeHost" class="text-xs text-gray-500 dark:text-gray-400 font-mono">
                            {{ nodeHost }}
                        </div>
                    </div>
                </div>

                <!-- Version Section -->
                <div class="space-y-3">
                    <div>
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">VyOS Version</div>
                        <div class="text-lg font-bold text-gray-900 dark:text-gray-100">
                            {{ data.version?.version || 'N/A' }}
                        </div>
                    </div>

                    <div v-if="data.version && !data.version.error" class="space-y-2">
                        <div v-if="data.version.releaseTrain" class="flex items-center gap-2">
                            <span class="text-xs text-gray-500 dark:text-gray-400 w-24">Release Train</span>
                            <span class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ data.version.releaseTrain }}</span>
                        </div>
                        <div v-if="data.version.architecture" class="flex items-center gap-2">
                            <span class="text-xs text-gray-500 dark:text-gray-400 w-24">Architecture</span>
                            <span class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ data.version.architecture }}</span>
                        </div>
                        <div v-if="data.version.systemType" class="flex items-center gap-2">
                            <span class="text-xs text-gray-500 dark:text-gray-400 w-24">System Type</span>
                            <span class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ data.version.systemType }}</span>
                        </div>
                        <div v-if="data.version.hardwareVendor" class="flex items-center gap-2">
                            <span class="text-xs text-gray-500 dark:text-gray-400 w-24">Hardware</span>
                            <span class="text-xs font-medium text-gray-700 dark:text-gray-300">
                                {{ data.version.hardwareVendor }}
                                <template v-if="data.version.hardwareModel"> / {{ data.version.hardwareModel }}</template>
                            </span>
                        </div>
                        <div v-if="data.version.buildDate" class="flex items-center gap-2">
                            <span class="text-xs text-gray-500 dark:text-gray-400 w-24">Built On</span>
                            <span class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ data.version.buildDate }}</span>
                        </div>
                    </div>
                    <p v-else-if="data.version?.error" class="text-xs text-gray-400 dark:text-gray-500 italic">Version info unavailable</p>
                </div>
            </div>
        </div>
    </div>
</template>
