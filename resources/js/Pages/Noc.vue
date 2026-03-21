<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import NodeMap from '../Components/NodeMap.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    nodes: Array,
});

const statuses = ref([]);
const topology = ref({ nodes: [], links: [] });
const loading = ref(true);
const lastUpdated = ref(null);
const autoRefresh = ref(true);
const selectedNode = ref(null);
const activeTab = ref('topology');
let pollInterval = null;

// ─── NOC Widget customization ──────────────────────────────────
const showCustomize = ref(false);

const defaultNocWidgets = [
    { id: 'summary_bar', label: 'Summary Bar', visible: true, size: 'wide' },
    { id: 'alert_feed', label: 'Active Alerts', visible: true, size: 'wide' },
    { id: 'recent_events', label: 'Recent Events', visible: true, size: 'wide' },
    { id: 'top_cpu', label: 'Top CPU Usage', visible: true, size: 'normal' },
    { id: 'top_memory', label: 'Top Memory Usage', visible: true, size: 'normal' },
    { id: 'bgp_overview', label: 'BGP Overview', visible: true, size: 'normal' },
    { id: 'vpn_status', label: 'VPN Tunnels', visible: true, size: 'normal' },
    { id: 'uptime_board', label: 'Uptime Board', visible: true, size: 'wide' },
];

const nocWidgetPrefs = ref([]);

function loadNocWidgetPrefs() {
    try {
        const saved = localStorage.getItem('noc-widget-prefs');
        if (saved) {
            const parsed = JSON.parse(saved);
            // Merge with defaults to pick up any new widgets
            const merged = defaultNocWidgets.map(dw => {
                const existing = parsed.find(p => p.id === dw.id);
                return existing ? { ...dw, visible: existing.visible } : { ...dw };
            });
            // Reorder based on saved order
            const ordered = [];
            parsed.forEach(p => {
                const found = merged.find(m => m.id === p.id);
                if (found) ordered.push(found);
            });
            // Append any new widgets not in saved prefs
            merged.forEach(m => {
                if (!ordered.find(o => o.id === m.id)) ordered.push(m);
            });
            nocWidgetPrefs.value = ordered;
        } else {
            nocWidgetPrefs.value = defaultNocWidgets.map(w => ({ ...w }));
        }
    } catch {
        nocWidgetPrefs.value = defaultNocWidgets.map(w => ({ ...w }));
    }
}

function saveNocWidgetPrefs() {
    localStorage.setItem('noc-widget-prefs', JSON.stringify(nocWidgetPrefs.value));
    showCustomize.value = false;
}

function resetNocWidgetPrefs() {
    nocWidgetPrefs.value = defaultNocWidgets.map(w => ({ ...w }));
}

function moveNocWidget(index, direction) {
    const newIndex = index + direction;
    if (newIndex < 0 || newIndex >= nocWidgetPrefs.value.length) return;
    const arr = [...nocWidgetPrefs.value];
    [arr[index], arr[newIndex]] = [arr[newIndex], arr[index]];
    nocWidgetPrefs.value = arr;
}

function isNocWidgetVisible(widgetId) {
    const pref = nocWidgetPrefs.value.find(w => w.id === widgetId);
    return pref ? pref.visible : true;
}

const visibleNocWidgets = computed(() => nocWidgetPrefs.value.filter(w => w.visible));
const wideWidgets = computed(() => visibleNocWidgets.value.filter(w => w.size === 'wide'));
const normalWidgets = computed(() => visibleNocWidgets.value.filter(w => w.size === 'normal'));

// ─── Alert & event data ────────────────────────────────────────
const alerts = ref([]);
const wanEvents = ref([]);

