<script setup>
import { ref, computed, onMounted } from 'vue';
import AppLayout from '../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    nodes: Array,
});

// Filters
const selectedNode = ref('');
const selectedInterface = ref('');
const dateFrom = ref('');
const dateTo = ref('');

// Data
const events = ref([]);
const interfaces = ref([]);
const loading = ref(false);
const error = ref(null);

async function fetchEvents() {
    loading.value = true;
    error.value = null;

    try {
        const params = new URLSearchParams();
        if (selectedNode.value) params.set('node_id', selectedNode.value);
        if (selectedInterface.value) params.set('interface', selectedInterface.value);
        if (dateFrom.value) params.set('from', dateFrom.value);
        if (dateTo.value) params.set('to', dateTo.value);
        params.set('limit', '500');

        const res = await fetch(route('wan-timeline.events') + '?' + params.toString(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        events.value = data.events || [];
        interfaces.value = data.interfaces || [];
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    fetchEvents();
});

// Computed: group events by node+interface for timeline visualization
const timelineGroups = computed(() => {
    const groups = {};
    for (const event of events.value) {
        const key = `${event.node_name} / ${event.interface}`;
        if (!groups[key]) {
            groups[key] = { node: event.node_name, interface: event.interface, events: [] };
        }
        groups[key].events.push(event);
    }
    // Sort events within each group by time
    for (const key in groups) {
        groups[key].events.sort((a, b) => new Date(a.recorded_at) - new Date(b.recorded_at));
    }
    return Object.values(groups);
});

// Compute segments for the visual timeline
const timeRange = computed(() => {
    if (!events.value.length) return { start: new Date(), end: new Date() };
    const times = events.value.map(e => new Date(e.recorded_at).getTime());
    return {
        start: new Date(Math.min(...times) - 3600000),
        end: new Date(Math.max(...times) + 3600000),
    };
});

function segmentsForGroup(group) {
    const segments = [];
    const range = timeRange.value;
    const totalMs = range.end.getTime() - range.start.getTime();
    if (totalMs <= 0) return segments;

    for (let i = 0; i < group.events.length; i++) {
        const event = group.events[i];
        const startTime = new Date(event.recorded_at).getTime();
        const endTime = i + 1 < group.events.length
            ? new Date(group.events[i + 1].recorded_at).getTime()
            : range.end.getTime();

        const left = ((startTime - range.start.getTime()) / totalMs) * 100;
        const width = ((endTime - startTime) / totalMs) * 100;

        segments.push({
            left: Math.max(0, left),
            width: Math.min(100 - left, width),
            type: event.event_type,
            event,
            startTime: new Date(startTime),
            endTime: new Date(endTime),
            duration: formatDuration(endTime - startTime),
        });
    }
    return segments;
}

function segmentColor(type) {
    return {
        'up': 'bg-green-500',
        'down': 'bg-red-500',
        'degraded': 'bg-yellow-500',
    }[type] || 'bg-gray-400';
}

function eventBadge(type) {
    return {
        'up': 'bg-green-100 text-green-700',
        'down': 'bg-red-100 text-red-700',
        'degraded': 'bg-yellow-100 text-yellow-700',
    }[type] || 'bg-gray-100 text-gray-700';
}

function formatDuration(ms) {
    if (ms < 1000) return '<1s';
    const seconds = Math.floor(ms / 1000);
    if (seconds < 60) return seconds + 's';
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return minutes + 'm ' + (seconds % 60) + 's';
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return hours + 'h ' + (minutes % 60) + 'm';
    const days = Math.floor(hours / 24);
    return days + 'd ' + (hours % 24) + 'h';
}

function formatTime(isoString) {
    return new Date(isoString).toLocaleString();
}

// Summary stats
const summaryStats = computed(() => {
    const stats = {};
    for (const group of timelineGroups.value) {
        const key = `${group.node} / ${group.interface}`;
        let upMs = 0;
        let downMs = 0;
        const segments = segmentsForGroup(group);
        for (const seg of segments) {
            const ms = seg.endTime.getTime() - seg.startTime.getTime();
            if (seg.type === 'up') upMs += ms;
            else downMs += ms;
        }
        const lastEvent = group.events[group.events.length - 1];
        stats[key] = {
            currentState: lastEvent?.event_type || 'unknown',
            uptime: formatDuration(upMs),
            downtime: formatDuration(downMs),
        };
    }
    return stats;
});

// Hover tooltip state
const hoveredSegment = ref(null);
const tooltipStyle = ref({});

function showTooltip(event, segment, mouseEvent) {
    hoveredSegment.value = { ...segment, nodeName: event.node_name };
    tooltipStyle.value = {
        left: mouseEvent.clientX + 'px',
        top: (mouseEvent.clientY - 80) + 'px',
    };
}

function hideTooltip() {
    hoveredSegment.value = null;
}
</script>

<template>
    <div>
        <!-- Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">WAN Failover Timeline</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Track WAN link state changes across all nodes</p>
        </div>

        <!-- Filters -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 mb-6">
            <div class="flex flex-wrap items-end gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Node</label>
                    <select
                        v-model="selectedNode"
                        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-700 dark:text-gray-200"
                    >
                        <option value="">All Nodes</option>
                        <option v-for="node in nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Interface</label>
                    <select
                        v-model="selectedInterface"
                        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-700 dark:text-gray-200"
                    >
                        <option value="">All Interfaces</option>
                        <option v-for="iface in interfaces" :key="iface" :value="iface">{{ iface }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">From</label>
                    <input
                        v-model="dateFrom"
                        type="datetime-local"
                        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-700 dark:text-gray-200"
                    />
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">To</label>
                    <input
                        v-model="dateTo"
                        type="datetime-local"
                        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-700 dark:text-gray-200"
                    />
                </div>
                <button
                    @click="fetchEvents"
                    :disabled="loading"
                    class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50"
                >
                    {{ loading ? 'Loading...' : 'Refresh' }}
                </button>
            </div>
        </div>

        <!-- Error -->
        <div v-if="error" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
            {{ error }}
        </div>

        <!-- Summary Stats -->
        <div v-if="Object.keys(summaryStats).length" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
            <div
                v-for="(stat, key) in summaryStats"
                :key="key"
                class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4"
            >
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ key }}</div>
                <div class="mt-2 flex items-center gap-3">
                    <span
                        class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-medium"
                        :class="eventBadge(stat.currentState)"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" :class="segmentColor(stat.currentState)"></span>
                        {{ stat.currentState }}
                    </span>
                    <span class="text-xs text-gray-500">Up: {{ stat.uptime }}</span>
                    <span class="text-xs text-gray-500">Down: {{ stat.downtime }}</span>
                </div>
            </div>
        </div>

        <!-- Visual Timeline -->
        <div v-if="timelineGroups.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Timeline</h2>
            </div>
            <div class="p-5 space-y-4">
                <!-- Legend -->
                <div class="flex items-center gap-4 text-xs text-gray-500">
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-green-500"></span> Up</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-red-500"></span> Down</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-yellow-500"></span> Degraded</span>
                </div>

                <!-- Timeline bars -->
                <div v-for="group in timelineGroups" :key="group.node + '/' + group.interface" class="space-y-1">
                    <div class="text-xs font-medium text-gray-700 dark:text-gray-300">
                        {{ group.node }} / <span class="font-mono">{{ group.interface }}</span>
                    </div>
                    <div class="relative h-6 bg-gray-100 dark:bg-gray-700 rounded overflow-hidden">
                        <div
                            v-for="(seg, idx) in segmentsForGroup(group)"
                            :key="idx"
                            class="absolute top-0 h-full rounded-sm cursor-pointer transition-opacity hover:opacity-80"
                            :class="segmentColor(seg.type)"
                            :style="{ left: seg.left + '%', width: Math.max(seg.width, 0.3) + '%' }"
                            @mouseenter="showTooltip(seg.event, seg, $event)"
                            @mouseleave="hideTooltip"
                        ></div>
                    </div>
                </div>

                <!-- Time axis -->
                <div class="flex justify-between text-[10px] text-gray-400 font-mono mt-2">
                    <span>{{ timeRange.start.toLocaleString() }}</span>
                    <span>{{ timeRange.end.toLocaleString() }}</span>
                </div>
            </div>
        </div>

        <!-- Tooltip -->
        <Teleport to="body">
            <div
                v-if="hoveredSegment"
                class="fixed z-[200] bg-gray-900 text-white text-xs rounded-lg px-3 py-2 shadow-xl pointer-events-none"
                :style="tooltipStyle"
            >
                <div class="font-semibold">{{ hoveredSegment.event.interface }} - {{ hoveredSegment.type.toUpperCase() }}</div>
                <div>From: {{ hoveredSegment.startTime.toLocaleString() }}</div>
                <div>To: {{ hoveredSegment.endTime.toLocaleString() }}</div>
                <div>Duration: {{ hoveredSegment.duration }}</div>
            </div>
        </Teleport>

        <!-- Event Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Events</h2>
                <span class="text-xs text-gray-500">{{ events.length }} events</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-left">
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Time</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Node</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Interface</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Event</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="event in events"
                            :key="event.id"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                        >
                            <td class="px-5 py-3 text-xs text-gray-600 dark:text-gray-300 font-mono whitespace-nowrap">
                                {{ formatTime(event.recorded_at) }}
                            </td>
                            <td class="px-5 py-3 text-sm text-gray-900 dark:text-gray-100">{{ event.node_name }}</td>
                            <td class="px-5 py-3 font-mono text-xs text-gray-700 dark:text-gray-300">{{ event.interface }}</td>
                            <td class="px-5 py-3">
                                <span
                                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-medium"
                                    :class="eventBadge(event.event_type)"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full" :class="segmentColor(event.event_type)"></span>
                                    {{ event.event_type }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs text-gray-500 max-w-xs truncate">{{ event.details || '-' }}</td>
                        </tr>
                    </tbody>
                </table>

                <div v-if="!events.length && !loading" class="px-5 py-8 text-center text-sm text-gray-400">
                    No WAN events recorded yet. Events will appear when interface states change.
                </div>

                <div v-if="loading" class="px-5 py-8 text-center text-sm text-gray-500">
                    <svg class="animate-spin h-4 w-4 text-gray-400 inline mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    Loading events...
                </div>
            </div>
        </div>
    </div>
</template>
