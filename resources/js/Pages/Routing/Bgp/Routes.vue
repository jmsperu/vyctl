<script setup>
import { ref, computed, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    neighbors: Array,
});

const routes = ref([]);
const stats = ref({ total: 0, best: 0, prefixes: 0 });
const loading = ref(false);
const error = ref(null);
const selectedNeighbor = ref('');
const routeType = ref('all');
const searchQuery = ref('');
const sortKey = ref('prefix');
const sortAsc = ref(true);
const currentPage = ref(1);
const perPage = 50;

const filteredRoutes = computed(() => {
    let result = routes.value;
    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase();
        result = result.filter(r =>
            r.prefix.toLowerCase().includes(q) ||
            r.next_hop.toLowerCase().includes(q) ||
            r.as_path.toLowerCase().includes(q)
        );
    }
    return result;
});

const sortedRoutes = computed(() => {
    const data = [...filteredRoutes.value];
    data.sort((a, b) => {
        let aVal = a[sortKey.value] ?? '';
        let bVal = b[sortKey.value] ?? '';
        if (sortKey.value === 'prefix') {
            aVal = prefixSortKey(aVal);
            bVal = prefixSortKey(bVal);
        }
        if (typeof aVal === 'string') aVal = aVal.toLowerCase();
        if (typeof bVal === 'string') bVal = bVal.toLowerCase();
        if (aVal < bVal) return sortAsc.value ? -1 : 1;
        if (aVal > bVal) return sortAsc.value ? 1 : -1;
        return 0;
    });
    return data;
});

const totalPages = computed(() => Math.ceil(sortedRoutes.value.length / perPage) || 1);

const paginatedRoutes = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return sortedRoutes.value.slice(start, start + perPage);
});

function prefixSortKey(prefix) {
    if (!prefix) return '';
    const [ip, mask] = prefix.split('/');
    const parts = ip.split('.').map(p => p.padStart(3, '0'));
    return parts.join('.') + '/' + (mask || '0').padStart(3, '0');
}

function toggleSort(key) {
    if (sortKey.value === key) {
        sortAsc.value = !sortAsc.value;
    } else {
        sortKey.value = key;
        sortAsc.value = true;
    }
}

function sortIcon(key) {
    if (sortKey.value !== key) return '';
    return sortAsc.value ? 'asc' : 'desc';
}

async function fetchRoutes() {
    loading.value = true;
    error.value = null;
    try {
        const params = {};
        if (selectedNeighbor.value) params.neighbor = selectedNeighbor.value;
        if (routeType.value !== 'all') params.type = routeType.value;
        const res = await axios.get(route('routing.bgp.routes.data'), { params });
        routes.value = res.data.routes || [];
        stats.value = res.data.stats || { total: 0, best: 0, prefixes: 0 };
        if (res.data.error) {
            error.value = res.data.error;
        }
        currentPage.value = 1;
    } catch (e) {
        error.value = e.response?.data?.message || e.message;
    } finally {
        loading.value = false;
    }
}

function onFilterChange() {
    currentPage.value = 1;
    fetchRoutes();
}

function originLabel(code) {
    switch (code) {
        case 'i': return 'IGP';
        case 'e': return 'EGP';
        case '?': return 'Incomplete';
        default: return code;
    }
}

