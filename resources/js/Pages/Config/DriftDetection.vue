<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    nodes: Array,
    events: Array,
});

const page = usePage();
const flash = computed(() => page.props.flash);

// Baseline modal
const showBaselineModal = ref(false);
const baselineNodeId = ref(null);
const baselineForm = useForm({
    node_id: null,
    name: '',
});

function openBaselineModal(nodeId) {
    baselineNodeId.value = nodeId;
    baselineForm.node_id = nodeId;
    baselineForm.name = '';
    showBaselineModal.value = true;
}

function captureBaseline() {
    baselineForm.post(route('config.drift.baseline.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showBaselineModal.value = false;
        },
    });
}

function deleteBaseline(id, name) {
    if (!confirm(`Delete baseline "${name}"? This will also remove associated drift events.`)) return;
    router.delete(route('config.drift.baseline.destroy', id), {
        preserveScroll: true,
    });
}

function checkNow(nodeId) {
    router.post(route('config.drift.check'), { node_id: nodeId }, {
        preserveScroll: true,
    });
}

function acknowledge(eventId) {
    router.post(route('config.drift.acknowledge', eventId), {}, {
        preserveScroll: true,
    });
}

// Expand/collapse baselines
const expandedBaselines = ref({});
function toggleBaseline(id) {
    expandedBaselines.value[id] = !expandedBaselines.value[id];
}

// Expand/collapse events
const expandedEvents = ref({});
function toggleEvent(id) {
    expandedEvents.value[id] = !expandedEvents.value[id];
}

// Filter
const filterNodeId = ref('');
const filteredEvents = computed(() => {
    if (!filterNodeId.value) return props.events;
    return props.events.filter(e => e.node_id === parseInt(filterNodeId.value));
});

// Auto-refresh every 60s
let refreshInterval = null;
onMounted(() => {
    refreshInterval = setInterval(() => {
        router.reload({ only: ['events'], preserveScroll: true });
    }, 60000);
});
onUnmounted(() => {
    if (refreshInterval) clearInterval(refreshInterval);
});
</script>

