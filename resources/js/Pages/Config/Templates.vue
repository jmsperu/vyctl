<script setup>
import { ref, computed, reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    templates: Array,
    grouped: Object,
    nodes: Array,
});

const page = usePage();
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');
const canWrite = computed(() => ['admin', 'operator'].includes(page.props.auth?.user?.role));

// Category filter
const categories = ['All', 'firewall', 'routing', 'vpn', 'system', 'services', 'custom'];
const activeCategory = ref('All');

const filteredTemplates = computed(() => {
    if (activeCategory.value === 'All') return props.templates;
    return props.templates.filter(t => (t.category || 'custom') === activeCategory.value);
});

// Expanded template
const expandedId = ref(null);
function toggleExpand(id) {
    expandedId.value = expandedId.value === id ? null : id;
}

// Create/Edit modal
const showModal = ref(false);
const editingTemplate = ref(null);
const form = reactive({
    name: '',
    description: '',
    category: '',
    commands: [''],
    is_public: true,
});

function openCreate() {
    editingTemplate.value = null;
    form.name = '';
    form.description = '';
    form.category = '';
    form.commands = [''];
    form.is_public = true;
    showModal.value = true;
}

function openEdit(template) {
    editingTemplate.value = template;
    form.name = template.name;
    form.description = template.description || '';
    form.category = template.category || '';
    form.commands = [...template.commands];
    form.is_public = template.is_public;
    showModal.value = true;
}

function addCommand() {
    form.commands.push('');
}

function removeCommand(index) {
    if (form.commands.length > 1) {
        form.commands.splice(index, 1);
    }
}

const saving = ref(false);
function saveTemplate() {
    saving.value = true;
    const data = {
        name: form.name,
        description: form.description || null,
        category: form.category || null,
        commands: form.commands.filter(c => c.trim()),
        is_public: form.is_public,
    };

    if (editingTemplate.value) {
        router.put(route('config.templates.update', editingTemplate.value.id), data, {
            onFinish: () => { saving.value = false; showModal.value = false; },
        });
    } else {
        router.post(route('config.templates.store'), data, {
            onFinish: () => { saving.value = false; showModal.value = false; },
        });
    }
}

// Delete
const confirmDeleteId = ref(null);
const deleting = ref(false);
function deleteTemplate(id) {
    deleting.value = true;
    router.delete(route('config.templates.destroy', id), {
        onFinish: () => { deleting.value = false; confirmDeleteId.value = null; },
    });
}

// Apply modal
const applyTemplate = ref(null);
const selectedNodes = ref([]);
const selectAll = ref(false);
const applying = ref(false);
const applyResults = ref(null);

function openApply(template) {
    applyTemplate.value = template;
    selectedNodes.value = [];
    selectAll.value = false;
    applyResults.value = null;
}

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

function doApply() {
    if (!applyTemplate.value || selectedNodes.value.length === 0) return;
    applying.value = true;
    applyResults.value = null;

    fetch(route('config.templates.apply', applyTemplate.value.id), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'Accept': 'application/json',
        },
        body: JSON.stringify({ node_ids: selectedNodes.value }),
    })
        .then(r => r.json())
        .then(data => {
            applyResults.value = data.results;
        })
        .catch(err => {
            applyResults.value = [{ node_name: 'Error', success: false, error: err.message }];
        })
        .finally(() => {
            applying.value = false;
        });
}

const successCount = computed(() => {
    if (!applyResults.value) return 0;
    return applyResults.value.filter(r => r.success).length;
});

function categoryLabel(cat) {
    if (!cat) return 'Custom';
    return cat.charAt(0).toUpperCase() + cat.slice(1);
}

const categoryColors = {
    firewall: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    routing: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    vpn: 'bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-400',
    system: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400',
    services: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    custom: 'bg-gray-100 text-gray-700 dark:bg-gray-900/30 dark:text-gray-400',
};
</script>

