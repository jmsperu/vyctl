<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { Chart, registerables } from 'chart.js';
import axios from 'axios';

Chart.register(...registerables);

const props = defineProps({
    node: Object,
    interfaces: Array,
});

// ── Tab state ──
const activeTab = ref('realtime'); // 'realtime' | 'historical'

// ══════════════════════════════════════════════════════════════
// REAL-TIME TAB (existing functionality)
// ══════════════════════════════════════════════════════════════

const MAX_POINTS = 60;
const POLL_INTERVAL = 3000;

const prevCounters = ref(null);
const rateData = ref({});
const currentRates = ref({});
const chartInstances = ref({});
const canvasRefs = ref({});
const pollTimer = ref(null);
const hiddenInterfaces = ref({});
const showAll = ref(false);

const visibleInterfaces = computed(() => {
    if (showAll.value) return props.interfaces;
    return props.interfaces.filter(iface => iface.state === 'u/u');
});

const displayedInterfaces = computed(() => {
    return visibleInterfaces.value.filter(iface => !hiddenInterfaces.value[iface.name]);
});

const totalRx = computed(() => {
    let sum = 0;
    for (const iface of displayedInterfaces.value) {
        sum += currentRates.value[iface.name]?.rx || 0;
    }
    return sum;
});

const totalTx = computed(() => {
    let sum = 0;
    for (const iface of displayedInterfaces.value) {
        sum += currentRates.value[iface.name]?.tx || 0;
    }
    return sum;
});

function formatRate(bitsPerSec) {
    if (bitsPerSec >= 1e9) return (bitsPerSec / 1e9).toFixed(2) + ' Gbps';
    if (bitsPerSec >= 1e6) return (bitsPerSec / 1e6).toFixed(2) + ' Mbps';
    if (bitsPerSec >= 1e3) return (bitsPerSec / 1e3).toFixed(2) + ' Kbps';
    return bitsPerSec.toFixed(0) + ' bps';
}

function timeLabel() {
    const now = new Date();
    return now.toTimeString().slice(0, 8);
}

async function fetchCounters() {
    try {
        const response = await axios.get(route('interfaces.counters'));
        const counters = response.data;

        if (!Array.isArray(counters)) return;

        const now = Date.now();
        const label = timeLabel();

        if (prevCounters.value) {
            const elapsed = (now - prevCounters.value._timestamp) / 1000;
            if (elapsed <= 0) return;

            for (const counter of counters) {
                const prev = prevCounters.value[counter.name];
                if (!prev) continue;

                const rxBytes = Math.max(0, counter.rx_bytes - prev.rx_bytes);
                const txBytes = Math.max(0, counter.tx_bytes - prev.tx_bytes);
                const rxRate = (rxBytes / elapsed) * 8;
                const txRate = (txBytes / elapsed) * 8;

                if (!currentRates.value[counter.name]) {
                    currentRates.value[counter.name] = { rx: 0, tx: 0 };
                }
                currentRates.value[counter.name].rx = rxRate;
                currentRates.value[counter.name].tx = txRate;

                if (!rateData.value[counter.name]) {
                    rateData.value[counter.name] = { rxRates: [], txRates: [], labels: [] };
                }
                const rd = rateData.value[counter.name];
                rd.rxRates.push(rxRate);
                rd.txRates.push(txRate);
                rd.labels.push(label);

                if (rd.rxRates.length > MAX_POINTS) {
                    rd.rxRates.shift();
                    rd.txRates.shift();
                    rd.labels.shift();
                }

                updateChart(counter.name);
            }
        }

        const counterMap = { _timestamp: now };
        for (const c of counters) {
            counterMap[c.name] = c;
        }
        prevCounters.value = counterMap;
    } catch (err) {
        // Silently handle polling errors
    }
}

