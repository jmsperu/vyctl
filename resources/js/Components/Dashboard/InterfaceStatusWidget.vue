<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { Link } from '@inertiajs/vue3';

const data = ref(null);
const loading = ref(true);
const error = ref(null);
let pollInterval = null;

async function fetchData() {
    try {
        const response = await fetch(route('overview.interface-status'));
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        data.value = await response.json();
        error.value = null;
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

function stateInfo(state) {
    if (!state) return { label: 'Unknown', color: 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400', dot: 'bg-gray-400' };
    const [admin, link] = state.split('/');
    if (admin === 'u' && link === 'u') return { label: 'Up', color: 'bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-400 ring-1 ring-green-600/20', dot: 'bg-green-500' };
    if (admin === 'A') return { label: 'Admin Down', color: 'bg-orange-50 dark:bg-orange-900/30 text-orange-700 dark:text-orange-400 ring-1 ring-orange-600/20', dot: 'bg-orange-500' };
    if (link === 'D') return { label: 'Link Down', color: 'bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-400 ring-1 ring-red-600/20', dot: 'bg-red-500' };
    return { label: state, color: 'bg-yellow-50 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-400 ring-1 ring-yellow-600/20', dot: 'bg-yellow-500' };
}

function interfaceIcon(type) {
    switch (type) {
        case 'wireguard': return 'wg';
        case 'loopback': return 'lo';
        case 'tunnel': case 'vti': return 'tun';
        case 'bridge': return 'br';
        case 'bonding': return 'bond';
        default: return 'eth';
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
                <div class="w-8 h-8 rounded-lg bg-amber-50 dark:bg-amber-900/30 flex items-center justify-center">
                    <svg class="w-4 h-4 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                    </svg>
                </div>
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Interface Status</h2>
                <span v-if="data?.interfaces" class="text-xs text-gray-500 dark:text-gray-400">
                    {{ data.interfaces.filter(i => i.state === 'u/u').length }}/{{ data.interfaces.length }} up
                </span>
            </div>
            <Link :href="route('interfaces.index')" class="text-xs font-medium text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300">
                View All
            </Link>
        </div>

        <!-- Loading -->
        <div v-if="loading && !data" class="p-8 text-center">
            <div class="inline-flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <svg class="animate-spin h-4 w-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                Loading interfaces...
            </div>
        </div>

        <!-- Error -->
        <div v-else-if="error && !data" class="p-6">
            <p class="text-sm text-red-600 dark:text-red-400">Failed to load: {{ error }}</p>
        </div>

        <!-- Content -->
        <div v-else-if="data?.interfaces?.length" class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-left">
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Interface</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Status</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">IP Address</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">MTU</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Description</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr
                        v-for="iface in data.interfaces"
                        :key="iface.name"
                        class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                    >
                        <td class="px-5 py-2.5">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center justify-center w-6 h-6 rounded bg-gray-100 dark:bg-gray-700 text-[10px] font-mono font-bold text-gray-500 dark:text-gray-400">
                                    {{ interfaceIcon(iface.type) }}
                                </span>
                                <div>
                                    <div class="font-medium text-gray-900 dark:text-gray-100 font-mono text-xs">{{ iface.name }}</div>
                                    <div class="text-[11px] text-gray-400 dark:text-gray-500">{{ iface.type }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-2.5">
                            <span
                                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="stateInfo(iface.state).color"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="stateInfo(iface.state).dot"></span>
                                {{ stateInfo(iface.state).label }}
                            </span>
                        </td>
                        <td class="px-5 py-2.5">
                            <div v-if="iface.ip" class="font-mono text-xs text-gray-700 dark:text-gray-300">
                                <div v-for="ip in iface.ip.split(', ')" :key="ip">{{ ip }}</div>
                            </div>
                            <span v-else class="text-gray-300 dark:text-gray-600">&mdash;</span>
                        </td>
                        <td class="px-5 py-2.5 text-xs text-gray-600 dark:text-gray-400">
                            {{ iface.mtu }}
                        </td>
                        <td class="px-5 py-2.5 text-xs text-gray-500 dark:text-gray-400 max-w-xs truncate">
                            {{ iface.description || '\u2014' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Empty state -->
        <div v-else class="p-6 text-center">
            <p class="text-sm text-gray-500 dark:text-gray-400">No interfaces found.</p>
        </div>
    </div>
</template>
