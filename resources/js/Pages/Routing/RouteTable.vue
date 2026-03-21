<script setup>
import { ref, computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    ipv4: String,
    ipv6: String,
    error: String,
});

const activeTab = ref('ipv4');
const ipv4Text = ref(props.ipv4 ?? '');
const ipv6Text = ref(props.ipv6 ?? '');
const searchText = ref('');
const loading = ref(false);
const refreshError = ref(null);
const friendlyView = ref(true);

// Filters
const filterType = ref('');
const filterInterface = ref('');
const selectedIp = ref('');

const currentText = computed(() => {
    return activeTab.value === 'ipv4' ? ipv4Text.value : ipv6Text.value;
});

// Parse raw route lines into structured objects
function parseRoutes(text) {
    if (!text) return [];
    const routes = [];
    const lines = text.split('\n');

    for (const line of lines) {
        const trimmed = line.trim();
        if (!trimmed) continue;
        // Skip header/legend lines
        if (trimmed.startsWith('Codes:') || trimmed.startsWith('>') || trimmed.startsWith('*') ||
            trimmed.startsWith('t -') || trimmed.startsWith('f -') ||
            trimmed.startsWith('R -') || trimmed.startsWith('T -') ||
            trimmed.startsWith('IPv4') || trimmed.startsWith('IPv6') ||
            /^\s/.test(line) && !line.match(/^\s+via /)) continue;

        // Match route lines like: S>* 0.0.0.0/0 [1/0] via 192.0.2.154, eth0.3600, weight 1, 18:09:15
        // Or: C>* 192.0.2.154/31 is directly connected, eth0.3600, weight 1, 18:09:15
        const routeMatch = trimmed.match(/^([A-Z])\s*([>*\s]*)\s+(\S+)\s+(.*)/);
        if (!routeMatch) continue;

        const typeCode = routeMatch[1];
        const flags = routeMatch[2].trim();
        const prefix = routeMatch[3];
        const rest = routeMatch[4];

        let nextHop = '';
        let iface = '';
        let metric = '';
        let uptime = '';
        let selected = flags.includes('>');
        let fib = flags.includes('*');

        // Parse "via X.X.X.X" next hop
        const viaMatch = rest.match(/(?:\[\d+\/(\d+)\]\s+)?via\s+(\S+),\s*(\S+)/);
        if (viaMatch) {
            metric = viaMatch[1] || '';
            nextHop = viaMatch[2];
            iface = viaMatch[3];
        }

        // Parse "is directly connected" routes
        const connMatch = rest.match(/(?:\[\d+\/(\d+)\]\s+)?is directly connected,\s*(\S+)/);
        if (connMatch) {
            metric = connMatch[1] || '';
            nextHop = 'directly connected';
            iface = connMatch[2];
        }

        // Extract metric from [ad/metric] if not already found
        if (!metric) {
            const metricMatch = rest.match(/\[(\d+)\/(\d+)\]/);
            if (metricMatch) {
                metric = metricMatch[2];
            }
        }

        // Extract uptime (last time-like value: HH:MM:SS or Xd XXhXXm)
        const uptimeMatch = rest.match(/(\d+:\d+:\d+|\d+d\d+h\d+m)\s*$/);
        if (uptimeMatch) {
            uptime = uptimeMatch[1];
        }

        // Extract weight
        const weightMatch = rest.match(/weight\s+(\d+)/);

        // Clean trailing comma from interface
        iface = iface.replace(/,$/, '');

        routes.push({
            typeCode,
            typeName: routeTypeName(typeCode),
            flags,
            selected,
            fib,
            prefix,
            nextHop,
            interface: iface,
            metric,
            weight: weightMatch ? weightMatch[1] : '',
            uptime,
            raw: trimmed,
        });
    }

    return routes;
}

function routeTypeName(code) {
    const map = {
        'K': 'Kernel', 'C': 'Connected', 'L': 'Local', 'S': 'Static',
        'R': 'RIP', 'O': 'OSPF', 'I': 'IS-IS', 'B': 'BGP',
        'E': 'EIGRP', 'N': 'NHRP', 'T': 'Table', 'v': 'VNC',
        'V': 'VNC-Direct', 'A': 'Babel', 'F': 'PBR',
    };
    return map[code] || code;
}