function createChart(ifName) {
    const canvas = document.getElementById('chart-' + ifName.replace(/\./g, '-'));
    if (!canvas) return;

    const rd = rateData.value[ifName] || { rxRates: [], txRates: [], labels: [] };

    const chart = new Chart(canvas, {
        type: 'line',
        data: {
            labels: rd.labels,
            datasets: [
                {
                    label: 'RX',
                    data: rd.rxRates,
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 0,
                    borderWidth: 2,
                },
                {
                    label: 'TX',
                    data: rd.txRates,
                    borderColor: '#22c55e',
                    backgroundColor: 'rgba(34, 197, 94, 0.1)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 0,
                    borderWidth: 2,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: {
                intersect: false,
                mode: 'index',
            },
            scales: {
                x: {
                    display: true,
                    ticks: {
                        maxTicksLimit: 10,
                        font: { size: 10 },
                        color: '#9ca3af',
                    },
                    grid: { display: false },
                },
                y: {
                    display: true,
                    beginAtZero: true,
                    ticks: {
                        font: { size: 10 },
                        color: '#9ca3af',
                        callback: function(value) {
                            return formatRate(value);
                        },
                    },
                    grid: { color: 'rgba(0, 0, 0, 0.05)' },
                },
            },
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        font: { size: 11 },
                        padding: 15,
                    },
                },
                tooltip: {
                    callbacks: {
                        label: function(ctx) {
                            return ctx.dataset.label + ': ' + formatRate(ctx.parsed.y);
                        },
                    },
                },
            },
        },
    });

    chartInstances.value[ifName] = chart;
}

function updateChart(ifName) {
    const chart = chartInstances.value[ifName];
    const rd = rateData.value[ifName];
    if (!chart || !rd) return;

    chart.data.labels = rd.labels;
    chart.data.datasets[0].data = rd.rxRates;
    chart.data.datasets[1].data = rd.txRates;
    chart.update();
}

function toggleInterface(ifName) {
    hiddenInterfaces.value[ifName] = !hiddenInterfaces.value[ifName];
    if (!hiddenInterfaces.value[ifName]) {
        nextTick(() => {
            if (!chartInstances.value[ifName]) {
                createChart(ifName);
            }
        });
    } else {
        if (chartInstances.value[ifName]) {
            chartInstances.value[ifName].destroy();
            delete chartInstances.value[ifName];
        }
    }
}

function toggleShowAll() {
    showAll.value = !showAll.value;
    nextTick(() => {
        initCharts();
    });
}

function initCharts() {
    for (const key of Object.keys(chartInstances.value)) {
        chartInstances.value[key].destroy();
    }
    chartInstances.value = {};

    for (const iface of displayedInterfaces.value) {
        createChart(iface.name);
    }
}

// ══════════════════════════════════════════════════════════════
// HISTORICAL TAB
// ══════════════════════════════════════════════════════════════

const histPeriod = ref('1h');
const histInterface = ref('');
const histLoading = ref(false);
const histData = ref(null);
const histError = ref(null);
const histAutoRefresh = ref(false);
let histRefreshTimer = null;

const periods = [
    { value: '1h', label: '1 Hour' },
    { value: '6h', label: '6 Hours' },
    { value: '24h', label: '24 Hours' },
    { value: '7d', label: '7 Days' },
    { value: '30d', label: '30 Days' },
];

// SVG chart dimensions
const svgWidth = 800;
const svgHeight = 300;
const svgPadding = { top: 20, right: 20, bottom: 40, left: 70 };
const chartWidth = svgWidth - svgPadding.left - svgPadding.right;
const chartHeight = svgHeight - svgPadding.top - svgPadding.bottom;

const histTooltip = ref({ show: false, x: 0, y: 0, time: '', rx: '', tx: '' });

function formatBytes(bytes) {
    if (bytes >= 1e12) return (bytes / 1e12).toFixed(2) + ' TB';
    if (bytes >= 1e9) return (bytes / 1e9).toFixed(2) + ' GB';
    if (bytes >= 1e6) return (bytes / 1e6).toFixed(2) + ' MB';
    if (bytes >= 1e3) return (bytes / 1e3).toFixed(2) + ' KB';
    return bytes.toFixed(0) + ' B';
}

function formatBytesRate(bytesPerSec) {
    const bits = bytesPerSec * 8;
    return formatRate(bits);
}

function autoScaleLabel(maxBytesPerSec) {
    const bits = maxBytesPerSec * 8;
    if (bits >= 1e9) return { divisor: 1e9 / 8, unit: 'Gbps' };
    if (bits >= 1e6) return { divisor: 1e6 / 8, unit: 'Mbps' };
    if (bits >= 1e3) return { divisor: 1e3 / 8, unit: 'Kbps' };
    return { divisor: 1 / 8, unit: 'bps' };
}

