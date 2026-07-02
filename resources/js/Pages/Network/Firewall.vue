<script setup>
import { ref, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    rulesets: Array,
    groups: Array,
    globalOptions: Object,
    conntrackStats: String,
    error: String,
});

const activeTab = ref('rulesets');
const expandedRuleset = ref(null);
const filterFamily = ref('all');

// Firewall stats
const fwStats = ref(null);
const fwStatsLoading = ref(false);
const fwStatsError = ref(null);

// Conntrack
const conntrackData = ref(null);
const conntrackTable = ref(null);
const conntrackLoading = ref(false);
const conntrackError = ref(null);

const filteredRulesets = computed(() => {
    if (filterFamily.value === 'all') return props.rulesets;
    return props.rulesets.filter(rs => rs.family === filterFamily.value);
});

const totalRules = computed(() => {
    return props.rulesets.reduce((sum, rs) => sum + rs.rule_count, 0);
});

const ipv4Count = computed(() => {
    return props.rulesets.filter(rs => rs.family === 'ipv4').length;
});

const ipv6Count = computed(() => {
    return props.rulesets.filter(rs => rs.family === 'ipv6').length;
});

function actionColor(action) {
    switch (action) {
        case 'accept': return 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300';
        case 'drop': return 'bg-red-100 text-red-700 dark:bg-red-900 dark:text-red-300';
        case 'reject': return 'bg-orange-100 text-orange-700 dark:bg-orange-900 dark:text-orange-300';
        case 'jump': return 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300';
        default: return 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300';
    }
}

function defaultActionColor(action) {
    switch (action) {
        case 'accept': return 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300';
        case 'drop': return 'bg-red-100 text-red-700 dark:bg-red-900 dark:text-red-300';
        case 'reject': return 'bg-orange-100 text-orange-700 dark:bg-orange-900 dark:text-orange-300';
        default: return 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300';
    }
}

async function fetchStats() {
    fwStatsLoading.value = true;
    fwStatsError.value = null;
    try {
        const res = await axios.get(route('network.firewall.stats'));
        fwStats.value = res.data.stats;
        if (res.data.error) fwStatsError.value = res.data.error;
    } catch (e) {
        fwStatsError.value = e.response?.data?.message || e.message;
    } finally {
        fwStatsLoading.value = false;
    }
}