onMounted(() => {
    fetchRoutes();
});
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">BGP Routing Table</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <!-- Filters -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 mb-6">
            <div class="flex flex-wrap items-end gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Neighbor</label>
                    <select
                        v-model="selectedNeighbor"
                        @change="onFilterChange"
                        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    >
                        <option value="">All Neighbors</option>
                        <option v-for="n in neighbors" :key="n.ip" :value="n.ip">
                            {{ n.ip }} (AS{{ n.as }}) - {{ n.state }}
                        </option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Route Type</label>
                    <select
                        v-model="routeType"
                        @change="onFilterChange"
                        :disabled="!selectedNeighbor"
                        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 disabled:opacity-50"
                    >
                        <option value="all">All Routes</option>
                        <option value="received">Received</option>
                        <option value="advertised">Advertised</option>
                    </select>
                </div>
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Search Prefix</label>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="e.g. 102.212 or 0.0.0.0"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>
                <div>
                    <button
                        @click="fetchRoutes"
                        :disabled="loading"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        <span v-if="loading">Loading...</span>
                        <span v-else>Refresh</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Error -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-4 mb-6">
            <p class="text-sm text-red-600">{{ error }}</p>
        </div>

        <!-- Stats -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Total Routes</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ stats.total }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Best Routes</div>
                <div class="mt-1 text-2xl font-semibold text-green-600">{{ stats.best }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Unique Prefixes</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ stats.prefixes }}</div>
            </div>
        </div>

        <!-- Routes Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">
                    Routes
                    <span class="text-sm font-normal text-gray-500 ml-2">
                        {{ filteredRoutes.length }} of {{ routes.length }}
                        <template v-if="selectedNeighbor"> from {{ selectedNeighbor }}</template>
                    </span>
                </h2>
                <div class="flex items-center gap-2">
                    <Link
                        :href="route('routing.bgp')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                    >
                        BGP Overview
                    </Link>
                    <Link
                        :href="route('routing.bgp.neighbors')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                    >
                        Neighbors
                    </Link>
                </div>
            </div>

            <div v-if="loading" class="p-12 text-center text-gray-400">
                <div class="inline-block w-6 h-6 border-2 border-primary-500 border-t-transparent rounded-full animate-spin mb-2"></div>
                <p class="text-sm">Loading BGP routes...</p>
            </div>

            <div v-else-if="paginatedRoutes.length === 0" class="p-12 text-center text-gray-400">
                <p class="text-sm">No BGP routes found.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium text-gray-500 uppercase tracking-wide border-b border-gray-200 dark:border-gray-700">
                            <th class="px-4 py-3 cursor-pointer hover:text-gray-700" @click="toggleSort('status_codes')">
                                Status
                                <span v-if="sortIcon('status_codes') === 'asc'" class="ml-1">&#9650;</span>
                                <span v-else-if="sortIcon('status_codes') === 'desc'" class="ml-1">&#9660;</span>
                            </th>
                            <th class="px-4 py-3 cursor-pointer hover:text-gray-700" @click="toggleSort('prefix')">
                                Network
                                <span v-if="sortIcon('prefix') === 'asc'" class="ml-1">&#9650;</span>
                                <span v-else-if="sortIcon('prefix') === 'desc'" class="ml-1">&#9660;</span>
                            </th>
                            <th class="px-4 py-3 cursor-pointer hover:text-gray-700" @click="toggleSort('next_hop')">
                                Next Hop
                                <span v-if="sortIcon('next_hop') === 'asc'" class="ml-1">&#9650;</span>
                                <span v-else-if="sortIcon('next_hop') === 'desc'" class="ml-1">&#9660;</span>
                            </th>
                            <th class="px-4 py-3 cursor-pointer hover:text-gray-700" @click="toggleSort('metric')">
                                Metric
                                <span v-if="sortIcon('metric') === 'asc'" class="ml-1">&#9650;</span>
                                <span v-else-if="sortIcon('metric') === 'desc'" class="ml-1">&#9660;</span>
                            </th>
                            <th class="px-4 py-3 cursor-pointer hover:text-gray-700" @click="toggleSort('local_pref')">
                                LocPrf
                                <span v-if="sortIcon('local_pref') === 'asc'" class="ml-1">&#9650;</span>
                                <span v-else-if="sortIcon('local_pref') === 'desc'" class="ml-1">&#9660;</span>
                            </th>
                            <th class="px-4 py-3 cursor-pointer hover:text-gray-700" @click="toggleSort('weight')">
                                Weight
                                <span v-if="sortIcon('weight') === 'asc'" class="ml-1">&#9650;</span>
                                <span v-else-if="sortIcon('weight') === 'desc'" class="ml-1">&#9660;</span>
                            </th>
                            <th class="px-4 py-3">AS Path</th>
                            <th class="px-4 py-3 cursor-pointer hover:text-gray-700" @click="toggleSort('origin')">
                                Origin
                                <span v-if="sortIcon('origin') === 'asc'" class="ml-1">&#9650;</span>
                                <span v-else-if="sortIcon('origin') === 'desc'" class="ml-1">&#9660;</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="(r, idx) in paginatedRoutes"
                            :key="idx"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700"
                            :class="r.best ? 'bg-green-50/50' : ''"
                        >
                            <td class="px-4 py-2.5">
                                <span class="font-mono text-xs px-1.5 py-0.5 rounded"
                                    :class="r.best ? 'bg-green-100 text-green-700 font-semibold' : 'bg-gray-100 text-gray-600'">
                                    {{ r.status_codes || '-' }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs font-medium text-gray-900">
                                {{ r.prefix }}
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs text-gray-700">
                                {{ r.next_hop }}
                            </td>
                            <td class="px-4 py-2.5 text-xs text-gray-600">
                                {{ r.metric || '-' }}
                            </td>
                            <td class="px-4 py-2.5 text-xs text-gray-600">
                                {{ r.local_pref || '-' }}
                            </td>
                            <td class="px-4 py-2.5 text-xs text-gray-600">
                                {{ r.weight || '-' }}
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="asn in (r.as_path ? r.as_path.split(' ') : [])"
                                        :key="asn"
                                        class="inline-flex items-center px-1.5 py-0.5 text-[11px] font-medium bg-blue-50 text-blue-700 rounded cursor-default hover:bg-blue-100 transition-colors"
                                        :title="'AS ' + asn"
                                    >
                                        {{ asn }}
                                    </span>
                                    <span v-if="!r.as_path" class="text-xs text-gray-400">-</span>
                                </div>
                            </td>
                            <td class="px-4 py-2.5 text-xs text-gray-600">
                                {{ originLabel(r.origin) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="totalPages > 1" class="px-5 py-3 border-t border-gray-200 flex items-center justify-between">
                <div class="text-xs text-gray-500">
                    Page {{ currentPage }} of {{ totalPages }}
                    ({{ filteredRoutes.length }} routes)
                </div>
                <div class="flex items-center gap-1">
                    <button
                        @click="currentPage = 1"
                        :disabled="currentPage === 1"
                        class="px-2 py-1 text-xs rounded border border-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        First
                    </button>
                    <button
                        @click="currentPage--"
                        :disabled="currentPage === 1"
                        class="px-2 py-1 text-xs rounded border border-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        Prev
                    </button>
                    <button
                        @click="currentPage++"
                        :disabled="currentPage === totalPages"
                        class="px-2 py-1 text-xs rounded border border-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        Next
                    </button>
                    <button
                        @click="currentPage = totalPages"
                        :disabled="currentPage === totalPages"
                        class="px-2 py-1 text-xs rounded border border-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        Last
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