async function fetchAlerts() {
    try {
        const res = await fetch(route('alerting.history'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (res.ok) {
            const data = await res.json();
            alerts.value = data.alerts || data.data || data || [];
        }
    } catch {}
}

async function fetchWanEvents() {
    try {
        const res = await fetch(route('wan-timeline.events'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (res.ok) {
            const data = await res.json();
            wanEvents.value = data.events || data.data || data || [];
        }
    } catch {}
}

// ─── Computed widget data ──────────────────────────────────────
const topCpuNodes = computed(() =>
    statuses.value
        .filter(s => s.online && s.cpu && !s.cpu.error)
        .sort((a, b) => (b.cpu.percent || 0) - (a.cpu.percent || 0))
        .slice(0, 5)
);

const topMemoryNodes = computed(() =>
    statuses.value
        .filter(s => s.online && s.memory && !s.memory.error)
        .sort((a, b) => (b.memory.percent || 0) - (a.memory.percent || 0))
        .slice(0, 5)
);

// ─── Data fetching ──────────────────────────────────────────────
async function fetchStatuses() {
    try {
        const response = await fetch(route('noc.status'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        statuses.value = await response.json();
        lastUpdated.value = new Date();
    } catch (e) {
        // keep existing data
    } finally {
        loading.value = false;
    }
}

async function fetchTopology() {
    try {
        const response = await fetch(route('noc.topology'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        topology.value = await response.json();
    } catch (e) {
        // keep existing
    }
}

function startPolling() {
    if (pollInterval) clearInterval(pollInterval);
    pollInterval = setInterval(() => {
        if (autoRefresh.value) {
            fetchStatuses();
            fetchTopology();
        }
    }, 10000);
}

function stopPolling() {
    if (pollInterval) {
        clearInterval(pollInterval);
        pollInterval = null;
    }
}

function toggleAutoRefresh() {
    autoRefresh.value = !autoRefresh.value;
    if (autoRefresh.value) {
        startPolling();
    } else {
        stopPolling();
    }
}

onMounted(() => {
    loadNocWidgetPrefs();
    fetchStatuses();
    fetchTopology();
    fetchAlerts();
    fetchWanEvents();
    startPolling();
});

onUnmounted(() => {
    stopPolling();
});

// ─── Summary counts ─────────────────────────────────────────────
const onlineCount = computed(() => statuses.value.filter(s => s.online && !isDegraded(s)).length);
const offlineCount = computed(() => statuses.value.filter(s => !s.online).length);
const degradedCount = computed(() => statuses.value.filter(s => s.online && isDegraded(s)).length);
const totalCount = computed(() => statuses.value.length);

function isDegraded(s) {
    if (!s.online) return false;
    if (s.cpu && s.cpu.percent > 80) return true;
    if (s.memory && s.memory.percent > 90) return true;
    if (s.bgp && s.bgp.established < s.bgp.total) return true;
    return false;
}

function nodeStatus(s) {
    if (!s.online) return 'offline';
    if (isDegraded(s)) return 'degraded';
    return 'online';
}

function statusDot(s) {
    const st = nodeStatus(s);
    if (st === 'offline') return 'bg-red-500';
    if (st === 'degraded') return 'bg-yellow-500';
    return 'bg-green-500';
}

function statusBorder(s) {
    const st = nodeStatus(s);
    if (st === 'offline') return 'border-red-200';
    if (st === 'degraded') return 'border-yellow-200';
    return 'border-gray-200';
}

function barColor(percent) {
    if (percent >= 80) return 'bg-red-500';
    if (percent >= 50) return 'bg-yellow-500';
    return 'bg-green-500';
}

function barBg(percent) {
    if (percent >= 80) return 'bg-red-100';
    if (percent >= 50) return 'bg-yellow-100';
    return 'bg-green-100';
}

function barText(percent) {
    if (percent >= 80) return 'text-red-700';
    if (percent >= 50) return 'text-yellow-700';
    return 'text-green-700';
}

function parseUptime(raw) {
    if (!raw) return 'N/A';
    const vyosMatch = raw.match(/Uptime:\s+(.+?)(?:\n|$)/i);
    if (vyosMatch) return vyosMatch[1].trim();
    const match = raw.match(/up\s+(.+?),\s+\d+\s+user/);
    if (match) return match[1].trim();
    const match2 = raw.match(/up\s+(.+?)(?:,\s+load|$)/);
    if (match2) return match2[1].trim();
    return raw.trim().split('\n')[0]?.substring(0, 60) || 'N/A';
}

function timeAgo(date) {
    if (!date) return '';
    const seconds = Math.floor((new Date() - date) / 1000);
    if (seconds < 5) return 'just now';
    if (seconds < 60) return seconds + 's ago';
    return Math.floor(seconds / 60) + 'm ago';
}

const displayTime = ref('');
let displayInterval = null;
onMounted(() => {
    displayInterval = setInterval(() => {
        displayTime.value = timeAgo(lastUpdated.value);
    }, 1000);
});
onUnmounted(() => {
    if (displayInterval) clearInterval(displayInterval);
});

function navigateToNode(nodeId) {
    router.post(route('nodes.switch', nodeId), {}, {
        preserveScroll: true,
        onSuccess: () => {
            router.visit(route('dashboard'));
        },
    });
}

function openNodeDetail(s) {
    selectedNode.value = s;
}

function closeModal() {
    selectedNode.value = null;
}

// ─── SVG Topology helpers ───────────────────────────────────────
const svgWidth = 900;
const svgHeight = 400;

const topoNodes = computed(() => {
    const nodes = topology.value.nodes || [];
    const count = nodes.length;
    if (count === 0) return [];

    // Position nodes in a circle layout within the SVG
    const cx = svgWidth / 2;
    const cy = svgHeight / 2;
    const radius = Math.min(svgWidth, svgHeight) * 0.32;

    return nodes.map((n, i) => {
        const angle = (2 * Math.PI * i) / count - Math.PI / 2;
        const x = cx + radius * Math.cos(angle);
        const y = cy + radius * Math.sin(angle);
        // Find matching status
        const s = statuses.value.find(st => st.id === n.id);
        return {
            ...n,
            x,
            y,
            status: s ? nodeStatus(s) : 'unknown',
            statusData: s || null,
        };
    });
});

const topoLinks = computed(() => {
    const links = topology.value.links || [];
    const nodeMap = {};
    topoNodes.value.forEach(n => { nodeMap[n.id] = n; });

    return links.map(l => {
        const from = nodeMap[l.from];
        const to = nodeMap[l.to];
        if (!from || !to) return null;
        return {
            ...l,
            x1: from.x,
            y1: from.y,
            x2: to.x,
            y2: to.y,
        };
    }).filter(Boolean);
});

function topoNodeColor(status) {
    if (status === 'offline') return '#ef4444';
    if (status === 'degraded') return '#eab308';
    return '#22c55e';
}

function topoNodeBg(status) {
    if (status === 'offline') return '#fef2f2';
    if (status === 'degraded') return '#fefce8';
    return '#f0fdf4';
}

function topoLinkColor(status) {
    if (status === 'down') return '#ef4444';
    if (status === 'degraded') return '#eab308';
    if (status === 'up') return '#22c55e';
    return '#9ca3af';
}

// ─── Map data (Leaflet) ────────────────────────────────────────
const mapNodes = computed(() => {
    const topoNodesList = topology.value.nodes || [];
    return topoNodesList.map(n => {
        const s = statuses.value.find(st => st.id === n.id);
        return {
            id: n.id,
            name: n.name,
            host: n.host,
            location: n.location || '',
            lat: n.lat,
            lng: n.lng,
            online: s ? s.online : false,
            degraded: s ? isDegraded(s) : false,
            version: s?.version || '',
            contact_name: n.contact_name || '',
            contact_phone: n.contact_phone || '',
            contact_email: n.contact_email || '',
            notes: n.notes || '',
        };
    });
});

const mapLinks = computed(() => {
    return (topology.value.links || []).map(l => ({
        from: l.from,
        to: l.to,
        type: l.type || 'VPN',
        status: l.status || 'unknown',
    }));
});

const hasMapNodes = computed(() => mapNodes.value.some(n => n.lat && n.lng));
</script>

<template>
    <div>
        <!-- Page header -->
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">NOC Operations Center</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Multi-node network operations &amp; topology</p>
            </div>
            <div class="flex items-center gap-3">
                <span v-if="displayTime" class="text-xs text-gray-400">Updated {{ displayTime }}</span>
                <button
                    @click="toggleAutoRefresh"
                    class="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors"
                    :class="autoRefresh
                        ? 'bg-green-50 text-green-700 border-green-200 hover:bg-green-100'
                        : 'bg-gray-50 text-gray-600 border-gray-200 hover:bg-gray-100'"
                >
                    <span class="relative flex h-2 w-2" v-if="autoRefresh">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
                    </span>
                    <span v-else class="w-2 h-2 rounded-full bg-gray-400"></span>
                    {{ autoRefresh ? 'Auto-refresh ON' : 'Auto-refresh OFF' }}
                </button>
                <button
                    @click="showCustomize = true"
                    class="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-medium rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 transition-colors"
                >
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    </svg>
                    Customize
                </button>
                <button
                    @click="fetchStatuses(); fetchTopology()"
                    class="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-medium rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 transition-colors"
                >
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" />
                    </svg>
                    Refresh
                </button>
            </div>
        </div>

        <!-- Summary bar widget -->
        <div v-if="isNocWidgetVisible('summary_bar')" class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Total Nodes</div>
                <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ totalCount }}</div>
            </div>
            <div class="bg-white rounded-xl border border-green-200 p-4">
                <div class="text-xs font-medium text-green-600 uppercase tracking-wide">Online</div>
                <div class="mt-1 text-2xl font-bold text-green-700">{{ onlineCount }}</div>
            </div>
            <div class="bg-white rounded-xl border border-red-200 p-4">
                <div class="text-xs font-medium text-red-600 uppercase tracking-wide">Offline</div>
                <div class="mt-1 text-2xl font-bold text-red-700">{{ offlineCount }}</div>
            </div>
            <div class="bg-white rounded-xl border border-yellow-200 p-4">
                <div class="text-xs font-medium text-yellow-600 uppercase tracking-wide">Degraded</div>
                <div class="mt-1 text-2xl font-bold text-yellow-700">{{ degradedCount }}</div>
            </div>
        </div>

        <!-- ═══════════════ NOC WIDGETS ═══════════════ -->

        <!-- Wide widgets (full width) -->
        <!-- Alert Feed -->
        <div v-if="isNocWidgetVisible('alert_feed')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6 p-5">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">Active Alerts</h3>
            <div v-if="alerts.length === 0" class="text-sm text-gray-400">No active alerts</div>
            <div v-else class="space-y-2">
                <div v-for="alert in alerts.slice(0, 5)" :key="alert.id" class="flex items-center gap-3 text-sm">
                    <span class="w-2 h-2 rounded-full flex-shrink-0" :class="alert.severity === 'critical' ? 'bg-red-500' : alert.severity === 'warning' ? 'bg-yellow-500' : 'bg-blue-500'"></span>
                    <span class="flex-1 text-gray-700 dark:text-gray-300 truncate">{{ alert.message }}</span>
                    <span class="text-xs text-gray-400 flex-shrink-0">{{ alert.created_at }}</span>
                </div>
            </div>
        </div>

        <!-- Recent Events -->
        <div v-if="isNocWidgetVisible('recent_events')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6 p-5">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">Recent Events</h3>
            <div v-if="wanEvents.length === 0" class="text-sm text-gray-400">No recent events</div>
            <div v-else class="space-y-2">
                <div v-for="event in wanEvents.slice(0, 5)" :key="event.id" class="flex items-center gap-3 text-sm">
                    <span class="w-2 h-2 rounded-full flex-shrink-0" :class="event.type === 'down' ? 'bg-red-500' : event.type === 'degraded' ? 'bg-yellow-500' : 'bg-green-500'"></span>
                    <span class="flex-1 text-gray-700 dark:text-gray-300 truncate">{{ event.message || event.description || event.title || 'Event' }}</span>
                    <span class="text-xs text-gray-400 flex-shrink-0">{{ event.created_at || event.timestamp || '' }}</span>
                </div>
            </div>
        </div>

        <!-- Normal-sized widgets in 2-col grid -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6" v-if="normalWidgets.length > 0">
            <!-- Top CPU Usage -->
            <div v-if="isNocWidgetVisible('top_cpu')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">Top CPU Usage</h3>
                <div v-if="topCpuNodes.length === 0" class="text-sm text-gray-400">No CPU data available</div>
                <div v-else>
                    <div v-for="s in topCpuNodes" :key="s.id" class="flex items-center justify-between py-1.5 text-sm">
                        <span class="text-gray-700 dark:text-gray-300 truncate mr-3">{{ s.name }}</span>
                        <span class="font-medium flex-shrink-0" :class="barText(s.cpu.percent)">{{ s.cpu.percent }}%</span>
                    </div>
                </div>
            </div>

            <!-- Top Memory Usage -->
            <div v-if="isNocWidgetVisible('top_memory')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">Top Memory Usage</h3>
                <div v-if="topMemoryNodes.length === 0" class="text-sm text-gray-400">No memory data available</div>
                <div v-else>
                    <div v-for="s in topMemoryNodes" :key="s.id" class="flex items-center justify-between py-1.5 text-sm">
                        <span class="text-gray-700 dark:text-gray-300 truncate mr-3">{{ s.name }}</span>
                        <span class="font-medium flex-shrink-0" :class="barText(s.memory.percent)">{{ s.memory.percent }}%</span>
                    </div>
                </div>
            </div>

            <!-- BGP Overview -->
            <div v-if="isNocWidgetVisible('bgp_overview')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">BGP Overview</h3>
                <div v-if="statuses.filter(s => s.bgp).length === 0" class="text-sm text-gray-400">No BGP data available</div>
                <div v-else>
                    <div v-for="s in statuses.filter(s => s.bgp)" :key="s.id" class="flex items-center justify-between py-1.5 text-sm">
                        <span class="text-gray-700 dark:text-gray-300 truncate mr-3">{{ s.name }}</span>
                        <span class="font-medium flex-shrink-0" :class="s.bgp.established === s.bgp.total ? 'text-green-700' : 'text-red-700'">
                            {{ s.bgp.established }}/{{ s.bgp.total }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- VPN Tunnels -->
            <div v-if="isNocWidgetVisible('vpn_status')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">VPN Tunnels</h3>
                <div v-if="statuses.filter(s => s.vpn_tunnels !== null || s.wireguard_peers !== null).length === 0" class="text-sm text-gray-400">No VPN data available</div>
                <div v-else>
                    <div v-for="s in statuses.filter(s => s.vpn_tunnels !== null || s.wireguard_peers !== null)" :key="s.id" class="flex items-center justify-between py-1.5 text-sm">
                        <span class="text-gray-700 dark:text-gray-300 truncate mr-3">{{ s.name }}</span>
                        <div class="flex items-center gap-3 flex-shrink-0">
                            <span v-if="s.vpn_tunnels !== null" class="text-xs font-medium text-gray-600 dark:text-gray-400">
                                {{ s.vpn_tunnels }} IPsec
                            </span>
                            <span v-if="s.wireguard_peers !== null" class="text-xs font-medium text-gray-600 dark:text-gray-400">
                                {{ s.wireguard_peers }} WG
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Uptime Board (wide) -->
        <div v-if="isNocWidgetVisible('uptime_board')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6 p-5">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">Uptime Board</h3>
            <div v-if="statuses.length === 0" class="text-sm text-gray-400">No node data available</div>
            <div v-else class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 gap-3">
                <div
                    v-for="s in statuses"
                    :key="s.id"
                    class="rounded-lg border p-3 text-center"
                    :class="s.online ? 'border-green-200 bg-green-50 dark:bg-green-900/20 dark:border-green-800' : 'border-red-200 bg-red-50 dark:bg-red-900/20 dark:border-red-800'"
                >
                    <div class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">{{ s.name }}</div>
                    <div class="text-[10px] mt-1" :class="s.online ? 'text-green-700 dark:text-green-400' : 'text-red-600 dark:text-red-400'">
                        {{ s.online ? parseUptime(s.uptime) : 'Offline' }}
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabs: Topology / Nodes -->
        <div class="mb-4 border-b border-gray-200">
            <nav class="flex gap-6">
                <button
                    @click="activeTab = 'topology'"
                    class="pb-3 text-sm font-medium border-b-2 transition-colors"
                    :class="activeTab === 'topology'
                        ? 'border-blue-600 text-blue-600'
                        : 'border-transparent text-gray-500 hover:text-gray-700'"
                >
                    Network Topology
                </button>
                <button
                    @click="activeTab = 'map'"
                    class="pb-3 text-sm font-medium border-b-2 transition-colors"
                    :class="activeTab === 'map'
                        ? 'border-blue-600 text-blue-600'
                        : 'border-transparent text-gray-500 hover:text-gray-700'"
                >
                    Map
                </button>
                <button
                    @click="activeTab = 'nodes'"
                    class="pb-3 text-sm font-medium border-b-2 transition-colors"
                    :class="activeTab === 'nodes'
                        ? 'border-blue-600 text-blue-600'
                        : 'border-transparent text-gray-500 hover:text-gray-700'"
                >
                    Node Cards
                </button>
            </nav>
        </div>

        <!-- ═══════════════ TOPOLOGY TAB ═══════════════ -->
        <div v-if="activeTab === 'topology'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Network Topology</h2>
                <div class="flex items-center gap-4 text-xs text-gray-500">
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-0.5 bg-green-500 inline-block rounded"></span> Healthy
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-0.5 bg-yellow-500 inline-block rounded"></span> Degraded
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-0.5 bg-red-500 inline-block rounded"></span> Down
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-3 h-0.5 bg-gray-400 inline-block rounded"></span> Unknown
                    </span>
                </div>
            </div>

            <div v-if="topoNodes.length === 0" class="text-center py-16 text-sm text-gray-400">
                No topology data available yet.
            </div>

            <svg
                v-else
                :viewBox="`0 0 ${svgWidth} ${svgHeight}`"
                class="w-full max-h-[450px]"
                preserveAspectRatio="xMidYMid meet"
            >
                <!-- Links -->
                <g>
                    <line
                        v-for="(link, i) in topoLinks"
                        :key="'link-' + i"
                        :x1="link.x1"
                        :y1="link.y1"
                        :x2="link.x2"
                        :y2="link.y2"
                        :stroke="topoLinkColor(link.status)"
                        stroke-width="2.5"
                        stroke-dasharray="6,3"
                        opacity="0.7"
                    />
                    <!-- Link labels -->
                    <text
                        v-for="(link, i) in topoLinks"
                        :key="'linklabel-' + i"
                        :x="(link.x1 + link.x2) / 2"
                        :y="(link.y1 + link.y2) / 2 - 8"
                        text-anchor="middle"
                        class="text-[9px] fill-gray-400"
                    >
                        {{ link.type }}
                    </text>
                </g>

                <!-- Nodes -->
                <g v-for="node in topoNodes" :key="'topo-' + node.id">
                    <!-- Node circle bg -->
                    <circle
                        :cx="node.x"
                        :cy="node.y"
                        r="32"
                        :fill="topoNodeBg(node.status)"
                        :stroke="topoNodeColor(node.status)"
                        stroke-width="2.5"
                        class="cursor-pointer transition-all duration-200 hover:opacity-80"
                        @click="node.statusData && openNodeDetail(node.statusData)"
                    />
                    <!-- Status indicator dot -->
                    <circle
                        :cx="node.x + 22"
                        :cy="node.y - 22"
                        r="6"
                        :fill="topoNodeColor(node.status)"
                        stroke="white"
                        stroke-width="2"
                    />
                    <!-- Node name -->
                    <text
                        :x="node.x"
                        :y="node.y - 2"
                        text-anchor="middle"
                        class="text-[11px] font-semibold fill-gray-800 pointer-events-none"
                    >
                        {{ node.name.length > 12 ? node.name.substring(0, 12) + '..' : node.name }}
                    </text>
                    <!-- Location label -->
                    <text
                        :x="node.x"
                        :y="node.y + 12"
                        text-anchor="middle"
                        class="text-[9px] fill-gray-400 pointer-events-none"
                    >
                        {{ node.location || node.host }}
                    </text>
                </g>
            </svg>
        </div>

        <!-- ═══════════════ MAP TAB ═══════════════ -->
        <div v-if="activeTab === 'map'" class="mb-6">
            <div v-if="!hasMapNodes" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <svg class="mx-auto h-12 w-12 text-gray-300" fill="none" viewBox="0 0 24 24" stroke-width="1" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                </svg>
                <p class="text-sm text-gray-500 mt-3">No nodes have coordinates set.</p>
                <p class="text-xs text-gray-400 mt-1">Edit your nodes and add latitude/longitude to see them on the map.</p>
                <a :href="route('nodes.index')" class="inline-flex items-center gap-1.5 mt-4 px-4 py-2 text-xs font-medium rounded-lg bg-primary-50 text-primary-700 hover:bg-primary-100 transition-colors">
                    Manage Nodes
                </a>
            </div>
            <NodeMap
                v-else
                :nodes="mapNodes"
                :links="mapLinks"
                @node-click="(n) => { const s = statuses.find(st => st.id === n.id); if (s) openNodeDetail(s); }"
            />
        </div>

        <!-- ═══════════════ NODES TAB ═══════════════ -->
        <div v-if="activeTab === 'nodes'">
            <!-- Loading state -->
            <div v-if="loading && statuses.length === 0" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <div class="inline-flex items-center gap-2 text-sm text-gray-500">
                    <svg class="animate-spin h-5 w-5 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    Fetching node statuses...
                </div>
            </div>

            <!-- No nodes -->
            <div v-else-if="statuses.length === 0 && !loading" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <p class="text-sm text-gray-500">No nodes configured. Add a node to get started.</p>
            </div>

            <!-- Node grid -->
            <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                <div
                    v-for="s in statuses"
                    :key="s.id"
                    @click="openNodeDetail(s)"
                    class="bg-white dark:bg-gray-800 rounded-xl border p-5 cursor-pointer hover:shadow-md transition-all duration-200"
                    :class="statusBorder(s)"
                >
                    <!-- Header: name + status -->
                    <div class="flex items-center justify-between mb-3">
                        <div class="min-w-0">
                            <div class="font-semibold text-gray-900 dark:text-gray-100 truncate">{{ s.name }}</div>
                            <div class="text-xs text-gray-400 font-mono truncate">{{ s.host }}</div>
                            <div v-if="s.location" class="text-[10px] text-gray-400 mt-0.5">{{ s.location }}</div>
                        </div>
                        <div class="flex-shrink-0 flex items-center gap-1.5">
                            <span class="relative flex h-3 w-3">
                                <span
                                    v-if="s.online"
                                    class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75"
                                    :class="isDegraded(s) ? 'bg-yellow-400' : 'bg-green-400'"
                                ></span>
                                <span class="relative inline-flex rounded-full h-3 w-3" :class="statusDot(s)"></span>
                            </span>
                            <span
                                class="text-xs font-medium capitalize"
                                :class="{
                                    'text-green-700': nodeStatus(s) === 'online',
                                    'text-red-700': nodeStatus(s) === 'offline',
                                    'text-yellow-700': nodeStatus(s) === 'degraded',
                                }"
                            >
                                {{ nodeStatus(s) }}
                            </span>
                        </div>
                    </div>

                    <!-- Version badge -->
                    <div v-if="s.version" class="mb-3">
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium bg-blue-50 text-blue-700 border border-blue-200">
                            VyOS {{ s.version }}
                        </span>
                    </div>

                    <!-- Offline state -->
                    <div v-if="!s.online" class="text-center py-4">
                        <div class="text-sm text-red-600 font-medium">Unreachable</div>
                        <div v-if="s.error" class="text-xs text-red-400 mt-1 truncate" :title="s.error">{{ s.error }}</div>
                    </div>

                    <!-- Online details -->
                    <div v-else class="space-y-2.5">
                        <!-- Uptime -->
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-gray-500">Uptime</span>
                            <span class="font-medium text-gray-700">{{ parseUptime(s.uptime) }}</span>
                        </div>

                        <!-- CPU -->
                        <div v-if="s.cpu && !s.cpu.error">
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span class="text-gray-500">CPU</span>
                                <span class="font-medium" :class="barText(s.cpu.percent)">{{ s.cpu.percent }}%</span>
                            </div>
                            <div class="w-full h-1.5 rounded-full" :class="barBg(s.cpu.percent)">
                                <div
                                    class="h-1.5 rounded-full transition-all duration-500"
                                    :class="barColor(s.cpu.percent)"
                                    :style="{ width: Math.min(s.cpu.percent, 100) + '%' }"
                                ></div>
                            </div>
                        </div>

                        <!-- Memory -->
                        <div v-if="s.memory && !s.memory.error">
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span class="text-gray-500">Memory</span>
                                <span class="font-medium" :class="barText(s.memory.percent)">{{ s.memory.percent }}%</span>
                            </div>
                            <div class="w-full h-1.5 rounded-full" :class="barBg(s.memory.percent)">
                                <div
                                    class="h-1.5 rounded-full transition-all duration-500"
                                    :class="barColor(s.memory.percent)"
                                    :style="{ width: Math.min(s.memory.percent, 100) + '%' }"
                                ></div>
                            </div>
                        </div>

                        <!-- Compact stats row -->
                        <div class="grid grid-cols-2 gap-x-3 gap-y-1.5 pt-1">
                            <!-- Interfaces -->
                            <div v-if="s.interfaces" class="flex items-center justify-between text-xs">
                                <span class="text-gray-500">Ifaces</span>
                                <span class="font-medium" :class="s.interfaces.up === s.interfaces.total ? 'text-green-700' : 'text-yellow-700'">
                                    {{ s.interfaces.up }}/{{ s.interfaces.total }}
                                </span>
                            </div>

                            <!-- BGP -->
                            <div v-if="s.bgp" class="flex items-center justify-between text-xs">
                                <span class="text-gray-500">BGP</span>
                                <span class="font-medium" :class="s.bgp.established === s.bgp.total ? 'text-green-700' : 'text-red-700'">
                                    {{ s.bgp.established }}/{{ s.bgp.total }}
                                </span>
                            </div>

                            <!-- NTP -->
                            <div v-if="s.ntp" class="flex items-center justify-between text-xs">
                                <span class="text-gray-500">NTP</span>
                                <span class="font-medium" :class="s.ntp.synced ? 'text-green-700' : 'text-red-700'">
                                    {{ s.ntp.synced ? 'Synced' : 'Not synced' }}
                                </span>
                            </div>

                            <!-- VPN tunnels -->
                            <div v-if="s.vpn_tunnels !== null" class="flex items-center justify-between text-xs">
                                <span class="text-gray-500">IPsec</span>
                                <span class="font-medium text-gray-700">{{ s.vpn_tunnels }} tunnel{{ s.vpn_tunnels !== 1 ? 's' : '' }}</span>
                            </div>

                            <!-- WireGuard peers -->
                            <div v-if="s.wireguard_peers !== null" class="flex items-center justify-between text-xs">
                                <span class="text-gray-500">WG Peers</span>
                                <span class="font-medium text-gray-700">{{ s.wireguard_peers }}</span>
                            </div>

                            <!-- Firewall drops -->
                            <div v-if="s.firewall_drops !== null && s.firewall_drops > 0" class="flex items-center justify-between text-xs">
                                <span class="text-gray-500">FW Drops</span>
                                <span class="font-medium text-orange-600">{{ s.firewall_drops.toLocaleString() }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="mt-3 pt-2.5 border-t border-gray-100 dark:border-gray-700 text-[10px] text-gray-400">
                        Checked {{ s.checked_at ? new Date(s.checked_at).toLocaleTimeString() : 'N/A' }}
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════ CUSTOMIZE WIDGETS MODAL ═══════════════ -->
        <Teleport to="body">
            <div v-if="showCustomize" class="fixed inset-0 z-[90] flex items-center justify-center">
                <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showCustomize = false"></div>
                <div class="relative w-full max-w-md bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100">Customize NOC Widgets</h3>
                        <button @click="showCustomize = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="p-5 max-h-[60vh] overflow-y-auto">
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">Toggle widgets on or off and reorder them using the arrow buttons.</p>
                        <div class="space-y-2">
                            <div
                                v-for="(widget, index) in nocWidgetPrefs"
                                :key="widget.id"
                                class="flex items-center gap-3 px-3 py-2.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900"
                            >
                                <!-- Toggle -->
                                <label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
                                    <input type="checkbox" v-model="widget.visible" class="sr-only peer" />
                                    <div class="w-9 h-5 bg-gray-300 peer-focus:outline-none rounded-full peer dark:bg-gray-600 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all dark:border-gray-500 peer-checked:bg-primary-500"></div>
                                </label>
                                <!-- Label -->
                                <span class="flex-1 text-sm font-medium text-gray-700 dark:text-gray-300" :class="{ 'opacity-50': !widget.visible }">
                                    {{ widget.label }}
                                </span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-700 text-gray-500 dark:text-gray-400">{{ widget.size }}</span>
                                <!-- Reorder buttons -->
                                <div class="flex flex-col gap-0.5">
                                    <button
                                        @click="moveNocWidget(index, -1)"
                                        :disabled="index === 0"
                                        class="p-0.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 disabled:opacity-25 disabled:cursor-not-allowed"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                                        </svg>
                                    </button>
                                    <button
                                        @click="moveNocWidget(index, 1)"
                                        :disabled="index === nocWidgetPrefs.length - 1"
                                        class="p-0.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 disabled:opacity-25 disabled:cursor-not-allowed"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center justify-between px-5 py-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                        <button
                            @click="resetNocWidgetPrefs"
                            class="text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300"
                        >
                            Reset to Default
                        </button>
                        <div class="flex items-center gap-2">
                            <button
                                @click="showCustomize = false"
                                class="px-3 py-1.5 text-sm font-medium text-gray-600 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200"
                            >
                                Cancel
                            </button>
                            <button
                                @click="saveNocWidgetPrefs"
                                class="px-4 py-1.5 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-lg"
                            >
                                Save
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ═══════════════ NODE DETAIL MODAL ═══════════════ -->
        <Teleport to="body">
            <div
                v-if="selectedNode"
                class="fixed inset-0 z-50 flex items-center justify-center"
                @click.self="closeModal"
            >
                <!-- Backdrop -->
                <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" @click="closeModal"></div>

                <!-- Modal content -->
                <div class="relative bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-2xl w-full mx-4 max-h-[85vh] overflow-y-auto">
                    <!-- Modal header -->
                    <div class="sticky top-0 bg-white dark:bg-gray-800 rounded-t-2xl border-b border-gray-100 dark:border-gray-700 px-6 py-4 flex items-center justify-between z-10">
                        <div>
                            <h2 class="text-lg font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                <span class="relative flex h-3 w-3">
                                    <span
                                        v-if="selectedNode.online"
                                        class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75"
                                        :class="isDegraded(selectedNode) ? 'bg-yellow-400' : 'bg-green-400'"
                                    ></span>
                                    <span class="relative inline-flex rounded-full h-3 w-3" :class="statusDot(selectedNode)"></span>
                                </span>
                                {{ selectedNode.name }}
                            </h2>
                            <div class="text-xs text-gray-400 font-mono mt-0.5">
                                {{ selectedNode.host }}
                                <span v-if="selectedNode.location" class="ml-2 text-gray-500">{{ selectedNode.location }}</span>
                            </div>
                        </div>
                        <button @click="closeModal" class="p-1.5 rounded-lg hover:bg-gray-100 transition-colors">
                            <svg class="w-5 h-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Modal body -->
                    <div class="px-6 py-5 space-y-5">
                        <!-- Version + status banner -->
                        <div class="flex items-center gap-3">
                            <span
                                class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold capitalize"
                                :class="{
                                    'bg-green-50 text-green-700': nodeStatus(selectedNode) === 'online',
                                    'bg-red-50 text-red-700': nodeStatus(selectedNode) === 'offline',
                                    'bg-yellow-50 text-yellow-700': nodeStatus(selectedNode) === 'degraded',
                                }"
                            >
                                {{ nodeStatus(selectedNode) }}
                            </span>
                            <span v-if="selectedNode.version" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-700 border border-blue-200">
                                VyOS {{ selectedNode.version }}
                            </span>
                        </div>

                        <div v-if="!selectedNode.online" class="rounded-lg bg-red-50 border border-red-200 p-4">
                            <div class="text-sm text-red-700 font-medium">Node is unreachable</div>
                            <div v-if="selectedNode.error" class="text-xs text-red-500 mt-1">{{ selectedNode.error }}</div>
                        </div>

                        <template v-if="selectedNode.online">
                            <!-- Uptime -->
                            <div class="bg-gray-50 rounded-lg p-4">
                                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Uptime</div>
                                <div class="text-sm font-semibold text-gray-800">{{ parseUptime(selectedNode.uptime) }}</div>
                            </div>

                            <!-- CPU + Memory side by side -->
                            <div class="grid grid-cols-2 gap-4">
                                <div v-if="selectedNode.cpu && !selectedNode.cpu.error" class="bg-gray-50 rounded-lg p-4">
                                    <div class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">CPU Load</div>
                                    <div class="text-2xl font-bold" :class="barText(selectedNode.cpu.percent)">{{ selectedNode.cpu.percent }}%</div>
                                    <div class="w-full h-2 rounded-full mt-2" :class="barBg(selectedNode.cpu.percent)">
                                        <div
                                            class="h-2 rounded-full transition-all duration-500"
                                            :class="barColor(selectedNode.cpu.percent)"
                                            :style="{ width: Math.min(selectedNode.cpu.percent, 100) + '%' }"
                                        ></div>
                                    </div>
                                    <div class="text-[10px] text-gray-400 mt-1.5">
                                        1m: {{ selectedNode.cpu.load1 }}% | 5m: {{ selectedNode.cpu.load5 }}% | 15m: {{ selectedNode.cpu.load15 }}%
                                    </div>
                                </div>

                                <div v-if="selectedNode.memory && !selectedNode.memory.error" class="bg-gray-50 rounded-lg p-4">
                                    <div class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">Memory</div>
                                    <div class="text-2xl font-bold" :class="barText(selectedNode.memory.percent)">{{ selectedNode.memory.percent }}%</div>
                                    <div class="w-full h-2 rounded-full mt-2" :class="barBg(selectedNode.memory.percent)">
                                        <div
                                            class="h-2 rounded-full transition-all duration-500"
                                            :class="barColor(selectedNode.memory.percent)"
                                            :style="{ width: Math.min(selectedNode.memory.percent, 100) + '%' }"
                                        ></div>
                                    </div>
                                    <div class="text-[10px] text-gray-400 mt-1.5">
                                        {{ selectedNode.memory.used_human }} / {{ selectedNode.memory.total_human }}
                                    </div>
                                </div>
                            </div>

                            <!-- Stats grid -->
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <div v-if="selectedNode.interfaces" class="bg-gray-50 rounded-lg p-3">
                                    <div class="text-[10px] font-medium text-gray-500 uppercase tracking-wide">Interfaces</div>
                                    <div class="text-lg font-bold mt-0.5" :class="selectedNode.interfaces.up === selectedNode.interfaces.total ? 'text-green-700' : 'text-yellow-700'">
                                        {{ selectedNode.interfaces.up }}/{{ selectedNode.interfaces.total }}
                                    </div>
                                    <div class="text-[10px] text-gray-400">up</div>
                                </div>

                                <div v-if="selectedNode.bgp" class="bg-gray-50 rounded-lg p-3">
                                    <div class="text-[10px] font-medium text-gray-500 uppercase tracking-wide">BGP Sessions</div>
                                    <div class="text-lg font-bold mt-0.5" :class="selectedNode.bgp.established === selectedNode.bgp.total ? 'text-green-700' : 'text-red-700'">
                                        {{ selectedNode.bgp.established }}/{{ selectedNode.bgp.total }}
                                    </div>
                                    <div class="text-[10px] text-gray-400">established (AS {{ selectedNode.bgp.localAs }})</div>
                                </div>

                                <div v-if="selectedNode.ntp" class="bg-gray-50 rounded-lg p-3">
                                    <div class="text-[10px] font-medium text-gray-500 uppercase tracking-wide">NTP</div>
                                    <div class="text-lg font-bold mt-0.5" :class="selectedNode.ntp.synced ? 'text-green-700' : 'text-red-700'">
                                        {{ selectedNode.ntp.synced ? 'Synced' : 'Not Synced' }}
                                    </div>
                                    <div v-if="selectedNode.ntp.server" class="text-[10px] text-gray-400">{{ selectedNode.ntp.server }}</div>
                                </div>

                                <div v-if="selectedNode.vpn_tunnels !== null" class="bg-gray-50 rounded-lg p-3">
                                    <div class="text-[10px] font-medium text-gray-500 uppercase tracking-wide">IPsec Tunnels</div>
                                    <div class="text-lg font-bold text-gray-800 mt-0.5">{{ selectedNode.vpn_tunnels }}</div>
                                    <div class="text-[10px] text-gray-400">established</div>
                                </div>

                                <div v-if="selectedNode.wireguard_peers !== null" class="bg-gray-50 rounded-lg p-3">
                                    <div class="text-[10px] font-medium text-gray-500 uppercase tracking-wide">WireGuard Peers</div>
                                    <div class="text-lg font-bold text-gray-800 mt-0.5">{{ selectedNode.wireguard_peers }}</div>
                                    <div class="text-[10px] text-gray-400">active</div>
                                </div>

                                <div v-if="selectedNode.firewall_drops !== null && selectedNode.firewall_drops > 0" class="bg-gray-50 rounded-lg p-3">
                                    <div class="text-[10px] font-medium text-gray-500 uppercase tracking-wide">Firewall Drops</div>
                                    <div class="text-lg font-bold text-orange-600 mt-0.5">{{ selectedNode.firewall_drops.toLocaleString() }}</div>
                                    <div class="text-[10px] text-gray-400">packets</div>
                                </div>
                            </div>
                        </template>

                        <!-- Quick links -->
                        <div class="border-t border-gray-100 dark:border-gray-700 pt-4">
                            <div class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-3">Quick Actions</div>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    @click="navigateToNode(selectedNode.id); closeModal()"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100 transition-colors"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25a2.25 2.25 0 0 1-2.25-2.25v-2.25Z" />
                                    </svg>
                                    Open Dashboard
                                </button>
                                <a
                                    :href="route('terminal')"
                                    @click="closeModal()"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-50 text-gray-700 border border-gray-200 hover:bg-gray-100 transition-colors"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m6.75 7.5 3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0 0 21 18V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v12a2.25 2.25 0 0 0 2.25 2.25Z" />
                                    </svg>
                                    Open Terminal
                                </a>
                                <a
                                    :href="route('firewall.index')"
                                    @click="closeModal()"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-50 text-gray-700 border border-gray-200 hover:bg-gray-100 transition-colors"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0-10.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.75c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.57-.598-3.75h-.152c-3.196 0-6.1-1.25-8.25-3.286Z" />
                                    </svg>
                                    Open Firewall
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Modal footer -->
                    <div class="px-6 py-3 bg-gray-50 rounded-b-2xl border-t border-gray-100 dark:border-gray-700 text-[10px] text-gray-400">
                        Last checked: {{ selectedNode.checked_at ? new Date(selectedNode.checked_at).toLocaleString() : 'N/A' }}
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
