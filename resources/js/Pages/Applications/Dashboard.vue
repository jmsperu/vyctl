<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    topApps: Array,
    categoryBreakdown: Array,
    topTalkers: Array,
    bandwidthTimeline: Array,
    userApps: Object,
    totalBytes: Number,
    totalFlows: Number,
    ntopngConnected: Boolean,
    error: String,
});

const activeTab = ref('overview');
const selectedUser = ref(null);
const refreshInterval = ref(null);
const isRefreshing = ref(false);

// Category colors
const categoryColors = {
    'Streaming': 'bg-red-500',
    'Social Media': 'bg-blue-500',
    'Business': 'bg-green-500',
    'Cloud': 'bg-purple-500',
    'Web': 'bg-yellow-500',
    'Email': 'bg-cyan-500',
    'P2P': 'bg-orange-500',
    'Gaming': 'bg-pink-500',
    'VPN/Tunnel': 'bg-indigo-500',
    'File Transfer': 'bg-teal-500',
    'Other': 'bg-gray-500',
};

const categoryTextColors = {
    'Streaming': 'text-red-400',
    'Social Media': 'text-blue-400',
    'Business': 'text-green-400',
    'Cloud': 'text-purple-400',
    'Web': 'text-yellow-400',
    'Email': 'text-cyan-400',
    'P2P': 'text-orange-400',
    'Gaming': 'text-pink-400',
    'VPN/Tunnel': 'text-indigo-400',
    'File Transfer': 'text-teal-400',
    'Other': 'text-gray-400',
};

const categoryBadgeColors = {
    'Streaming': 'bg-red-500/20 text-red-300',
    'Social Media': 'bg-blue-500/20 text-blue-300',
    'Business': 'bg-green-500/20 text-green-300',
    'Cloud': 'bg-purple-500/20 text-purple-300',
    'Web': 'bg-yellow-500/20 text-yellow-300',
    'Email': 'bg-cyan-500/20 text-cyan-300',
    'P2P': 'bg-orange-500/20 text-orange-300',
    'Gaming': 'bg-pink-500/20 text-pink-300',
    'VPN/Tunnel': 'bg-indigo-500/20 text-indigo-300',
    'File Transfer': 'bg-teal-500/20 text-teal-300',
    'Other': 'bg-gray-500/20 text-gray-300',
};

function formatBytes(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(1024));
    return (bytes / Math.pow(1024, i)).toFixed(i > 1 ? 1 : 0) + ' ' + units[i];
}

function formatNumber(num) {
    if (!num) return '0';
    if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M';
    if (num >= 1000) return (num / 1000).toFixed(1) + 'K';
    return num.toString();
}

function percentOfTotal(app) {
    const total = (app.bytes_sent || 0) + (app.bytes_rcvd || 0);
    if (!props.totalBytes || props.totalBytes === 0) return 0;
    return ((total / props.totalBytes) * 100).toFixed(1);
}

function categoryPercent(cat) {
    if (!props.totalBytes || props.totalBytes === 0) return 0;
    return ((cat.bytes / props.totalBytes) * 100).toFixed(1);
}

// Bar width for category breakdown
function categoryBarWidth(cat) {
    const maxBytes = Math.max(...(props.categoryBreakdown || []).map(c => c.bytes), 1);
    return ((cat.bytes / maxBytes) * 100).toFixed(1) + '%';
}

// Top talkers
const sortedTalkers = computed(() => {
    return [...(props.topTalkers || [])].sort((a, b) => {
        const aTotal = (a.bytes_sent || 0) + (a.bytes_rcvd || 0);
        const bTotal = (b.bytes_sent || 0) + (b.bytes_rcvd || 0);
        return bTotal - aTotal;
    });
});

// User apps
const userAppsList = computed(() => {
    if (!props.userApps) return [];
    return Object.entries(props.userApps).map(([ip, data]) => ({
        ip,
        name: data.name || ip,
        apps: data.apps || {},
    }));
});

// Timeline max value for chart scaling
const timelineMax = computed(() => {
    if (!props.bandwidthTimeline || !props.bandwidthTimeline.length) return 1;
    let max = 0;
    for (const point of props.bandwidthTimeline) {
        let sum = 0;
        for (const [key, val] of Object.entries(point)) {
            if (key !== 'timestamp' && key !== 'label') {
                sum += val;
            }
        }
        max = Math.max(max, sum);
    }
    return max || 1;
});

// Timeline apps for legend
const timelineApps = computed(() => {
    if (!props.bandwidthTimeline || !props.bandwidthTimeline.length) return [];
    const apps = new Set();
    for (const point of props.bandwidthTimeline) {
        for (const key of Object.keys(point)) {
            if (key !== 'timestamp' && key !== 'label') {
                apps.add(key);
            }
        }
    }
    return Array.from(apps);
});

