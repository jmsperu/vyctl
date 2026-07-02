<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    suricataStats: Object,
    crowdsecStats: Object,
    recentAlerts: Array,
    activeDecisions: Array,
    overview: Object,
});

// ── State ──
const activeTab = ref('overview');
const refreshing = ref(false);
const lastRefreshed = ref(null);
const suricataData = ref(props.suricataStats);
const crowdsecData = ref(props.crowdsecStats);
const alerts = ref(props.recentAlerts || []);
const decisions = ref(props.activeDecisions || []);

const tabs = [
    { key: 'overview', label: 'Overview' },
    { key: 'suricata', label: 'Suricata IDS' },
    { key: 'crowdsec', label: 'CrowdSec' },
];

// ── Chart refs ──
const alertTimelineChart = ref(null);
const severityChart = ref(null);
const crowdsecTimelineChart = ref(null);
const reasonChart = ref(null);
let alertTimelineInstance = null;
let severityInstance = null;
let crowdsecTimelineInstance = null;
let reasonInstance = null;

// ── Refresh handlers ──
async function refreshSuricata() {
    refreshing.value = true;
    try {
        const response = await fetch(route('security.refresh-suricata'));
        if (response.ok) {
            const data = await response.json();
            suricataData.value = data.stats;
            alerts.value = data.recentAlerts || [];
            lastRefreshed.value = new Date();
            renderSuricataCharts();
        }
    } catch (e) {
        console.error('Suricata refresh failed:', e);
    } finally {
        refreshing.value = false;
    }
}

async function refreshCrowdsec() {
    refreshing.value = true;
    try {
        const response = await fetch(route('security.refresh-crowdsec'));
        if (response.ok) {
            const data = await response.json();
            crowdsecData.value = data.stats;
            decisions.value = data.activeDecisions || [];
            lastRefreshed.value = new Date();
            renderCrowdsecCharts();
        }
    } catch (e) {
        console.error('CrowdSec refresh failed:', e);
    } finally {
        refreshing.value = false;
    }
}

async function refreshAll() {
    refreshing.value = true;
    await Promise.all([refreshSuricata(), refreshCrowdsec()]);
    refreshing.value = false;
}

// ── Chart rendering ──
function renderSuricataCharts() {
    // Alert Timeline
    if (alertTimelineInstance) alertTimelineInstance.destroy();
    const timelineEl = alertTimelineChart.value;
    if (timelineEl && suricataData.value?.timeline?.length) {
        alertTimelineInstance = new Chart(timelineEl, {
            type: 'bar',
            data: {
                labels: suricataData.value.timeline.map(t => t.hour),
                datasets: [{
                    label: 'Alerts',
                    data: suricataData.value.timeline.map(t => t.count),
                    backgroundColor: 'rgba(239, 68, 68, 0.5)',
                    borderColor: 'rgb(239, 68, 68)',
                    borderWidth: 1,
                    borderRadius: 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                    x: { grid: { display: false } },
                },
            },
        });
    }

    // Severity breakdown
    if (severityInstance) severityInstance.destroy();
    const sevEl = severityChart.value;
    if (sevEl && suricataData.value?.by_severity) {
        const sev = suricataData.value.by_severity;
        severityInstance = new Chart(sevEl, {
            type: 'doughnut',
            data: {
                labels: ['High', 'Medium', 'Low'],
                datasets: [{
                    data: [sev.high, sev.medium, sev.low],
                    backgroundColor: ['#ef4444', '#f59e0b', '#3b82f6'],
                    borderWidth: 0,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: { position: 'bottom', labels: { padding: 12, usePointStyle: true } },
                },
            },
        });
    }
}

function renderCrowdsecCharts() {
    // Decision timeline
    if (crowdsecTimelineInstance) crowdsecTimelineInstance.destroy();
    const timelineEl = crowdsecTimelineChart.value;
    if (timelineEl && crowdsecData.value?.timeline?.length) {
        crowdsecTimelineInstance = new Chart(timelineEl, {
            type: 'bar',
            data: {
                labels: crowdsecData.value.timeline.map(t => t.day),
                datasets: [{
                    label: 'Decisions',
                    data: crowdsecData.value.timeline.map(t => t.count),
                    backgroundColor: 'rgba(168, 85, 247, 0.5)',
                    borderColor: 'rgb(168, 85, 247)',
                    borderWidth: 1,
                    borderRadius: 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                    x: { grid: { display: false } },
                },
            },
        });
    }

    // Ban reasons
    if (reasonInstance) reasonInstance.destroy();
    const reasonEl = reasonChart.value;
    if (reasonEl && crowdsecData.value?.by_reason) {
        const reasons = crowdsecData.value.by_reason;
        const labels = Object.keys(reasons).map(r => r.length > 30 ? r.substring(0, 30) + '...' : r);
        reasonInstance = new Chart(reasonEl, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Count',
                    data: Object.values(reasons),
                    backgroundColor: 'rgba(168, 85, 247, 0.5)',
                    borderColor: 'rgb(168, 85, 247)',
                    borderWidth: 1,
                    borderRadius: 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: { legend: { display: false } },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 } },
                    y: { grid: { display: false } },
                },
            },
        });
    }
}