const histSvgData = computed(() => {
    if (!histData.value || !histData.value.labels.length) return null;

    const rxData = histData.value.datasets[0].data;
    const txData = histData.value.datasets[1].data;
    const labels = histData.value.labels;

    const allValues = [...rxData, ...txData].filter(v => v > 0);
    const maxVal = allValues.length ? Math.max(...allValues) * 1.1 : 1;

    const scale = autoScaleLabel(maxVal);
    const yMax = maxVal;

    // Generate polyline points
    const xStep = labels.length > 1 ? chartWidth / (labels.length - 1) : 0;

    const rxPoints = rxData.map((v, i) => {
        const x = svgPadding.left + i * xStep;
        const y = svgPadding.top + chartHeight - (v / yMax) * chartHeight;
        return `${x},${y}`;
    }).join(' ');

    const txPoints = txData.map((v, i) => {
        const x = svgPadding.left + i * xStep;
        const y = svgPadding.top + chartHeight - (v / yMax) * chartHeight;
        return `${x},${y}`;
    }).join(' ');

    // RX fill area
    const rxFill = `${svgPadding.left},${svgPadding.top + chartHeight} ` + rxPoints + ` ${svgPadding.left + (labels.length - 1) * xStep},${svgPadding.top + chartHeight}`;
    const txFill = `${svgPadding.left},${svgPadding.top + chartHeight} ` + txPoints + ` ${svgPadding.left + (labels.length - 1) * xStep},${svgPadding.top + chartHeight}`;

    // Y-axis labels (5 ticks)
    const yLabels = [];
    for (let i = 0; i <= 4; i++) {
        const val = (yMax / 4) * i;
        const y = svgPadding.top + chartHeight - (i / 4) * chartHeight;
        yLabels.push({ y, label: formatBytesRate(val) });
    }

    // X-axis labels (max 10)
    const xLabels = [];
    const step = Math.max(1, Math.floor(labels.length / 10));
    for (let i = 0; i < labels.length; i += step) {
        const x = svgPadding.left + i * xStep;
        xLabels.push({ x, label: labels[i] });
    }

    return {
        rxPoints,
        txPoints,
        rxFill,
        txFill,
        yLabels,
        xLabels,
        xStep,
        labels,
        rxData,
        txData,
        yMax,
    };
});

function onSvgMouseMove(event) {
    if (!histSvgData.value) return;

    const svg = event.currentTarget;
    const rect = svg.getBoundingClientRect();
    const mouseX = (event.clientX - rect.left) / (rect.width / svgWidth);
    const relX = mouseX - svgPadding.left;

    if (relX < 0 || relX > chartWidth) {
        histTooltip.value.show = false;
        return;
    }

    const idx = Math.round(relX / histSvgData.value.xStep);
    if (idx < 0 || idx >= histSvgData.value.labels.length) {
        histTooltip.value.show = false;
        return;
    }

    const x = svgPadding.left + idx * histSvgData.value.xStep;
    histTooltip.value = {
        show: true,
        x: (x / svgWidth) * 100,
        y: 10,
        time: histSvgData.value.labels[idx],
        rx: formatBytesRate(histSvgData.value.rxData[idx] || 0),
        tx: formatBytesRate(histSvgData.value.txData[idx] || 0),
    };
}

function onSvgMouseLeave() {
    histTooltip.value.show = false;
}

async function fetchHistoricalData() {
    if (!histInterface.value || !props.node?.id) return;

    histLoading.value = true;
    histError.value = null;

    try {
        const response = await axios.get(route('metrics.interface-history'), {
            params: {
                node_id: props.node.id,
                interface: histInterface.value,
                period: histPeriod.value,
            },
        });
        histData.value = response.data;
    } catch (err) {
        histError.value = err.response?.data?.message || err.message;
        histData.value = null;
    } finally {
        histLoading.value = false;
    }
}

function toggleHistAutoRefresh() {
    histAutoRefresh.value = !histAutoRefresh.value;
    if (histAutoRefresh.value) {
        histRefreshTimer = setInterval(fetchHistoricalData, 60000);
    } else {
        if (histRefreshTimer) clearInterval(histRefreshTimer);
        histRefreshTimer = null;
    }
}

