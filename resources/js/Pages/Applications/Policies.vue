<script setup>
import { ref, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    policies: Array,
    categories: Array,
    applications: Array,
});

const showForm = ref(false);
const editingId = ref(null);
const targetType = ref('application'); // 'application' or 'category'

const form = useForm({
    name: '',
    application: '',
    category: '',
    action: 'block',
    bandwidth_limit: '',
    group_name: '',
    schedule: '',
    priority: 100,
    enabled: true,
    description: '',
});

const actionLabels = {
    block: 'Block',
    allow: 'Allow',
    throttle: 'Throttle',
};

const actionColors = {
    block: 'bg-red-500/20 text-red-300',
    allow: 'bg-green-500/20 text-green-300',
    throttle: 'bg-yellow-500/20 text-yellow-300',
};

const actionBorderColors = {
    block: 'border-red-500/30',
    allow: 'border-green-500/30',
    throttle: 'border-yellow-500/30',
};

const scheduleOptions = [
    { value: '', label: 'Always' },
    { value: 'business-hours', label: 'Business Hours (8AM-6PM)' },
    { value: 'after-hours', label: 'After Hours (6PM-8AM)' },
    { value: 'weekends', label: 'Weekends Only' },
    { value: 'weekdays', label: 'Weekdays Only' },
];

// Filter applications based on search
const appSearch = ref('');
const filteredApps = computed(() => {
    if (!appSearch.value) return props.applications.slice(0, 30);
    const q = appSearch.value.toLowerCase();
    return props.applications.filter(a => a.toLowerCase().includes(q)).slice(0, 30);
});

// Stats
const enabledCount = computed(() => props.policies.filter(p => p.enabled).length);
const blockCount = computed(() => props.policies.filter(p => p.action === 'block').length);
const throttleCount = computed(() => props.policies.filter(p => p.action === 'throttle').length);

function openAdd() {
    editingId.value = null;
    targetType.value = 'application';
    form.reset();
    form.enabled = true;
    form.priority = 100;
    form.action = 'block';
    showForm.value = true;
}

function openEdit(policy) {
    editingId.value = policy.id;
    targetType.value = policy.application ? 'application' : 'category';
    form.name = policy.name;
    form.application = policy.application || '';
    form.category = policy.category || '';
    form.action = policy.action;
    form.bandwidth_limit = policy.bandwidth_limit || '';
    form.group_name = policy.group_name || '';
    form.schedule = policy.schedule || '';
    form.priority = policy.priority;
    form.enabled = policy.enabled;
    form.description = policy.description || '';
    showForm.value = true;
}

function submit() {
    // Clear the non-selected target type
    if (targetType.value === 'application') {
        form.category = '';
    } else {
        form.application = '';
    }

    if (editingId.value) {
        form.put(route('applications.policies.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => {
                showForm.value = false;
                form.reset();
            },
        });
    } else {
        form.post(route('applications.policies.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showForm.value = false;
                form.reset();
            },
        });
    }
}

function deletePolicy(policy) {
    if (confirm(`Delete policy "${policy.name}"?`)) {
        router.delete(route('applications.policies.destroy', policy.id), {
            preserveScroll: true,
        });
    }
}