onMounted(() => {
    renderSuricataCharts();
    renderCrowdsecCharts();
});

onUnmounted(() => {
    if (alertTimelineInstance) alertTimelineInstance.destroy();
    if (severityInstance) severityInstance.destroy();
    if (crowdsecTimelineInstance) crowdsecTimelineInstance.destroy();
    if (reasonInstance) reasonInstance.destroy();
});

// ── Helpers ──
function severityColor(severity) {
    if (severity === 1) return 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300';
    if (severity === 2) return 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300';
    return 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300';
}

function severityLabel(severity) {
    if (severity === 1) return 'High';
    if (severity === 2) return 'Medium';
    return 'Low';
}

function trendIcon(trend) {
    if (trend === 'up') return { arrow: 'M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25', color: 'text-red-500' };
    if (trend === 'down') return { arrow: 'M4.5 4.5l15 15m0 0V8.25m0 11.25H8.25', color: 'text-green-500' };
    return { arrow: 'M17.25 8.25L21 12m0 0l-3.75 3.75M21 12H3', color: 'text-gray-500' };
}

const overviewData = computed(() => props.overview || {});
const trend = computed(() => trendIcon(overviewData.value.trend));

const topAttackers = computed(() => {
    if (!suricataData.value?.top_attackers) return [];
    return Object.entries(suricataData.value.top_attackers).map(([ip, count]) => ({ ip, count }));
});

const topSignatures = computed(() => {
    return (suricataData.value?.top_signatures || []).slice(0, 10);
});

const topBannedIps = computed(() => {
    if (!crowdsecData.value?.top_banned_ips) return [];
    return Object.entries(crowdsecData.value.top_banned_ips).map(([ip, count]) => ({ ip, count }));
});
</script>

