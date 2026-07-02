<script setup>
import { ref, computed, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: Object,
    neighbors: Array,
    neighborCount: Number,
    establishedCount: Number,
    bgpSummary: String,
    routeMaps: Array,
    prefixLists: Array,
    asPathLists: Array,
    error: String,
});

const activeTab = ref('neighbors');

// Looking Glass
const lgQueryType = ref('summary');
const lgQueryValue = ref('');
const lgNeighbor = ref('');
const lgRouteType = ref('all');
const lgOutput = ref('');
const lgLoading = ref(false);
const lgError = ref(null);

// Peer routes
const peerRoutesNeighbor = ref('');
const peerRoutesType = ref('received');
const peerRoutesOutput = ref('');
const peerRoutesLoading = ref(false);

// Route maps / prefix lists expand
const expandedRouteMap = ref(null);
const expandedPrefixList = ref(null);
const expandedAsPathList = ref(null);

function statusColor(status) {
    switch (status) {
        case 'Established': return 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300';
        case 'Idle':
        case 'Active': return 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300';
        case 'Connect':
        case 'OpenSent':
        case 'OpenConfirm': return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300';
        default: return 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
    }
}

async function runLookingGlass() {
    lgLoading.value = true;
    lgError.value = null;
    lgOutput.value = '';
    try {
        const res = await axios.get(route('network.bgp.looking-glass'), {
            params: {
                query_type: lgQueryType.value,
                query_value: lgQueryValue.value,
                neighbor: lgNeighbor.value,
                route_type: lgRouteType.value,
            },
        });
        lgOutput.value = res.data.output || '';
        if (res.data.error) lgError.value = res.data.error;
    } catch (e) {
        lgError.value = e.response?.data?.message || e.message;
    } finally {
        lgLoading.value = false;
    }
}

async function fetchPeerRoutes() {
    if (!peerRoutesNeighbor.value) return;
    peerRoutesLoading.value = true;
    peerRoutesOutput.value = '';
    try {
        const res = await axios.get(route('network.bgp.peer-routes'), {
            params: {
                neighbor: peerRoutesNeighbor.value,
                type: peerRoutesType.value,
            },
        });
        peerRoutesOutput.value = res.data.output || '';
    } catch (e) {
        peerRoutesOutput.value = 'Error: ' + (e.response?.data?.message || e.message);
    } finally {
        peerRoutesLoading.value = false;
    }
}