<template>
    <AppLayout>
        <div class="space-y-8">
            <!-- Page Header -->
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Drift Detection</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Define golden config baselines and detect when actual configuration deviates.
                </p>
            </div>

            <!-- Section 1: Baselines -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Config Baselines</h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Capture and manage golden configuration baselines per node.</p>
                </div>
                <div class="divide-y divide-gray-200 dark:divide-gray-700">
                    <div v-for="node in nodes" :key="node.id" class="px-6 py-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="font-medium text-gray-900 dark:text-white">{{ node.name }}</h3>
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ node.host }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    @click="checkNow(node.id)"
                                    :disabled="!node.baselines.length"
                                    class="px-3 py-1.5 text-xs font-medium rounded-lg transition-colors"
                                    :class="node.baselines.length
                                        ? 'bg-yellow-100 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-300 hover:bg-yellow-200 dark:hover:bg-yellow-900/50'
                                        : 'bg-gray-100 dark:bg-gray-700 text-gray-400 dark:text-gray-500 cursor-not-allowed'"
                                >
                                    Check Now
                                </button>
                                <button
                                    @click="openBaselineModal(node.id)"
                                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-100 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300 hover:bg-primary-200 dark:hover:bg-primary-900/50 transition-colors"
                                >
                                    Capture Baseline
                                </button>
                            </div>
                        </div>

                        <!-- Baselines list -->
                        <div v-if="node.baselines.length" class="mt-3 space-y-2">
                            <div
                                v-for="baseline in node.baselines"
                                :key="baseline.id"
                                class="rounded-lg border border-gray-200 dark:border-gray-600 overflow-hidden"
                            >
                                <div class="flex items-center justify-between px-4 py-2 bg-gray-50 dark:bg-gray-700/50">
                                    <button
                                        @click="toggleBaseline(baseline.id)"
                                        class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white"
                                    >
                                        <svg
                                            class="w-4 h-4 transition-transform"
                                            :class="expandedBaselines[baseline.id] ? 'rotate-90' : ''"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                        </svg>
                                        <span class="font-medium">{{ baseline.name }}</span>
                                    </button>
                                    <div class="flex items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                                        <span>by {{ baseline.created_by }}</span>
                                        <span>{{ baseline.created_at }}</span>
                                        <button
                                            @click="deleteBaseline(baseline.id, baseline.name)"
                                            class="text-red-500 hover:text-red-700 dark:hover:text-red-400"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </div>
                                <div v-if="expandedBaselines[baseline.id]" class="px-4 py-3 bg-gray-900 overflow-x-auto max-h-96 overflow-y-auto">
                                    <pre class="text-xs text-green-400 font-mono whitespace-pre">{{ baseline.config_commands }}</pre>
                                </div>
                            </div>
                        </div>
                        <div v-else class="mt-2 text-sm text-gray-400 dark:text-gray-500 italic">
                            No baseline captured yet.
                        </div>
                    </div>

                    <div v-if="!nodes.length" class="px-6 py-8 text-center text-sm text-gray-400 dark:text-gray-500">
                        No nodes configured. Add a node first.
                    </div>
                </div>
            </div>

            <!-- Section 2: Drift Events -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Drift Events</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Configuration deviations detected from baselines. Auto-refreshes every 60s.</p>
                    </div>
                    <div>
                        <select
                            v-model="filterNodeId"
                            class="text-sm rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="">All Nodes</option>
                            <option v-for="node in nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Detected</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Node</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Added</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Removed</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Status</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            <template v-for="event in filteredEvents" :key="event.id">
                                <tr
                                    class="hover:bg-gray-50 dark:hover:bg-gray-700/30 cursor-pointer transition-colors"
                                    @click="toggleEvent(event.id)"
                                >
                                    <td class="px-4 py-3 text-gray-700 dark:text-gray-300 whitespace-nowrap">{{ event.detected_at }}</td>
                                    <td class="px-4 py-3 text-gray-900 dark:text-white font-medium">{{ event.node_name }}</td>
                                    <td class="px-4 py-3 text-center">
                                        <span v-if="event.added_count" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400">
                                            +{{ event.added_count }}
                                        </span>
                                        <span v-else class="text-gray-400 dark:text-gray-500">0</span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span v-if="event.removed_count" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400">
                                            -{{ event.removed_count }}
                                        </span>
                                        <span v-else class="text-gray-400 dark:text-gray-500">0</span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                            :class="event.acknowledged_at
                                                ? 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400'
                                                : 'bg-orange-100 dark:bg-orange-900/30 text-orange-700 dark:text-orange-400'"
                                        >
                                            {{ event.acknowledged_at ? 'Acknowledged' : 'New' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right" @click.stop>
                                        <button
                                            v-if="!event.acknowledged_at"
                                            @click="acknowledge(event.id)"
                                            class="text-xs text-primary-600 dark:text-primary-400 hover:text-primary-800 dark:hover:text-primary-300 font-medium"
                                        >
                                            Acknowledge
                                        </button>
                                        <span v-else class="text-xs text-gray-400 dark:text-gray-500">
                                            {{ event.acknowledged_by }}
                                        </span>
                                    </td>
                                </tr>
                                <!-- Expanded diff -->
                                <tr v-if="expandedEvents[event.id]">
                                    <td colspan="6" class="px-4 py-3 bg-gray-900">
                                        <div class="max-h-80 overflow-y-auto font-mono text-xs space-y-0.5">
                                            <div v-if="event.added_lines?.length" class="mb-2">
                                                <div class="text-gray-500 mb-1">Added lines:</div>
                                                <div
                                                    v-for="(line, i) in event.added_lines"
                                                    :key="'a-' + i"
                                                    class="text-green-400 whitespace-pre"
                                                >+ {{ line }}</div>
                                            </div>
                                            <div v-if="event.removed_lines?.length">
                                                <div class="text-gray-500 mb-1">Removed lines:</div>
                                                <div
                                                    v-for="(line, i) in event.removed_lines"
                                                    :key="'r-' + i"
                                                    class="text-red-400 whitespace-pre"
                                                >- {{ line }}</div>
                                            </div>
                                            <div v-if="!event.added_lines?.length && !event.removed_lines?.length" class="text-gray-500">
                                                No diff data available.
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>

                    <div v-if="!filteredEvents.length" class="px-6 py-8 text-center text-sm text-gray-400 dark:text-gray-500">
                        No drift events detected yet. Drift checks run every 15 minutes.
                    </div>
                </div>
            </div>
        </div>

        <!-- Capture Baseline Modal -->
        <Teleport to="body">
            <Transition name="modal">
                <div v-if="showBaselineModal" class="fixed inset-0 z-[60] flex items-center justify-center" @click.self="showBaselineModal = false">
                    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showBaselineModal = false"></div>
                    <div class="relative bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 w-full max-w-md p-6">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Capture Config Baseline</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                            This will fetch the current <code class="text-xs bg-gray-100 dark:bg-gray-700 px-1 py-0.5 rounded">show configuration commands</code>
                            output and save it as a golden baseline.
                        </p>
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Baseline Name</label>
                            <input
                                v-model="baselineForm.name"
                                type="text"
                                placeholder="e.g. Production Baseline"
                                class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-primary-500 focus:border-primary-500 text-sm"
                                @keyup.enter="captureBaseline"
                            />
                            <p v-if="baselineForm.errors.name" class="mt-1 text-xs text-red-500">{{ baselineForm.errors.name }}</p>
                        </div>
                        <div class="flex justify-end gap-3">
                            <button
                                @click="showBaselineModal = false"
                                class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                @click="captureBaseline"
                                :disabled="baselineForm.processing || !baselineForm.name"
                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                                {{ baselineForm.processing ? 'Capturing...' : 'Capture' }}
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </AppLayout>
</template>

<style scoped>
.modal-enter-active,
.modal-leave-active {
    transition: opacity 0.15s ease;
}
.modal-enter-from,
.modal-leave-to {
    opacity: 0;
}
</style>
