<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';

const nodes = ref([]);
const links = ref([]);
const loading = ref(true);
const autoRefresh = ref(true);
const refreshInterval = ref(null);
const period = ref('realtime'); // 'realtime' | 'hour'

// SVG pan/zoom
const svgRef = ref(null);
const viewBox = ref({ x: -50, y: -50, w: 800, h: 600 });
const zoom = ref(1);
const isPanning = ref(false);
const panStart = ref({ x: 0, y: 0 });

// Tooltip
const tooltip = ref({ visible: false, x: 0, y: 0, content: '' });

const SVG_WIDTH = 800;
const SVG_HEIGHT = 600;
const NODE_RADIUS = 20;

function nodeColor(cpu) {
    if (cpu === null || cpu === undefined) return '#9CA3AF'; // gray (offline/unknown)
    if (cpu < 50) return '#22C55E'; // green
    if (cpu < 80) return '#EAB308'; // yellow
    return '#EF4444'; // red
}

function nodeStroke(status) {
    return status === 'online' ? '#16A34A' : '#DC2626';
}

function linkColor(utilPct) {
    if (utilPct <= 50) return '#22C55E';
    if (utilPct <= 75) return '#EAB308';
    if (utilPct <= 90) return '#F97316';
    return '#EF4444';
}

function linkWidth(capacity) {
    if (capacity >= 10000) return 4;
    if (capacity >= 1000) return 3;
    return 2;
}

// Position nodes
const positionedNodes = computed(() => {
    if (!nodes.value.length) return [];

    const hasCoords = nodes.value.some(n => n.latitude !== null && n.longitude !== null);

    if (hasCoords) {
        // Map lat/lng to SVG coords
        const lats = nodes.value.filter(n => n.latitude !== null).map(n => n.latitude);
        const lngs = nodes.value.filter(n => n.longitude !== null).map(n => n.longitude);

        const minLat = Math.min(...lats, 0);
        const maxLat = Math.max(...lats, 1);
        const minLng = Math.min(...lngs, 0);
        const maxLng = Math.max(...lngs, 1);

        const latRange = maxLat - minLat || 1;
        const lngRange = maxLng - minLng || 1;

        const padding = 80;

        return nodes.value.map(n => {
            let x, y;
            if (n.latitude !== null && n.longitude !== null) {
                x = padding + ((n.longitude - minLng) / lngRange) * (SVG_WIDTH - padding * 2);
                y = padding + ((maxLat - n.latitude) / latRange) * (SVG_HEIGHT - padding * 2); // flip Y
            } else {
                // Random fallback
                x = padding + Math.random() * (SVG_WIDTH - padding * 2);
                y = padding + Math.random() * (SVG_HEIGHT - padding * 2);
            }
            return { ...n, x, y };
        });
    }

    // Auto-layout: circular arrangement
    const cx = SVG_WIDTH / 2;
    const cy = SVG_HEIGHT / 2;
    const radius = Math.min(SVG_WIDTH, SVG_HEIGHT) / 2 - 80;
    const count = nodes.value.length;

    return nodes.value.map((n, i) => {
        const angle = (2 * Math.PI * i) / count - Math.PI / 2;
        return {
            ...n,
            x: cx + radius * Math.cos(angle),
            y: cy + radius * Math.sin(angle),
        };
    });
});

const nodeMap = computed(() => {
    const map = {};
    positionedNodes.value.forEach(n => { map[n.id] = n; });
    return map;
});

const positionedLinks = computed(() => {
    return links.value.map(link => {
        const source = nodeMap.value[link.source_node_id];
        const target = nodeMap.value[link.target_node_id];
        if (!source || !target) return null;

        // Calculate arrow offset (stop before node circle)
        const dx = target.x - source.x;
        const dy = target.y - source.y;
        const dist = Math.sqrt(dx * dx + dy * dy) || 1;
        const nx = dx / dist;
        const ny = dy / dist;

        return {
            ...link,
            x1: source.x + nx * NODE_RADIUS,
            y1: source.y + ny * NODE_RADIUS,
            x2: target.x - nx * NODE_RADIUS,
            y2: target.y - ny * NODE_RADIUS,
            midX: (source.x + target.x) / 2,
            midY: (source.y + target.y) / 2,
        };
    }).filter(Boolean);
});

function showLinkTooltip(event, link) {
    const rect = svgRef.value?.getBoundingClientRect();
    tooltip.value = {
        visible: true,
        x: event.clientX - (rect?.left || 0) + 10,
        y: event.clientY - (rect?.top || 0) - 10,
        content: `${link.interface} (${link.type})\nRX: ${link.rx_rate} Mbps | TX: ${link.tx_rate} Mbps\nCapacity: ${link.capacity} Mbps | Util: ${link.utilization_pct}%`,
    };
}

