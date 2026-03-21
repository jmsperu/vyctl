<script setup>
import { ref, computed, reactive } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    nodes: Array,
    templates: Array,
});

const page = usePage();

// Node selection
const selectedNodes = ref([]);
const selectAll = ref(false);

function toggleSelectAll() {
    selectAll.value = !selectAll.value;
    selectedNodes.value = selectAll.value ? props.nodes.map(n => n.id) : [];
}

function toggleNode(id) {
    const idx = selectedNodes.value.indexOf(id);
    if (idx >= 0) {
        selectedNodes.value.splice(idx, 1);
    } else {
        selectedNodes.value.push(id);
    }
    selectAll.value = selectedNodes.value.length === props.nodes.length;
}

// Command builder
const mode = ref('configure');
const commandText = ref('');
const selectedTemplateId = ref('');

const selectedTemplate = computed(() => {
    if (!selectedTemplateId.value) return null;
    return props.templates.find(t => t.id === parseInt(selectedTemplateId.value));
});

function loadTemplate() {
    if (selectedTemplate.value) {
        commandText.value = selectedTemplate.value.commands.join('\n');
    }
}

// Execution
const executing = ref(false);
const showConfirm = ref(false);
const results = ref(null);

function confirmExecute() {
    if (selectedNodes.value.length === 0) return;
    const cmds = commandText.value.split('\n').filter(c => c.trim());
    if (cmds.length === 0) return;
    showConfirm.value = true;
}

function doExecute() {
    showConfirm.value = false;
    executing.value = true;
    results.value = null;

    const cmds = commandText.value.split('\n').filter(c => c.trim());

    fetch(route('bulk-operations.execute'), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'Accept': 'application/json',
        },
        body: JSON.stringify({
            node_ids: selectedNodes.value,
            commands: cmds,
            mode: mode.value,
        }),
    })
        .then(r => r.json())
        .then(data => {
            results.value = data.results;
        })
        .catch(err => {
            results.value = [{ node_name: 'Error', success: false, error: err.message }];
        })
        .finally(() => {
            executing.value = false;
        });
}

const successCount = computed(() => {
    if (!results.value) return 0;
    return results.value.filter(r => r.success).length;
});

const commandLines = computed(() => {
    return commandText.value.split('\n').filter(c => c.trim());
});

// Expandable results
const expandedResults = ref({});
function toggleResult(idx) {
    expandedResults.value[idx] = !expandedResults.value[idx];
}
</script>