watch([histPeriod, histInterface], () => {
    if (histInterface.value) {
        fetchHistoricalData();
    }
});

// ══════════════════════════════════════════════════════════════
// LIFECYCLE
// ══════════════════════════════════════════════════════════════

onMounted(() => {
    // Set default historical interface
    if (props.interfaces?.length) {
        const upIf = props.interfaces.find(i => i.state === 'u/u');
        histInterface.value = upIf ? upIf.name : props.interfaces[0].name;
    }

    // Start real-time polling
    fetchCounters();
    pollTimer.value = setInterval(fetchCounters, POLL_INTERVAL);

    nextTick(() => {
        initCharts();
    });
});

onUnmounted(() => {
    if (pollTimer.value) {
        clearInterval(pollTimer.value);
        pollTimer.value = null;
    }
    if (histRefreshTimer) {
        clearInterval(histRefreshTimer);
        histRefreshTimer = null;
    }
    for (const key of Object.keys(chartInstances.value)) {
        chartInstances.value[key].destroy();
    }
    chartInstances.value = {};
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Traffic Graphs</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Real-time and historical bandwidth monitoring</p>
                </div>
            </div>

            <!-- Tab Switcher -->
            <div class="flex items-center gap-1 bg-gray-100 dark:bg-gray-800 rounded-lg p-1 w-fit">
                <button
                    @click="activeTab = 'realtime'"
                    class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                    :class="activeTab === 'realtime'
                        ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm'
                        : 'text-gray-500 hover:text-gray-700'"
                >
                    Real-time
                </button>
                <button
                    @click="activeTab = 'historical'"
                    class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                    :class="activeTab === 'historical'
                        ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm'
                        : 'text-gray-500 hover:text-gray-700'"
                >
                    Historical
                </button>
            </div>

            <!-- ══════════════════════════════════════════════════════ -->
            <!-- REAL-TIME TAB                                         -->
            <!-- ══════════════════════════════════════════════════════ -->
            <template v-if="activeTab === 'realtime'">
                <!-- Controls -->
                <div class="flex items-center gap-3">
                    <button
                        @click="toggleShowAll"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors"
                        :class="showAll
                            ? 'bg-primary-50 text-primary-700 border-primary-200'
                            : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
                    >
                        {{ showAll ? 'Show Up Only' : 'Show All Interfaces' }}
                    </button>
                    <span class="text-xs text-gray-400">Polling every 3s</span>
                </div>

                <!-- Summary Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center">
                                <svg class="w-5 h-5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Total RX Rate</p>
                                <p class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ formatRate(totalRx) }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg bg-green-50 flex items-center justify-center">
                                <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18" />
                                </svg>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Total TX Rate</p>
                                <p class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ formatRate(totalTx) }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Interface Selector -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                    <p class="text-xs font-medium text-gray-500 uppercase tracking-wider mb-3">Toggle Interfaces</p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="iface in visibleInterfaces"
                            :key="iface.name"
                            @click="toggleInterface(iface.name)"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors"
                            :class="hiddenInterfaces[iface.name]
                                ? 'bg-gray-50 text-gray-400 border-gray-200'
                                : 'bg-primary-50 text-primary-700 border-primary-200'"
                        >
                            {{ iface.name }}
                            <span class="ml-1 text-[10px]" :class="iface.state === 'u/u' ? 'text-green-500' : 'text-red-400'">
                                {{ iface.state }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Per-interface Charts -->
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                    <div
                        v-for="iface in displayedInterfaces"
                        :key="iface.name"
                        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5"
                    >
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ iface.name }}</h3>
                                <p class="text-xs text-gray-500">
                                    {{ iface.type }} &middot; {{ iface.state }}
                                    <span v-if="iface.ip"> &middot; {{ iface.ip }}</span>
                                    <span v-if="iface.description"> &middot; {{ iface.description }}</span>
                                </p>
                            </div>
                            <div class="flex items-center gap-4 text-xs">
                                <span class="flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                                    RX: <span class="font-medium text-gray-900">{{ formatRate(currentRates[iface.name]?.rx || 0) }}</span>
                                </span>
                                <span class="flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-green-500"></span>
                                    TX: <span class="font-medium text-gray-900">{{ formatRate(currentRates[iface.name]?.tx || 0) }}</span>
                                </span>
                            </div>
                        </div>
                        <div class="h-48">
                            <canvas :id="'chart-' + iface.name.replace(/\\./g, '-')"></canvas>
                        </div>
                    </div>
                </div>

                <div v-if="displayedInterfaces.length === 0" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                    <p class="text-gray-500">No interfaces to display. Try toggling interfaces or showing all.</p>
                </div>
            </template>

            <!-- ══════════════════════════════════════════════════════ -->
            <!-- HISTORICAL TAB                                        -->
            <!-- ══════════════════════════════════════════════════════ -->
            <template v-if="activeTab === 'historical'">
                <!-- Controls -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-4">
                    <div class="flex flex-wrap items-center gap-4">
                        <!-- Interface selector -->
                        <div class="flex items-center gap-2">
                            <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Interface</label>
                            <select
                                v-model="histInterface"
                                class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg bg-white dark:bg-gray-700 dark:border-gray-600 dark:text-gray-200"
                            >
                                <option v-for="iface in interfaces" :key="iface.name" :value="iface.name">
                                    {{ iface.name }} ({{ iface.state }})
                                </option>
                            </select>
                        </div>

                        <!-- Period selector -->
                        <div class="flex items-center gap-1 bg-gray-100 dark:bg-gray-700 rounded-lg p-0.5">
                            <button
                                v-for="p in periods"
                                :key="p.value"
                                @click="histPeriod = p.value"
                                class="px-3 py-1.5 text-xs font-medium rounded-md transition-colors"
                                :class="histPeriod === p.value
                                    ? 'bg-white dark:bg-gray-600 text-gray-900 dark:text-gray-100 shadow-sm'
                                    : 'text-gray-500 hover:text-gray-700'"
                            >
                                {{ p.label }}
                            </button>
                        </div>

                        <!-- Auto-refresh toggle -->
                        <button
                            @click="toggleHistAutoRefresh"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors"
                            :class="histAutoRefresh
                                ? 'bg-green-50 text-green-700 border-green-200'
                                : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
                        >
                            {{ histAutoRefresh ? 'Auto-refresh ON' : 'Auto-refresh' }}
                        </button>

                        <!-- Manual refresh -->
                        <button
                            @click="fetchHistoricalData"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg border bg-white text-gray-700 border-gray-200 hover:bg-gray-50 transition-colors"
                            :disabled="histLoading"
                        >
                            {{ histLoading ? 'Loading...' : 'Refresh' }}
                        </button>
                    </div>
                </div>

                <!-- Error -->
                <div v-if="histError" class="bg-red-50 border border-red-200 rounded-xl p-4">
                    <p class="text-sm text-red-700">{{ histError }}</p>
                </div>

                <!-- Loading -->
                <div v-if="histLoading && !histData" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                    <div class="inline-flex items-center gap-2 text-sm text-gray-500">
                        <svg class="animate-spin h-4 w-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        Loading historical data...
                    </div>
                </div>

                <!-- Chart -->
                <div v-if="histData && histSvgData" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                            {{ histInterface }} &mdash; {{ periods.find(p => p.value === histPeriod)?.label }}
                        </h3>
                        <div class="flex items-center gap-4 text-xs">
                            <span class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-blue-500"></span> RX
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-green-500"></span> TX
                            </span>
                        </div>
                    </div>

                    <!-- SVG Chart -->
                    <div class="relative" @mouseleave="onSvgMouseLeave">
                        <svg
                            :viewBox="`0 0 ${svgWidth} ${svgHeight}`"
                            class="w-full h-auto"
                            preserveAspectRatio="xMidYMid meet"
                            @mousemove="onSvgMouseMove"
                        >
                            <!-- Grid lines -->
                            <line
                                v-for="(yl, i) in histSvgData.yLabels"
                                :key="'grid-' + i"
                                :x1="svgPadding.left"
                                :y1="yl.y"
                                :x2="svgWidth - svgPadding.right"
                                :y2="yl.y"
                                stroke="#e5e7eb"
                                stroke-width="1"
                                stroke-dasharray="4 4"
                            />

                            <!-- RX fill -->
                            <polygon
                                :points="histSvgData.rxFill"
                                fill="rgba(59, 130, 246, 0.08)"
                            />
                            <!-- TX fill -->
                            <polygon
                                :points="histSvgData.txFill"
                                fill="rgba(34, 197, 94, 0.08)"
                            />

                            <!-- RX line -->
                            <polyline
                                :points="histSvgData.rxPoints"
                                fill="none"
                                stroke="#3b82f6"
                                stroke-width="2"
                                stroke-linejoin="round"
                            />
                            <!-- TX line -->
                            <polyline
                                :points="histSvgData.txPoints"
                                fill="none"
                                stroke="#22c55e"
                                stroke-width="2"
                                stroke-linejoin="round"
                            />

                            <!-- Y-axis labels -->
                            <text
                                v-for="(yl, i) in histSvgData.yLabels"
                                :key="'ylabel-' + i"
                                :x="svgPadding.left - 8"
                                :y="yl.y + 4"
                                text-anchor="end"
                                class="fill-gray-400"
                                font-size="10"
                            >{{ yl.label }}</text>

                            <!-- X-axis labels -->
                            <text
                                v-for="(xl, i) in histSvgData.xLabels"
                                :key="'xlabel-' + i"
                                :x="xl.x"
                                :y="svgHeight - 8"
                                text-anchor="middle"
                                class="fill-gray-400"
                                font-size="10"
                            >{{ xl.label }}</text>

                            <!-- Axis lines -->
                            <line
                                :x1="svgPadding.left"
                                :y1="svgPadding.top"
                                :x2="svgPadding.left"
                                :y2="svgPadding.top + chartHeight"
                                stroke="#d1d5db"
                                stroke-width="1"
                            />
                            <line
                                :x1="svgPadding.left"
                                :y1="svgPadding.top + chartHeight"
                                :x2="svgWidth - svgPadding.right"
                                :y2="svgPadding.top + chartHeight"
                                stroke="#d1d5db"
                                stroke-width="1"
                            />
                        </svg>

                        <!-- Tooltip -->
                        <div
                            v-if="histTooltip.show"
                            class="absolute top-2 bg-gray-900 text-white text-xs rounded-lg px-3 py-2 pointer-events-none shadow-lg z-10"
                            :style="{ left: histTooltip.x + '%', transform: 'translateX(-50%)' }"
                        >
                            <div class="font-medium mb-1">{{ histTooltip.time }}</div>
                            <div class="flex items-center gap-2">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-400"></span> RX: {{ histTooltip.rx }}
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="w-1.5 h-1.5 rounded-full bg-green-400"></span> TX: {{ histTooltip.tx }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Summary Stats -->
                <div v-if="histData?.summary" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
                    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 text-center">
                        <p class="text-xs text-gray-500 mb-1">Peak RX</p>
                        <p class="text-sm font-semibold text-blue-600">{{ formatRate(histData.summary.peak_rx) }}</p>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 text-center">
                        <p class="text-xs text-gray-500 mb-1">Peak TX</p>
                        <p class="text-sm font-semibold text-green-600">{{ formatRate(histData.summary.peak_tx) }}</p>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 text-center">
                        <p class="text-xs text-gray-500 mb-1">Avg RX</p>
                        <p class="text-sm font-semibold text-blue-600">{{ formatRate(histData.summary.avg_rx) }}</p>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 text-center">
                        <p class="text-xs text-gray-500 mb-1">Avg TX</p>
                        <p class="text-sm font-semibold text-green-600">{{ formatRate(histData.summary.avg_tx) }}</p>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 text-center">
                        <p class="text-xs text-gray-500 mb-1">Total RX</p>
                        <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ formatBytes(histData.summary.total_rx) }}</p>
                    </div>
                    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 text-center">
                        <p class="text-xs text-gray-500 mb-1">Total TX</p>
                        <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ formatBytes(histData.summary.total_tx) }}</p>
                    </div>
                </div>

                <!-- No data state -->
                <div v-if="histData && !histSvgData" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                    <p class="text-gray-500">No historical data available for this interface and period. Metrics are collected every minute -- data will appear after the collector has been running.</p>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
