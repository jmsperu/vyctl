<script setup>
import { ref, computed, onUnmounted } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import MacVendor from '../../Components/MacVendor.vue';
import IpInfo from '../../Components/IpInfo.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    entries: Array,
    error: String,
});

const arpEntries = ref([...(props.entries ?? [])]);
const searchText = ref('');
const loading = ref(false);
const autoRefresh = ref(false);
const refreshError = ref(null);

let refreshInterval = null;

const filteredEntries = computed(() => {
    if (!searchText.value) return arpEntries.value;

    const q = searchText.value.toLowerCase();
    return arpEntries.value.filter(e =>
        e.address.toLowerCase().includes(q) ||
        e.mac.toLowerCase().includes(q) ||
        e.interface.toLowerCase().includes(q)
    );
});

async function fetchArp() {
    loading.value = true;
    refreshError.value = null;

    try {
        const response = await fetch(route('interfaces.arp.refresh'));
        if (!response.ok) throw new Error('Failed to fetch ARP table');
        const data = await response.json();

        if (Array.isArray(data)) {
            arpEntries.value = data;
        } else if (data.error) {
            refreshError.value = data.error;
        }
    } catch (e) {
        refreshError.value = e.message;
    } finally {
        loading.value = false;
    }
}

function toggleAutoRefresh() {
    autoRefresh.value = !autoRefresh.value;
    if (autoRefresh.value) {
        refreshInterval = setInterval(fetchArp, 5000);
    } else {
        clearInterval(refreshInterval);
        refreshInterval = null;
    }
}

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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">ARP Table</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - Address Resolution Protocol entries</p>
            </div>
        </div>

        <!-- Error -->
        <div v-if="error || refreshError" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
            {{ error || refreshError }}
        </div>

        <!-- Controls -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 mb-4">
            <div class="flex flex-wrap items-center gap-4">
                <!-- Search -->
                <div class="flex items-center gap-2 flex-1 min-w-[200px]">
                    <label class="text-sm font-medium text-gray-700">Search:</label>
                    <input
                        v-model="searchText"
                        type="text"
                        placeholder="Filter by IP, MAC, or interface..."
                        class="flex-1 px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>

                <!-- Buttons -->
                <div class="flex items-center gap-2">
                    <button
                        @click="fetchArp"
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
                </div>
            </div>
            <div class="mt-2 text-xs text-gray-400">
                Showing {{ filteredEntries.length }} of {{ arpEntries.length }} entries
            </div>
        </div>

        <!-- ARP Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="overflow-auto max-h-[calc(100vh-320px)]">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900 sticky top-0 z-10">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">IP Address</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">MAC Address</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Vendor</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Interface</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">State</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="(entry, idx) in filteredEntries"
                            :key="idx"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700"
                        >
                            <td class="px-4 py-2.5 font-mono text-sm">
                                {{ entry.address }}
                                <IpInfo :ip="entry.address" />
                            </td>
                            <td class="px-4 py-2.5 font-mono text-sm text-gray-600">
                                {{ entry.mac }}
                            </td>
                            <td class="px-4 py-2.5">
                                <MacVendor :mac="entry.mac" />
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="inline-block px-2 py-0.5 text-xs font-medium bg-blue-50 text-blue-700 rounded">
                                    {{ entry.interface }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5">
                                <span
                                    class="inline-block px-2 py-0.5 text-xs font-medium rounded"
                                    :class="{
                                        'bg-green-50 text-green-700': entry.state === 'REACHABLE',
                                        'bg-yellow-50 text-yellow-700': entry.state === 'STALE',
                                        'bg-gray-50 text-gray-500': entry.state === 'DELAY' || entry.state === 'PROBE',
                                        'bg-red-50 text-red-600': entry.state === 'FAILED',
                                    }"
                                >
                                    {{ entry.state }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="filteredEntries.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-gray-400">No ARP entries found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
