<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    nodes: Array,
});

const statuses = ref([]);
const loading = ref(true);
const currentTime = ref(new Date());
const activePanel = ref(0);
const paused = ref(false);
const isFullscreen = ref(false);
const rotationInterval = ref(15);
const showSettings = ref(false);
const panelsEnabled = ref([true, true, true]);

let dataInterval = null;
let rotationTimer = null;
let clockTimer = null;

const panelNames = ['Node Grid', 'Alert Feed', 'Network Stats'];

// Clock
function updateClock() {
    currentTime.value = new Date();
}

// Data fetching
async function fetchData() {
    try {
        const response = await fetch(route('wallboard.data'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        statuses.value = await response.json();
    } catch (e) {
        // keep existing data
    } finally {
        loading.value = false;
    }
}

// Panel rotation
function startRotation() {
    stopRotation();
    rotationTimer = setInterval(() => {
        if (!paused.value) {
            nextPanel();
        }
    }, rotationInterval.value * 1000);
}

function stopRotation() {
    if (rotationTimer) clearInterval(rotationTimer);
}

function nextPanel() {
    const enabledPanels = panelsEnabled.value.reduce((acc, v, i) => v ? [...acc, i] : acc, []);
    if (enabledPanels.length === 0) return;
    const currentIdx = enabledPanels.indexOf(activePanel.value);
    const nextIdx = (currentIdx + 1) % enabledPanels.length;
    activePanel.value = enabledPanels[nextIdx];
}

function prevPanel() {
    const enabledPanels = panelsEnabled.value.reduce((acc, v, i) => v ? [...acc, i] : acc, []);
    if (enabledPanels.length === 0) return;
    const currentIdx = enabledPanels.indexOf(activePanel.value);
    const prevIdx = (currentIdx - 1 + enabledPanels.length) % enabledPanels.length;
    activePanel.value = enabledPanels[prevIdx];
}

function toggleFullscreen() {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen();
        isFullscreen.value = true;
    } else {
        document.exitFullscreen();
        isFullscreen.value = false;
    }
}

// Keyboard shortcuts
function onKeydown(e) {
    if (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT') return;
    if (e.code === 'Space') {
        e.preventDefault();
        paused.value = !paused.value;
    }
    if (e.key === 'ArrowRight') {
        e.preventDefault();
        nextPanel();
    }
    if (e.key === 'ArrowLeft') {
        e.preventDefault();
        prevPanel();
    }
    if (e.key === 'f' || e.key === 'F') {
        e.preventDefault();
        toggleFullscreen();
    }
}

// Computed stats
const onlineNodes = computed(() => statuses.value.filter(s => s.online));
const offlineNodes = computed(() => statuses.value.filter(s => !s.online));
const totalAlerts = computed(() => statuses.value.reduce((sum, s) => sum + (s.alerts || 0), 0));
const totalInterfacesUp = computed(() => statuses.value.reduce((sum, s) => sum + (s.interfaces?.up || 0), 0));
const totalInterfacesDown = computed(() => {
    return statuses.value.reduce((sum, s) => {
        const total = s.interfaces?.total || 0;
        const up = s.interfaces?.up || 0;
        return sum + (total - up);
    }, 0);
});
const totalVpnTunnels = computed(() => statuses.value.reduce((sum, s) => sum + (s.vpn_tunnels || 0), 0));
const healthPercent = computed(() => {
    if (statuses.value.length === 0) return 0;
    return Math.round((onlineNodes.value.length / statuses.value.length) * 100);
});

const alertFeed = computed(() => {
    // Collect alerts from nodes that have them
    return statuses.value
        .filter(s => (s.alerts || 0) > 0)
        .map(s => ({
            node: s.name,
            count: s.alerts,
            online: s.online,
        }));
});

const formattedTime = computed(() => {
    return currentTime.value.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
});

const formattedDate = computed(() => {
    return currentTime.value.toLocaleDateString('en-GB', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
});

onMounted(() => {
    fetchData();
    dataInterval = setInterval(fetchData, 10000);
    clockTimer = setInterval(updateClock, 1000);
    startRotation();
    document.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    if (dataInterval) clearInterval(dataInterval);
    if (clockTimer) clearInterval(clockTimer);
    stopRotation();
    document.removeEventListener('keydown', onKeydown);
});

function setRotationInterval(seconds) {
    rotationInterval.value = seconds;
    startRotation();
}

function cpuColor(percent) {
    if (percent >= 90) return 'text-red-400';
    if (percent >= 70) return 'text-yellow-400';
    return 'text-green-400';
}

function memColor(percent) {
    if (percent >= 90) return 'text-red-400';
    if (percent >= 70) return 'text-yellow-400';
    return 'text-green-400';
}
</script>

<template>
    <div class="min-h-screen bg-[#0f172a] text-white font-sans">
        <!-- Top Bar -->
        <header class="flex items-center justify-between px-6 py-3 bg-[#0f172a] border-b border-white/10">
            <div class="flex items-center gap-4">
                <div class="w-8 h-8 rounded-lg bg-blue-600 flex items-center justify-center font-bold text-sm">V</div>
                <h1 class="text-xl font-semibold tracking-wide">VyOS Network Operations Center</h1>
            </div>
            <div class="flex items-center gap-6">
                <div class="text-right">
                    <div class="text-3xl font-mono font-bold tabular-nums">{{ formattedTime }}</div>
                    <div class="text-xs text-white/50">{{ formattedDate }}</div>
                </div>
                <div class="flex items-center gap-2">
                    <span
                        v-if="paused"
                        class="px-2 py-1 text-xs font-medium bg-yellow-600/30 text-yellow-300 rounded"
                    >PAUSED</span>
                    <Link
                        :href="route('dashboard')"
                        class="px-3 py-1.5 text-sm bg-white/10 hover:bg-white/20 rounded-lg transition-colors"
                    >
                        Exit
                    </Link>
                </div>
            </div>
        </header>

        <!-- Panel indicators -->
        <div class="flex items-center justify-center gap-2 py-2">
            <template v-for="(name, idx) in panelNames" :key="idx">
                <button
                    v-if="panelsEnabled[idx]"
                    @click="activePanel = idx"
                    class="px-3 py-1 text-xs rounded-full transition-colors"
                    :class="activePanel === idx ? 'bg-blue-600 text-white' : 'bg-white/10 text-white/50 hover:bg-white/20'"
                >
                    {{ name }}
                </button>
            </template>
        </div>

        <!-- Loading -->
        <div v-if="loading" class="flex items-center justify-center h-[70vh]">
            <div class="text-center">
                <div class="w-16 h-16 border-4 border-blue-500/30 border-t-blue-500 rounded-full animate-spin mx-auto mb-4"></div>
                <p class="text-xl text-white/50">Loading node data...</p>
            </div>
        </div>

        <!-- Panels -->
        <div v-else class="px-6 py-4">

            <!-- Panel 1: Node Grid -->
            <div v-show="activePanel === 0">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 gap-4">
                    <div
                        v-for="node in statuses"
                        :key="node.id"
                        class="relative rounded-xl p-5 border transition-all duration-300"
                        :class="node.online
                            ? (node.alerts > 0
                                ? 'bg-red-950/40 border-red-500/40 shadow-lg shadow-red-500/10'
                                : 'bg-green-950/30 border-green-500/30 shadow-lg shadow-green-500/10')
                            : 'bg-red-950/50 border-red-500/50 shadow-lg shadow-red-500/20'"
                    >
                        <!-- Status indicator -->
                        <div class="flex items-start justify-between mb-4">
                            <div class="min-w-0">
                                <h3 class="text-2xl font-bold truncate">{{ node.name }}</h3>
                                <p class="text-sm text-white/40 truncate">{{ node.location || node.host }}</p>
                            </div>
                            <div class="flex-shrink-0 ml-3">
                                <div
                                    class="w-5 h-5 rounded-full"
                                    :class="node.online ? 'bg-green-400 animate-pulse' : 'bg-red-500 animate-pulse'"
                                ></div>
                            </div>
                        </div>

                        <div v-if="node.online" class="space-y-3">
                            <!-- CPU Gauge -->
                            <div>
                                <div class="flex items-center justify-between text-sm mb-1">
                                    <span class="text-white/50">CPU</span>
                                    <span :class="cpuColor(node.cpu?.percent || 0)" class="font-mono font-bold text-lg">
                                        {{ (node.cpu?.percent || 0).toFixed(0) }}%
                                    </span>
                                </div>
                                <div class="h-2 rounded-full bg-white/10 overflow-hidden">
                                    <div
                                        class="h-full rounded-full transition-all duration-500"
                                        :class="(node.cpu?.percent || 0) >= 90 ? 'bg-red-500' : (node.cpu?.percent || 0) >= 70 ? 'bg-yellow-500' : 'bg-green-500'"
                                        :style="{ width: Math.min(node.cpu?.percent || 0, 100) + '%' }"
                                    ></div>
                                </div>
                            </div>

                            <!-- Memory Gauge -->
                            <div>
                                <div class="flex items-center justify-between text-sm mb-1">
                                    <span class="text-white/50">Memory</span>
                                    <span :class="memColor(node.memory?.percent || 0)" class="font-mono font-bold text-lg">
                                        {{ (node.memory?.percent || 0).toFixed(0) }}%
                                    </span>
                                </div>
                                <div class="h-2 rounded-full bg-white/10 overflow-hidden">
                                    <div
                                        class="h-full rounded-full transition-all duration-500"
                                        :class="(node.memory?.percent || 0) >= 90 ? 'bg-red-500' : (node.memory?.percent || 0) >= 70 ? 'bg-yellow-500' : 'bg-green-500'"
                                        :style="{ width: Math.min(node.memory?.percent || 0, 100) + '%' }"
                                    ></div>
                                </div>
                            </div>

                            <!-- Stats row -->
                            <div class="flex items-center gap-4 text-sm text-white/60 pt-1">
                                <span title="Interfaces up/total">
                                    IF {{ node.interfaces?.up || 0 }}/{{ node.interfaces?.total || 0 }}
                                </span>
                                <span v-if="node.vpn_tunnels" title="VPN tunnels">
                                    VPN {{ node.vpn_tunnels }}
                                </span>
                                <span v-if="node.alerts > 0" class="text-red-400 font-semibold" title="Active alerts">
                                    {{ node.alerts }} alert{{ node.alerts > 1 ? 's' : '' }}
                                </span>
                            </div>
                        </div>
                        <div v-else class="mt-4">
                            <p class="text-2xl font-bold text-red-400">OFFLINE</p>
                            <p v-if="node.error" class="text-xs text-red-400/60 mt-1 truncate">{{ node.error }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Panel 2: Alert Feed -->
            <div v-show="activePanel === 1">
                <div class="max-w-4xl mx-auto">
                    <h2 class="text-4xl font-bold mb-6 text-center">Active Alerts</h2>
                    <div v-if="totalAlerts === 0" class="text-center py-20">
                        <div class="text-6xl mb-4 text-green-400">0</div>
                        <p class="text-2xl text-white/50">No active alerts - all clear</p>
                    </div>
                    <div v-else class="space-y-3">
                        <div
                            v-for="alert in alertFeed"
                            :key="alert.node"
                            class="flex items-center justify-between px-6 py-4 rounded-xl bg-red-950/40 border border-red-500/30"
                        >
                            <div class="flex items-center gap-4">
                                <div class="w-4 h-4 rounded-full bg-red-500 animate-pulse"></div>
                                <span class="text-2xl font-semibold">{{ alert.node }}</span>
                            </div>
                            <div class="text-3xl font-mono font-bold text-red-400">
                                {{ alert.count }} alert{{ alert.count > 1 ? 's' : '' }}
                            </div>
                        </div>
                    </div>
                    <!-- Offline nodes -->
                    <div v-if="offlineNodes.length > 0" class="mt-8">
                        <h3 class="text-2xl font-bold mb-4 text-red-400 text-center">Offline Nodes</h3>
                        <div class="space-y-3">
                            <div
                                v-for="node in offlineNodes"
                                :key="node.id"
                                class="flex items-center justify-between px-6 py-4 rounded-xl bg-red-950/60 border border-red-600/50"
                            >
                                <div class="flex items-center gap-4">
                                    <div class="w-4 h-4 rounded-full bg-red-600"></div>
                                    <span class="text-2xl font-semibold">{{ node.name }}</span>
                                </div>
                                <span class="text-xl text-red-400 font-bold">UNREACHABLE</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Panel 3: Network Stats -->
            <div v-show="activePanel === 2">
                <div class="max-w-5xl mx-auto">
                    <!-- Health percentage -->
                    <div class="text-center mb-10">
                        <div
                            class="text-8xl font-mono font-bold tabular-nums"
                            :class="healthPercent === 100 ? 'text-green-400' : healthPercent >= 75 ? 'text-yellow-400' : 'text-red-400'"
                        >
                            {{ healthPercent }}%
                        </div>
                        <p class="text-2xl text-white/50 mt-2">Overall Network Health</p>
                    </div>

                    <!-- Stats grid -->
                    <div class="grid grid-cols-2 lg:grid-cols-3 gap-6">
                        <!-- Nodes Up -->
                        <div class="bg-green-950/30 border border-green-500/20 rounded-xl p-6 text-center">
                            <div class="text-6xl font-mono font-bold text-green-400 tabular-nums">{{ onlineNodes.length }}</div>
                            <p class="text-xl text-white/50 mt-2">Nodes Up</p>
                        </div>
                        <!-- Nodes Down -->
                        <div class="rounded-xl p-6 text-center"
                            :class="offlineNodes.length > 0 ? 'bg-red-950/40 border border-red-500/30' : 'bg-white/5 border border-white/10'"
                        >
                            <div class="text-6xl font-mono font-bold tabular-nums"
                                :class="offlineNodes.length > 0 ? 'text-red-400' : 'text-white/30'"
                            >{{ offlineNodes.length }}</div>
                            <p class="text-xl text-white/50 mt-2">Nodes Down</p>
                        </div>
                        <!-- Active Alerts -->
                        <div class="rounded-xl p-6 text-center"
                            :class="totalAlerts > 0 ? 'bg-red-950/40 border border-red-500/30' : 'bg-white/5 border border-white/10'"
                        >
                            <div class="text-6xl font-mono font-bold tabular-nums"
                                :class="totalAlerts > 0 ? 'text-red-400' : 'text-white/30'"
                            >{{ totalAlerts }}</div>
                            <p class="text-xl text-white/50 mt-2">Active Alerts</p>
                        </div>
                        <!-- Interfaces Up -->
                        <div class="bg-white/5 border border-white/10 rounded-xl p-6 text-center">
                            <div class="text-6xl font-mono font-bold text-blue-400 tabular-nums">{{ totalInterfacesUp }}</div>
                            <p class="text-xl text-white/50 mt-2">Interfaces Up</p>
                        </div>
                        <!-- Interfaces Down -->
                        <div class="rounded-xl p-6 text-center"
                            :class="totalInterfacesDown > 0 ? 'bg-yellow-950/30 border border-yellow-500/20' : 'bg-white/5 border border-white/10'"
                        >
                            <div class="text-6xl font-mono font-bold tabular-nums"
                                :class="totalInterfacesDown > 0 ? 'text-yellow-400' : 'text-white/30'"
                            >{{ totalInterfacesDown }}</div>
                            <p class="text-xl text-white/50 mt-2">Interfaces Down</p>
                        </div>
                        <!-- VPN Tunnels -->
                        <div class="bg-white/5 border border-white/10 rounded-xl p-6 text-center">
                            <div class="text-6xl font-mono font-bold text-purple-400 tabular-nums">{{ totalVpnTunnels }}</div>
                            <p class="text-xl text-white/50 mt-2">VPN Tunnels</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Settings gear (bottom-right) -->
        <div class="fixed bottom-4 right-4 z-50">
            <button
                @click="showSettings = !showSettings"
                class="w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center transition-colors"
                title="Wallboard Settings"
            >
                <svg class="w-5 h-5 text-white/60" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
            </button>

            <!-- Settings panel -->
            <div
                v-if="showSettings"
                class="absolute bottom-12 right-0 w-72 bg-gray-800 border border-white/10 rounded-xl p-4 shadow-2xl"
            >
                <h3 class="text-sm font-semibold text-white/70 mb-3">Wallboard Settings</h3>

                <div class="mb-4">
                    <label class="text-xs text-white/50 mb-1 block">Rotation Interval</label>
                    <div class="flex gap-2">
                        <button
                            v-for="sec in [15, 30, 60]"
                            :key="sec"
                            @click="setRotationInterval(sec)"
                            class="flex-1 px-2 py-1.5 text-sm rounded-lg transition-colors"
                            :class="rotationInterval === sec ? 'bg-blue-600 text-white' : 'bg-white/10 text-white/60 hover:bg-white/20'"
                        >
                            {{ sec }}s
                        </button>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="text-xs text-white/50 block">Panels</label>
                    <label
                        v-for="(name, idx) in panelNames"
                        :key="idx"
                        class="flex items-center gap-2 text-sm text-white/70 cursor-pointer"
                    >
                        <input type="checkbox" v-model="panelsEnabled[idx]" class="rounded border-white/30 bg-white/10" />
                        {{ name }}
                    </label>
                </div>

                <div class="mt-4 pt-3 border-t border-white/10 text-xs text-white/40 space-y-1">
                    <p>Space: pause/resume</p>
                    <p>Left/Right: navigate panels</p>
                    <p>F: toggle fullscreen</p>
                </div>
            </div>
        </div>
    </div>
</template>