function hideTooltip() {
    tooltip.value.visible = false;
}

function navigateToNode(nodeId) {
    // Switch to this node and go to dashboard
    router.post(route('nodes.switch', nodeId), {}, {
        preserveScroll: true,
        onSuccess: () => router.visit(route('dashboard')),
    });
}

// Zoom controls
function zoomIn() {
    zoom.value = Math.min(zoom.value * 1.2, 5);
    updateViewBox();
}

function zoomOut() {
    zoom.value = Math.max(zoom.value / 1.2, 0.3);
    updateViewBox();
}

function resetView() {
    zoom.value = 1;
    viewBox.value = { x: -50, y: -50, w: 800, h: 600 };
}

function updateViewBox() {
    const w = 800 / zoom.value;
    const h = 600 / zoom.value;
    const cx = viewBox.value.x + viewBox.value.w / 2;
    const cy = viewBox.value.y + viewBox.value.h / 2;
    viewBox.value = { x: cx - w / 2, y: cy - h / 2, w, h };
}

function onWheel(e) {
    e.preventDefault();
    if (e.deltaY < 0) zoomIn();
    else zoomOut();
}

function onMouseDown(e) {
    if (e.target.tagName === 'circle' || e.target.tagName === 'text') return;
    isPanning.value = true;
    panStart.value = { x: e.clientX, y: e.clientY };
}

function onMouseMove(e) {
    if (!isPanning.value) return;
    const dx = (e.clientX - panStart.value.x) / zoom.value;
    const dy = (e.clientY - panStart.value.y) / zoom.value;
    viewBox.value.x -= dx;
    viewBox.value.y -= dy;
    panStart.value = { x: e.clientX, y: e.clientY };
}

function onMouseUp() {
    isPanning.value = false;
}

async function fetchData() {
    try {
        const resp = await fetch(route('weathermap.data'));
        const data = await resp.json();
        nodes.value = data.nodes || [];
        links.value = data.links || [];
    } catch (e) {
        console.error('Failed to fetch weathermap data:', e);
    } finally {
        loading.value = false;
    }
}

function startAutoRefresh() {
    stopAutoRefresh();
    if (autoRefresh.value) {
        refreshInterval.value = setInterval(fetchData, 10000);
    }
}

function stopAutoRefresh() {
    if (refreshInterval.value) {
        clearInterval(refreshInterval.value);
        refreshInterval.value = null;
    }
}

watch(autoRefresh, (val) => {
    if (val) startAutoRefresh();
    else stopAutoRefresh();
});

const viewBoxStr = computed(() => `${viewBox.value.x} ${viewBox.value.y} ${viewBox.value.w} ${viewBox.value.h}`);

onMounted(() => {
    fetchData();
    startAutoRefresh();
});

