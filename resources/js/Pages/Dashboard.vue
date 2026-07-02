<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    systemInfo: Object,
    interfaces: Array,
    uptime: String,
    version: String,
    bgpSummary: String,
    error: String,
});

const showConfig = ref(false);
const rebootConfirm = ref(false);

// ── Real-time stats polling ──
const stats = ref(null);
const statsLoading = ref(true);
const statsError = ref(null);
const lastUpdated = ref(null);
let pollInterval = null;

async function fetchStats() {
    try {
        const response = await fetch(route('dashboard.stats'));
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        stats.value = await response.json();
        statsError.value = null;
        lastUpdated.value = new Date();
    } catch (e) {
        statsError.value = e.message;
    } finally {
        statsLoading.value = false;
    }
}

// ── Widget customization ──
const showCustomize = ref(false);
const widgetPrefs = ref([]);
const widgetPrefsLoading = ref(true);
const widgetPrefsSaving = ref(false);

const defaultWidgets = [
    { id: 'system_info', label: 'System Info', visible: true, size: 'normal' },
    { id: 'cpu_memory', label: 'CPU & Memory', visible: true, size: 'normal' },
    { id: 'interfaces', label: 'Interfaces', visible: true, size: 'wide' },
    { id: 'ntp', label: 'NTP Status', visible: true, size: 'normal' },
    { id: 'firewall', label: 'Firewall', visible: true, size: 'normal' },
    { id: 'bgp', label: 'BGP Sessions', visible: true, size: 'normal' },
    { id: 'vpn', label: 'VPN Status', visible: true, size: 'normal' },
    { id: 'recent_alerts', label: 'Recent Alerts', visible: true, size: 'wide' },
    { id: 'storage', label: 'Storage', visible: true, size: 'normal' },
    { id: 'route_summary', label: 'Route Summary', visible: true, size: 'normal' },
    { id: 'dhcp_leases', label: 'DHCP Leases', visible: true, size: 'normal' },
    { id: 'dns_stats', label: 'DNS Stats', visible: true, size: 'normal' },
    { id: 'config_status', label: 'Config Status', visible: true, size: 'normal' },
    { id: 'wireguard_peers', label: 'WireGuard Peers', visible: true, size: 'normal' },
    { id: 'services_health', label: 'Services Health', visible: true, size: 'wide' },
];

async function fetchPreferences() {
    try {
        const response = await fetch(route('dashboard.preferences'));
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const data = await response.json();
        widgetPrefs.value = data.widgets || [...defaultWidgets];
    } catch {
        widgetPrefs.value = [...defaultWidgets];
    } finally {
        widgetPrefsLoading.value = false;
    }
}

async function savePreferences() {
    widgetPrefsSaving.value = true;
    try {
        const response = await fetch(route('dashboard.preferences.update'), {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ widgets: widgetPrefs.value }),
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        showCustomize.value = false;
    } catch (e) {
        alert('Failed to save preferences: ' + e.message);
    } finally {
        widgetPrefsSaving.value = false;
    }
}

function resetPreferences() {
    widgetPrefs.value = defaultWidgets.map(w => ({ ...w }));
}

function moveWidget(index, direction) {
    const newIndex = index + direction;
    if (newIndex < 0 || newIndex >= widgetPrefs.value.length) return;
    const arr = [...widgetPrefs.value];
    [arr[index], arr[newIndex]] = [arr[newIndex], arr[index]];
    widgetPrefs.value = arr;
}

function isWidgetVisible(widgetId) {
    const pref = widgetPrefs.value.find(w => w.id === widgetId);
    return pref ? pref.visible : true;
}

// Ordered list of visible widget IDs
const visibleWidgetIds = computed(() => {
    return widgetPrefs.value.filter(w => w.visible).map(w => w.id);
});

// ── Extra widget data (non-critical) ──
const extraData = ref({});

async function fetchExtraWidgets() {
    // Route summary
    try {
        const res = await fetch(route('routing.table.refresh'));
        if (res.ok) extraData.value.routes = await res.json();
    } catch {}

    // DHCP leases
    try {
        const res = await fetch(route('services.dhcp-leases.refresh'));
        if (res.ok) extraData.value.dhcpLeases = await res.json();
    } catch {}

    // WireGuard status
    try {
        const res = await fetch(route('vpn.wireguard.status'));
        if (res.ok) extraData.value.wireguard = await res.json();
    } catch {}
}

onMounted(() => {
    fetchStats();
    fetchPreferences();
    fetchExtraWidgets();
    pollInterval = setInterval(fetchStats, 5000);
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
});

// ── Resource bar color helpers ──
function barColor(percent) {
    if (percent >= 80) return 'bg-red-500';
    if (percent >= 60) return 'bg-yellow-500';
    return 'bg-green-500';
}

function barBgColor(percent) {
    if (percent >= 80) return 'bg-red-100';
    if (percent >= 60) return 'bg-yellow-100';
    return 'bg-green-100';
}