<template>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Config Templates</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Reusable configuration templates for VyOS nodes</p>
            </div>
            <button
                v-if="canWrite"
                @click="openCreate"
                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 transition-colors"
            >
                Create Template
            </button>
        </div>

        <!-- Category filter tabs -->
        <div class="flex flex-wrap gap-2">
            <button
                v-for="cat in categories"
                :key="cat"
                @click="activeCategory = cat"
                class="px-3 py-1.5 text-xs font-medium rounded-full transition-colors"
                :class="activeCategory === cat
                    ? 'bg-primary-600 text-white'
                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600'"
            >
                {{ cat === 'All' ? 'All' : categoryLabel(cat) }}
            </button>
        </div>

        <!-- Templates grid -->
        <div v-if="filteredTemplates.length" class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div
                v-for="tpl in filteredTemplates"
                :key="tpl.id"
                class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-sm"
            >
                <div class="p-4">
                    <div class="flex items-start justify-between">
                        <div class="flex-1 min-w-0">
                            <h3 class="font-semibold text-gray-900 dark:text-white truncate">{{ tpl.name }}</h3>
                            <p v-if="tpl.description" class="mt-1 text-sm text-gray-500 dark:text-gray-400 line-clamp-2">
                                {{ tpl.description }}
                            </p>
                        </div>
                        <span
                            class="ml-2 px-2 py-0.5 text-[10px] font-medium rounded-full flex-shrink-0"
                            :class="categoryColors[tpl.category || 'custom'] || categoryColors.custom"
                        >
                            {{ categoryLabel(tpl.category) }}
                        </span>
                    </div>

                    <div class="mt-3 flex items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                        <span>{{ tpl.commands.length }} command{{ tpl.commands.length !== 1 ? 's' : '' }}</span>
                        <span v-if="tpl.creator">by {{ tpl.creator.name }}</span>
                        <span>{{ new Date(tpl.created_at).toLocaleDateString() }}</span>
                    </div>

                    <!-- Expand/collapse commands -->
                    <button
                        @click="toggleExpand(tpl.id)"
                        class="mt-3 text-xs text-primary-600 dark:text-primary-400 hover:underline"
                    >
                        {{ expandedId === tpl.id ? 'Hide commands' : 'View commands' }}
                    </button>

                    <div v-if="expandedId === tpl.id" class="mt-2 bg-gray-50 dark:bg-gray-900 rounded-lg p-3 max-h-48 overflow-y-auto">
                        <pre class="text-xs text-gray-700 dark:text-gray-300 whitespace-pre-wrap">{{ tpl.commands.join('\n') }}</pre>
                    </div>

                    <!-- Actions -->
                    <div class="mt-4 flex items-center gap-2">
                        <button
                            v-if="canWrite"
                            @click="openApply(tpl)"
                            class="px-3 py-1.5 text-xs font-medium text-white bg-green-600 rounded-lg hover:bg-green-700 transition-colors"
                        >
                            Apply to Nodes
                        </button>
                        <button
                            v-if="isAdmin"
                            @click="openEdit(tpl)"
                            class="px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                        >
                            Edit
                        </button>
                        <button
                            v-if="isAdmin"
                            @click="confirmDeleteId = tpl.id"
                            class="px-3 py-1.5 text-xs font-medium text-red-700 dark:text-red-400 bg-red-50 dark:bg-red-900/20 rounded-lg hover:bg-red-100 dark:hover:bg-red-900/40 transition-colors"
                        >
                            Delete
                        </button>
                    </div>
                </div>

                <!-- Delete confirmation -->
                <div v-if="confirmDeleteId === tpl.id" class="border-t border-gray-200 dark:border-gray-700 px-4 py-3 bg-red-50 dark:bg-red-900/10 rounded-b-xl">
                    <p class="text-sm text-red-700 dark:text-red-400">Delete "{{ tpl.name }}"?</p>
                    <div class="mt-2 flex gap-2">
                        <button
                            @click="deleteTemplate(tpl.id)"
                            :disabled="deleting"
                            class="px-3 py-1 text-xs font-medium text-white bg-red-600 rounded hover:bg-red-700 disabled:opacity-50"
                        >
                            {{ deleting ? 'Deleting...' : 'Confirm' }}
                        </button>
                        <button @click="confirmDeleteId = null" class="px-3 py-1 text-xs text-gray-600 dark:text-gray-400">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty state -->
        <div v-else class="text-center py-12 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <svg class="mx-auto h-12 w-12 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            <h3 class="mt-2 text-sm font-medium text-gray-900 dark:text-white">No templates</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Create your first config template to get started.</p>
        </div>

        <!-- Create/Edit Modal -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/50" @click="showModal = false"></div>
                <div class="relative w-full max-w-2xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl max-h-[90vh] overflow-y-auto">
                    <div class="p-6">
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                            {{ editingTemplate ? 'Edit Template' : 'Create Template' }}
                        </h2>

                        <div class="mt-4 space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Name</label>
                                <input v-model="form.name" type="text" class="mt-1 block w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm text-gray-900 dark:text-white" />
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Description</label>
                                <textarea v-model="form.description" rows="2" class="mt-1 block w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm text-gray-900 dark:text-white"></textarea>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Category</label>
                                <select v-model="form.category" class="mt-1 block w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm text-gray-900 dark:text-white">
                                    <option value="">Custom</option>
                                    <option value="firewall">Firewall</option>
                                    <option value="routing">Routing</option>
                                    <option value="vpn">VPN</option>
                                    <option value="system">System</option>
                                    <option value="services">Services</option>
                                </select>
                            </div>

                            <div>
                                <div class="flex items-center justify-between">
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Commands</label>
                                    <button @click="addCommand" class="text-xs text-primary-600 dark:text-primary-400 hover:underline">
                                        + Add command
                                    </button>
                                </div>
                                <div class="mt-2 space-y-2">
                                    <div v-for="(cmd, idx) in form.commands" :key="idx" class="flex gap-2">
                                        <input
                                            v-model="form.commands[idx]"
                                            type="text"
                                            placeholder="set firewall name WAN default-action drop"
                                            class="flex-1 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm font-mono text-gray-900 dark:text-white"
                                        />
                                        <button
                                            v-if="form.commands.length > 1"
                                            @click="removeCommand(idx)"
                                            class="px-2 text-red-500 hover:text-red-700"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <input id="is_public" v-model="form.is_public" type="checkbox" class="rounded border-gray-300 dark:border-gray-600" />
                                <label for="is_public" class="text-sm text-gray-700 dark:text-gray-300">Public (visible to all users)</label>
                            </div>
                        </div>

                        <div class="mt-6 flex justify-end gap-3">
                            <button @click="showModal = false" class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600">
                                Cancel
                            </button>
                            <button
                                @click="saveTemplate"
                                :disabled="saving || !form.name || form.commands.filter(c => c.trim()).length === 0"
                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50"
                            >
                                {{ saving ? 'Saving...' : (editingTemplate ? 'Update' : 'Create') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Apply to Nodes Modal -->
        <Teleport to="body">
            <div v-if="applyTemplate" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/50" @click="applyTemplate = null"></div>
                <div class="relative w-full max-w-2xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl max-h-[90vh] overflow-y-auto">
                    <div class="p-6">
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                            Apply "{{ applyTemplate.name }}"
                        </h2>

                        <!-- Commands preview -->
                        <div class="mt-4 bg-gray-50 dark:bg-gray-900 rounded-lg p-3 max-h-40 overflow-y-auto">
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mb-2">Commands to execute:</p>
                            <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap">{{ applyTemplate.commands.join('\n') }}</pre>
                        </div>

                        <!-- Node selection -->
                        <div class="mt-4">
                            <div class="flex items-center justify-between mb-2">
                                <p class="text-sm font-medium text-gray-700 dark:text-gray-300">Select nodes:</p>
                                <button @click="toggleSelectAll" class="text-xs text-primary-600 dark:text-primary-400 hover:underline">
                                    {{ selectAll ? 'Deselect All' : 'Select All' }}
                                </button>
                            </div>
                            <div class="space-y-1 max-h-48 overflow-y-auto">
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
                                    <span class="text-sm text-gray-900 dark:text-white">{{ node.name }}</span>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ node.host }}</span>
                                </label>
                            </div>
                        </div>

                        <!-- Results -->
                        <div v-if="applyResults" class="mt-4 space-y-2">
                            <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                                Results: {{ successCount }}/{{ applyResults.length }} nodes succeeded
                            </p>
                            <div v-for="(result, idx) in applyResults" :key="idx"
                                class="rounded-lg border px-3 py-2 text-sm"
                                :class="result.success
                                    ? 'border-green-200 bg-green-50 dark:border-green-800 dark:bg-green-900/20'
                                    : 'border-red-200 bg-red-50 dark:border-red-800 dark:bg-red-900/20'"
                            >
                                <div class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full flex-shrink-0"
                                        :class="result.success ? 'bg-green-500' : 'bg-red-500'"></span>
                                    <span class="font-medium" :class="result.success ? 'text-green-700 dark:text-green-400' : 'text-red-700 dark:text-red-400'">
                                        {{ result.node_name }}
                                    </span>
                                </div>
                                <pre v-if="result.output" class="mt-1 text-xs text-gray-600 dark:text-gray-400 whitespace-pre-wrap">{{ result.output }}</pre>
                                <p v-if="result.error" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ result.error }}</p>
                            </div>
                        </div>

                        <div class="mt-6 flex justify-end gap-3">
                            <button @click="applyTemplate = null" class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600">
                                Close
                            </button>
                            <button
                                v-if="!applyResults"
                                @click="doApply"
                                :disabled="applying || selectedNodes.length === 0"
                                class="px-4 py-2 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700 disabled:opacity-50"
                            >
                                {{ applying ? 'Applying...' : `Apply to ${selectedNodes.length} node${selectedNodes.length !== 1 ? 's' : ''}` }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