async function fetchConntrack() {
    conntrackLoading.value = true;
    conntrackError.value = null;
    try {
        const res = await axios.get(route('network.firewall.conntrack'));
        conntrackData.value = res.data.stats;
        conntrackTable.value = res.data.table;
        if (res.data.error) conntrackError.value = res.data.error;
    } catch (e) {
        conntrackError.value = e.response?.data?.message || e.message;
    } finally {
        conntrackLoading.value = false;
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
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Firewall Management</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <div class="flex gap-2">
                <Link
                    :href="route('firewall.index')"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                >
                    Full Editor
                </Link>
                <Link
                    :href="route('firewall.live-log')"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                >
                    Live Log
                </Link>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/30 p-6 mb-6">
            <h3 class="font-medium text-red-800 dark:text-red-300">Error</h3>
            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ error }}</p>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Total Rulesets</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ rulesets.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Total Rules</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ totalRules }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">IPv4 / IPv6</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ ipv4Count }} / {{ ipv6Count }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Groups</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ groups.length }}</div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex gap-2 mb-6 flex-wrap">
            <button @click="activeTab = 'rulesets'" :class="tabClasses('rulesets')">Rulesets</button>
            <button @click="activeTab = 'groups'" :class="tabClasses('groups')">Groups</button>
            <button @click="activeTab = 'conntrack'; if(!conntrackData) fetchConntrack();" :class="tabClasses('conntrack')">Conntrack</button>
            <button @click="activeTab = 'stats'; if(!fwStats) fetchStats();" :class="tabClasses('stats')">Statistics</button>
        </div>

        <!-- Rulesets Tab -->
        <div v-if="activeTab === 'rulesets'">
            <!-- Family Filter -->
            <div class="flex gap-2 mb-4">
                <button
                    v-for="f in ['all', 'ipv4', 'ipv6']"
                    :key="f"
                    @click="filterFamily = f"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg transition-colors"
                    :class="filterFamily === f ? 'bg-primary-100 text-primary-700 dark:bg-primary-900 dark:text-primary-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600'"
                >
                    {{ f === 'all' ? 'All Families' : f.toUpperCase() }}
                </button>
            </div>

            <div v-if="!filteredRulesets.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
                No firewall rulesets configured.
            </div>

            <div v-for="rs in filteredRulesets" :key="`${rs.family}-${rs.type}-${rs.name}`" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                <button
                    @click="expandedRuleset = expandedRuleset === `${rs.family}-${rs.name}` ? null : `${rs.family}-${rs.name}`"
                    class="w-full flex items-center justify-between px-5 py-4 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors text-left"
                >
                    <div class="flex items-center gap-3 flex-wrap">
                        <span class="px-2 py-0.5 text-[10px] font-bold rounded uppercase tracking-wider bg-gray-200 dark:bg-gray-600 text-gray-600 dark:text-gray-300">{{ rs.family }}</span>
                        <span v-if="rs.type !== 'name'" class="px-2 py-0.5 text-[10px] font-bold rounded uppercase tracking-wider bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300">{{ rs.type }}</span>
                        <span class="font-mono text-sm font-medium text-gray-900 dark:text-gray-100">{{ rs.name }}</span>
                        <span class="px-2 py-0.5 text-xs rounded-full font-medium" :class="defaultActionColor(rs.default_action)">
                            default: {{ rs.default_action }}
                        </span>
                        <span v-if="rs.description" class="text-xs text-gray-500 dark:text-gray-400">{{ rs.description }}</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ rs.rule_count }} rules</span>
                        <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': expandedRuleset === `${rs.family}-${rs.name}` }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </div>
                </button>

                <div v-if="expandedRuleset === `${rs.family}-${rs.name}`" class="border-t border-gray-200 dark:border-gray-700">
                    <div v-if="!rs.rules.length" class="p-5 text-center text-sm text-gray-400">No rules in this ruleset.</div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-900">
                                <tr>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 dark:text-gray-400">Rule#</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 dark:text-gray-400">Action</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 dark:text-gray-400">Protocol</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 dark:text-gray-400">Source</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 dark:text-gray-400">Destination</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 dark:text-gray-400">State</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 dark:text-gray-400">Log</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 dark:text-gray-400">Description</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <tr v-for="rule in rs.rules" :key="rule.number" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <td class="px-4 py-2 font-mono font-medium text-gray-900 dark:text-gray-100">{{ rule.number }}</td>
                                    <td class="px-4 py-2">
                                        <span class="px-2 py-0.5 text-xs rounded-full font-medium" :class="actionColor(rule.action)">{{ rule.action }}</span>
                                    </td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-600 dark:text-gray-300">{{ rule.protocol }}</td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-600 dark:text-gray-300">{{ rule.source }}</td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-600 dark:text-gray-300">{{ rule.destination }}</td>
                                    <td class="px-4 py-2 text-xs text-gray-600 dark:text-gray-300">{{ rule.state || '---' }}</td>
                                    <td class="px-4 py-2">
                                        <span v-if="rule.log" class="text-green-600 text-xs font-medium">Yes</span>
                                        <span v-else class="text-gray-400 text-xs">No</span>
                                    </td>
                                    <td class="px-4 py-2 text-xs text-gray-500 dark:text-gray-400 max-w-[200px] truncate">{{ rule.description || '' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 py-2 border-t border-gray-200 dark:border-gray-700">
                        <Link
                            v-if="rs.type === 'name'"
                            :href="route('firewall.rules', [rs.family, rs.name])"
                            class="text-xs text-primary-600 dark:text-primary-400 hover:text-primary-800 dark:hover:text-primary-300"
                        >
                            Edit Rules
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Global Options -->
            <div v-if="globalOptions" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100">Global Options</h3>
                </div>
                <div class="p-5">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap">{{ JSON.stringify(globalOptions, null, 2) }}</pre>
                </div>
            </div>
        </div>

        <!-- Groups Tab -->
        <div v-if="activeTab === 'groups'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Firewall Groups</h2>
                    <Link
                        :href="route('firewall.groups')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        Manage Groups
                    </Link>
                </div>
                <div v-if="!groups.length" class="p-8 text-center text-gray-400">No firewall groups configured.</div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Type</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Name</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Members</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500 dark:text-gray-400">Description</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="g in groups" :key="`${g.type}-${g.name}`" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3">
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded uppercase tracking-wider bg-gray-200 dark:bg-gray-600 text-gray-600 dark:text-gray-300">{{ g.type }}</span>
                                </td>
                                <td class="px-5 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ g.name }}</td>
                                <td class="px-5 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <span
                                            v-for="m in g.members"
                                            :key="m"
                                            class="inline-flex items-center px-1.5 py-0.5 text-[11px] font-medium bg-blue-50 dark:bg-blue-900 text-blue-700 dark:text-blue-300 rounded"
                                        >
                                            {{ m }}
                                        </span>
                                        <span v-if="!g.members.length" class="text-xs text-gray-400">empty</span>
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-xs text-gray-500 dark:text-gray-400">{{ g.description || '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Conntrack Tab -->
        <div v-if="activeTab === 'conntrack'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Connection Tracking Statistics</h2>
                    <div class="flex items-center gap-2">
                        <button
                            @click="fetchConntrack"
                            :disabled="conntrackLoading"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors disabled:opacity-50"
                        >
                            {{ conntrackLoading ? 'Loading...' : 'Refresh' }}
                        </button>
                        <Link
                            :href="route('system.conntrack')"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                        >
                            Configure
                        </Link>
                    </div>
                </div>
                <div v-if="conntrackError" class="p-4 text-sm text-red-600 dark:text-red-400">{{ conntrackError }}</div>
                <div v-else-if="conntrackLoading" class="p-8 text-center text-gray-400">
                    <div class="inline-block w-6 h-6 border-2 border-primary-500 border-t-transparent rounded-full animate-spin mb-2"></div>
                    <p class="text-sm">Loading conntrack data...</p>
                </div>
                <div v-else-if="conntrackData" class="p-5">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 dark:bg-gray-900 rounded-lg p-4">{{ conntrackData }}</pre>
                </div>
                <div v-else-if="conntrackStats" class="p-5">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 dark:bg-gray-900 rounded-lg p-4">{{ conntrackStats }}</pre>
                </div>
                <div v-else class="p-8 text-center text-gray-400">No conntrack data available.</div>
            </div>

            <!-- Conntrack Table -->
            <div v-if="conntrackTable" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Connection Table</h2>
                </div>
                <div class="p-5">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 dark:bg-gray-900 rounded-lg p-4 max-h-[500px] overflow-y-auto">{{ conntrackTable }}</pre>
                </div>
            </div>
        </div>

        <!-- Statistics Tab -->
        <div v-if="activeTab === 'stats'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Firewall Statistics</h2>
                    <button
                        @click="fetchStats"
                        :disabled="fwStatsLoading"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors disabled:opacity-50"
                    >
                        {{ fwStatsLoading ? 'Loading...' : 'Refresh' }}
                    </button>
                </div>
                <div v-if="fwStatsError" class="p-4 text-sm text-red-600 dark:text-red-400">{{ fwStatsError }}</div>
                <div v-else-if="fwStatsLoading" class="p-8 text-center text-gray-400">
                    <div class="inline-block w-6 h-6 border-2 border-primary-500 border-t-transparent rounded-full animate-spin mb-2"></div>
                    <p class="text-sm">Loading statistics...</p>
                </div>
                <div v-else-if="fwStats" class="p-5">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 dark:bg-gray-900 rounded-lg p-4">{{ typeof fwStats === 'string' ? fwStats : JSON.stringify(fwStats, null, 2) }}</pre>
                </div>
                <div v-else class="p-8 text-center text-gray-400">No statistics available.</div>
            </div>
        </div>
    </div>
</template>