function typeColor(code) {
    const map = {
        'C': 'bg-green-100 text-green-700 border-green-200',
        'S': 'bg-blue-100 text-blue-700 border-blue-200',
        'B': 'bg-purple-100 text-purple-700 border-purple-200',
        'O': 'bg-orange-100 text-orange-600 border-orange-200',
        'K': 'bg-gray-100 text-gray-600 border-gray-200',
        'L': 'bg-cyan-100 text-cyan-700 border-cyan-200',
        'R': 'bg-rose-100 text-rose-700 border-rose-200',
        'I': 'bg-indigo-100 text-indigo-700 border-indigo-200',
    };
    return map[code] || 'bg-gray-100 text-gray-600 border-gray-200';
}

function typeDot(code) {
    const map = {
        'C': 'bg-green-500', 'S': 'bg-blue-500', 'B': 'bg-purple-500',
        'O': 'bg-orange-500', 'K': 'bg-gray-400', 'L': 'bg-cyan-500',
        'R': 'bg-rose-500', 'I': 'bg-indigo-500',
    };
    return map[code] || 'bg-gray-400';
}

const parsedRoutes = computed(() => parseRoutes(currentText.value));

// Get unique interfaces for filter dropdown
const availableInterfaces = computed(() => {
    const ifaces = new Set();
    parsedRoutes.value.forEach(r => {
        if (r.interface) ifaces.add(r.interface);
    });
    return [...ifaces].sort();
});

// Get unique route types for filter
const availableTypes = computed(() => {
    const types = new Set();
    parsedRoutes.value.forEach(r => types.add(r.typeCode));
    return [...types].sort();
});

// Stats
const routeStats = computed(() => {
    const stats = {};
    parsedRoutes.value.forEach(r => {
        stats[r.typeCode] = (stats[r.typeCode] || 0) + 1;
    });
    return stats;
});

const filteredRoutes = computed(() => {
    let result = parsedRoutes.value;

    if (searchText.value) {
        const q = searchText.value.toLowerCase();
        result = result.filter(r =>
            r.prefix.toLowerCase().includes(q) ||
            r.nextHop.toLowerCase().includes(q) ||
            r.interface.toLowerCase().includes(q)
        );
    }

    if (filterType.value) {
        result = result.filter(r => r.typeCode === filterType.value);
    }

    if (filterInterface.value) {
        result = result.filter(r => r.interface === filterInterface.value);
    }

    if (selectedIp.value) {
        const ip = selectedIp.value;
        result = result.filter(r =>
            r.prefix.includes(ip) || r.nextHop.includes(ip)
        );
    }

    return result;
});

// Raw view filtered lines
const filteredLines = computed(() => {
    const text = currentText.value;
    if (!text) return [];
    const lines = text.split('\n');
    if (!searchText.value) return lines;
    const q = searchText.value.toLowerCase();
    return lines.filter(l => l.toLowerCase().includes(q));
});

function lineClass(line) {
    const trimmed = line.trimStart();
    if (trimmed.startsWith('C') && (trimmed.startsWith('C>*') || trimmed.startsWith('C '))) return 'text-green-700';
    if (trimmed.startsWith('S') && (trimmed.startsWith('S>*') || trimmed.startsWith('S '))) return 'text-blue-700';
    if (trimmed.startsWith('B') && (trimmed.startsWith('B>*') || trimmed.startsWith('B>') || trimmed.startsWith('B '))) return 'text-purple-700';
    if (trimmed.startsWith('O') && (trimmed.startsWith('O>*') || trimmed.startsWith('O>') || trimmed.startsWith('O '))) return 'text-orange-600';
    if (trimmed.startsWith('K') && (trimmed.startsWith('K>*') || trimmed.startsWith('K '))) return 'text-gray-500';
    if (trimmed.startsWith('L') && (trimmed.startsWith('L>*') || trimmed.startsWith('L '))) return 'text-cyan-700';
    return 'text-gray-800 dark:text-gray-200';
}

// Sorting
const sortKey = ref('prefix');
const sortDir = ref('asc');

function toggleSort(key) {
    if (sortKey.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey.value = key;
        sortDir.value = 'asc';
    }
}

function sortIndicator(key) {
    if (sortKey.value !== key) return '';
    return sortDir.value === 'asc' ? ' \u2191' : ' \u2193';
}

const sortedRoutes = computed(() => {
    const routes = [...filteredRoutes.value];
    routes.sort((a, b) => {
        let aVal = a[sortKey.value] ?? '';
        let bVal = b[sortKey.value] ?? '';

        // IP prefix sorting - compare as IP
        if (sortKey.value === 'prefix') {
            aVal = prefixSortKey(aVal);
            bVal = prefixSortKey(bVal);
        }

        if (aVal < bVal) return sortDir.value === 'asc' ? -1 : 1;
        if (aVal > bVal) return sortDir.value === 'asc' ? 1 : -1;
        return 0;
    });
    return routes;
});

