<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const query = ref('');
const results = ref([]);
const searching = ref(false);
const searchError = ref(null);
const nodeCount = ref(0);
const recentSearches = ref([]);
const hasSearched = ref(false);

// Load recent searches from localStorage
onMounted(() => {
    try {
        const stored = localStorage.getItem('vyos_recent_searches');
        if (stored) {
            recentSearches.value = JSON.parse(stored);
        }
    } catch {
        // ignore
    }
});

function saveRecentSearch(q) {
    const searches = recentSearches.value.filter(s => s !== q);
    searches.unshift(q);
    recentSearches.value = searches.slice(0, 10);
    try {
        localStorage.setItem('vyos_recent_searches', JSON.stringify(recentSearches.value));
    } catch {
        // ignore
    }
}

function clearRecentSearches() {
    recentSearches.value = [];
    try {
        localStorage.removeItem('vyos_recent_searches');
    } catch {
        // ignore
    }
}

let searchTimeout = null;

async function performSearch() {
    const q = query.value.trim();
    if (q.length < 2) return;

    searching.value = true;
    searchError.value = null;
    hasSearched.value = true;
    saveRecentSearch(q);

    try {
        const response = await fetch(route('search.query') + '?' + new URLSearchParams({ q }));
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const data = await response.json();
        results.value = data;
        nodeCount.value = data.length;
    } catch (e) {
        searchError.value = e.message;
        results.value = [];
    } finally {
        searching.value = false;
    }
}

function onInput() {
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        if (query.value.trim().length >= 2) {
            performSearch();
        }
    }, 500);
}

function useRecentSearch(q) {
    query.value = q;
    performSearch();
}

const totalResults = computed(() => {
    return results.value.reduce((sum, node) => sum + (node.results?.length || 0), 0);
});

const expandedNodes = ref({});

function toggleNode(nodeId) {
    expandedNodes.value[nodeId] = !expandedNodes.value[nodeId];
}

function isExpanded(nodeId) {
    // Default to expanded if there are results
    if (expandedNodes.value[nodeId] === undefined) return true;
    return expandedNodes.value[nodeId];
}