<template>
    <div>
        <!-- Page header -->
        <div class="mb-6 flex items-start justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Security Dashboard</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="refreshAll"
                :disabled="refreshing"
                class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-lg disabled:opacity-50 transition-colors"
            >
                <svg :class="{ 'animate-spin': refreshing }" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" />
                </svg>
                {{ refreshing ? 'Syncing...' : 'Sync from Node' }}
            </button>
        </div>

        <!-- Tabs -->
        <div class="mb-6 border-b border-gray-200 dark:border-gray-700">
            <nav class="-mb-px flex gap-6">
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    @click="activeTab = tab.key"
                    :class="[
                        activeTab === tab.key
                            ? 'border-primary-500 text-primary-600 dark:text-primary-400'
                            : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 hover:border-gray-300',
                        'whitespace-nowrap border-b-2 pb-3 px-1 text-sm font-medium transition-colors'
                    ]"
                >
                    {{ tab.label }}
                </button>
            </nav>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- OVERVIEW TAB                                            -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'overview'">
            <!-- Summary cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <!-- Alerts 24h -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Alerts (24h)</div>
                            <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ overviewData.alerts_24h || 0 }}</div>
                        </div>
                        <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-red-50 dark:bg-red-900/30 flex items-center justify-center">
                            <svg class="w-5 h-5 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Active Bans -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Active Bans</div>
                            <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ overviewData.active_bans || 0 }}</div>
                        </div>
                        <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-purple-50 dark:bg-purple-900/30 flex items-center justify-center">
                            <svg class="w-5 h-5 text-purple-600 dark:text-purple-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Top Threat -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="flex items-center justify-between">
                        <div class="min-w-0">
                            <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Top Threat</div>
                            <div class="mt-1 text-sm font-semibold text-gray-900 dark:text-gray-100 truncate">
                                {{ overviewData.top_threat?.signature || 'None' }}
                            </div>
                            <div v-if="overviewData.top_threat" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                {{ overviewData.top_threat.count }} occurrences
                            </div>
                        </div>
                        <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-orange-50 dark:bg-orange-900/30 flex items-center justify-center">
                            <svg class="w-5 h-5 text-orange-600 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0-10.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.75c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.57-.598-3.75h-.152c-3.196 0-6.1-1.25-8.25-3.286Z" />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Threat Trend -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Threat Trend</div>
                            <div class="mt-1 flex items-center gap-2">
                                <span class="text-lg font-semibold text-gray-900 dark:text-gray-100 capitalize">{{ overviewData.trend || 'stable' }}</span>
                                <svg :class="trend.color" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" :d="trend.arrow" />
                                </svg>
                            </div>
                        </div>
                        <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-gray-50 dark:bg-gray-700 flex items-center justify-center">
                            <svg class="w-5 h-5 text-gray-600 dark:text-gray-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                            </svg>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts row -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <!-- Suricata Alert Timeline -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Suricata Alert Timeline (24h)</h3>
                    </div>
                    <div class="p-5">
                        <div class="h-48">
                            <canvas ref="alertTimelineChart"></canvas>
                        </div>
                        <div v-if="!suricataData?.timeline?.length" class="flex items-center justify-center h-48 text-sm text-gray-400 dark:text-gray-500">
                            No alert data available. Click "Sync from Node" to fetch.
                        </div>
                    </div>
                </div>

                <!-- CrowdSec Decision Timeline -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">CrowdSec Decisions (7 days)</h3>
                    </div>
                    <div class="p-5">
                        <div class="h-48">
                            <canvas ref="crowdsecTimelineChart"></canvas>
                        </div>
                        <div v-if="!crowdsecData?.timeline?.length" class="flex items-center justify-center h-48 text-sm text-gray-400 dark:text-gray-500">
                            No decision data available. Click "Sync from Node" to fetch.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent alerts + active decisions side by side -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Recent Suricata Alerts -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Recent IDS Alerts</h3>
                        <span class="text-xs text-gray-400 dark:text-gray-500">{{ alerts.length }} shown</span>
                    </div>
                    <div class="divide-y divide-gray-100 dark:divide-gray-700 max-h-80 overflow-y-auto">
                        <div v-for="alert in alerts.slice(0, 10)" :key="alert.id" class="px-5 py-3 flex items-start gap-3">
                            <span :class="severityColor(alert.severity)" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium flex-shrink-0 mt-0.5">
                                {{ severityLabel(alert.severity) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{{ alert.signature || 'Unknown' }}</div>
                                <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                    {{ alert.src_ip }}{{ alert.src_port ? ':' + alert.src_port : '' }}
                                    &rarr;
                                    {{ alert.dest_ip }}{{ alert.dest_port ? ':' + alert.dest_port : '' }}
                                </div>
                            </div>
                            <span class="text-xs text-gray-400 dark:text-gray-500 flex-shrink-0 whitespace-nowrap">{{ alert.time_ago }}</span>
                        </div>
                        <div v-if="!alerts.length" class="px-5 py-8 text-center text-sm text-gray-400 dark:text-gray-500">
                            No alerts yet. Sync from node to import Suricata alerts.
                        </div>
                    </div>
                </div>

                <!-- Active CrowdSec Decisions -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Active Bans (CrowdSec)</h3>
                        <span class="text-xs text-gray-400 dark:text-gray-500">{{ decisions.length }} active</span>
                    </div>
                    <div class="divide-y divide-gray-100 dark:divide-gray-700 max-h-80 overflow-y-auto">
                        <div v-for="decision in decisions.slice(0, 10)" :key="decision.id" class="px-5 py-3 flex items-start gap-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300 flex-shrink-0 mt-0.5">
                                {{ decision.type || 'ban' }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium text-gray-900 dark:text-gray-100 font-mono">{{ decision.value }}</div>
                                <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 truncate">{{ decision.reason || 'Manual' }}</div>
                            </div>
                            <div class="text-right flex-shrink-0">
                                <div class="text-xs text-gray-400 dark:text-gray-500">{{ decision.started_ago }}</div>
                                <div v-if="decision.expires_in" class="text-xs text-gray-400 dark:text-gray-500">exp. {{ decision.expires_in }}</div>
                            </div>
                        </div>
                        <div v-if="!decisions.length" class="px-5 py-8 text-center text-sm text-gray-400 dark:text-gray-500">
                            No active bans. Sync from node to import CrowdSec decisions.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- SURICATA TAB                                            -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'suricata'">
            <!-- Stats row -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Total Alerts (24h)</div>
                    <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ suricataData?.total || 0 }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">High Severity</div>
                    <div class="mt-1 text-2xl font-bold text-red-600 dark:text-red-400">{{ suricataData?.by_severity?.high || 0 }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Unique Source IPs</div>
                    <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ topAttackers.length }}</div>
                </div>
            </div>

            <!-- Charts row -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <!-- Severity Breakdown -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Severity Breakdown</h3>
                    </div>
                    <div class="p-5">
                        <div class="h-48">
                            <canvas ref="severityChart"></canvas>
                        </div>
                        <div v-if="!suricataData?.total" class="flex items-center justify-center h-48 text-sm text-gray-400 dark:text-gray-500">
                            No data
                        </div>
                    </div>
                </div>

                <!-- Top Attackers -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Top Attackers (24h)</h3>
                    </div>
                    <div class="divide-y divide-gray-100 dark:divide-gray-700 max-h-64 overflow-y-auto">
                        <div v-for="(attacker, idx) in topAttackers" :key="attacker.ip" class="px-5 py-2.5 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-mono text-gray-400 dark:text-gray-500 w-5">{{ idx + 1 }}</span>
                                <span class="text-sm font-mono text-gray-900 dark:text-gray-100">{{ attacker.ip }}</span>
                            </div>
                            <span class="text-sm font-medium text-gray-600 dark:text-gray-400">{{ attacker.count }}</span>
                        </div>
                        <div v-if="!topAttackers.length" class="px-5 py-6 text-center text-sm text-gray-400 dark:text-gray-500">No data</div>
                    </div>
                </div>

                <!-- Top Signatures -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Top Signatures (24h)</h3>
                    </div>
                    <div class="divide-y divide-gray-100 dark:divide-gray-700 max-h-64 overflow-y-auto">
                        <div v-for="sig in topSignatures" :key="sig.signature" class="px-5 py-2.5 flex items-center gap-3">
                            <span :class="severityColor(sig.severity)" class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium flex-shrink-0">
                                {{ severityLabel(sig.severity) }}
                            </span>
                            <span class="text-sm text-gray-900 dark:text-gray-100 truncate flex-1">{{ sig.signature }}</span>
                            <span class="text-sm font-medium text-gray-600 dark:text-gray-400 flex-shrink-0">{{ sig.count }}</span>
                        </div>
                        <div v-if="!topSignatures.length" class="px-5 py-6 text-center text-sm text-gray-400 dark:text-gray-500">No data</div>
                    </div>
                </div>
            </div>

            <!-- Full Alert Table -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Recent Alerts</h3>
                    <button
                        @click="refreshSuricata"
                        :disabled="refreshing"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-600 dark:text-gray-400 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg disabled:opacity-50 transition-colors"
                    >
                        <svg :class="{ 'animate-spin': refreshing }" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" />
                        </svg>
                        Refresh
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Time</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Severity</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Signature</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Source</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Destination</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Protocol</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="alert in alerts" :key="alert.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">{{ alert.time_ago }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span :class="severityColor(alert.severity)" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium">
                                        {{ severityLabel(alert.severity) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-900 dark:text-gray-100 max-w-xs truncate">{{ alert.signature || '-' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap font-mono text-xs text-gray-700 dark:text-gray-300">
                                    {{ alert.src_ip }}{{ alert.src_port ? ':' + alert.src_port : '' }}
                                </td>
                                <td class="px-5 py-3 whitespace-nowrap font-mono text-xs text-gray-700 dark:text-gray-300">
                                    {{ alert.dest_ip }}{{ alert.dest_port ? ':' + alert.dest_port : '' }}
                                </td>
                                <td class="px-5 py-3 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400 uppercase">{{ alert.protocol || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div v-if="!alerts.length" class="px-5 py-12 text-center text-sm text-gray-400 dark:text-gray-500">
                        No Suricata alerts found. Click "Sync from Node" to import alerts from the VyOS node.
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- CROWDSEC TAB                                            -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'crowdsec'">
            <!-- Stats row -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Active Bans</div>
                    <div class="mt-1 text-2xl font-bold text-purple-600 dark:text-purple-400">{{ crowdsecData?.active_bans || 0 }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Unique Banned IPs</div>
                    <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ topBannedIps.length }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Ban Scenarios</div>
                    <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ Object.keys(crowdsecData?.by_reason || {}).length }}</div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <!-- Ban Reasons chart -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Ban Reasons</h3>
                    </div>
                    <div class="p-5">
                        <div class="h-48">
                            <canvas ref="reasonChart"></canvas>
                        </div>
                        <div v-if="!Object.keys(crowdsecData?.by_reason || {}).length" class="flex items-center justify-center h-48 text-sm text-gray-400 dark:text-gray-500">
                            No data
                        </div>
                    </div>
                </div>

                <!-- Top Banned IPs -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Top Banned IPs</h3>
                    </div>
                    <div class="divide-y divide-gray-100 dark:divide-gray-700 max-h-64 overflow-y-auto">
                        <div v-for="(banned, idx) in topBannedIps" :key="banned.ip" class="px-5 py-2.5 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-mono text-gray-400 dark:text-gray-500 w-5">{{ idx + 1 }}</span>
                                <span class="text-sm font-mono text-gray-900 dark:text-gray-100">{{ banned.ip }}</span>
                            </div>
                            <span class="text-sm font-medium text-gray-600 dark:text-gray-400">{{ banned.count }}</span>
                        </div>
                        <div v-if="!topBannedIps.length" class="px-5 py-6 text-center text-sm text-gray-400 dark:text-gray-500">No data</div>
                    </div>
                </div>
            </div>

            <!-- Full Decisions Table -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Active Decisions</h3>
                    <button
                        @click="refreshCrowdsec"
                        :disabled="refreshing"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-600 dark:text-gray-400 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg disabled:opacity-50 transition-colors"
                    >
                        <svg :class="{ 'animate-spin': refreshing }" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" />
                        </svg>
                        Refresh
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">IP / Range</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Type</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Reason</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Origin</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Started</th>
                                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Expires</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="decision in decisions" :key="decision.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 whitespace-nowrap font-mono text-sm text-gray-900 dark:text-gray-100">{{ decision.value }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300">
                                        {{ decision.type || 'ban' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300 max-w-xs truncate">{{ decision.reason || '-' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">{{ decision.origin || '-' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">{{ decision.started_ago }}</td>
                                <td class="px-5 py-3 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">{{ decision.expires_in || 'never' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div v-if="!decisions.length" class="px-5 py-12 text-center text-sm text-gray-400 dark:text-gray-500">
                        No CrowdSec decisions found. Click "Sync from Node" to import decisions from the CrowdSec LAPI.
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