const timelineAppColors = [
    'bg-red-500', 'bg-blue-500', 'bg-green-500',
    'bg-orange-500', 'bg-yellow-500', 'bg-purple-500',
    'bg-pink-500', 'bg-cyan-500', 'bg-indigo-500',
    'bg-teal-500',
];

function timelineBarSegments(point) {
    const segments = [];
    const total = timelineMax.value;
    for (const [idx, app] of timelineApps.value.entries()) {
        const val = point[app] || 0;
        segments.push({
            app,
            value: val,
            height: ((val / total) * 100).toFixed(1) + '%',
            color: timelineAppColors[idx % timelineAppColors.length],
        });
    }
    return segments;
}

function refresh() {
    isRefreshing.value = true;
    router.reload({
        only: ['topApps', 'categoryBreakdown', 'topTalkers', 'bandwidthTimeline', 'userApps', 'totalBytes', 'totalFlows'],
        onFinish: () => { isRefreshing.value = false; },
    });
}

onMounted(() => {
    refreshInterval.value = setInterval(refresh, 60000);
});

onUnmounted(() => {
    if (refreshInterval.value) clearInterval(refreshInterval.value);
});
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Application Control</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <div class="flex items-center gap-3">
                <span v-if="ntopngConnected" class="inline-flex items-center gap-1.5 text-xs font-medium text-green-400">
                    <span class="w-2 h-2 bg-green-400 rounded-full animate-pulse"></span>
                    ntopng Connected
                </span>
                <span v-else class="inline-flex items-center gap-1.5 text-xs font-medium text-yellow-400">
                    <span class="w-2 h-2 bg-yellow-400 rounded-full"></span>
                    Using Cached Data
                </span>
                <button
                    @click="refresh"
                    :disabled="isRefreshing"
                    class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                >
                    {{ isRefreshing ? 'Refreshing...' : 'Refresh' }}
                </button>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 p-6 mb-6">
            <h3 class="font-medium text-red-800 dark:text-red-300">Error</h3>
            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ error }}</p>
        </div>

        <!-- Tabs -->
        <div class="flex gap-1 mb-6 bg-gray-100 dark:bg-gray-800 rounded-lg p-1 w-fit">
            <button
                v-for="tab in ['overview', 'applications', 'users', 'timeline']"
                :key="tab"
                @click="activeTab = tab"
                :class="[
                    'px-4 py-2 text-sm font-medium rounded-md transition-colors capitalize',
                    activeTab === tab
                        ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm'
                        : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'
                ]"
            >
                {{ tab }}
            </button>
        </div>

        <!-- Overview Tab -->
        <div v-if="activeTab === 'overview'">
            <!-- Summary Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Bandwidth</div>
                    <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ formatBytes(totalBytes) }}</div>
                    <p class="text-xs text-gray-400 mt-1">Current observation window</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Active Flows</div>
                    <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ formatNumber(totalFlows) }}</div>
                    <p class="text-xs text-gray-400 mt-1">Detected application flows</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Applications</div>
                    <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ topApps?.length || 0 }}</div>
                    <p class="text-xs text-gray-400 mt-1">Unique applications detected</p>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Categories</div>
                    <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ categoryBreakdown?.length || 0 }}</div>
                    <p class="text-xs text-gray-400 mt-1">Application categories</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Top Applications -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Top Applications by Bandwidth</h2>
                    <div v-if="!topApps?.length" class="text-sm text-gray-400 py-8 text-center">No application data available.</div>
                    <div v-else class="space-y-3">
                        <div v-for="(app, idx) in topApps.slice(0, 10)" :key="app.application" class="flex items-center gap-3">
                            <span class="text-xs text-gray-400 w-5 text-right">#{{ idx + 1 }}</span>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between mb-1">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{{ app.application }}</span>
                                        <span
                                            :class="categoryBadgeColors[app.category] || categoryBadgeColors['Other']"
                                            class="text-[10px] font-medium px-1.5 py-0.5 rounded-full whitespace-nowrap"
                                        >{{ app.category }}</span>
                                    </div>
                                    <span class="text-sm text-gray-500 dark:text-gray-400 whitespace-nowrap ml-2">
                                        {{ formatBytes((app.bytes_sent || 0) + (app.bytes_rcvd || 0)) }}
                                    </span>
                                </div>
                                <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-2">
                                    <div
                                        :class="categoryColors[app.category] || 'bg-gray-500'"
                                        class="h-2 rounded-full transition-all duration-500"
                                        :style="{ width: percentOfTotal(app) + '%' }"
                                    ></div>
                                </div>
                            </div>
                            <span class="text-xs text-gray-400 w-12 text-right">{{ percentOfTotal(app) }}%</span>
                        </div>
                    </div>
                </div>

                <!-- Category Breakdown -->
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Category Breakdown</h2>
                    <div v-if="!categoryBreakdown?.length" class="text-sm text-gray-400 py-8 text-center">No category data available.</div>
                    <div v-else class="space-y-4">
                        <div v-for="cat in categoryBreakdown" :key="cat.category">
                            <div class="flex items-center justify-between mb-1.5">
                                <div class="flex items-center gap-2">
                                    <span
                                        :class="categoryColors[cat.category] || 'bg-gray-500'"
                                        class="w-3 h-3 rounded-full"
                                    ></span>
                                    <span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ cat.category }}</span>
                                    <span class="text-xs text-gray-400">({{ cat.app_count }} apps)</span>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-xs text-gray-400">{{ formatNumber(cat.flows) }} flows</span>
                                    <span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ formatBytes(cat.bytes) }}</span>
                                </div>
                            </div>
                            <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-3">
                                <div
                                    :class="categoryColors[cat.category] || 'bg-gray-500'"
                                    class="h-3 rounded-full transition-all duration-500"
                                    :style="{ width: categoryBarWidth(cat) }"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Top Talkers -->
            <div class="mt-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Top Talkers (IPs by Bandwidth)</h2>
                <div v-if="!sortedTalkers.length" class="text-sm text-gray-400 py-8 text-center">No top talker data available.</div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                <th class="pb-3 font-medium">#</th>
                                <th class="pb-3 font-medium">IP Address</th>
                                <th class="pb-3 font-medium">Hostname</th>
                                <th class="pb-3 font-medium text-right">Upload</th>
                                <th class="pb-3 font-medium text-right">Download</th>
                                <th class="pb-3 font-medium text-right">Total</th>
                                <th class="pb-3 font-medium text-right">Flows</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(talker, idx) in sortedTalkers"
                                :key="talker.ip"
                                class="border-b border-gray-100 dark:border-gray-700/50 hover:bg-gray-50 dark:hover:bg-gray-700/30"
                            >
                                <td class="py-3 text-gray-400">{{ idx + 1 }}</td>
                                <td class="py-3 font-mono text-gray-900 dark:text-gray-100">{{ talker.ip }}</td>
                                <td class="py-3 text-gray-500 dark:text-gray-400">{{ talker.name || '—' }}</td>
                                <td class="py-3 text-right text-gray-500 dark:text-gray-400">{{ formatBytes(talker.bytes_sent) }}</td>
                                <td class="py-3 text-right text-gray-500 dark:text-gray-400">{{ formatBytes(talker.bytes_rcvd) }}</td>
                                <td class="py-3 text-right font-medium text-gray-900 dark:text-gray-100">
                                    {{ formatBytes((talker.bytes_sent || 0) + (talker.bytes_rcvd || 0)) }}
                                </td>
                                <td class="py-3 text-right text-gray-500 dark:text-gray-400">{{ formatNumber(talker.flows) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Applications Tab -->
        <div v-if="activeTab === 'applications'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">All Detected Applications</h2>
                <div v-if="!topApps?.length" class="text-sm text-gray-400 py-8 text-center">No application data available.</div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                <th class="pb-3 font-medium">Application</th>
                                <th class="pb-3 font-medium">Category</th>
                                <th class="pb-3 font-medium text-right">Upload</th>
                                <th class="pb-3 font-medium text-right">Download</th>
                                <th class="pb-3 font-medium text-right">Total</th>
                                <th class="pb-3 font-medium text-right">Flows</th>
                                <th class="pb-3 font-medium text-right">% of Traffic</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="app in topApps"
                                :key="app.application"
                                class="border-b border-gray-100 dark:border-gray-700/50 hover:bg-gray-50 dark:hover:bg-gray-700/30"
                            >
                                <td class="py-3">
                                    <span class="font-medium text-gray-900 dark:text-gray-100">{{ app.application }}</span>
                                </td>
                                <td class="py-3">
                                    <span
                                        :class="categoryBadgeColors[app.category] || categoryBadgeColors['Other']"
                                        class="text-xs font-medium px-2 py-0.5 rounded-full"
                                    >{{ app.category }}</span>
                                </td>
                                <td class="py-3 text-right text-gray-500 dark:text-gray-400">{{ formatBytes(app.bytes_sent) }}</td>
                                <td class="py-3 text-right text-gray-500 dark:text-gray-400">{{ formatBytes(app.bytes_rcvd) }}</td>
                                <td class="py-3 text-right font-medium text-gray-900 dark:text-gray-100">
                                    {{ formatBytes((app.bytes_sent || 0) + (app.bytes_rcvd || 0)) }}
                                </td>
                                <td class="py-3 text-right text-gray-500 dark:text-gray-400">{{ formatNumber(app.flows) }}</td>
                                <td class="py-3 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <div class="w-16 bg-gray-100 dark:bg-gray-700 rounded-full h-1.5">
                                            <div
                                                :class="categoryColors[app.category] || 'bg-gray-500'"
                                                class="h-1.5 rounded-full"
                                                :style="{ width: Math.min(percentOfTotal(app), 100) + '%' }"
                                            ></div>
                                        </div>
                                        <span class="text-xs text-gray-400 w-10 text-right">{{ percentOfTotal(app) }}%</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Users Tab -->
        <div v-if="activeTab === 'users'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Per-User / IP Application Usage</h2>
                <div v-if="!userAppsList.length" class="text-sm text-gray-400 py-8 text-center">No per-user application data available.</div>
                <div v-else class="space-y-4">
                    <div
                        v-for="user in userAppsList"
                        :key="user.ip"
                        class="border border-gray-200 dark:border-gray-700 rounded-lg"
                    >
                        <button
                            @click="selectedUser = selectedUser === user.ip ? null : user.ip"
                            class="w-full flex items-center justify-between p-4 hover:bg-gray-50 dark:hover:bg-gray-700/30 transition-colors"
                        >
                            <div class="flex items-center gap-3">
                                <span class="w-8 h-8 bg-primary-500/20 text-primary-400 rounded-full flex items-center justify-center text-xs font-bold">
                                    {{ user.name.charAt(0).toUpperCase() }}
                                </span>
                                <div class="text-left">
                                    <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ user.name }}</div>
                                    <div class="text-xs text-gray-400 font-mono">{{ user.ip }}</div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs text-gray-400">{{ Object.keys(user.apps).length }} apps</span>
                                <svg
                                    :class="selectedUser === user.ip ? 'rotate-180' : ''"
                                    class="w-4 h-4 text-gray-400 transition-transform"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </div>
                        </button>
                        <div v-if="selectedUser === user.ip" class="border-t border-gray-200 dark:border-gray-700 p-4">
                            <div class="space-y-2">
                                <div
                                    v-for="(pct, appName) in user.apps"
                                    :key="appName"
                                    class="flex items-center gap-3"
                                >
                                    <span class="text-sm text-gray-900 dark:text-gray-100 w-32 truncate">{{ appName }}</span>
                                    <div class="flex-1 bg-gray-100 dark:bg-gray-700 rounded-full h-2">
                                        <div
                                            class="bg-primary-500 h-2 rounded-full transition-all"
                                            :style="{ width: (typeof pct === 'number' && pct > 100 ? (pct / Math.max(...Object.values(user.apps)) * 100) : pct) + '%' }"
                                        ></div>
                                    </div>
                                    <span class="text-xs text-gray-400 w-16 text-right">
                                        {{ typeof pct === 'number' && pct > 100 ? formatBytes(pct) : pct + '%' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Timeline Tab -->
        <div v-if="activeTab === 'timeline'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Bandwidth Timeline by Application</h2>

                <!-- Legend -->
                <div v-if="timelineApps.length" class="flex flex-wrap gap-3 mb-4">
                    <div v-for="(app, idx) in timelineApps" :key="app" class="flex items-center gap-1.5">
                        <span :class="timelineAppColors[idx % timelineAppColors.length]" class="w-3 h-3 rounded-sm"></span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ app }}</span>
                    </div>
                </div>

                <div v-if="!bandwidthTimeline?.length" class="text-sm text-gray-400 py-8 text-center">No timeline data available.</div>
                <div v-else class="flex items-end gap-1" style="height: 250px;">
                    <div
                        v-for="(point, idx) in bandwidthTimeline"
                        :key="idx"
                        class="flex-1 flex flex-col justify-end h-full group relative"
                    >
                        <div class="flex flex-col justify-end h-full">
                            <div
                                v-for="segment in timelineBarSegments(point)"
                                :key="segment.app"
                                :class="segment.color"
                                class="w-full rounded-t-sm opacity-80 group-hover:opacity-100 transition-opacity"
                                :style="{ height: segment.height }"
                                :title="segment.app + ': ' + formatBytes(segment.value)"
                            ></div>
                        </div>
                        <div class="text-[9px] text-gray-400 text-center mt-1 truncate">
                            {{ point.label }}
                        </div>

                        <!-- Tooltip on hover -->
                        <div class="hidden group-hover:block absolute bottom-full left-1/2 -translate-x-1/2 mb-2 z-10">
                            <div class="bg-gray-900 text-white text-xs rounded-lg p-2 whitespace-nowrap shadow-lg">
                                <div class="font-medium mb-1">{{ point.label }}</div>
                                <div
                                    v-for="segment in timelineBarSegments(point).filter(s => s.value > 0)"
                                    :key="segment.app"
                                    class="flex items-center gap-1.5"
                                >
                                    <span :class="segment.color" class="w-2 h-2 rounded-sm"></span>
                                    <span>{{ segment.app }}: {{ formatBytes(segment.value * 1048576) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