function highlightMatch(line, term) {
    if (!term) return escapeHtml(line);
    const escaped = escapeHtml(line);
    const escapedTerm = escapeHtml(term);
    const regex = new RegExp(`(${escapedTerm.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
    return escaped.replace(regex, '<mark class="bg-yellow-200 dark:bg-yellow-700 text-yellow-900 dark:text-yellow-100 font-bold px-0.5 rounded">$1</mark>');
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}

function guessRoute(line) {
    // Try to map config lines to routes
    if (/^set firewall/.test(line)) return 'firewall.index';
    if (/^set nat source/.test(line)) return 'nat.source';
    if (/^set nat destination/.test(line)) return 'nat.destination';
    if (/^set interfaces/.test(line)) return 'interfaces.index';
    if (/^set protocols bgp/.test(line)) return 'routing.bgp';
    if (/^set protocols ospf/.test(line)) return 'routing.ospf';
    if (/^set protocols static/.test(line)) return 'routing.static';
    if (/^set policy route-map/.test(line)) return 'policy.route-maps';
    if (/^set policy prefix-list/.test(line)) return 'policy.prefix-lists';
    if (/^set policy as-path-list/.test(line)) return 'policy.as-path-lists';
    if (/^set service dhcp/.test(line)) return 'services.dhcp';
    if (/^set service dns/.test(line)) return 'services.dns';
    if (/^set service ssh/.test(line)) return 'services.ssh';
    if (/^set service snmp/.test(line)) return 'services.snmp';
    if (/^set service lldp/.test(line)) return 'services.lldp';
    if (/^set vpn ipsec/.test(line) || /^set vpn l2tp/.test(line)) return 'vpn.ipsec';
    if (/^set interfaces wireguard/.test(line)) return 'vpn.wireguard';
    if (/^set interfaces openvpn/.test(line)) return 'vpn.openvpn';
    if (/^set system/.test(line)) return 'system.index';
    if (/^set high-availability/.test(line)) return 'ha.vrrp';
    if (/^set pki/.test(line)) return 'pki.index';
    if (/^set container/.test(line)) return 'system.containers';
    return null;
}

function navigateToConfig(line) {
    const routeName = guessRoute(line);
    if (routeName) {
        router.visit(route(routeName));
    }
}
</script>

<template>
    <div>
        <!-- Page header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Global Config Search</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Search across all nodes' running configurations</p>
        </div>

        <!-- Search input -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 mb-6">
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <input
                    v-model="query"
                    @input="onInput"
                    @keydown.enter="performSearch"
                    type="text"
                    placeholder="Search configuration across all nodes (e.g. 'bgp', '10.0.0', 'firewall')..."
                    class="w-full pl-12 pr-4 py-3 text-lg border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none"
                    autofocus
                />
                <div v-if="searching" class="absolute inset-y-0 right-0 pr-4 flex items-center">
                    <svg class="animate-spin h-5 w-5 text-primary-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                </div>
            </div>
        </div>

        <!-- Searching indicator -->
        <div v-if="searching" class="text-center py-8">
            <div class="inline-flex items-center gap-3 text-sm text-gray-500 dark:text-gray-400">
                <svg class="animate-spin h-5 w-5 text-primary-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                Searching {{ nodeCount || 'all' }} nodes...
            </div>
        </div>

        <!-- Error -->
        <div v-if="searchError" class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 p-6 mb-6">
            <h3 class="font-medium text-red-800 dark:text-red-300">Search Error</h3>
            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ searchError }}</p>
        </div>

        <!-- Recent searches (shown when no query) -->
        <div v-if="!hasSearched && recentSearches.length > 0 && !query.trim()" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300">Recent Searches</h3>
                <button @click="clearRecentSearches" class="text-xs text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">Clear all</button>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="s in recentSearches"
                    :key="s"
                    @click="useRecentSearch(s)"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                >
                    <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    {{ s }}
                </button>
            </div>
        </div>

        <!-- Results summary -->
        <div v-if="hasSearched && !searching && results.length > 0" class="mb-4">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Found <span class="font-semibold text-gray-700 dark:text-gray-300">{{ totalResults }}</span> matching lines across
                <span class="font-semibold text-gray-700 dark:text-gray-300">{{ results.filter(r => r.results.length > 0).length }}</span> of
                <span class="font-semibold text-gray-700 dark:text-gray-300">{{ results.length }}</span> nodes
            </p>
        </div>

        <!-- Results by node -->
        <div v-if="hasSearched && !searching" class="space-y-4">
            <div
                v-for="nodeResult in results"
                :key="nodeResult.node_id"
                class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden"
            >
                <!-- Node header -->
                <button
                    @click="toggleNode(nodeResult.node_id)"
                    class="w-full flex items-center justify-between px-5 py-4 text-left hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="w-2.5 h-2.5 rounded-full flex-shrink-0"
                            :class="nodeResult.error ? 'bg-red-500' : nodeResult.results.length > 0 ? 'bg-green-500' : 'bg-gray-400'"
                        ></span>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">{{ nodeResult.node_name }}</span>
                        <span
                            class="px-2 py-0.5 text-xs font-medium rounded-full"
                            :class="nodeResult.results.length > 0
                                ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300'
                                : 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400'"
                        >
                            {{ nodeResult.results.length }} match{{ nodeResult.results.length !== 1 ? 'es' : '' }}
                        </span>
                        <span v-if="nodeResult.error" class="text-xs text-red-500">{{ nodeResult.error }}</span>
                    </div>
                    <svg
                        class="w-5 h-5 text-gray-400 transition-transform duration-200"
                        :class="{ 'rotate-180': isExpanded(nodeResult.node_id) }"
                        fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>

                <!-- Config lines -->
                <div v-if="isExpanded(nodeResult.node_id) && nodeResult.results.length > 0" class="border-t border-gray-200 dark:border-gray-700">
                    <div class="divide-y divide-gray-100 dark:divide-gray-700">
                        <div
                            v-for="(line, idx) in nodeResult.results"
                            :key="idx"
                            class="px-5 py-2 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors group"
                            :class="guessRoute(line) ? 'cursor-pointer' : ''"
                            @click="navigateToConfig(line)"
                        >
                            <code
                                class="text-xs font-mono text-gray-700 dark:text-gray-300 break-all"
                                v-html="highlightMatch(line, query.trim())"
                            ></code>
                            <span v-if="guessRoute(line)" class="ml-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                <svg class="w-3.5 h-3.5 inline text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                </svg>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- No results state -->
            <div v-if="totalResults === 0 && !searching" class="text-center py-12">
                <svg class="w-12 h-12 mx-auto text-gray-300 dark:text-gray-600 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <h3 class="text-lg font-medium text-gray-600 dark:text-gray-400">No results found</h3>
                <p class="text-sm text-gray-400 dark:text-gray-500 mt-1">
                    No configuration lines matched "{{ query }}" on any node.
                </p>
            </div>
        </div>

        <!-- Initial state -->
        <div v-if="!hasSearched && recentSearches.length === 0 && !query.trim()" class="text-center py-16">
            <svg class="w-16 h-16 mx-auto text-gray-200 dark:text-gray-700 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <h3 class="text-lg font-medium text-gray-500 dark:text-gray-400">Search across all nodes</h3>
            <p class="text-sm text-gray-400 dark:text-gray-500 mt-1">
                Enter a search term to grep through the running configuration of all connected VyOS nodes.
            </p>
        </div>
    </div>
</template>
