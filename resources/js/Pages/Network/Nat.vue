<script setup>
import { ref, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    sourceRules: Array,
    destinationRules: Array,
    error: String,
});

const activeTab = ref('source');

// Stats
const sourceStats = ref(null);
const destStats = ref(null);
const statsLoading = ref(false);

async function fetchStats(type) {
    statsLoading.value = true;
    try {
        const res = await axios.get(route('network.nat.stats'), { params: { type } });
        if (type === 'source') {
            sourceStats.value = res.data.stats;
        } else {
            destStats.value = res.data.stats;
        }
    } catch (e) {
        // ignore
    } finally {
        statsLoading.value = false;
    }
}

function formatTranslation(rule) {
    if (rule.masquerade) return 'masquerade';
    const parts = [];
    if (rule.translation_address) parts.push(rule.translation_address);
    if (rule.translation_port) parts.push(':' + rule.translation_port);
    return parts.join('') || '---';
}

function formatSource(rule) {
    const parts = [];
    if (rule.source_address) parts.push(rule.source_address);
    if (rule.source_port) parts.push(':' + rule.source_port);
    return parts.join('') || 'any';
}

function formatDest(rule) {
    const parts = [];
    if (rule.destination_address) parts.push(rule.destination_address);
    if (rule.destination_port) parts.push(':' + rule.destination_port);
    return parts.join('') || 'any';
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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">NAT Management</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <div class="flex gap-2">
                <Link
                    :href="route('nat.source')"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                >
                    Source NAT Editor
                </Link>
                <Link
                    :href="route('nat.destination')"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                >
                    Dest NAT Editor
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
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Source NAT Rules</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ sourceRules.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Masquerade Rules</div>
                <div class="mt-1 text-2xl font-semibold text-blue-600">{{ sourceRules.filter(r => r.masquerade).length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Destination NAT Rules</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ destinationRules.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Total Rules</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ sourceRules.length + destinationRules.length }}</div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex gap-2 mb-6">
            <button @click="activeTab = 'source'" :class="tabClasses('source')">Source NAT</button>
            <button @click="activeTab = 'destination'" :class="tabClasses('destination')">Destination NAT</button>
        </div>

        <!-- Source NAT Tab -->
        <div v-if="activeTab === 'source'">
            <!-- Source NAT Statistics -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                <div class="px-5 py-3 flex items-center justify-between">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Source NAT Statistics</h3>
                    <button
                        @click="fetchStats('source')"
                        :disabled="statsLoading"
                        class="text-xs text-primary-500 hover:text-primary-700 disabled:opacity-50"
                    >
                        {{ statsLoading ? 'Loading...' : 'Load Stats' }}
                    </button>
                </div>
                <div v-if="sourceStats" class="px-5 pb-4">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 dark:bg-gray-900 rounded-lg p-4">{{ sourceStats }}</pre>
                </div>
            </div>

            <!-- Source Rules Table -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Source NAT Rules</h2>
                    <Link
                        :href="route('nat.source')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        Manage Rules
                    </Link>
                </div>
                <div v-if="!sourceRules.length" class="p-8 text-center text-gray-400">No source NAT rules configured.</div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Rule#</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Description</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Outbound IF</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Source</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Translation</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Protocol</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Log</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="rule in sourceRules" :key="rule.number" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-4 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ rule.number }}</td>
                                <td class="px-4 py-3 text-xs text-gray-600 dark:text-gray-300 max-w-[200px] truncate">{{ rule.description || '' }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ rule.outbound_interface || '---' }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ formatSource(rule) }}</td>
                                <td class="px-4 py-3 font-mono text-xs">
                                    <span :class="rule.masquerade ? 'text-blue-600 dark:text-blue-400 font-medium' : 'text-gray-600 dark:text-gray-300'">
                                        {{ formatTranslation(rule) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ rule.protocol || 'all' }}</td>
                                <td class="px-4 py-3">
                                    <span v-if="rule.log" class="text-green-600 text-xs font-medium">Yes</span>
                                    <span v-else class="text-gray-400 text-xs">No</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Destination NAT Tab -->
        <div v-if="activeTab === 'destination'">
            <!-- Destination NAT Statistics -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                <div class="px-5 py-3 flex items-center justify-between">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Destination NAT Statistics</h3>
                    <button
                        @click="fetchStats('destination')"
                        :disabled="statsLoading"
                        class="text-xs text-primary-500 hover:text-primary-700 disabled:opacity-50"
                    >
                        {{ statsLoading ? 'Loading...' : 'Load Stats' }}
                    </button>
                </div>
                <div v-if="destStats" class="px-5 pb-4">
                    <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 dark:bg-gray-900 rounded-lg p-4">{{ destStats }}</pre>
                </div>
            </div>

            <!-- Destination Rules Table -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Destination NAT Rules</h2>
                    <Link
                        :href="route('nat.destination')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        Manage Rules
                    </Link>
                </div>
                <div v-if="!destinationRules.length" class="p-8 text-center text-gray-400">No destination NAT rules configured.</div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Rule#</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Description</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Inbound IF</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Destination</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Translation</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Protocol</th>
                                <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400">Log</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="rule in destinationRules" :key="rule.number" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-4 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ rule.number }}</td>
                                <td class="px-4 py-3 text-xs text-gray-600 dark:text-gray-300 max-w-[200px] truncate">{{ rule.description || '' }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ rule.inbound_interface || '---' }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ formatDest(rule) }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ formatTranslation(rule) }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ rule.protocol || 'all' }}</td>
                                <td class="px-4 py-3">
                                    <span v-if="rule.log" class="text-green-600 text-xs font-medium">Yes</span>
                                    <span v-else class="text-gray-400 text-xs">No</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