function barTextColor(percent) {
    if (percent >= 80) return 'text-red-700';
    if (percent >= 60) return 'text-yellow-700';
    return 'text-green-700';
}

function formatMem(mb) {
    if (!mb) return '0';
    if (mb >= 1024) return (mb / 1024).toFixed(1) + ' GB';
    return Math.round(mb) + ' MB';
}

function timeAgo(date) {
    if (!date) return '';
    const seconds = Math.floor((new Date() - date) / 1000);
    if (seconds < 5) return 'just now';
    if (seconds < 60) return seconds + 's ago';
    return Math.floor(seconds / 60) + 'm ago';
}

// Reactive time-ago (updates every second for display)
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

// ── Sparkline metrics (last hour CPU/memory) ──
const sparkData = ref(null);

async function fetchSparklines() {
    if (!props.node?.id) return;
    try {
        const response = await fetch(route('metrics.system-history') + '?node_id=' + props.node.id + '&period=1h');
        if (response.ok) {
            sparkData.value = await response.json();
        }
    } catch (e) {
        // Non-critical, ignore
    }
}

function sparklinePath(data, width, height) {
    if (!data || data.length < 2) return '';
    const max = Math.max(...data, 1);
    const step = width / (data.length - 1);
    return data.map((v, i) => {
        const x = i * step;
        const y = height - (v / max) * height;
        return (i === 0 ? 'M' : 'L') + x.toFixed(1) + ',' + y.toFixed(1);
    }).join(' ');
}

onMounted(() => {
    fetchSparklines();
});

// ── Interface state helper (matches Interfaces/Index.vue) ──
function stateInfo(state) {
    if (!state) return { label: 'Unknown', color: 'bg-gray-100 text-gray-600', dot: 'bg-gray-400' };
    const [admin, link] = state.split('/');
    if (admin === 'u' && link === 'u') return { label: 'Up', color: 'bg-green-50 text-green-700 ring-1 ring-green-600/20', dot: 'bg-green-500' };
    if (admin === 'A') return { label: 'Admin Down', color: 'bg-orange-50 text-orange-700 ring-1 ring-orange-600/20', dot: 'bg-orange-500' };
    if (link === 'D') return { label: 'Link Down', color: 'bg-red-50 text-red-700 ring-1 ring-red-600/20', dot: 'bg-red-500' };
    return { label: state, color: 'bg-yellow-50 text-yellow-700 ring-1 ring-yellow-600/20', dot: 'bg-yellow-500' };
}

// ── Parse uptime text ──
function parseUptime(raw) {
    if (!raw) return 'N/A';
    // VyOS format: "Uptime: 17h 19m 47s"
    const vyosMatch = raw.match(/Uptime:\s+(.+?)(?:\n|$)/i);
    if (vyosMatch) return vyosMatch[1].trim();
    // Fallback: "up 14 days, 3:22, 1 user"
    const match = raw.match(/up\s+(.+?),\s+\d+\s+user/);
    if (match) return match[1].trim();
    const match2 = raw.match(/up\s+(.+?)(?:,\s+load|$)/);
    if (match2) return match2[1].trim();
    return raw.trim().split('\n')[0]?.substring(0, 60) || 'N/A';
}

// ── Parse version text ──
function parseVersion(raw) {
    if (!raw) return 'N/A';
    const match = raw.match(/Version:\s+(.+)/i);
    if (match) return match[1].trim();
    // Try first non-empty line
    const lines = raw.split('\n').filter(l => l.trim());
    return lines[0]?.trim()?.substring(0, 40) || 'N/A';
}