onUnmounted(() => {
    stopAutoRefresh();
});
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <!-- Header -->
            <div class="flex items-center justify-between flex-wrap gap-3">
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Network Weathermap</h1>
                <div class="flex items-center gap-3">
                    <select
                        v-model="period"
                        class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300"
                    >
                        <option value="realtime">Real-time</option>
                        <option value="hour">Last Hour Avg</option>
                    </select>
                    <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                        <input type="checkbox" v-model="autoRefresh" class="rounded border-gray-300 dark:border-gray-600" />
                        Auto-refresh (10s)
                    </label>
                    <div class="flex items-center gap-1">
                        <button @click="zoomIn" class="p-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300" title="Zoom In">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m6-6H6"/></svg>
                        </button>
                        <button @click="zoomOut" class="p-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300" title="Zoom Out">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 12H6"/></svg>
                        </button>
                        <button @click="resetView" class="p-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 text-xs font-medium" title="Reset View">
                            Reset
                        </button>
                    </div>
                </div>
            </div>

            <!-- Weathermap SVG -->
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden relative">
                <div v-if="loading" class="absolute inset-0 flex items-center justify-center bg-white/80 dark:bg-gray-800/80 z-10">
                    <span class="text-gray-500 dark:text-gray-400">Loading...</span>
                </div>

                <div v-if="nodes.length === 0 && !loading" class="flex items-center justify-center py-20 text-gray-400 dark:text-gray-500">
                    No nodes configured. Add nodes to see the weathermap.
                </div>

                <svg
                    v-else
                    ref="svgRef"
                    :viewBox="viewBoxStr"
                    class="w-full"
                    style="min-height: 500px; max-height: calc(100vh - 250px);"
                    preserveAspectRatio="xMidYMid meet"
                    @wheel="onWheel"
                    @mousedown="onMouseDown"
                    @mousemove="onMouseMove"
                    @mouseup="onMouseUp"
                    @mouseleave="onMouseUp"
                >
                    <defs>
                        <marker id="arrowhead" markerWidth="8" markerHeight="6" refX="8" refY="3" orient="auto">
                            <polygon points="0 0, 8 3, 0 6" fill="#9CA3AF" />
                        </marker>
                    </defs>

                    <!-- Links -->
                    <g v-for="(link, i) in positionedLinks" :key="'link-' + i">
                        <line
                            :x1="link.x1"
                            :y1="link.y1"
                            :x2="link.x2"
                            :y2="link.y2"
                            :stroke="linkColor(link.utilization_pct)"
                            :stroke-width="linkWidth(link.capacity)"
                            stroke-linecap="round"
                            marker-end="url(#arrowhead)"
                            class="cursor-pointer"
                            @mouseenter="showLinkTooltip($event, link)"
                            @mouseleave="hideTooltip"
                        />
                    </g>

                    <!-- Nodes -->
                    <g
                        v-for="node in positionedNodes"
                        :key="'node-' + node.id"
                        class="cursor-pointer"
                        @click="navigateToNode(node.id)"
                    >
                        <!-- Outer ring (status) -->
                        <circle
                            :cx="node.x"
                            :cy="node.y"
                            :r="NODE_RADIUS + 3"
                            fill="none"
                            :stroke="nodeStroke(node.status)"
                            stroke-width="2"
                            opacity="0.5"
                        />
                        <!-- Node circle -->
                        <circle
                            :cx="node.x"
                            :cy="node.y"
                            :r="NODE_RADIUS"
                            :fill="nodeColor(node.cpu)"
                            stroke="white"
                            stroke-width="2"
                            class="drop-shadow-sm"
                        />
                        <!-- CPU text inside -->
                        <text
                            :x="node.x"
                            :y="node.y + 1"
                            text-anchor="middle"
                            dominant-baseline="middle"
                            class="text-[10px] font-bold fill-white pointer-events-none"
                        >
                            {{ node.cpu !== null ? Math.round(node.cpu) + '%' : '?' }}
                        </text>
                        <!-- Name label below -->
                        <text
                            :x="node.x"
                            :y="node.y + NODE_RADIUS + 14"
                            text-anchor="middle"
                            class="text-[11px] font-medium pointer-events-none"
                            :class="node.status === 'online' ? 'fill-gray-700 dark:fill-gray-300' : 'fill-red-500'"
                        >
                            {{ node.name }}
                        </text>
                    </g>
                </svg>

                <!-- Tooltip -->
                <div
                    v-if="tooltip.visible"
                    class="absolute pointer-events-none px-3 py-2 rounded-lg bg-gray-900 text-white text-xs whitespace-pre-line shadow-lg z-20"
                    :style="{ left: tooltip.x + 'px', top: tooltip.y + 'px' }"
                >
                    {{ tooltip.content }}
                </div>
            </div>

            <!-- Legend -->
            <div class="flex flex-wrap gap-6 p-4 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 text-sm">
                <div>
                    <span class="font-semibold text-gray-700 dark:text-gray-300 mr-3">Link Utilization:</span>
                    <span class="inline-flex items-center gap-1 mr-3"><span class="w-8 h-1 rounded bg-green-500 inline-block"></span> 0-50%</span>
                    <span class="inline-flex items-center gap-1 mr-3"><span class="w-8 h-1 rounded bg-yellow-500 inline-block"></span> 50-75%</span>
                    <span class="inline-flex items-center gap-1 mr-3"><span class="w-8 h-1 rounded bg-orange-500 inline-block"></span> 75-90%</span>
                    <span class="inline-flex items-center gap-1"><span class="w-8 h-1 rounded bg-red-500 inline-block"></span> &gt;90%</span>
                </div>
                <div>
                    <span class="font-semibold text-gray-700 dark:text-gray-300 mr-3">Node CPU:</span>
                    <span class="inline-flex items-center gap-1 mr-3"><span class="w-3 h-3 rounded-full bg-green-500 inline-block"></span> &lt;50%</span>
                    <span class="inline-flex items-center gap-1 mr-3"><span class="w-3 h-3 rounded-full bg-yellow-500 inline-block"></span> 50-80%</span>
                    <span class="inline-flex items-center gap-1 mr-3"><span class="w-3 h-3 rounded-full bg-red-500 inline-block"></span> &gt;80%</span>
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-gray-400 inline-block"></span> Offline</span>
                </div>
                <div>
                    <span class="font-semibold text-gray-700 dark:text-gray-300 mr-3">Status Ring:</span>
                    <span class="inline-flex items-center gap-1 mr-3"><span class="w-3 h-3 rounded-full border-2 border-green-500 inline-block"></span> Online</span>
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-full border-2 border-red-500 inline-block"></span> Offline</span>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
