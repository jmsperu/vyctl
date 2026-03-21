<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import AppLayout from '../../Layouts/AppLayout.vue';
import MacVendor from '../../Components/MacVendor.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
});

const leases = ref([]);
const searchText = ref('');
const loading = ref(false);
const autoRefresh = ref(false);
const error = ref(null);

let refreshInterval = null;

const filteredLeases = computed(() => {
    if (!searchText.value) return leases.value;

    const q = searchText.value.toLowerCase();
    return leases.value.filter(l =>
        l.ip.toLowerCase().includes(q) ||
        l.mac.toLowerCase().includes(q) ||
        l.hostname.toLowerCase().includes(q)
    );
});

async function fetchLeases() {
    loading.value = true;
    error.value = null;

    try {
        const response = await axios.get(route('services.dhcp-leases.refresh'));

        if (Array.isArray(response.data)) {
            leases.value = response.data;
        } else if (response.data.error) {
            error.value = response.data.error;
        }
    } catch (e) {
        error.value = e.response?.data?.error || e.message;
    } finally {
        loading.value = false;
    }
}

function toggleAutoRefresh() {
    autoRefresh.value = !autoRefresh.value;
    if (autoRefresh.value) {
        refreshInterval = setInterval(fetchLeases, 5000);
    } else {
        clearInterval(refreshInterval);
        refreshInterval = null;
    }
}

function stateClass(state) {
    const s = (state || '').toLowerCase();
    if (s === 'active') return 'bg-green-50 text-green-700';
    if (s === 'expired') return 'bg-red-50 text-red-600';
    if (s === 'free') return 'bg-gray-50 text-gray-500';
    return 'bg-yellow-50 text-yellow-700';
}

onMounted(() => {
    fetchLeases();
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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">DHCP Leases</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - Active DHCP server leases</p>
            </div>
            <a :href="route('export.dhcp-leases')" class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                Export CSV
            </a>
        </div>

        <!-- Error -->
        <div v-if="error" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
            {{ error }}
        </div>

        <!-- Controls -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 mb-4">
            <div class="flex flex-wrap items-center gap-4">
                <!-- Search -->
                <div class="flex items-center gap-2 flex-1 min-w-[200px]">
                    <label class="text-sm font-medium text-gray-700">Search:</label>
                    <input
                        v-model="searchText"
                        type="text"
                        placeholder="Filter by IP, MAC, or hostname..."
                        class="flex-1 px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>

                <!-- Buttons -->
                <div class="flex items-center gap-2">
                    <button
                        @click="fetchLeases"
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
                Showing {{ filteredLeases.length }} of {{ leases.length }} leases
            </div>
        </div>

        <!-- Leases Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="overflow-auto max-h-[calc(100vh-320px)]">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900 sticky top-0 z-10">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">IP Address</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">MAC Address</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Vendor</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Hostname</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Pool</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Start</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">End</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Remaining</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">State</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="(lease, idx) in filteredLeases"
                            :key="idx"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700"
                        >
                            <td class="px-4 py-2.5 font-mono text-sm">{{ lease.ip }}</td>
                            <td class="px-4 py-2.5 font-mono text-sm text-gray-600">{{ lease.mac }}</td>
                            <td class="px-4 py-2.5">
                                <MacVendor :mac="lease.mac" />
                            </td>
                            <td class="px-4 py-2.5 text-gray-700">{{ lease.hostname || '—' }}</td>
                            <td class="px-4 py-2.5">
                                <span class="inline-block px-2 py-0.5 text-xs font-medium bg-blue-50 text-blue-700 rounded">
                                    {{ lease.pool || '—' }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs">{{ lease.start || '—' }}</td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs">{{ lease.end || '—' }}</td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs font-mono">{{ lease.remaining || '—' }}</td>
                            <td class="px-4 py-2.5">
                                <span
                                    class="inline-block px-2 py-0.5 text-xs font-medium rounded"
                                    :class="stateClass(lease.state)"
                                >
                                    {{ lease.state || 'unknown' }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="filteredLeases.length === 0">
                            <td colspan="9" class="px-4 py-8 text-center text-gray-400">
                                <span v-if="loading">Loading DHCP leases...</span>
                                <span v-else>No DHCP leases found.</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
