<script setup>
import { ref, computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    nodes: Array,
});

// Filters
const selectedNode = ref('');
const dateFrom = ref(new Date(Date.now() - 30 * 86400000).toISOString().slice(0, 10));
const dateTo = ref(new Date().toISOString().slice(0, 10));

// Data
const loading = ref(false);
const report = ref(null);
const error = ref(null);
const expandedRows = ref({});

async function generateReport() {
    loading.value = true;
    error.value = null;

    try {
        const params = new URLSearchParams();
        if (selectedNode.value) params.set('node_id', selectedNode.value);
        params.set('from', dateFrom.value);
        params.set('to', dateTo.value);

        const res = await fetch(route('reports.sla.generate') + '?' + params.toString(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!res.ok) throw new Error('HTTP ' + res.status);
        report.value = await res.json();
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

function exportCsv() {
    const params = new URLSearchParams();
    if (selectedNode.value) params.set('node_id', selectedNode.value);
    params.set('from', dateFrom.value);
    params.set('to', dateTo.value);

    window.location.href = route('reports.sla.export') + '?' + params.toString();
}

function toggleRow(index) {
    expandedRows.value[index] = !expandedRows.value[index];
}

function uptimeClass(pct) {
    if (pct >= 99.9) return 'text-green-600 bg-green-50 dark:bg-green-900/30 dark:text-green-400';
    if (pct >= 99) return 'text-yellow-600 bg-yellow-50 dark:bg-yellow-900/30 dark:text-yellow-400';
    return 'text-red-600 bg-red-50 dark:bg-red-900/30 dark:text-red-400';
}

function uptimeBadgeClass(pct) {
    if (pct >= 99.9) return 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300';
    if (pct >= 99) return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300';
    return 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300';
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">SLA Uptime Report</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Analyze WAN interface uptime and incidents for SLA compliance.</p>
        </div>

        <div class="space-y-6">
            <!-- Filters -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Report Parameters</h2>
                </div>
                <div class="p-5">
                    <div class="flex flex-wrap items-end gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node</label>
                            <select
                                v-model="selectedNode"
                                class="rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                            >
                                <option value="">All Nodes</option>
                                <option v-for="node in nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">From</label>
                            <input
                                v-model="dateFrom"
                                type="date"
                                class="rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">To</label>
                            <input
                                v-model="dateTo"
                                type="date"
                                class="rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <button
                            @click="generateReport"
                            :disabled="loading"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                        >
                            {{ loading ? 'Generating...' : 'Generate Report' }}
                        </button>
                        <button
                            v-if="report"
                            @click="exportCsv"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                        >
                            Export CSV
                        </button>
                    </div>
                </div>
            </div>

            <!-- Error -->
            <div v-if="error" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-xl p-4">
                <p class="text-sm text-red-700 dark:text-red-400">{{ error }}</p>
            </div>

            <!-- Summary Cards -->
            <div v-if="report" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div :class="uptimeClass(report.summary.overall_uptime)" class="rounded-xl border p-5 text-center">
                    <p class="text-3xl font-bold">{{ report.summary.overall_uptime }}%</p>
                    <p class="text-sm mt-1 opacity-75">Overall Uptime</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 text-center">
                    <p class="text-3xl font-bold text-gray-900 dark:text-gray-100">{{ report.summary.total_downtime_human }}</p>
                    <p class="text-sm text-gray-500 mt-1">Total Downtime</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 text-center">
                    <p class="text-3xl font-bold text-gray-900 dark:text-gray-100">{{ report.summary.total_incidents }}</p>
                    <p class="text-sm text-gray-500 mt-1">Incidents</p>
                </div>
            </div>

            <!-- Per-Interface Table -->
            <div v-if="report && report.interfaces.length > 0" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Per-Interface Breakdown</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 border-b border-gray-200 dark:border-gray-700">
                                <th class="px-5 py-3 font-medium"></th>
                                <th class="px-5 py-3 font-medium">Node</th>
                                <th class="px-5 py-3 font-medium">Interface</th>
                                <th class="px-5 py-3 font-medium">Uptime</th>
                                <th class="px-5 py-3 font-medium">Downtime</th>
                                <th class="px-5 py-3 font-medium">Incidents</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <template v-for="(iface, idx) in report.interfaces" :key="idx">
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer" @click="toggleRow(idx)">
                                    <td class="px-5 py-3 text-gray-400">
                                        <svg
                                            class="w-4 h-4 transition-transform"
                                            :class="{ 'rotate-90': expandedRows[idx] }"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                        </svg>
                                    </td>
                                    <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ iface.node_name }}</td>
                                    <td class="px-5 py-3 font-mono text-gray-600 dark:text-gray-400">{{ iface.interface }}</td>
                                    <td class="px-5 py-3">
                                        <span
                                            class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium"
                                            :class="uptimeBadgeClass(iface.uptime_percentage)"
                                        >
                                            {{ iface.uptime_percentage }}%
                                        </span>
                                    </td>
                                    <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ iface.downtime_human }}</td>
                                    <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ iface.incident_count }}</td>
                                </tr>
                                <!-- Expanded incidents -->
                                <tr v-if="expandedRows[idx] && iface.incidents.length > 0">
                                    <td colspan="6" class="px-5 py-3 bg-gray-50 dark:bg-gray-750">
                                        <div class="ml-8">
                                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">Incident Timeline</p>
                                            <div class="space-y-1">
                                                <div
                                                    v-for="(incident, iIdx) in iface.incidents"
                                                    :key="iIdx"
                                                    class="flex items-center gap-4 text-xs py-1"
                                                >
                                                    <span class="w-2 h-2 rounded-full bg-red-500 flex-shrink-0"></span>
                                                    <span class="text-gray-600 dark:text-gray-400 font-mono">{{ incident.start }}</span>
                                                    <span class="text-gray-400">to</span>
                                                    <span class="text-gray-600 dark:text-gray-400 font-mono">{{ incident.end }}</span>
                                                    <span class="text-red-600 dark:text-red-400 font-medium">{{ incident.duration_human }}</span>
                                                    <span v-if="incident.ongoing" class="px-1.5 py-0.5 bg-red-100 text-red-700 rounded text-[10px] font-medium">ONGOING</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="expandedRows[idx] && iface.incidents.length === 0">
                                    <td colspan="6" class="px-5 py-3 bg-gray-50 dark:bg-gray-750">
                                        <p class="ml-8 text-xs text-gray-400">No incidents during this period.</p>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- No data -->
            <div v-if="report && report.interfaces.length === 0" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center">
                <p class="text-gray-400">No WAN events found for the selected period. Interfaces with no events are assumed to be 100% up.</p>
            </div>
        </div>
    </div>
</template>