// ── Parse BGP summary ──
function parseBgpSummary(raw) {
    if (!raw) return null;
    const lines = raw.split('\n').filter(l => l.trim());
    const neighbors = [];
    let localAs = '';

    for (const line of lines) {
        // "BGP router identifier 198.51.100.225, local AS number 64512 ..."
        const asMatch = line.match(/local AS number (\d+)/i);
        if (asMatch) localAs = asMatch[1];

        // Neighbor lines: IP  V  AS  MsgRcvd  MsgSent  TblVer  InQ  OutQ  Up/Down  State/PfxRcd  [PfxSnt]  [Desc]
        // VyOS 2026: "10.10.0.2  4  65002  329  330  2  0  0  05:25:33  2  2  N/A"
        const nbMatch = line.match(/^(\d+\.\d+\.\d+\.\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+\S+\s+\S+\s+\S+\s+\S+\s+(\S+)/);
        if (nbMatch) {
            const stateOrPfx = nbMatch[6].trim();
            const isEstablished = /^\d+$/.test(stateOrPfx);
            neighbors.push({
                ip: nbMatch[1],
                version: nbMatch[2],
                as: nbMatch[3],
                msgRcvd: nbMatch[4],
                msgSent: nbMatch[5],
                state: isEstablished ? `${stateOrPfx} pfx` : stateOrPfx,
                established: isEstablished,
            });
        }
    }

    if (neighbors.length === 0) return null;

    return {
        localAs,
        neighbors,
        established: neighbors.filter(n => n.established).length,
        total: neighbors.length,
    };
}

// ── Computed values ──
const hostname = props.systemInfo?.data?.['host-name'] || 'N/A';
const uptimeDisplay = parseUptime(props.uptime);
const versionDisplay = parseVersion(props.version);
const upCount = (props.interfaces || []).filter(i => i.state === 'u/u').length;
const downCount = (props.interfaces || []).filter(i => i.state?.includes('D')).length;
const totalInterfaces = (props.interfaces || []).length;
const bgp = parseBgpSummary(props.bgpSummary);

// ── Actions ──
function saveConfig() {
    router.post(route('config.save'));
}

function reboot() {
    rebootConfirm.value = false;
    // We don't have a dedicated reboot route, so we'll just alert for now
    // In a real setup you'd POST to a reboot endpoint
    if (confirm('Are you sure you want to reboot this router? This will cause a brief network outage.')) {
        // router.post would go here once a reboot route is added
        alert('Reboot would be triggered here. Add a reboot route to enable this.');
    }
}

function takeBackup() {
    router.post(route('config.backup'));
}
</script>

<template>
    <div>
        <!-- Page header -->
        <div class="mb-6 flex items-start justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Dashboard</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="showCustomize = true"
                class="inline-flex items-center gap-2 px-3 py-2 text-sm font-medium text-gray-600 dark:text-gray-400 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                </svg>
                Customize
            </button>
        </div>

        <!-- Customize Modal -->
        <Teleport to="body">
            <div v-if="showCustomize" class="fixed inset-0 z-[90] flex items-center justify-center">
                <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showCustomize = false"></div>
                <div class="relative w-full max-w-md bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100">Customize Dashboard</h3>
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
                                v-for="(widget, index) in widgetPrefs"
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
                                        @click="moveWidget(index, -1)"
                                        :disabled="index === 0"
                                        class="p-0.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 disabled:opacity-25 disabled:cursor-not-allowed"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                                        </svg>
                                    </button>
                                    <button
                                        @click="moveWidget(index, 1)"
                                        :disabled="index === widgetPrefs.length - 1"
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
                            @click="resetPreferences"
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
                                @click="savePreferences"
                                :disabled="widgetPrefsSaving"
                                class="px-4 py-1.5 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-lg disabled:opacity-50"
                            >
                                {{ widgetPrefsSaving ? 'Saving...' : 'Save' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- TOP ROW: 4 info cards (system_info widget)              -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('system_info')" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <!-- Hostname -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Hostname</div>
                        <div class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100 truncate">{{ hostname }}</div>
                    </div>
                    <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center">
                        <svg class="w-5 h-5 text-blue-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 14.25h13.5m-13.5 0a3 3 0 0 1-3-3m3 3a3 3 0 1 0 0 6h13.5a3 3 0 1 0 0-6m-13.5 0a3 3 0 0 1-3-3m3 3h13.5a3 3 0 0 0 3-3m-16.5 0a3 3 0 0 1 3-3h13.5a3 3 0 0 1 3 3m-19.5 0a4.5 4.5 0 0 1 .9-2.7L5.737 5.1a3.375 3.375 0 0 1 2.7-1.35h7.126c1.062 0 2.062.5 2.7 1.35l2.587 3.45a4.5 4.5 0 0 1 .9 2.7" />
                        </svg>
                    </div>
                </div>
            </div>

            <!-- Uptime -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Uptime</div>
                        <div class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100 truncate">{{ uptimeDisplay }}</div>
                    </div>
                    <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-green-50 flex items-center justify-center">
                        <svg class="w-5 h-5 text-green-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                    </div>
                </div>
            </div>

            <!-- VyOS Version -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between">
                    <div class="min-w-0">
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">VyOS Version</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900 dark:text-gray-100 truncate">{{ versionDisplay }}</div>
                    </div>
                    <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-purple-50 flex items-center justify-center">
                        <svg class="w-5 h-5 text-purple-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 0 1-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 0 1 4.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0 1 12 15a9.065 9.065 0 0 0-6.23.693L5 14.5m14.8.8 1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0 1 12 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5" />
                        </svg>
                    </div>
                </div>
            </div>

            <!-- Interfaces -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Interfaces</div>
                        <div class="mt-1 flex items-baseline gap-2">
                            <span class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ totalInterfaces }}</span>
                            <span class="text-xs text-green-600 font-medium">{{ upCount }} up</span>
                            <span v-if="downCount > 0" class="text-xs text-red-600 font-medium">{{ downCount }} down</span>
                        </div>
                    </div>
                    <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-amber-50 flex items-center justify-center">
                        <svg class="w-5 h-5 text-amber-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                        </svg>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- QUICK ACTIONS ROW                                      -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div class="flex flex-wrap gap-3 mb-6">
            <button
                @click="saveConfig"
                class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 hover:border-gray-300 transition-colors"
            >
                <svg class="w-4 h-4 text-gray-500" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                Save Config
            </button>
            <button
                @click="takeBackup"
                class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 hover:border-gray-300 transition-colors"
            >
                <svg class="w-4 h-4 text-gray-500" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0-3-3m3 3 3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                </svg>
                Take Backup
            </button>
            <button
                @click="reboot"
                class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-red-200 rounded-lg text-sm font-medium text-red-600 hover:bg-red-50 hover:border-red-300 transition-colors"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5.636 5.636a9 9 0 1 0 12.728 0M12 3v9" />
                </svg>
                Reboot
            </button>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- SYSTEM RESOURCES (live polling) - cpu_memory widget    -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('cpu_memory')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">System Resources</h2>
                    <!-- Live indicator -->
                    <span class="inline-flex items-center gap-1.5 text-xs text-gray-500">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
                        </span>
                        Live
                    </span>
                </div>
                <span v-if="displayTime" class="text-xs text-gray-400">Updated {{ displayTime }}</span>
            </div>

            <!-- Loading state -->
            <div v-if="statsLoading && !stats" class="p-8 text-center">
                <div class="inline-flex items-center gap-2 text-sm text-gray-500">
                    <svg class="animate-spin h-4 w-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    Loading system resources...
                </div>
            </div>

            <!-- Error state -->
            <div v-else-if="statsError && !stats" class="p-6">
                <p class="text-sm text-red-600">Failed to load stats: {{ statsError }}</p>
            </div>

            <!-- Stats grid -->
            <div v-else-if="stats" class="p-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">

                    <!-- CPU Gauge -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center">
                                    <svg class="w-4 h-4 text-blue-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 3v1.5M4.5 8.25H3m18 0h-1.5M4.5 12H3m18 0h-1.5M4.5 15.75H3m18 0h-1.5M8.25 19.5V21M12 3v1.5m0 15V21m3.75-18v1.5m0 15V21m-9-1.5h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 6 8.25v9A2.25 2.25 0 0 0 8.25 19.5Z" />
                                    </svg>
                                </div>
                                <span class="text-sm font-medium text-gray-700">CPU</span>
                            </div>
                            <span v-if="!stats.cpu?.error" class="text-lg font-bold" :class="barTextColor(stats.cpu?.percent || 0)">
                                {{ stats.cpu?.percent || 0 }}%
                            </span>
                        </div>
                        <div v-if="!stats.cpu?.error">
                            <!-- CPU ring gauge -->
                            <div class="flex items-center justify-center">
                                <div class="relative w-24 h-24">
                                    <svg class="w-24 h-24 transform -rotate-90" viewBox="0 0 100 100">
                                        <circle cx="50" cy="50" r="42" fill="none" stroke-width="8" class="stroke-gray-100" />
                                        <circle cx="50" cy="50" r="42" fill="none" stroke-width="8"
                                            stroke-linecap="round"
                                            :class="stats.cpu?.percent >= 80 ? 'stroke-red-500' : stats.cpu?.percent >= 60 ? 'stroke-yellow-500' : 'stroke-blue-500'"
                                            :stroke-dasharray="`${(stats.cpu?.percent || 0) * 2.64} 264`"
                                        />
                                    </svg>
                                    <div class="absolute inset-0 flex items-center justify-center">
                                        <span class="text-xs text-gray-500">
                                            <template v-if="stats.cpu?.user !== undefined">
                                                {{ stats.cpu.user }}% usr
                                            </template>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p v-else class="text-xs text-gray-400 italic">Unavailable</p>
                        <!-- CPU Sparkline -->
                        <div v-if="sparkData?.cpu?.length > 1" class="mt-2">
                            <svg viewBox="0 0 120 30" class="w-full h-8" preserveAspectRatio="none">
                                <path
                                    :d="sparklinePath(sparkData.cpu, 120, 28)"
                                    fill="none"
                                    stroke="#3b82f6"
                                    stroke-width="1.5"
                                    stroke-linejoin="round"
                                />
                            </svg>
                            <p class="text-[10px] text-gray-400 text-center">Last hour</p>
                        </div>
                    </div>

                    <!-- Memory Bar -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-lg bg-purple-50 flex items-center justify-center">
                                    <svg class="w-4 h-4 text-purple-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25a2.25 2.25 0 0 1-2.25-2.25v-2.25Z" />
                                    </svg>
                                </div>
                                <span class="text-sm font-medium text-gray-700">Memory</span>
                            </div>
                            <span v-if="!stats.memory?.error" class="text-sm font-bold" :class="barTextColor(stats.memory?.percent || 0)">
                                {{ stats.memory?.percent || 0 }}%
                            </span>
                        </div>
                        <div v-if="!stats.memory?.error" class="space-y-2">
                            <div class="w-full h-3 rounded-full" :class="barBgColor(stats.memory?.percent || 0)">
                                <div
                                    class="h-3 rounded-full transition-all duration-500"
                                    :class="barColor(stats.memory?.percent || 0)"
                                    :style="{ width: (stats.memory?.percent || 0) + '%' }"
                                ></div>
                            </div>
                            <div class="flex justify-between text-xs text-gray-500">
                                <span>{{ formatMem(stats.memory?.used) }} used</span>
                                <span>{{ formatMem(stats.memory?.total) }} total</span>
                            </div>
                            <div v-if="stats.memory?.cached" class="text-xs text-gray-400">
                                Buffers: {{ formatMem(stats.memory?.buffers) }} / Cached: {{ formatMem(stats.memory?.cached) }}
                            </div>
                        </div>
                        <p v-else class="text-xs text-gray-400 italic">Unavailable</p>
                        <!-- Memory Sparkline -->
                        <div v-if="sparkData?.memory?.length > 1" class="mt-2">
                            <svg viewBox="0 0 120 30" class="w-full h-8" preserveAspectRatio="none">
                                <path
                                    :d="sparklinePath(sparkData.memory, 120, 28)"
                                    fill="none"
                                    stroke="#a855f7"
                                    stroke-width="1.5"
                                    stroke-linejoin="round"
                                />
                            </svg>
                            <p class="text-[10px] text-gray-400 text-center">Last hour</p>
                        </div>
                    </div>

                    <!-- Disk Bar -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-lg bg-amber-50 flex items-center justify-center">
                                    <svg class="w-4 h-4 text-amber-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
                                    </svg>
                                </div>
                                <span class="text-sm font-medium text-gray-700">Disk</span>
                            </div>
                            <span v-if="!stats.storage?.error" class="text-sm font-bold" :class="barTextColor(stats.storage?.percent || 0)">
                                {{ stats.storage?.percent || 0 }}%
                            </span>
                        </div>
                        <div v-if="!stats.storage?.error" class="space-y-2">
                            <div class="w-full h-3 rounded-full" :class="barBgColor(stats.storage?.percent || 0)">
                                <div
                                    class="h-3 rounded-full transition-all duration-500"
                                    :class="barColor(stats.storage?.percent || 0)"
                                    :style="{ width: (stats.storage?.percent || 0) + '%' }"
                                ></div>
                            </div>
                            <div class="flex justify-between text-xs text-gray-500">
                                <span>{{ stats.storage?.used || '?' }} used</span>
                                <span>{{ stats.storage?.size || '?' }} total</span>
                            </div>
                            <div class="text-xs text-gray-400">
                                {{ stats.storage?.available || '?' }} available ({{ stats.storage?.mounted || '/' }})
                            </div>
                        </div>
                        <p v-else class="text-xs text-gray-400 italic">Unavailable</p>
                    </div>

                    <!-- NTP Status -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-lg bg-green-50 flex items-center justify-center">
                                    <svg class="w-4 h-4 text-green-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                    </svg>
                                </div>
                                <span class="text-sm font-medium text-gray-700">NTP</span>
                            </div>
                        </div>
                        <div v-if="!stats.ntp?.error" class="space-y-2">
                            <div class="flex items-center gap-2">
                                <span
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium"
                                    :class="stats.ntp?.synced
                                        ? 'bg-green-50 text-green-700 ring-1 ring-green-600/20'
                                        : 'bg-red-50 text-red-700 ring-1 ring-red-600/20'"
                                >
                                    <span
                                        class="w-1.5 h-1.5 rounded-full"
                                        :class="stats.ntp?.synced ? 'bg-green-500' : 'bg-red-500'"
                                    ></span>
                                    {{ stats.ntp?.synced ? 'Synced' : 'Not Synced' }}
                                </span>
                            </div>
                            <div v-if="stats.ntp?.server" class="text-xs text-gray-500">
                                Server: <span class="font-mono">{{ stats.ntp.server }}</span>
                            </div>
                            <div v-if="stats.ntp?.offset !== null && stats.ntp?.offset !== undefined" class="text-xs text-gray-500">
                                Offset: <span class="font-mono">{{ stats.ntp.offset }}s</span>
                            </div>
                        </div>
                        <div v-else class="space-y-2">
                            <p class="text-xs text-amber-600 font-medium">NTP not configured</p>
                            <p class="text-xs text-gray-400">Time sync is important for logs, certs, and VPN tunnels.</p>
                            <Link
                                :href="route('system.index')"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-50 text-primary-700 hover:bg-primary-100 transition-colors"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                                Configure NTP
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- INTERFACE SUMMARY TABLE - interfaces widget            -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('interfaces') && interfaces && interfaces.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Interface Summary</h2>
                <Link :href="route('interfaces.index')" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                    View All
                </Link>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-left">
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Interface</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Status</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">IP Address</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">MTU</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Description</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="iface in interfaces"
                            :key="iface.name"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                        >
                            <td class="px-5 py-2.5">
                                <div class="font-medium text-gray-900 font-mono text-xs">{{ iface.name }}</div>
                                <div class="text-[11px] text-gray-400">{{ iface.type }}</div>
                            </td>
                            <td class="px-5 py-2.5">
                                <span
                                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-medium"
                                    :class="stateInfo(iface.state).color"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full" :class="stateInfo(iface.state).dot"></span>
                                    {{ stateInfo(iface.state).label }}
                                </span>
                            </td>
                            <td class="px-5 py-2.5">
                                <div v-if="iface.ip" class="font-mono text-xs text-gray-700">
                                    <div v-for="ip in iface.ip.split(', ')" :key="ip">{{ ip }}</div>
                                </div>
                                <span v-else class="text-gray-300">&mdash;</span>
                            </td>
                            <td class="px-5 py-2.5 text-xs text-gray-600">
                                {{ iface.mtu }}
                            </td>
                            <td class="px-5 py-2.5 text-xs text-gray-500 max-w-xs truncate">
                                {{ iface.description || '&mdash;' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- BGP SUMMARY PANEL - bgp widget                         -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('bgp') && bgp" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">BGP Summary</h2>
                    <span v-if="bgp.localAs" class="text-xs text-gray-500 font-mono">AS {{ bgp.localAs }}</span>
                </div>
                <div class="flex items-center gap-4 text-xs">
                    <span class="text-gray-500">
                        <span class="font-semibold text-green-700">{{ bgp.established }}</span> / {{ bgp.total }} established
                    </span>
                    <Link :href="route('routing.bgp')" class="font-medium text-blue-600 hover:text-blue-800">
                        Configure
                    </Link>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-left">
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Neighbor</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">AS</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Msg Rcvd</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Msg Sent</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">State / Pfx Rcd</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="n in bgp.neighbors"
                            :key="n.ip"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                        >
                            <td class="px-5 py-2.5 font-mono text-xs text-gray-900">{{ n.ip }}</td>
                            <td class="px-5 py-2.5 text-xs text-gray-700 font-mono">{{ n.as }}</td>
                            <td class="px-5 py-2.5 text-xs text-gray-600">{{ n.msgRcvd }}</td>
                            <td class="px-5 py-2.5 text-xs text-gray-600">{{ n.msgSent }}</td>
                            <td class="px-5 py-2.5">
                                <span
                                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-medium"
                                    :class="n.established
                                        ? 'bg-green-50 text-green-700 ring-1 ring-green-600/20'
                                        : 'bg-red-50 text-red-700 ring-1 ring-red-600/20'"
                                >
                                    <span
                                        class="w-1.5 h-1.5 rounded-full"
                                        :class="n.established ? 'bg-green-500' : 'bg-red-500'"
                                    ></span>
                                    {{ n.state }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- ROUTE SUMMARY - route_summary widget                   -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('route_summary')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center">
                        <svg class="w-4 h-4 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                        </svg>
                    </div>
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Route Summary</h2>
                </div>
                <Link :href="route('routing.table')" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                    View Routing Table
                </Link>
            </div>
            <div class="p-5">
                <div v-if="extraData.routes?.summary" class="grid grid-cols-2 gap-4">
                    <div v-for="(count, protocol) in extraData.routes.summary" :key="protocol" class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <span class="text-xs font-medium text-gray-600 dark:text-gray-400 capitalize">{{ protocol }}</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-gray-100">{{ count }}</span>
                    </div>
                </div>
                <div v-else-if="extraData.routes?.routes" class="space-y-3">
                    <div class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <span class="text-xs font-medium text-gray-600 dark:text-gray-400">Total Routes</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-gray-100">{{ Array.isArray(extraData.routes.routes) ? extraData.routes.routes.length : 'N/A' }}</span>
                    </div>
                </div>
                <div v-else class="text-center py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">Route data not loaded</p>
                    <Link :href="route('routing.table')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition-colors">
                        View Details
                    </Link>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- DHCP LEASES - dhcp_leases widget                       -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('dhcp_leases')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-teal-50 flex items-center justify-center">
                        <svg class="w-4 h-4 text-teal-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.288 15.038a5.25 5.25 0 0 1 7.424 0M5.106 11.856c3.807-3.808 9.98-3.808 13.788 0M1.924 8.674c5.565-5.565 14.587-5.565 20.152 0M12.53 18.22l-.53.53-.53-.53a.75.75 0 0 1 1.06 0Z" />
                        </svg>
                    </div>
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">DHCP Leases</h2>
                </div>
                <Link :href="route('services.dhcp')" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                    Manage DHCP
                </Link>
            </div>
            <div class="p-5">
                <div v-if="extraData.dhcpLeases?.leases" class="space-y-3">
                    <div class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <span class="text-xs font-medium text-gray-600 dark:text-gray-400">Active Leases</span>
                        <span class="text-sm font-bold text-gray-900 dark:text-gray-100">{{ Array.isArray(extraData.dhcpLeases.leases) ? extraData.dhcpLeases.leases.length : 0 }}</span>
                    </div>
                    <div v-if="extraData.dhcpLeases.pools" class="space-y-2">
                        <div v-for="pool in extraData.dhcpLeases.pools" :key="pool.name" class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                            <span class="text-xs font-medium text-gray-600 dark:text-gray-400">{{ pool.name }}</span>
                            <div class="flex items-center gap-2">
                                <div class="w-16 h-2 rounded-full bg-gray-200 dark:bg-gray-700">
                                    <div class="h-2 rounded-full bg-teal-500" :style="{ width: (pool.utilization || 0) + '%' }"></div>
                                </div>
                                <span class="text-xs text-gray-500">{{ pool.utilization || 0 }}%</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div v-else class="text-center py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">DHCP lease data not available</p>
                    <Link :href="route('services.dhcp')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-teal-50 text-teal-700 hover:bg-teal-100 transition-colors">
                        View Details
                    </Link>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- DNS STATS - dns_stats widget                           -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('dns_stats')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-cyan-50 flex items-center justify-center">
                        <svg class="w-4 h-4 text-cyan-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 0 1 3 12c0-1.605.42-3.113 1.157-4.418" />
                        </svg>
                    </div>
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">DNS Stats</h2>
                </div>
                <Link :href="route('services.dns')" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                    Configure DNS
                </Link>
            </div>
            <div class="p-5">
                <div v-if="stats?.dns" class="grid grid-cols-2 gap-4">
                    <div class="px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">Cache Hits</div>
                        <div class="text-lg font-bold text-gray-900 dark:text-gray-100">{{ stats.dns.cache_hits ?? 'N/A' }}</div>
                    </div>
                    <div class="px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">Cache Misses</div>
                        <div class="text-lg font-bold text-gray-900 dark:text-gray-100">{{ stats.dns.cache_misses ?? 'N/A' }}</div>
                    </div>
                    <div v-if="stats.dns.cache_size !== undefined" class="px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">Cache Size</div>
                        <div class="text-lg font-bold text-gray-900 dark:text-gray-100">{{ stats.dns.cache_size }}</div>
                    </div>
                    <div v-if="stats.dns.queries !== undefined" class="px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Queries</div>
                        <div class="text-lg font-bold text-gray-900 dark:text-gray-100">{{ stats.dns.queries }}</div>
                    </div>
                </div>
                <div v-else class="text-center py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">DNS statistics not available</p>
                    <Link :href="route('services.dns')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-cyan-50 text-cyan-700 hover:bg-cyan-100 transition-colors">
                        View Details
                    </Link>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- CONFIG STATUS - config_status widget                   -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('config_status')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-orange-50 flex items-center justify-center">
                        <svg class="w-4 h-4 text-orange-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                        </svg>
                    </div>
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Config Status</h2>
                </div>
                <Link :href="route('config.editor')" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                    Manage Config
                </Link>
            </div>
            <div class="p-5">
                <div class="space-y-3">
                    <div class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <span class="text-xs font-medium text-gray-600 dark:text-gray-400">Last Saved</span>
                        <span class="text-xs font-mono text-gray-900 dark:text-gray-100">{{ stats?.config?.last_saved || 'N/A' }}</span>
                    </div>
                    <div class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <span class="text-xs font-medium text-gray-600 dark:text-gray-400">Drift Detection</span>
                        <span
                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-medium"
                            :class="stats?.config?.has_drift
                                ? 'bg-yellow-50 text-yellow-700 ring-1 ring-yellow-600/20'
                                : 'bg-green-50 text-green-700 ring-1 ring-green-600/20'"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="stats?.config?.has_drift ? 'bg-yellow-500' : 'bg-green-500'"></span>
                            {{ stats?.config?.has_drift ? 'Drift Detected' : stats?.config ? 'In Sync' : 'N/A' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                        <span class="text-xs font-medium text-gray-600 dark:text-gray-400">Pending Changes</span>
                        <span class="text-xs font-mono text-gray-900 dark:text-gray-100">{{ stats?.config?.pending_changes ?? 'N/A' }}</span>
                    </div>
                </div>
                <div class="mt-4 flex gap-2">
                    <button
                        @click="saveConfig"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-orange-50 text-orange-700 hover:bg-orange-100 transition-colors"
                    >
                        Save Config
                    </button>
                    <button
                        @click="takeBackup"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                    >
                        Take Backup
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- WIREGUARD PEERS - wireguard_peers widget               -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('wireguard_peers')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-violet-50 flex items-center justify-center">
                        <svg class="w-4 h-4 text-violet-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                        </svg>
                    </div>
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">WireGuard Peers</h2>
                </div>
                <Link :href="route('vpn.wireguard')" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                    Manage WireGuard
                </Link>
            </div>
            <div class="p-5">
                <div v-if="extraData.wireguard?.peers?.length" class="space-y-2">
                    <div
                        v-for="peer in extraData.wireguard.peers"
                        :key="peer.public_key || peer.name"
                        class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="text-xs font-medium text-gray-900 dark:text-gray-100 truncate">{{ peer.name || peer.public_key?.substring(0, 12) + '...' }}</div>
                            <div class="text-[11px] text-gray-500">
                                Last handshake: <span class="font-mono">{{ peer.last_handshake || 'N/A' }}</span>
                            </div>
                        </div>
                        <div class="text-right flex-shrink-0 ml-3">
                            <span
                                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-medium"
                                :class="peer.active
                                    ? 'bg-green-50 text-green-700 ring-1 ring-green-600/20'
                                    : 'bg-gray-100 text-gray-500 ring-1 ring-gray-300/20'"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="peer.active ? 'bg-green-500' : 'bg-gray-400'"></span>
                                {{ peer.active ? 'Active' : 'Idle' }}
                            </span>
                            <div v-if="peer.transfer_rx || peer.transfer_tx" class="text-[10px] text-gray-400 mt-0.5">
                                {{ peer.transfer_rx || '0' }} / {{ peer.transfer_tx || '0' }}
                            </div>
                        </div>
                    </div>
                </div>
                <div v-else-if="extraData.wireguard?.interfaces?.length" class="space-y-2">
                    <div
                        v-for="iface in extraData.wireguard.interfaces"
                        :key="iface.name"
                        class="flex items-center justify-between px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900"
                    >
                        <span class="text-xs font-medium text-gray-900 dark:text-gray-100 font-mono">{{ iface.name }}</span>
                        <span class="text-xs text-gray-500">{{ iface.peers_count ?? '?' }} peers</span>
                    </div>
                </div>
                <div v-else class="text-center py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">No WireGuard data available</p>
                    <Link :href="route('vpn.wireguard')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-violet-50 text-violet-700 hover:bg-violet-100 transition-colors">
                        View Details
                    </Link>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- SERVICES HEALTH - services_health widget               -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('services_health')" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 14.25h13.5m-13.5 0a3 3 0 0 1-3-3m3 3a3 3 0 1 0 0 6h13.5a3 3 0 1 0 0-6m-13.5 0a3 3 0 0 1-3-3m3 3h13.5a3 3 0 0 0 3-3m-16.5 0a3 3 0 0 1 3-3h13.5a3 3 0 0 1 3 3m-19.5 0a4.5 4.5 0 0 1 .9-2.7L5.737 5.1a3.375 3.375 0 0 1 2.7-1.35h7.126c1.062 0 2.062.5 2.7 1.35l2.587 3.45a4.5 4.5 0 0 1 .9 2.7" />
                        </svg>
                    </div>
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Services Health</h2>
                </div>
                <Link :href="route('services.index')" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                    View All Services
                </Link>
            </div>
            <div class="p-5">
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                    <div
                        v-for="svc in [
                            { name: 'SSH', key: 'ssh', icon: 'terminal' },
                            { name: 'DNS', key: 'dns', icon: 'globe' },
                            { name: 'DHCP', key: 'dhcp', icon: 'wifi' },
                            { name: 'NTP', key: 'ntp', icon: 'clock' },
                            { name: 'LLDP', key: 'lldp', icon: 'link' },
                            { name: 'SNMP', key: 'snmp', icon: 'chart' },
                            { name: 'BGP', key: 'bgp', icon: 'route' },
                            { name: 'Firewall', key: 'firewall', icon: 'shield' },
                        ]"
                        :key="svc.key"
                        class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg border"
                        :class="stats?.services?.[svc.key] === 'running'
                            ? 'border-green-200 dark:border-green-800 bg-green-50 dark:bg-green-900/20'
                            : stats?.services?.[svc.key] === 'stopped'
                                ? 'border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20'
                                : 'border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900'"
                    >
                        <span
                            class="w-2 h-2 rounded-full flex-shrink-0"
                            :class="stats?.services?.[svc.key] === 'running'
                                ? 'bg-green-500'
                                : stats?.services?.[svc.key] === 'stopped'
                                    ? 'bg-red-500'
                                    : 'bg-gray-400'"
                        ></span>
                        <div class="min-w-0">
                            <div class="text-xs font-medium text-gray-900 dark:text-gray-100">{{ svc.name }}</div>
                            <div class="text-[10px] text-gray-500 dark:text-gray-400 capitalize">
                                {{ stats?.services?.[svc.key] || 'Unknown' }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════ -->
        <!-- SYSTEM CONFIGURATION (collapsible) - system_info       -->
        <!-- ═══════════════════════════════════════════════════════ -->
        <div v-if="isWidgetVisible('system_info') && systemInfo?.data" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <button
                @click="showConfig = !showConfig"
                class="w-full px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between text-left hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
            >
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">System Configuration</h2>
                <svg
                    class="w-5 h-5 text-gray-400 transition-transform duration-200"
                    :class="{ 'rotate-180': showConfig }"
                    fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                </svg>
            </button>
            <div v-show="showConfig" class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 rounded-lg p-4 border border-gray-100 max-h-96 overflow-y-auto">{{ JSON.stringify(systemInfo.data, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