function prefixSortKey(prefix) {
    // Convert IP prefix to sortable string: pad each octet to 3 digits
    const match = prefix.match(/^(\d+)\.(\d+)\.(\d+)\.(\d+)/);
    if (match) {
        return match.slice(1).map(o => o.padStart(3, '0')).join('.');
    }
    return prefix;
}

function selectIp(ip) {
    if (selectedIp.value === ip) {
        selectedIp.value = '';
    } else {
        selectedIp.value = ip;
    }
}

function clearFilters() {
    searchText.value = '';
    filterType.value = '';
    filterInterface.value = '';
    selectedIp.value = '';
}

const hasFilters = computed(() => searchText.value || filterType.value || filterInterface.value || selectedIp.value);

async function refresh() {
    loading.value = true;
    refreshError.value = null;

    try {
        const response = await fetch(route('routing.table.refresh'));
        if (!response.ok) throw new Error('Failed to fetch routes');
        const data = await response.json();

        if (data.error) {
            refreshError.value = data.error;
        } else {
            ipv4Text.value = data.ipv4 ?? '';
            ipv6Text.value = data.ipv6 ?? '';
        }
    } catch (e) {
        refreshError.value = e.message;
    } finally {
        loading.value = false;
    }
}

// Extract just the IP from a prefix (strip /mask)
function prefixIp(prefix) {
    return prefix.split('/')[0];
}

