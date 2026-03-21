<script setup>
import { ref, computed, watch, nextTick } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    nodes: Array,
});

// Filters
const selectedNode = ref('');
const interfaceName = ref('');
const period = ref('day');

// Data
const loading = ref(false);
const report = ref(null);
const error = ref(null);
const svgContainer = ref(null);

async function generateReport() {
    if (!selectedNode.value || !interfaceName.value) {
        error.value = 'Please select a node and enter an interface name.';
        return;
    }

    loading.value = true;
    error.value = null;

    try {
        const params = new URLSearchParams();
        params.set('node_id', selectedNode.value);
        params.set('interface', interfaceName.value);
        params.set('period', period.value);

        const res = await fetch(route('reports.bandwidth.generate') + '?' + params.toString(), {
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
    params.set('node_id', selectedNode.value);
    params.set('interface', interfaceName.value);
    params.set('period', period.value);

    window.location.href = route('reports.bandwidth.export') + '?' + params.toString();
}

function formatBps(bps) {
    if (bps === 0) return '0 bps';
    if (bps >= 1e9) return (bps / 1e9).toFixed(2) + ' Gbps';
    if (bps >= 1e6) return (bps / 1e6).toFixed(2) + ' Mbps';
    if (bps >= 1e3) return (bps / 1e3).toFixed(2) + ' Kbps';
    return bps.toFixed(0) + ' bps';
}

function formatBytes(bytes) {
    if (bytes === 0) return '0 B';
    if (bytes >= 1e12) return (bytes / 1e12).toFixed(2) + ' TB';
    if (bytes >= 1e9) return (bytes / 1e9).toFixed(2) + ' GB';
    if (bytes >= 1e6) return (bytes / 1e6).toFixed(2) + ' MB';
    if (bytes >= 1e3) return (bytes / 1e3).toFixed(2) + ' KB';
    return bytes.toFixed(0) + ' B';
}

// SVG chart dimensions
const chartWidth = 900;
const chartHeight = 300;
const chartPadding = { top: 20, right: 20, bottom: 40, left: 70 };

const chartData = computed(() => {
    if (!report.value?.time_series) return null;

    const series = report.value.time_series;
    const summary = report.value.summary;

    const innerWidth = chartWidth - chartPadding.left - chartPadding.right;
    const innerHeight = chartHeight - chartPadding.top - chartPadding.bottom;

    const maxVal = Math.max(
        ...series.map(d => Math.max(d.rx, d.tx)),
        summary.percentile_95 || 0,
        1
    ) * 1.1;

    const xScale = (i) => chartPadding.left + (i / Math.max(series.length - 1, 1)) * innerWidth;
    const yScale = (v) => chartPadding.top + innerHeight - (v / maxVal) * innerHeight;

    // Build area paths
    const rxPoints = series.map((d, i) => `${xScale(i)},${yScale(d.rx)}`);
    const txPoints = series.map((d, i) => `${xScale(i)},${yScale(d.tx)}`);

    const baseline = yScale(0);
    const rxArea = `M${xScale(0)},${baseline} ` + rxPoints.map((p, i) => `L${p}`).join(' ') + ` L${xScale(series.length - 1)},${baseline} Z`;
    const txArea = `M${xScale(0)},${baseline} ` + txPoints.map((p, i) => `L${p}`).join(' ') + ` L${xScale(series.length - 1)},${baseline} Z`;

    const rxLine = rxPoints.map((p, i) => `${i === 0 ? 'M' : 'L'}${p}`).join(' ');
    const txLine = txPoints.map((p, i) => `${i === 0 ? 'M' : 'L'}${p}`).join(' ');

    // Y-axis labels
    const yLabels = [];
    const steps = 5;
    for (let i = 0; i <= steps; i++) {
        const val = (maxVal / steps) * i;
        yLabels.push({
            y: yScale(val),
            label: formatBps(val),
            val,
        });
    }

    // X-axis labels (every N points)
    const xLabels = [];
    const labelInterval = Math.max(1, Math.floor(series.length / 8));
    for (let i = 0; i < series.length; i += labelInterval) {
        const time = series[i].time;
        const shortTime = time.split(' ').pop()?.substring(0, 5) || time;
        xLabels.push({
            x: xScale(i),
            label: shortTime,
        });
    }

    return {
        rxArea,
        txArea,
        rxLine,
        txLine,
        yLabels,
        xLabels,
        p95Y: yScale(summary.percentile_95),
        avgY: yScale((summary.rx_average + summary.tx_average) / 2),
        innerWidth,
        innerHeight,
    };
});
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">95th Percentile Bandwidth Report</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Analyze bandwidth usage with 95th percentile billing metric.</p>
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
                                <option value="">Select node...</option>
                                <option v-for="node in nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Interface</label>
                            <input
                                v-model="interfaceName"
                                type="text"
                                placeholder="e.g. eth0"
                                class="rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Period</label>
                            <select
                                v-model="period"
                                class="rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                            >
                                <option value="day">Last 24 Hours</option>
                                <option value="week">Last 7 Days</option>
                                <option value="month">Last 30 Days</option>
                            </select>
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
            <div v-if="report" class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-primary-50 dark:bg-primary-900/30 rounded-xl border border-primary-200 dark:border-primary-800 p-5 text-center">
                    <p class="text-2xl font-bold text-primary-700 dark:text-primary-300">{{ formatBps(report.summary.percentile_95) }}</p>
                    <p class="text-sm text-primary-600 dark:text-primary-400 mt-1">95th Percentile</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 text-center">
                    <p class="text-xl font-bold text-gray-900 dark:text-gray-100">{{ formatBps(Math.max(report.summary.rx_peak, report.summary.tx_peak)) }}</p>
                    <p class="text-sm text-gray-500 mt-1">Peak</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 text-center">
                    <p class="text-xl font-bold text-gray-900 dark:text-gray-100">{{ formatBps((report.summary.rx_average + report.summary.tx_average) / 2) }}</p>
                    <p class="text-sm text-gray-500 mt-1">Average</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 text-center">
                    <p class="text-xl font-bold text-gray-900 dark:text-gray-100">{{ formatBytes(report.summary.rx_total_bytes + report.summary.tx_total_bytes) }}</p>
                    <p class="text-sm text-gray-500 mt-1">Total Transferred</p>
                </div>
            </div>

            <!-- RX/TX 95th breakdown -->
            <div v-if="report" class="grid grid-cols-2 gap-4">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">RX 95th Percentile</p>
                            <p class="text-lg font-bold text-blue-600">{{ formatBps(report.summary.rx_95) }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm text-gray-500">RX Peak</p>
                            <p class="text-lg font-bold text-gray-700 dark:text-gray-300">{{ formatBps(report.summary.rx_peak) }}</p>
                        </div>
                    </div>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">TX 95th Percentile</p>
                            <p class="text-lg font-bold text-green-600">{{ formatBps(report.summary.tx_95) }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm text-gray-500">TX Peak</p>
                            <p class="text-lg font-bold text-gray-700 dark:text-gray-300">{{ formatBps(report.summary.tx_peak) }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Chart -->
            <div v-if="report && chartData" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Bandwidth Over Time</h2>
                    <div class="flex items-center gap-4 text-xs">
                        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded bg-blue-500/40"></span> RX</span>
                        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded bg-green-500/40"></span> TX</span>
                        <span class="flex items-center gap-1"><span class="w-8 border-t-2 border-dashed border-red-500"></span> 95th</span>
                        <span class="flex items-center gap-1"><span class="w-8 border-t-2 border-dashed border-gray-400"></span> Avg</span>
                    </div>
                </div>
                <div class="p-5 overflow-x-auto">
                    <svg :viewBox="`0 0 ${chartWidth} ${chartHeight}`" class="w-full max-w-full" style="min-width: 600px;">
                        <!-- Grid lines -->
                        <line
                            v-for="label in chartData.yLabels"
                            :key="'grid-' + label.val"
                            :x1="chartPadding.left"
                            :y1="label.y"
                            :x2="chartWidth - chartPadding.right"
                            :y2="label.y"
                            stroke="#e5e7eb"
                            stroke-width="0.5"
                        />

                        <!-- RX area -->
                        <path :d="chartData.rxArea" fill="rgba(59, 130, 246, 0.15)" />
                        <path :d="chartData.rxLine" fill="none" stroke="rgba(59, 130, 246, 0.8)" stroke-width="1.5" />

                        <!-- TX area -->
                        <path :d="chartData.txArea" fill="rgba(34, 197, 94, 0.15)" />
                        <path :d="chartData.txLine" fill="none" stroke="rgba(34, 197, 94, 0.8)" stroke-width="1.5" />

                        <!-- 95th percentile line -->
                        <line
                            :x1="chartPadding.left"
                            :y1="chartData.p95Y"
                            :x2="chartWidth - chartPadding.right"
                            :y2="chartData.p95Y"
                            stroke="#ef4444"
                            stroke-width="1.5"
                            stroke-dasharray="6,4"
                        />
                        <text
                            :x="chartWidth - chartPadding.right + 2"
                            :y="chartData.p95Y - 4"
                            fill="#ef4444"
                            font-size="10"
                            text-anchor="end"
                        >95th</text>

                        <!-- Average line -->
                        <line
                            :x1="chartPadding.left"
                            :y1="chartData.avgY"
                            :x2="chartWidth - chartPadding.right"
                            :y2="chartData.avgY"
                            stroke="#9ca3af"
                            stroke-width="1"
                            stroke-dasharray="4,4"
                        />
                        <text
                            :x="chartWidth - chartPadding.right + 2"
                            :y="chartData.avgY - 4"
                            fill="#9ca3af"
                            font-size="10"
                            text-anchor="end"
                        >avg</text>

                        <!-- Y-axis labels -->
                        <text
                            v-for="label in chartData.yLabels"
                            :key="'ylabel-' + label.val"
                            :x="chartPadding.left - 8"
                            :y="label.y + 4"
                            fill="#6b7280"
                            font-size="10"
                            text-anchor="end"
                        >{{ label.label }}</text>

                        <!-- X-axis labels -->
                        <text
                            v-for="label in chartData.xLabels"
                            :key="'xlabel-' + label.x"
                            :x="label.x"
                            :y="chartHeight - chartPadding.bottom + 18"
                            fill="#6b7280"
                            font-size="10"
                            text-anchor="middle"
                        >{{ label.label }}</text>
                    </svg>
                </div>
            </div>

            <!-- Note -->
            <div v-if="report" class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-xl p-4">
                <p class="text-sm text-blue-700 dark:text-blue-400">
                    The 95th percentile is commonly used for bandwidth billing. It represents the value below which 95% of all
                    5-minute average samples fall. The top 5% of traffic bursts are excluded, reflecting sustained usage rather than peak spikes.
                </p>
            </div>

            <!-- Data Table -->
            <div v-if="report && report.time_series.length > 0" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">5-Minute Interval Data</h2>
                    <p class="text-xs text-gray-400 mt-0.5">{{ report.summary.sample_count }} samples</p>
                </div>
                <div class="overflow-x-auto max-h-96">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-white dark:bg-gray-800">
                            <tr class="text-left text-gray-500 border-b border-gray-200 dark:border-gray-700">
                                <th class="px-5 py-3 font-medium">Time</th>
                                <th class="px-5 py-3 font-medium text-right">RX</th>
                                <th class="px-5 py-3 font-medium text-right">TX</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr
                                v-for="row in report.time_series"
                                :key="row.time"
                                class="hover:bg-gray-50 dark:hover:bg-gray-700"
                            >
                                <td class="px-5 py-2 font-mono text-gray-600 dark:text-gray-400 text-xs">{{ row.time }}</td>
                                <td class="px-5 py-2 text-right text-blue-600 font-mono text-xs">{{ formatBps(row.rx) }}</td>
                                <td class="px-5 py-2 text-right text-green-600 font-mono text-xs">{{ formatBps(row.tx) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