const tabClasses = (tab) => {
    return activeTab.value === tab
        ? 'px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white'
        : 'px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600';
};
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">BGP Management</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/30 p-6 mb-6">
            <h3 class="font-medium text-red-800 dark:text-red-300">Error</h3>
            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ error }}</p>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Local AS</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ config?.system_as || 'Not set' }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Router ID</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ config?.router_id || 'Auto' }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Total Neighbors</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ neighborCount }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Established</div>
                <div class="mt-1 text-2xl font-semibold" :class="establishedCount > 0 ? 'text-green-600' : 'text-red-600'">
                    {{ establishedCount }} / {{ neighborCount }}
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex gap-2 mb-6 flex-wrap">
            <button @click="activeTab = 'neighbors'" :class="tabClasses('neighbors')">Neighbors</button>
            <button @click="activeTab = 'routes'" :class="tabClasses('routes')">Peer Routes</button>
            <button @click="activeTab = 'looking-glass'" :class="tabClasses('looking-glass')">Looking Glass</button>
            <button @click="activeTab = 'route-maps'" :class="tabClasses('route-maps')">Route Maps</button>
            <button @click="activeTab = 'prefix-lists'" :class="tabClasses('prefix-lists')">Prefix Lists</button>
            <button @click="activeTab = 'summary'" :class="tabClasses('summary')">Raw Summary</button>
        </div>

        <!-- Neighbors Tab -->
        <div v-if="activeTab === 'neighbors'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">BGP Neighbors</h2>
                    <Link
                        :href="route('routing.bgp.neighbors')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        Manage Neighbors
                    </Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Neighbor</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Remote AS</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Status</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Uptime</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Prefixes</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Msgs Rcvd/Sent</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Route Map</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Description</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="n in neighbors" :key="n.ip" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 font-mono text-gray-900 dark:text-gray-100">{{ n.ip }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ n.remote_as }}</td>
                                <td class="px-5 py-3">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                        :class="statusColor(n.status)"
                                    >
                                        {{ n.status }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 font-mono text-xs">{{ n.uptime || '---' }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ n.prefixes_received }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 text-xs font-mono">{{ n.msg_rcvd }} / {{ n.msg_sent }}</td>
                                <td class="px-5 py-3 text-xs">
                                    <span v-if="n.route_map?.in" class="text-blue-600 dark:text-blue-400 mr-1">in:{{ n.route_map.in }}</span>
                                    <span v-if="n.route_map?.out" class="text-purple-600 dark:text-purple-400">out:{{ n.route_map.out }}</span>
                                    <span v-if="!n.route_map?.in && !n.route_map?.out" class="text-gray-400">---</span>
                                </td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-300 text-xs">{{ n.description || '---' }}</td>
                            </tr>
                            <tr v-if="!neighbors.length">
                                <td colspan="8" class="px-5 py-8 text-center text-gray-400">No BGP neighbors configured.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Peer Routes Tab -->
        <div v-if="activeTab === 'routes'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Received / Advertised Routes per Peer</h2>
                <div class="flex flex-wrap items-end gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Neighbor</label>
                        <select
                            v-model="peerRoutesNeighbor"
                            class="px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="">Select neighbor...</option>
                            <option v-for="n in neighbors" :key="n.ip" :value="n.ip">
                                {{ n.ip }} (AS{{ n.remote_as }})
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Type</label>
                        <select
                            v-model="peerRoutesType"
                            class="px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="received">Received Routes</option>
                            <option value="advertised">Advertised Routes</option>
                        </select>
                    </div>
                    <button
                        @click="fetchPeerRoutes"
                        :disabled="!peerRoutesNeighbor || peerRoutesLoading"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        {{ peerRoutesLoading ? 'Loading...' : 'Fetch Routes' }}
                    </button>
                </div>
            </div>
            <div v-if="peerRoutesOutput" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto">{{ peerRoutesOutput }}</pre>
            </div>
            <div v-else-if="!peerRoutesLoading" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
                Select a neighbor and click Fetch Routes to view received or advertised routes.
            </div>
        </div>

        <!-- Looking Glass Tab -->
        <div v-if="activeTab === 'looking-glass'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">BGP Looking Glass</h2>
                <div class="flex flex-wrap items-end gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Query Type</label>
                        <select
                            v-model="lgQueryType"
                            class="px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="summary">BGP Summary</option>
                            <option value="route">Route Lookup</option>
                            <option value="neighbors">Neighbor Detail</option>
                            <option value="prefix">Prefix Match</option>
                            <option value="aspath">AS Path Regexp</option>
                            <option value="community">Community</option>
                        </select>
                    </div>
                    <div v-if="lgQueryType !== 'summary'" class="flex-1 min-w-[200px]">
                        <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">
                            {{ lgQueryType === 'route' ? 'Prefix (e.g. 10.0.0.0/24)' :
                               lgQueryType === 'neighbors' ? 'Neighbor IP (optional)' :
                               lgQueryType === 'prefix' ? 'Prefix to match' :
                               lgQueryType === 'aspath' ? 'AS Path regex (e.g. _65001_)' :
                               'Community string' }}
                        </label>
                        <input
                            v-model="lgQueryValue"
                            type="text"
                            :placeholder="lgQueryType === 'route' ? '10.0.0.0/24' :
                                          lgQueryType === 'aspath' ? '_65001_' :
                                          lgQueryType === 'community' ? '65001:100' :
                                          ''"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                    <div v-if="lgQueryType === 'neighbors'">
                        <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Neighbor</label>
                        <select
                            v-model="lgNeighbor"
                            class="px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="">All</option>
                            <option v-for="n in neighbors" :key="n.ip" :value="n.ip">{{ n.ip }}</option>
                        </select>
                    </div>
                    <div v-if="lgQueryType === 'neighbors' && lgNeighbor">
                        <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Route Type</label>
                        <select
                            v-model="lgRouteType"
                            class="px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="all">Details</option>
                            <option value="received">Received Routes</option>
                            <option value="advertised">Advertised Routes</option>
                        </select>
                    </div>
                    <button
                        @click="runLookingGlass"
                        :disabled="lgLoading"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        {{ lgLoading ? 'Querying...' : 'Query' }}
                    </button>
                </div>
            </div>
            <div v-if="lgError" class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/30 p-4 mb-4">
                <p class="text-sm text-red-600 dark:text-red-400">{{ lgError }}</p>
            </div>
            <div v-if="lgOutput" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100">Query Result</h3>
                </div>
                <div class="p-5">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto">{{ lgOutput }}</pre>
                </div>
            </div>
            <div v-else-if="!lgLoading && !lgError" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
                Select a query type and click Query to view results.
            </div>
        </div>

        <!-- Route Maps Tab -->
        <div v-if="activeTab === 'route-maps'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Route Maps</h2>
                    <Link
                        :href="route('policy.route-maps')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                    >
                        Manage
                    </Link>
                </div>
                <div v-if="!routeMaps.length" class="p-8 text-center text-gray-400">No route maps configured.</div>
                <div v-else class="divide-y divide-gray-100 dark:divide-gray-700">
                    <div v-for="rm in routeMaps" :key="rm.name">
                        <button
                            @click="expandedRouteMap = expandedRouteMap === rm.name ? null : rm.name"
                            class="w-full flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors text-left"
                        >
                            <div class="flex items-center gap-3">
                                <span class="font-mono text-sm font-medium text-gray-900 dark:text-gray-100">{{ rm.name }}</span>
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ rm.rules.length }} rules</span>
                            </div>
                            <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': expandedRouteMap === rm.name }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div v-if="expandedRouteMap === rm.name" class="px-5 pb-4">
                            <table class="w-full text-xs">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                        <th class="pb-2 pr-4">Seq</th>
                                        <th class="pb-2 pr-4">Action</th>
                                        <th class="pb-2 pr-4">Match</th>
                                        <th class="pb-2">Set</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                    <tr v-for="rule in rm.rules" :key="rule.number">
                                        <td class="py-2 pr-4 font-mono text-gray-900 dark:text-gray-100">{{ rule.number }}</td>
                                        <td class="py-2 pr-4">
                                            <span :class="rule.action === 'permit' ? 'text-green-600' : 'text-red-600'" class="font-medium">{{ rule.action }}</span>
                                        </td>
                                        <td class="py-2 pr-4 font-mono text-gray-600 dark:text-gray-300">{{ Object.keys(rule.match).length ? JSON.stringify(rule.match) : '---' }}</td>
                                        <td class="py-2 font-mono text-gray-600 dark:text-gray-300">{{ Object.keys(rule.set).length ? JSON.stringify(rule.set) : '---' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- AS Path Lists -->
            <div v-if="asPathLists.length" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">AS Path Lists</h2>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    <div v-for="ap in asPathLists" :key="ap.name">
                        <button
                            @click="expandedAsPathList = expandedAsPathList === ap.name ? null : ap.name"
                            class="w-full flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors text-left"
                        >
                            <div class="flex items-center gap-3">
                                <span class="font-mono text-sm font-medium text-gray-900 dark:text-gray-100">{{ ap.name }}</span>
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ ap.rules.length }} rules</span>
                            </div>
                            <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': expandedAsPathList === ap.name }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div v-if="expandedAsPathList === ap.name" class="px-5 pb-4">
                            <table class="w-full text-xs">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                        <th class="pb-2 pr-4">Seq</th>
                                        <th class="pb-2 pr-4">Action</th>
                                        <th class="pb-2">Regex</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                    <tr v-for="rule in ap.rules" :key="rule.number">
                                        <td class="py-2 pr-4 font-mono text-gray-900 dark:text-gray-100">{{ rule.number }}</td>
                                        <td class="py-2 pr-4">
                                            <span :class="rule.action === 'permit' ? 'text-green-600' : 'text-red-600'" class="font-medium">{{ rule.action }}</span>
                                        </td>
                                        <td class="py-2 font-mono text-gray-600 dark:text-gray-300">{{ rule.regex || '---' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Prefix Lists Tab -->
        <div v-if="activeTab === 'prefix-lists'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Prefix Lists</h2>
                    <Link
                        :href="route('policy.prefix-lists')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                    >
                        Manage
                    </Link>
                </div>
                <div v-if="!prefixLists.length" class="p-8 text-center text-gray-400">No prefix lists configured.</div>
                <div v-else class="divide-y divide-gray-100 dark:divide-gray-700">
                    <div v-for="pl in prefixLists" :key="pl.name">
                        <button
                            @click="expandedPrefixList = expandedPrefixList === pl.name ? null : pl.name"
                            class="w-full flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors text-left"
                        >
                            <div class="flex items-center gap-3">
                                <span class="font-mono text-sm font-medium text-gray-900 dark:text-gray-100">{{ pl.name }}</span>
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ pl.rules.length }} entries</span>
                            </div>
                            <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': expandedPrefixList === pl.name }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div v-if="expandedPrefixList === pl.name" class="px-5 pb-4">
                            <table class="w-full text-xs">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                        <th class="pb-2 pr-4">Seq</th>
                                        <th class="pb-2 pr-4">Action</th>
                                        <th class="pb-2 pr-4">Prefix</th>
                                        <th class="pb-2 pr-4">GE</th>
                                        <th class="pb-2">LE</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                    <tr v-for="rule in pl.rules" :key="rule.number">
                                        <td class="py-2 pr-4 font-mono text-gray-900 dark:text-gray-100">{{ rule.number }}</td>
                                        <td class="py-2 pr-4">
                                            <span :class="rule.action === 'permit' ? 'text-green-600' : 'text-red-600'" class="font-medium">{{ rule.action }}</span>
                                        </td>
                                        <td class="py-2 pr-4 font-mono text-gray-600 dark:text-gray-300">{{ rule.prefix || '---' }}</td>
                                        <td class="py-2 pr-4 text-gray-600 dark:text-gray-300">{{ rule.ge || '---' }}</td>
                                        <td class="py-2 text-gray-600 dark:text-gray-300">{{ rule.le || '---' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Raw Summary Tab -->
        <div v-if="activeTab === 'summary'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">BGP Summary</h2>
                </div>
                <div class="p-5">
                    <pre v-if="bgpSummary" class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto">{{ bgpSummary }}</pre>
                    <p v-else class="text-sm text-gray-400">No BGP summary available. BGP may not be running.</p>
                </div>
            </div>
        </div>
    </div>
</template>
