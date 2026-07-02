<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { Link } from '@inertiajs/vue3';

const data = ref(null);
const loading = ref(true);
const error = ref(null);
let pollInterval = null;

async function fetchData() {
    try {
        const response = await fetch(route('overview.bgp-status'));
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        data.value = await response.json();
        error.value = null;
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

function peerStateClass(peer) {
    if (peer.established) {
        return 'bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-400 ring-1 ring-green-600/20';
    }
    if (peer.state === 'Idle' || peer.state === 'Active' || peer.state === 'Connect') {
        return 'bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-400 ring-1 ring-red-600/20';
    }
    return 'bg-yellow-50 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-400 ring-1 ring-yellow-600/20';
}

function peerStateDot(peer) {
    if (peer.established) return 'bg-green-500';
    if (peer.state === 'Idle' || peer.state === 'Active' || peer.state === 'Connect') return 'bg-red-500';
    return 'bg-yellow-500';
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
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center">
                    <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 0 1 3 12c0-1.605.42-3.113 1.157-4.418" />
                    </svg>
                </div>
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">BGP Status</h2>
                <span v-if="data?.localAs" class="text-xs text-gray-500 dark:text-gray-400 font-mono">AS {{ data.localAs }}</span>
            </div>
            <div class="flex items-center gap-4">
                <div v-if="data?.configured" class="flex items-center gap-3 text-xs">
                    <span class="text-gray-500 dark:text-gray-400">
                        <span class="font-semibold text-green-700 dark:text-green-400">{{ data.establishedPeers }}</span> / {{ data.totalPeers }} established
                    </span>
                    <span class="text-gray-500 dark:text-gray-400">
                        <span class="font-semibold text-gray-700 dark:text-gray-300">{{ data.totalPrefixes }}</span> prefixes
                    </span>
                </div>
                <Link :href="route('routing.bgp')" class="text-xs font-medium text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300">
                    View All
                </Link>
            </div>
        </div>

        <!-- Loading -->
        <div v-if="loading && !data" class="p-8 text-center">
            <div class="inline-flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <svg class="animate-spin h-4 w-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                Loading BGP status...
            </div>
        </div>

        <!-- Error -->
        <div v-else-if="error && !data" class="p-6">
            <p class="text-sm text-red-600 dark:text-red-400">Failed to load: {{ error }}</p>
        </div>

        <!-- Not configured -->
        <div v-else-if="data && !data.configured" class="p-6 text-center">
            <div class="w-12 h-12 mx-auto rounded-full bg-gray-100 dark:bg-gray-700 flex items-center justify-center mb-3">
                <svg class="w-6 h-6 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3" />
                </svg>
            </div>
            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">BGP not configured</p>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">This router has no BGP sessions.</p>
        </div>

        <!-- Peer table -->
        <div v-else-if="data?.peers?.length" class="overflow-x-auto">
            <!-- Summary cards -->
            <div class="px-5 py-3 grid grid-cols-3 gap-4 border-b border-gray-100 dark:border-gray-700">
                <div class="text-center">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Router ID</div>
                    <div class="text-sm font-mono font-medium text-gray-900 dark:text-gray-100">{{ data.routerId || 'N/A' }}</div>
                </div>
                <div class="text-center">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Peers</div>
                    <div class="text-sm font-medium text-gray-900 dark:text-gray-100">
                        <span class="text-green-600 dark:text-green-400">{{ data.establishedPeers }}</span> / {{ data.totalPeers }}
                    </div>
                </div>
                <div class="text-center">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Total Prefixes</div>
                    <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ data.totalPrefixes }}</div>
                </div>
            </div>

            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-left">
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Neighbor</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">ASN</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">State</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Prefixes</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Up/Down</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Msgs Rcvd</th>
                        <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Msgs Sent</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr
                        v-for="peer in data.peers"
                        :key="peer.neighbor"
                        class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                    >
                        <td class="px-5 py-2.5 font-mono text-xs font-medium text-gray-900 dark:text-gray-100">
                            {{ peer.neighbor }}
                        </td>
                        <td class="px-5 py-2.5 font-mono text-xs text-gray-700 dark:text-gray-300">
                            {{ peer.asn }}
                        </td>
                        <td class="px-5 py-2.5">
                            <span
                                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="peerStateClass(peer)"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="peerStateDot(peer)"></span>
                                {{ peer.state }}
                            </span>
                        </td>
                        <td class="px-5 py-2.5 text-xs text-gray-700 dark:text-gray-300 font-mono">
                            {{ peer.prefixesReceived }}
                        </td>
                        <td class="px-5 py-2.5 text-xs text-gray-600 dark:text-gray-400 font-mono">
                            {{ peer.upDown }}
                        </td>
                        <td class="px-5 py-2.5 text-xs text-gray-600 dark:text-gray-400">
                            {{ peer.msgRcvd?.toLocaleString() }}
                        </td>
                        <td class="px-5 py-2.5 text-xs text-gray-600 dark:text-gray-400">
                            {{ peer.msgSent?.toLocaleString() }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