<template>
    <div class="space-y-6">
        <!-- Header -->
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Bulk Operations</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Execute commands across multiple VyOS nodes simultaneously</p>
        </div>

        <!-- Main panels -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Left: Node selector -->
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-sm">
                <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Nodes</h2>
                        <button @click="toggleSelectAll" class="text-xs text-primary-600 dark:text-primary-400 hover:underline">
                            {{ selectAll ? 'Deselect All' : 'Select All' }}
                        </button>
                    </div>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {{ selectedNodes.length }} of {{ nodes.length }} selected
                    </p>
                </div>
                <div class="p-2 max-h-96 overflow-y-auto">
                    <label
                        v-for="node in nodes"
                        :key="node.id"
                        class="flex items-center gap-3 px-3 py-2 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
                    >
                        <input
                            type="checkbox"
                            :checked="selectedNodes.includes(node.id)"
                            @change="toggleNode(node.id)"
                            class="rounded border-gray-300 dark:border-gray-600"
                        />
                        <span class="w-2 h-2 rounded-full bg-green-400 flex-shrink-0"></span>
                        <div class="min-w-0">
                            <span class="text-sm font-medium text-gray-900 dark:text-white block truncate">{{ node.name }}</span>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ node.host }}</span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Right: Command builder -->
            <div class="lg:col-span-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-sm">
                <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Command Builder</h2>
                </div>
                <div class="p-4 space-y-4">
                    <!-- Mode toggle -->
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-gray-700 dark:text-gray-300">Mode:</span>
                        <div class="flex bg-gray-100 dark:bg-gray-700 rounded-lg p-0.5">
                            <button
                                @click="mode = 'configure'"
                                class="px-3 py-1.5 text-xs font-medium rounded-md transition-colors"
                                :class="mode === 'configure'
                                    ? 'bg-white dark:bg-gray-600 text-gray-900 dark:text-white shadow-sm'
                                    : 'text-gray-500 dark:text-gray-400'"
                            >
                                Configure
                            </button>
                            <button
                                @click="mode = 'show'"
                                class="px-3 py-1.5 text-xs font-medium rounded-md transition-colors"
                                :class="mode === 'show'
                                    ? 'bg-white dark:bg-gray-600 text-gray-900 dark:text-white shadow-sm'
                                    : 'text-gray-500 dark:text-gray-400'"
                            >
                                Show
                            </button>
                        </div>
                        <span class="text-xs text-gray-400 dark:text-gray-500 ml-2">
                            {{ mode === 'configure' ? 'Runs set/delete commands with auto-commit + save' : 'Runs operational show commands' }}
                        </span>
                    </div>

                    <!-- Template selector -->
                    <div class="flex items-center gap-2">
                        <select
                            v-model="selectedTemplateId"
                            class="flex-1 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm text-gray-900 dark:text-white"
                        >
                            <option value="">Load from template...</option>
                            <option v-for="tpl in templates" :key="tpl.id" :value="tpl.id">
                                {{ tpl.name }} ({{ tpl.commands.length }} cmds)
                            </option>
                        </select>
                        <button
                            @click="loadTemplate"
                            :disabled="!selectedTemplateId"
                            class="px-3 py-2 text-sm font-medium text-primary-600 dark:text-primary-400 bg-primary-50 dark:bg-primary-900/20 rounded-lg hover:bg-primary-100 dark:hover:bg-primary-900/40 disabled:opacity-50"
                        >
                            Load
                        </button>
                    </div>

                    <!-- Commands textarea -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Commands (one per line)
                        </label>
                        <textarea
                            v-model="commandText"
                            rows="8"
                            :placeholder="mode === 'configure'
                                ? 'set firewall name WAN default-action drop\nset firewall name WAN rule 10 action accept\nset firewall name WAN rule 10 protocol tcp'
                                : 'show interfaces\nshow ip bgp summary\nshow system uptime'"
                            class="block w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm font-mono text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500"
                        ></textarea>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ commandLines.length }} command{{ commandLines.length !== 1 ? 's' : '' }} entered
                        </p>
                    </div>

                    <!-- Execute button -->
                    <div class="flex justify-end">
                        <button
                            @click="confirmExecute"
                            :disabled="executing || selectedNodes.length === 0 || commandLines.length === 0"
                            class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"
                        >
                            {{ executing ? 'Executing...' : `Execute on ${selectedNodes.length} node${selectedNodes.length !== 1 ? 's' : ''}` }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Results section -->
        <div v-if="results" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-sm">
            <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Results</h2>
                    <span class="text-sm"
                        :class="successCount === results.length
                            ? 'text-green-600 dark:text-green-400'
                            : 'text-yellow-600 dark:text-yellow-400'"
                    >
                        {{ successCount }}/{{ results.length }} nodes succeeded
                    </span>
                </div>
            </div>
            <div class="divide-y divide-gray-200 dark:divide-gray-700">
                <div v-for="(result, idx) in results" :key="idx">
                    <button
                        @click="toggleResult(idx)"
                        class="w-full flex items-center gap-3 px-4 py-3 text-left hover:bg-gray-50 dark:hover:bg-gray-700/50"
                    >
                        <span class="w-2.5 h-2.5 rounded-full flex-shrink-0"
                            :class="result.success ? 'bg-green-500' : 'bg-red-500'"></span>
                        <span class="flex-1 text-sm font-medium text-gray-900 dark:text-white">
                            {{ result.node_name }}
                        </span>
                        <span class="text-xs px-2 py-0.5 rounded-full"
                            :class="result.success
                                ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400'
                                : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400'"
                        >
                            {{ result.success ? 'Success' : 'Failed' }}
                        </span>
                        <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': expandedResults[idx] }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                    <div v-if="expandedResults[idx]" class="px-4 pb-3">
                        <pre v-if="result.output" class="text-xs text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-900 rounded-lg p-3 whitespace-pre-wrap max-h-64 overflow-y-auto">{{ result.output }}</pre>
                        <p v-if="result.error" class="text-xs text-red-600 dark:text-red-400 bg-red-50 dark:bg-red-900/10 rounded-lg p-3">{{ result.error }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Confirmation Modal -->
        <Teleport to="body">
            <div v-if="showConfirm" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/50" @click="showConfirm = false"></div>
                <div class="relative w-full max-w-md bg-white dark:bg-gray-800 rounded-xl shadow-2xl">
                    <div class="p-6">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">Confirm Execution</h3>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                            You are about to execute <strong>{{ commandLines.length }}</strong> command{{ commandLines.length !== 1 ? 's' : '' }}
                            in <strong>{{ mode }}</strong> mode on <strong>{{ selectedNodes.length }}</strong> node{{ selectedNodes.length !== 1 ? 's' : '' }}.
                        </p>
                        <div class="mt-3 bg-gray-50 dark:bg-gray-900 rounded-lg p-3 max-h-32 overflow-y-auto">
                            <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap">{{ commandLines.join('\n') }}</pre>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <button @click="showConfirm = false" class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600">
                                Cancel
                            </button>
                            <button
                                @click="doExecute"
                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700"
                            >
                                Execute
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
