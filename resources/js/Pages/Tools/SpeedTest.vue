<script setup>
import { ref, computed, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const page = usePage();
const nodes = computed(() => page.props.nodes || []);
const activeNode = computed(() => page.props.activeNode);

const selectedNodeId = ref('');
const running = ref(false);
const result = ref(null);
const error = ref(null);
const history = ref([]);

// Load history from localStorage
onMounted(() => {
    try {
        const stored = localStorage.getItem('vyos_speed_test_history');
        if (stored) history.value = JSON.parse(stored);
    } catch {}
    if (activeNode.value) {
        selectedNodeId.value = activeNode.value.id;
    }
});

function saveHistory() {
    try {
        localStorage.setItem('vyos_speed_test_history', JSON.stringify(history.value.slice(0, 50)));
    } catch {}
}

async function runTest() {
    if (!selectedNodeId.value) return;
    running.value = true;
    error.value = null;
    result.value = null;

    try {
        const res = await fetch(route('tools.speed-test.run'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({ node_id: selectedNodeId.value }),
        });

        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        result.value = data;

        // Add to history
        history.value.unshift(data);
        saveHistory();
    } catch (e) {
        error.value = e.message;
    } finally {
        running.value = false;
    }
}

function clearHistory() {
    history.value = [];
    localStorage.removeItem('vyos_speed_test_history');
}

function formatSpeed(mbps) {
    if (mbps == null) return 'N/A';
    if (mbps >= 1000) return (mbps / 1000).toFixed(1) + ' Gbps';
    return mbps.toFixed(1) + ' Mbps';
}

function speedBarWidth(mbps) {
    if (mbps == null) return 0;
    return Math.min(100, (mbps / 1000) * 100);
}

function speedColor(mbps) {
    if (mbps == null) return 'bg-gray-300';
    if (mbps >= 100) return 'bg-green-500';
    if (mbps >= 50) return 'bg-blue-500';
    if (mbps >= 10) return 'bg-yellow-500';
    return 'bg-red-500';
}
</script>

<template>
    <div>
        <!-- Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Speed Test</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Test network throughput from your VyOS device</p>
        </div>

        <!-- Controls -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 mb-6">
            <div class="flex flex-col sm:flex-row items-start sm:items-end gap-4">
                <div class="w-full sm:w-auto">
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Node</label>
                    <select
                        v-model="selectedNodeId"
                        class="w-full sm:w-64 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-700 dark:text-gray-200"
                    >
                        <option value="" disabled>Select a node...</option>
                        <option v-for="node in nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                    </select>
                </div>
                <button
                    @click="runTest"
                    :disabled="running || !selectedNodeId"
                    class="px-6 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50 flex items-center gap-2"
                >
                    <svg v-if="running" class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    {{ running ? 'Running...' : 'Run Speed Test' }}
                </button>
            </div>

            <p class="mt-3 text-xs text-gray-400 dark:text-gray-500">
                Results depend on available tools on the VyOS device (curl, iperf3).
            </p>
        </div>

        <!-- Error -->
        <div v-if="error" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
            {{ error }}
        </div>

        <!-- Results -->
        <div v-if="result" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 mb-6">
            <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Results - {{ result.node_name }}</h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                <!-- Download -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-500 dark:text-gray-400">Download</span>
                        <span class="text-lg font-bold text-gray-900 dark:text-gray-100">
                            {{ formatSpeed(result.download_mbps) }}
                        </span>
                    </div>
                    <div class="w-full h-3 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                        <div
                            class="h-full rounded-full transition-all duration-500"
                            :class="speedColor(result.download_mbps)"
                            :style="{ width: speedBarWidth(result.download_mbps) + '%' }"
                        ></div>
                    </div>
                    <p v-if="result.download_error" class="text-xs text-amber-600">{{ result.download_error }}</p>
                </div>

                <!-- Upload -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-500 dark:text-gray-400">Upload</span>
                        <span class="text-lg font-bold text-gray-900 dark:text-gray-100">
                            {{ formatSpeed(result.upload_mbps) }}
                        </span>
                    </div>
                    <div class="w-full h-3 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                        <div
                            class="h-full rounded-full transition-all duration-500"
                            :class="speedColor(result.upload_mbps)"
                            :style="{ width: speedBarWidth(result.upload_mbps) + '%' }"
                        ></div>
                    </div>
                </div>

                <!-- Latency -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-500 dark:text-gray-400">Latency</span>
                        <span class="text-lg font-bold text-gray-900 dark:text-gray-100">
                            {{ result.latency_ms != null ? result.latency_ms + ' ms' : 'N/A' }}
                        </span>
                    </div>
                    <div class="w-full h-3 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                        <div
                            class="h-full rounded-full transition-all duration-500"
                            :class="result.latency_ms != null && result.latency_ms < 20 ? 'bg-green-500' : result.latency_ms < 50 ? 'bg-blue-500' : result.latency_ms < 100 ? 'bg-yellow-500' : 'bg-red-500'"
                            :style="{ width: result.latency_ms != null ? Math.min(100, (result.latency_ms / 200) * 100) + '%' : '0%' }"
                        ></div>
                    </div>
                    <p v-if="result.latency_error" class="text-xs text-amber-600">{{ result.latency_error }}</p>
                </div>
            </div>

            <div class="mt-4 text-xs text-gray-400">
                Tested at {{ new Date(result.timestamp).toLocaleString() }}
            </div>
        </div>

        <!-- History -->
        <div v-if="history.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">History</h2>
                <button @click="clearHistory" class="text-xs text-gray-500 hover:text-red-600">Clear</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-left">
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Time</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Node</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Download</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Upload</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Latency</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="(entry, idx) in history" :key="idx" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-5 py-3 text-xs text-gray-600 font-mono whitespace-nowrap">
                                {{ new Date(entry.timestamp).toLocaleString() }}
                            </td>
                            <td class="px-5 py-3 text-sm text-gray-900 dark:text-gray-100">{{ entry.node_name || '-' }}</td>
                            <td class="px-5 py-3 text-sm font-medium" :class="entry.download_mbps ? 'text-green-700' : 'text-gray-400'">
                                {{ formatSpeed(entry.download_mbps) }}
                            </td>
                            <td class="px-5 py-3 text-sm font-medium" :class="entry.upload_mbps ? 'text-blue-700' : 'text-gray-400'">
                                {{ formatSpeed(entry.upload_mbps) }}
                            </td>
                            <td class="px-5 py-3 text-sm text-gray-600">
                                {{ entry.latency_ms != null ? entry.latency_ms + ' ms' : 'N/A' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