function togglePolicy(policy) {
    router.post(route('applications.policies.toggle', policy.id), {}, {
        preserveScroll: true,
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Application Policies</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Policy
            </button>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Active Policies</div>
                <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ enabledCount }}</div>
                <p class="text-xs text-gray-400 mt-1">of {{ policies.length }} total</p>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Block Rules</div>
                <div class="text-2xl font-bold text-red-400 mt-1">{{ blockCount }}</div>
                <p class="text-xs text-gray-400 mt-1">Applications/categories blocked</p>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Throttle Rules</div>
                <div class="text-2xl font-bold text-yellow-400 mt-1">{{ throttleCount }}</div>
                <p class="text-xs text-gray-400 mt-1">Bandwidth-limited applications</p>
            </div>
        </div>

        <!-- Policy List -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div v-if="!policies.length" class="p-8 text-center text-sm text-gray-400">
                No application policies configured. Click "Add Policy" to create one.
            </div>
            <div v-else>
                <div
                    v-for="policy in policies"
                    :key="policy.id"
                    :class="[
                        'flex items-center gap-4 p-4 border-b border-gray-100 dark:border-gray-700/50 last:border-b-0 hover:bg-gray-50 dark:hover:bg-gray-700/20 transition-colors',
                        !policy.enabled ? 'opacity-50' : ''
                    ]"
                >
                    <!-- Toggle -->
                    <button
                        @click="togglePolicy(policy)"
                        :class="[
                            'relative inline-flex h-6 w-11 items-center rounded-full transition-colors flex-shrink-0',
                            policy.enabled ? 'bg-primary-600' : 'bg-gray-300 dark:bg-gray-600'
                        ]"
                    >
                        <span
                            :class="[
                                'inline-block h-4 w-4 rounded-full bg-white transition-transform',
                                policy.enabled ? 'translate-x-6' : 'translate-x-1'
                            ]"
                        ></span>
                    </button>

                    <!-- Policy info -->
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ policy.name }}</span>
                            <span
                                :class="actionColors[policy.action]"
                                class="text-[10px] font-semibold px-1.5 py-0.5 rounded-full uppercase"
                            >{{ actionLabels[policy.action] }}</span>
                            <span v-if="policy.bandwidth_limit" class="text-[10px] text-gray-400 bg-gray-100 dark:bg-gray-700 px-1.5 py-0.5 rounded-full">
                                {{ policy.bandwidth_limit }}
                            </span>
                        </div>
                        <div class="flex items-center gap-2 mt-1 text-xs text-gray-400">
                            <span v-if="policy.application">App: <span class="text-gray-300">{{ policy.application }}</span></span>
                            <span v-if="policy.category">Category: <span class="text-gray-300">{{ policy.category }}</span></span>
                            <span v-if="policy.group_name" class="border-l border-gray-600 pl-2">Group: {{ policy.group_name }}</span>
                            <span v-if="policy.schedule" class="border-l border-gray-600 pl-2">Schedule: {{ policy.schedule }}</span>
                            <span class="border-l border-gray-600 pl-2">Priority: {{ policy.priority }}</span>
                        </div>
                        <div v-if="policy.description" class="text-xs text-gray-400 mt-0.5 truncate">{{ policy.description }}</div>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center gap-2 flex-shrink-0">
                        <button
                            @click="openEdit(policy)"
                            class="p-1.5 text-gray-400 hover:text-gray-200 transition-colors"
                            title="Edit"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </button>
                        <button
                            @click="deletePolicy(policy)"
                            class="p-1.5 text-gray-400 hover:text-red-400 transition-colors"
                            title="Delete"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add/Edit Form Modal -->
        <div v-if="showForm" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50" @click.self="showForm = false">
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">
                        {{ editingId ? 'Edit Policy' : 'Add Application Policy' }}
                    </h3>

                    <form @submit.prevent="submit" class="space-y-4">
                        <!-- Policy Name -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Policy Name</label>
                            <input
                                v-model="form.name"
                                type="text"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-primary-500 focus:border-primary-500"
                                placeholder="e.g. Block Social Media"
                                required
                            />
                            <p v-if="form.errors.name" class="text-xs text-red-400 mt-1">{{ form.errors.name }}</p>
                        </div>

                        <!-- Target Type -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Target</label>
                            <div class="flex gap-2 mb-2">
                                <button
                                    type="button"
                                    @click="targetType = 'application'"
                                    :class="[
                                        'px-3 py-1.5 text-sm rounded-lg border transition-colors',
                                        targetType === 'application'
                                            ? 'bg-primary-600 text-white border-primary-600'
                                            : 'border-gray-300 dark:border-gray-600 text-gray-500 dark:text-gray-400'
                                    ]"
                                >Specific Application</button>
                                <button
                                    type="button"
                                    @click="targetType = 'category'"
                                    :class="[
                                        'px-3 py-1.5 text-sm rounded-lg border transition-colors',
                                        targetType === 'category'
                                            ? 'bg-primary-600 text-white border-primary-600'
                                            : 'border-gray-300 dark:border-gray-600 text-gray-500 dark:text-gray-400'
                                    ]"
                                >Application Category</button>
                            </div>

                            <!-- Application selector -->
                            <div v-if="targetType === 'application'">
                                <input
                                    v-model="appSearch"
                                    type="text"
                                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm mb-2"
                                    placeholder="Search applications..."
                                />
                                <select
                                    v-model="form.application"
                                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm"
                                    size="5"
                                >
                                    <option v-for="app in filteredApps" :key="app" :value="app">{{ app }}</option>
                                </select>
                                <p v-if="form.application" class="text-xs text-gray-400 mt-1">Selected: {{ form.application }}</p>
                            </div>

                            <!-- Category selector -->
                            <div v-else>
                                <select
                                    v-model="form.category"
                                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm"
                                >
                                    <option value="">Select a category...</option>
                                    <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
                                </select>
                            </div>
                        </div>

                        <!-- Action -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Action</label>
                            <div class="flex gap-2">
                                <button
                                    v-for="action in ['block', 'allow', 'throttle']"
                                    :key="action"
                                    type="button"
                                    @click="form.action = action"
                                    :class="[
                                        'px-4 py-2 text-sm font-medium rounded-lg border transition-colors capitalize',
                                        form.action === action
                                            ? actionColors[action] + ' ' + actionBorderColors[action]
                                            : 'border-gray-300 dark:border-gray-600 text-gray-500 dark:text-gray-400'
                                    ]"
                                >{{ actionLabels[action] }}</button>
                            </div>
                        </div>

                        <!-- Bandwidth Limit (for throttle) -->
                        <div v-if="form.action === 'throttle'">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Bandwidth Limit</label>
                            <input
                                v-model="form.bandwidth_limit"
                                type="text"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm"
                                placeholder="e.g. 10mbit, 1gbit, 512kbit"
                                required
                            />
                            <p class="text-xs text-gray-400 mt-1">Use VyOS bandwidth format: kbit, mbit, gbit</p>
                        </div>

                        <!-- Group -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group (optional)</label>
                            <input
                                v-model="form.group_name"
                                type="text"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm"
                                placeholder="e.g. employees, guests, management"
                            />
                            <p class="text-xs text-gray-400 mt-1">AD group or local group to apply this policy to</p>
                        </div>

                        <!-- Schedule -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Schedule</label>
                            <select
                                v-model="form.schedule"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm"
                            >
                                <option v-for="opt in scheduleOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                            </select>
                        </div>

                        <!-- Priority -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Priority</label>
                            <input
                                v-model.number="form.priority"
                                type="number"
                                min="1"
                                max="10000"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm"
                            />
                            <p class="text-xs text-gray-400 mt-1">Lower number = higher priority. Rules evaluated in priority order.</p>
                        </div>

                        <!-- Description -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description (optional)</label>
                            <textarea
                                v-model="form.description"
                                rows="2"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm"
                                placeholder="Policy description..."
                            ></textarea>
                        </div>

                        <!-- Enabled -->
                        <div class="flex items-center gap-2">
                            <input
                                v-model="form.enabled"
                                type="checkbox"
                                id="enabled"
                                class="rounded border-gray-300 dark:border-gray-600 text-primary-600"
                            />
                            <label for="enabled" class="text-sm text-gray-700 dark:text-gray-300">Enable this policy</label>
                        </div>

                        <!-- Actions -->
                        <div class="flex justify-end gap-3 pt-2">
                            <button
                                type="button"
                                @click="showForm = false"
                                class="px-4 py-2 text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 transition-colors"
                            >Cancel</button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                            >
                                {{ form.processing ? 'Saving...' : (editingId ? 'Update Policy' : 'Create Policy') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>
