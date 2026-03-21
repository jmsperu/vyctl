<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    subnets: Array,
    recent: Array,
    conflictCount: Number,
    nodes: Array,
});

const searchQuery = ref('');
const searchResults = ref([]);
const searching = ref(false);
const expandedSubnet = ref(null);
const subnetDetail = ref(null);
const subnetLoading = ref(false);
const showConflicts = ref(false);
const conflicts = ref([]);
const conflictsLoading = ref(false);

// Add IP form
const showAddForm = ref(false);
const addForm = ref({ subnet: '', ip_address: '', hostname: '', type: 'manual', description: '', node_id: '' });
const addErrors = ref({});
const addLoading = ref(false);

// Edit form
const editingId = ref(null);
const editForm = ref({});

// Search
let searchTimeout = null;
watch(searchQuery, (val) => {
    clearTimeout(searchTimeout);
    if (!val || val.length < 2) {
        searchResults.value = [];
        return;
    }
    searchTimeout = setTimeout(() => doSearch(val), 300);
});

async function doSearch(q) {
    searching.value = true;
    try {
        const response = await fetch(route('ipam.search') + '?q=' + encodeURIComponent(q), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        searchResults.value = await response.json();
    } catch (e) {
        searchResults.value = [];
    } finally {
        searching.value = false;
    }
}

// Subnet detail
async function toggleSubnet(subnet) {
    if (expandedSubnet.value === subnet) {
        expandedSubnet.value = null;
        subnetDetail.value = null;
        return;
    }
    expandedSubnet.value = subnet;
    subnetLoading.value = true;
    try {
        const response = await fetch(route('ipam.subnet') + '?subnet=' + encodeURIComponent(subnet), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        subnetDetail.value = await response.json();
    } catch (e) {
        subnetDetail.value = null;
    } finally {
        subnetLoading.value = false;
    }
}

// Conflicts
async function loadConflicts() {
    showConflicts.value = !showConflicts.value;
    if (!showConflicts.value) return;
    conflictsLoading.value = true;
    try {
        const response = await fetch(route('ipam.conflicts'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        conflicts.value = await response.json();
    } catch (e) {
        conflicts.value = [];
    } finally {
        conflictsLoading.value = false;
    }
}

// Add IP
async function submitAdd() {
    addLoading.value = true;
    addErrors.value = {};
    try {
        const response = await fetch(route('ipam.store'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify(addForm.value),
        });
        if (response.status === 422) {
            const data = await response.json();
            addErrors.value = data.errors || {};
            return;
        }
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        showAddForm.value = false;
        addForm.value = { subnet: '', ip_address: '', hostname: '', type: 'manual', description: '', node_id: '' };
        router.reload();
    } catch (e) {
        addErrors.value = { general: [e.message] };
    } finally {
        addLoading.value = false;
    }
}

// Delete IP
async function deleteAllocation(id) {
    if (!confirm('Delete this IP allocation?')) return;
    try {
        await fetch(route('ipam.update', id).replace(/\/ipam\/\d+/, `/ipam/${id}`), {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
        });
        router.reload();
    } catch (e) {
        // ignore
    }
}

// Utilization color
function utilColor(pct) {
    if (pct >= 90) return 'bg-red-500';
    if (pct >= 70) return 'bg-yellow-500';
    return 'bg-green-500';
}

function utilTextColor(pct) {
    if (pct >= 90) return 'text-red-600 dark:text-red-400';
    if (pct >= 70) return 'text-yellow-600 dark:text-yellow-400';
    return 'text-green-600 dark:text-green-400';
}

function typeBadgeClass(type) {
    const map = {
        static: 'bg-blue-100 dark:bg-blue-900/40 text-blue-700 dark:text-blue-300',
        dhcp: 'bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300',
        vip: 'bg-purple-100 dark:bg-purple-900/40 text-purple-700 dark:text-purple-300',
        loopback: 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300',
        manual: 'bg-yellow-100 dark:bg-yellow-900/40 text-yellow-700 dark:text-yellow-300',
    };
    return map[type] || map.manual;
}

const displayedResults = computed(() => {
    if (searchQuery.value && searchQuery.value.length >= 2) return searchResults.value;
    return null;
});
</script>

<template>
    <div>
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">IP Address Management</h1>
            <div class="flex items-center gap-3">
                <div class="relative">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Search IPs, hostnames..."
                        class="pl-9 pr-4 py-2 w-64 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                </div>
                <button
                    @click="showAddForm = !showAddForm"
                    class="px-4 py-2 text-sm font-medium bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors"
                >
                    Add IP
                </button>
            </div>
        </div>

        <!-- Summary cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-4">
                <div class="text-sm text-gray-500 dark:text-gray-400">Total Subnets</div>
                <div class="text-3xl font-bold text-gray-900 dark:text-white mt-1">{{ subnets.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-4">
                <div class="text-sm text-gray-500 dark:text-gray-400">Total Allocations</div>
                <div class="text-3xl font-bold text-gray-900 dark:text-white mt-1">{{ subnets.reduce((s, x) => s + x.count, 0) }}</div>
            </div>
            <div
                class="border rounded-xl p-4 cursor-pointer transition-colors"
                :class="conflictCount > 0 ? 'bg-red-50 dark:bg-red-950/30 border-red-200 dark:border-red-800 hover:bg-red-100 dark:hover:bg-red-950/50' : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700'"
                @click="loadConflicts"
            >
                <div class="text-sm" :class="conflictCount > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-gray-400'">
                    Conflicts Detected
                </div>
                <div class="text-3xl font-bold mt-1" :class="conflictCount > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'">
                    {{ conflictCount }}
                </div>
            </div>
        </div>

        <!-- Add IP Form -->
        <div v-if="showAddForm" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Add Manual IP Allocation</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Subnet</label>
                    <input v-model="addForm.subnet" type="text" placeholder="10.0.0.0/24" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100" />
                    <p v-if="addErrors.subnet" class="text-xs text-red-500 mt-1">{{ addErrors.subnet[0] }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">IP Address</label>
                    <input v-model="addForm.ip_address" type="text" placeholder="10.0.0.1" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100" />
                    <p v-if="addErrors.ip_address" class="text-xs text-red-500 mt-1">{{ addErrors.ip_address[0] }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Hostname</label>
                    <input v-model="addForm.hostname" type="text" placeholder="Optional" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Type</label>
                    <select v-model="addForm.type" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100">
                        <option value="manual">Manual</option>
                        <option value="static">Static</option>
                        <option value="dhcp">DHCP</option>
                        <option value="vip">VIP</option>
                        <option value="loopback">Loopback</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node</label>
                    <select v-model="addForm.node_id" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100">
                        <option value="">None</option>
                        <option v-for="n in nodes" :key="n.id" :value="n.id">{{ n.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                    <input v-model="addForm.description" type="text" placeholder="Optional" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100" />
                </div>
            </div>
            <div class="flex items-center gap-3 mt-4">
                <button
                    @click="submitAdd"
                    :disabled="addLoading"
                    class="px-4 py-2 text-sm font-medium bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors disabled:opacity-50"
                >
                    {{ addLoading ? 'Saving...' : 'Save' }}
                </button>
                <button @click="showAddForm = false" class="px-4 py-2 text-sm text-gray-600 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200">
                    Cancel
                </button>
            </div>
            <p v-if="addErrors.general" class="text-sm text-red-500 mt-2">{{ addErrors.general[0] }}</p>
        </div>

        <!-- Search results -->
        <div v-if="displayedResults" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl mb-6 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300">
                    Search Results
                    <span class="text-gray-400 ml-1">({{ displayedResults.length }})</span>
                </h2>
            </div>
            <div v-if="searching" class="p-8 text-center text-gray-400">Searching...</div>
            <div v-else-if="displayedResults.length === 0" class="p-8 text-center text-gray-400">No results found</div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">IP</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Hostname</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Subnet</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Interface</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Type</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Node</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="r in displayedResults" :key="r.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                            <td class="px-4 py-2 font-mono text-gray-900 dark:text-white">{{ r.ip_address }}</td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-300">{{ r.hostname || '-' }}</td>
                            <td class="px-4 py-2 font-mono text-gray-500 dark:text-gray-400">{{ r.subnet }}</td>
                            <td class="px-4 py-2 font-mono text-gray-500 dark:text-gray-400">{{ r.interface || '-' }}</td>
                            <td class="px-4 py-2">
                                <span class="px-2 py-0.5 text-xs font-medium rounded-full" :class="typeBadgeClass(r.type)">{{ r.type }}</span>
                            </td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-300">{{ r.node_name || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Conflicts section -->
        <div v-if="showConflicts" class="bg-white dark:bg-gray-800 border border-red-200 dark:border-red-800 rounded-xl mb-6 overflow-hidden">
            <div class="px-4 py-3 border-b border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-950/30">
                <h2 class="text-sm font-semibold text-red-700 dark:text-red-400">
                    IP Conflicts
                    <button @click="showConflicts = false" class="float-right text-red-400 hover:text-red-600">&times;</button>
                </h2>
            </div>
            <div v-if="conflictsLoading" class="p-8 text-center text-gray-400">Loading...</div>
            <div v-else-if="conflicts.length === 0" class="p-8 text-center text-gray-400">No conflicts found</div>
            <div v-else class="divide-y divide-red-100 dark:divide-red-900/30">
                <div v-for="c in conflicts" :key="c.ip_address" class="p-4">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="w-3 h-3 rounded-full bg-red-500"></span>
                        <span class="font-mono font-semibold text-gray-900 dark:text-white">{{ c.ip_address }}</span>
                        <span class="text-xs text-red-600 dark:text-red-400">({{ c.node_count }} nodes)</span>
                    </div>
                    <div class="ml-5 space-y-1">
                        <div v-for="entry in c.entries" :key="entry.id" class="text-sm text-gray-600 dark:text-gray-400">
                            <span class="font-medium text-gray-800 dark:text-gray-200">{{ entry.node_name }}</span>
                            <span v-if="entry.interface" class="ml-2 font-mono text-xs">{{ entry.interface }}</span>
                            <span class="ml-2 text-xs text-gray-400">{{ entry.subnet }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Subnet overview grid -->
        <div class="mb-6">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Subnets</h2>
            <div v-if="subnets.length === 0" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-8 text-center text-gray-400">
                No subnets found. Run <code class="px-1.5 py-0.5 bg-gray-100 dark:bg-gray-700 rounded text-xs">php artisan ipam:sync</code> to discover IPs from nodes.
            </div>
            <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                <div
                    v-for="s in subnets"
                    :key="s.subnet"
                    @click="toggleSubnet(s.subnet)"
                    class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl p-4 cursor-pointer hover:border-blue-300 dark:hover:border-blue-600 transition-colors"
                    :class="{ 'ring-2 ring-blue-500': expandedSubnet === s.subnet }"
                >
                    <div class="flex items-center justify-between mb-2">
                        <span class="font-mono font-semibold text-gray-900 dark:text-white">{{ s.subnet }}</span>
                        <span class="text-xs text-gray-400">{{ s.count }} IPs</span>
                    </div>
                    <div v-if="s.node_name" class="text-xs text-gray-500 dark:text-gray-400 mb-2">{{ s.node_name }}</div>
                    <div class="h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                        <div class="h-full rounded-full bg-blue-500 transition-all" :style="{ width: Math.min(s.count, 100) + '%' }"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Expanded subnet detail -->
        <div v-if="expandedSubnet && subnetDetail" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl mb-6 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">
                        <span class="font-mono">{{ subnetDetail.subnet }}</span>
                    </h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        {{ subnetDetail.allocated }}/{{ subnetDetail.total_ips }} allocated
                        ({{ subnetDetail.utilization }}% utilization) |
                        {{ subnetDetail.available }} available
                    </p>
                </div>
                <button @click="expandedSubnet = null; subnetDetail = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">&times;</button>
            </div>

            <!-- Utilization bar -->
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700">
                <div class="h-3 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                    <div
                        class="h-full rounded-full transition-all"
                        :class="utilColor(subnetDetail.utilization)"
                        :style="{ width: subnetDetail.utilization + '%' }"
                    ></div>
                </div>
            </div>

            <!-- Visual subnet map -->
            <div v-if="subnetDetail.total_ips <= 256" class="px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">Subnet Map (hover for details)</p>
                <div class="flex flex-wrap gap-0.5">
                    <div
                        v-for="i in subnetDetail.total_ips"
                        :key="i"
                        class="w-3 h-3 rounded-sm cursor-default"
                        :class="subnetDetail.allocations.find(a => {
                            const parts = a.ip_address.split('.');
                            return parseInt(parts[3]) === i
                        }) ? 'bg-green-500' : 'bg-gray-200 dark:bg-gray-600'"
                        :title="(() => {
                            const match = subnetDetail.allocations.find(a => {
                                const parts = a.ip_address.split('.');
                                return parseInt(parts[3]) === i
                            });
                            return match ? match.ip_address + (match.hostname ? ' (' + match.hostname + ')' : '') + (match.interface ? ' - ' + match.interface : '') : 'Available';
                        })()"
                    ></div>
                </div>
            </div>

            <!-- Allocations table -->
            <div v-if="subnetLoading" class="p-8 text-center text-gray-400">Loading...</div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">IP</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Hostname</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Interface</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Type</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Node</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Last Seen</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="a in subnetDetail.allocations" :key="a.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                            <td class="px-4 py-2 font-mono text-gray-900 dark:text-white">{{ a.ip_address }}</td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-300">{{ a.hostname || '-' }}</td>
                            <td class="px-4 py-2 font-mono text-gray-500 dark:text-gray-400">{{ a.interface || '-' }}</td>
                            <td class="px-4 py-2">
                                <span class="px-2 py-0.5 text-xs font-medium rounded-full" :class="typeBadgeClass(a.type)">{{ a.type }}</span>
                            </td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-300">{{ a.node_name || '-' }}</td>
                            <td class="px-4 py-2 text-xs text-gray-400">{{ a.last_seen_at ? new Date(a.last_seen_at).toLocaleString() : '-' }}</td>
                            <td class="px-4 py-2">
                                <button
                                    @click.stop="deleteAllocation(a.id)"
                                    class="text-xs text-red-500 hover:text-red-700"
                                    title="Delete"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent allocations -->
        <div v-if="!displayedResults && !expandedSubnet" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Recent Allocations</h2>
            </div>
            <div v-if="recent.length === 0" class="p-8 text-center text-gray-400">
                No allocations yet
            </div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">IP</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Hostname</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Subnet</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Type</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Node</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Last Seen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="a in recent" :key="a.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                            <td class="px-4 py-2 font-mono text-gray-900 dark:text-white">{{ a.ip_address }}</td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-300">{{ a.hostname || '-' }}</td>
                            <td class="px-4 py-2 font-mono text-gray-500 dark:text-gray-400">{{ a.subnet }}</td>
                            <td class="px-4 py-2">
                                <span class="px-2 py-0.5 text-xs font-medium rounded-full" :class="typeBadgeClass(a.type)">{{ a.type }}</span>
                            </td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-300">{{ a.node_name || '-' }}</td>
                            <td class="px-4 py-2 text-xs text-gray-400">{{ a.last_seen_at ? new Date(a.last_seen_at).toLocaleString() : '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