function prefixMask(prefix) {
    const parts = prefix.split('/');
    return parts[1] ? '/' + parts[1] : '';
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Route Table</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - IP routing table</p>
            </div>
            <div class="flex items-center gap-2">
                <a :href="route('export.route-table')" class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                    Export CSV
                </a>
                <!-- View Toggle -->
                <div class="flex items-center bg-gray-100 dark:bg-gray-700 rounded-lg p-0.5">
                    <button
                        @click="friendlyView = true"
                        :class="friendlyView
                            ? 'bg-white dark:bg-gray-600 shadow-sm text-gray-900 dark:text-gray-100'
                            : 'text-gray-500 dark:text-gray-400 hover:text-gray-700'"
                        class="px-3 py-1.5 text-xs font-medium rounded-md transition-all"
                    >
                        <svg class="w-3.5 h-3.5 inline mr-1" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 0 1-1.125-1.125M3.375 19.5h7.5c.621 0 1.125-.504 1.125-1.125m-9.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-7.5A1.125 1.125 0 0 1 12 18.375m9.75-12.75c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125m19.5 0v1.5c0 .621-.504 1.125-1.125 1.125M2.25 5.625v1.5c0 .621.504 1.125 1.125 1.125m0 0h17.25m-17.25 0h7.5c.621 0 1.125.504 1.125 1.125M3.375 8.25c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125m17.25-3.75h-7.5c-.621 0-1.125.504-1.125 1.125m8.625-1.125c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125m-17.25 0h7.5m-7.5 0c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125M12 10.875v-1.5m0 1.5c0 .621-.504 1.125-1.125 1.125M12 10.875c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125M13.125 12h7.5m-7.5 0c-.621 0-1.125.504-1.125 1.125M20.625 12c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125m-17.25 0h7.5M12 14.625v-1.5m0 1.5c0 .621-.504 1.125-1.125 1.125M12 14.625c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125m0 0v1.5c0 .621-.504 1.125-1.125 1.125" />
                        </svg>
                        Table
                    </button>
                    <button
                        @click="friendlyView = false"
                        :class="!friendlyView
                            ? 'bg-white dark:bg-gray-600 shadow-sm text-gray-900 dark:text-gray-100'
                            : 'text-gray-500 dark:text-gray-400 hover:text-gray-700'"
                        class="px-3 py-1.5 text-xs font-medium rounded-md transition-all"
                    >
                        <svg class="w-3.5 h-3.5 inline mr-1" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m6.75 7.5 3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0 0 21 18V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v12a2.25 2.25 0 0 0 2.25 2.25Z" />
                        </svg>
                        Raw
                    </button>
                </div>
                <button
                    @click="refresh"
                    :disabled="loading"
                    class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50"
                >
                    <span v-if="loading">Loading...</span>
                    <span v-else>Refresh</span>
                </button>
            </div>
        </div>

        <!-- Error -->
        <div v-if="error || refreshError" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
            {{ error || refreshError }}
        </div>

        <!-- Route Stats (friendly view only) -->
        <div v-if="friendlyView" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3 mb-4">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3 text-center">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Total</div>
                <div class="mt-0.5 text-xl font-bold text-gray-900 dark:text-gray-100">{{ parsedRoutes.length }}</div>
            </div>
            <div
                v-for="code in ['C', 'S', 'B', 'O', 'K', 'L']"
                :key="code"
                @click="filterType = filterType === code ? '' : code"
                class="bg-white dark:bg-gray-800 rounded-xl border p-3 text-center cursor-pointer transition-all hover:shadow-sm"
                :class="filterType === code ? 'border-primary-400 ring-2 ring-primary-100' : 'border-gray-200 dark:border-gray-700'"
            >
                <div class="flex items-center justify-center gap-1.5">
                    <span class="w-2 h-2 rounded-full" :class="typeDot(code)"></span>
                    <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">{{ routeTypeName(code) }}</span>
                </div>
                <div class="mt-0.5 text-xl font-bold text-gray-900 dark:text-gray-100">{{ routeStats[code] || 0 }}</div>
            </div>
        </div>

        <!-- Tabs + Filters -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between px-4">
                    <div class="flex">
                        <button
                            @click="activeTab = 'ipv4'"
                            :class="activeTab === 'ipv4'
                                ? 'border-primary-500 text-primary-600'
                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                            class="px-4 py-3 text-sm font-medium border-b-2 -mb-px"
                        >
                            IPv4 Routes
                        </button>
                        <button
                            @click="activeTab = 'ipv6'"
                            :class="activeTab === 'ipv6'
                                ? 'border-primary-500 text-primary-600'
                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                            class="px-4 py-3 text-sm font-medium border-b-2 -mb-px"
                        >
                            IPv6 Routes
                        </button>
                    </div>

                    <!-- Filters -->
                    <div class="flex items-center gap-2 py-2">
                        <!-- Selected IP chip -->
                        <div v-if="selectedIp" class="flex items-center gap-1 px-2.5 py-1 bg-primary-50 text-primary-700 border border-primary-200 rounded-lg text-xs font-medium">
                            <span class="font-mono">{{ selectedIp }}</span>
                            <button @click="selectedIp = ''" class="hover:text-primary-900">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                            </button>
                        </div>

                        <select
                            v-if="friendlyView"
                            v-model="filterInterface"
                            class="px-2 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-xs bg-white dark:bg-gray-700 dark:text-gray-200"
                        >
                            <option value="">All interfaces</option>
                            <option v-for="iface in availableInterfaces" :key="iface" :value="iface">{{ iface }}</option>
                        </select>

                        <input
                            v-model="searchText"
                            type="text"
                            placeholder="Filter prefixes..."
                            class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 w-48 dark:bg-gray-700 dark:text-gray-200"
                        />

                        <button
                            v-if="hasFilters"
                            @click="clearFilters"
                            class="px-2 py-1.5 text-xs text-gray-500 hover:text-gray-700 border border-gray-200 rounded-lg hover:bg-gray-50"
                        >
                            Clear
                        </button>
                    </div>
                </div>
            </div>

            <!-- Legend (raw view) -->
            <div v-if="!friendlyView" class="px-4 py-2 bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 flex items-center gap-4 text-xs flex-wrap">
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-green-500"></span> <span class="text-green-700">C - Connected</span></span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-blue-500"></span> <span class="text-blue-700">S - Static</span></span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-purple-500"></span> <span class="text-purple-700">B - BGP</span></span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-orange-500"></span> <span class="text-orange-600">O - OSPF</span></span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-gray-400"></span> <span class="text-gray-500">K - Kernel</span></span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-cyan-500"></span> <span class="text-cyan-700">L - Local</span></span>
            </div>

            <!-- ═══════════ FRIENDLY TABLE VIEW ═══════════ -->
            <div v-if="friendlyView" class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                            <th @click="toggleSort('typeCode')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700 w-24">
                                Type{{ sortIndicator('typeCode') }}
                            </th>
                            <th class="px-3 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide w-12" title="Selected / FIB">
                                Flags
                            </th>
                            <th @click="toggleSort('prefix')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700">
                                Prefix{{ sortIndicator('prefix') }}
                            </th>
                            <th @click="toggleSort('nextHop')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700">
                                Next Hop{{ sortIndicator('nextHop') }}
                            </th>
                            <th @click="toggleSort('interface')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700">
                                Interface{{ sortIndicator('interface') }}
                            </th>
                            <th @click="toggleSort('metric')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700 w-20">
                                Metric{{ sortIndicator('metric') }}
                            </th>
                            <th @click="toggleSort('uptime')" class="px-3 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide cursor-pointer hover:text-gray-700 w-24">
                                Uptime{{ sortIndicator('uptime') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="(r, idx) in sortedRoutes"
                            :key="idx"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
                        >
                            <!-- Type badge -->
                            <td class="px-3 py-2">
                                <span
                                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                    :class="typeColor(r.typeCode)"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full" :class="typeDot(r.typeCode)"></span>
                                    {{ r.typeName }}
                                </span>
                            </td>

                            <!-- Flags -->
                            <td class="px-3 py-2 text-center">
                                <span v-if="r.selected" class="text-green-600 font-bold text-xs" title="Selected route">&gt;</span>
                                <span v-if="r.fib" class="text-blue-600 font-bold text-xs ml-0.5" title="In FIB">*</span>
                            </td>

                            <!-- Prefix - clickable IP -->
                            <td class="px-3 py-2">
                                <button
                                    @click="selectIp(prefixIp(r.prefix))"
                                    class="font-mono text-sm font-medium hover:underline transition-colors"
                                    :class="selectedIp === prefixIp(r.prefix) ? 'text-primary-600' : 'text-gray-900 dark:text-gray-100 hover:text-primary-600'"
                                    :title="'Click to filter by ' + prefixIp(r.prefix)"
                                >
                                    {{ prefixIp(r.prefix) }}<span class="text-gray-400">{{ prefixMask(r.prefix) }}</span>
                                </button>
                            </td>

                            <!-- Next Hop - clickable if it's an IP -->
                            <td class="px-3 py-2 font-mono text-xs">
                                <template v-if="r.nextHop === 'directly connected'">
                                    <span class="text-green-600 italic">directly connected</span>
                                </template>
                                <template v-else-if="r.nextHop">
                                    <button
                                        @click="selectIp(r.nextHop)"
                                        class="hover:underline transition-colors"
                                        :class="selectedIp === r.nextHop ? 'text-primary-600 font-semibold' : 'text-gray-700 dark:text-gray-300 hover:text-primary-600'"
                                        :title="'Click to filter by ' + r.nextHop"
                                    >
                                        {{ r.nextHop }}
                                    </button>
                                </template>
                                <span v-else class="text-gray-400">-</span>
                            </td>

                            <!-- Interface - clickable filter -->
                            <td class="px-3 py-2">
                                <button
                                    v-if="r.interface"
                                    @click="filterInterface = filterInterface === r.interface ? '' : r.interface"
                                    class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium transition-colors"
                                    :class="filterInterface === r.interface
                                        ? 'bg-primary-100 text-primary-700 border border-primary-200'
                                        : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200'"
                                    :title="'Click to filter by ' + r.interface"
                                >
                                    {{ r.interface }}
                                </button>
                                <span v-else class="text-gray-400 text-xs">-</span>
                            </td>

                            <!-- Metric -->
                            <td class="px-3 py-2 font-mono text-xs text-gray-500">{{ r.metric || '-' }}</td>

                            <!-- Uptime -->
                            <td class="px-3 py-2 font-mono text-xs text-gray-500">{{ r.uptime || '-' }}</td>
                        </tr>
                    </tbody>
                </table>

                <div v-if="!sortedRoutes.length" class="px-5 py-8 text-center text-sm text-gray-400">
                    <template v-if="hasFilters">
                        No routes match filters.
                        <button @click="clearFilters" class="text-primary-600 hover:underline ml-1">Clear filters</button>
                    </template>
                    <template v-else>No routes found.</template>
                </div>

                <!-- Count footer -->
                <div v-if="sortedRoutes.length" class="px-4 py-2.5 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-500">
                    Showing {{ sortedRoutes.length }} of {{ parsedRoutes.length }} routes
                </div>
            </div>

            <!-- ═══════════ RAW VIEW ═══════════ -->
            <div v-else class="overflow-auto max-h-[calc(100vh-320px)] p-4">
                <div v-if="filteredLines.length > 0" class="font-mono text-sm leading-6">
                    <div
                        v-for="(line, idx) in filteredLines"
                        :key="idx"
                        :class="lineClass(line)"
                        class="whitespace-pre"
                    >{{ line }}</div>
                </div>
                <div v-else class="text-center text-gray-400 py-8">
                    No routes found.
                </div>
            </div>
        </div>
    </div>
</template>
