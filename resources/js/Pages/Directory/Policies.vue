<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    policies: Array,
    groups: Array,
    policyTypes: Object,
    firewallZones: Array,
});

const showModal = ref(false);
const editing = ref(null);
const searchText = ref('');
const filterType = ref('');

const form = ref({
    directory_group_id: '',
    name: '',
    policy_type: 'web_filter',
    config: {},
    priority: 100,
    description: '',
    enabled: true,
});

function resetForm() {
    form.value = {
        directory_group_id: '',
        name: '',
        policy_type: 'web_filter',
        config: {},
        priority: 100,
        description: '',
        enabled: true,
    };
    editing.value = null;
}

function openAdd() {
    resetForm();
    showModal.value = true;
}

function openEdit(policy) {
    editing.value = policy;
    form.value = {
        directory_group_id: policy.directory_group_id || '',
        name: policy.name,
        policy_type: policy.policy_type,
        config: policy.config || {},
        priority: policy.priority,
        description: policy.description || '',
        enabled: policy.enabled,
    };
    showModal.value = true;
}

function submit() {
    if (editing.value) {
        router.put(route('directory.policies.update', editing.value.id), form.value, {
            onSuccess: () => { showModal.value = false; },
        });
    } else {
        router.post(route('directory.policies.store'), form.value, {
            onSuccess: () => { showModal.value = false; },
        });
    }
}

function deletePolicy(policy) {
    if (!confirm(`Delete policy "${policy.name}"?`)) return;
    router.delete(route('directory.policies.destroy', policy.id));
}

function togglePolicy(policy) {
    router.post(route('directory.policies.toggle', policy.id));
}

const filteredPolicies = computed(() => {
    let result = props.policies;

    if (filterType.value) {
        result = result.filter(p => p.policy_type === filterType.value);
    }

    if (searchText.value) {
        const q = searchText.value.toLowerCase();
        result = result.filter(p =>
            p.name.toLowerCase().includes(q) ||
            p.group_name?.toLowerCase().includes(q) ||
            p.description?.toLowerCase().includes(q)
        );
    }

    return result;
});

const policyTypeColors = {
    web_filter: 'bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-400',
    app_control: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    firewall_zone: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    bandwidth_limit: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400',
    proxy_rule: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
};

// Config fields differ per policy type
const configFields = {
    web_filter: [
        { key: 'categories_blocked', label: 'Blocked Categories', type: 'text', placeholder: 'adult,gambling,malware' },
        { key: 'safe_search', label: 'Enforce Safe Search', type: 'checkbox' },
        { key: 'log_access', label: 'Log Access', type: 'checkbox' },
    ],
    app_control: [
        { key: 'blocked_apps', label: 'Blocked Applications', type: 'text', placeholder: 'bittorrent,tiktok,netflix' },
        { key: 'action', label: 'Action', type: 'select', options: ['block', 'log', 'rate-limit'] },
    ],
    firewall_zone: [
        { key: 'zone', label: 'Firewall Zone', type: 'select', options: props.firewallZones || [] },
        { key: 'default_action', label: 'Default Action', type: 'select', options: ['accept', 'drop', 'reject'] },
    ],
    bandwidth_limit: [
        { key: 'download_mbps', label: 'Download Limit (Mbps)', type: 'number' },
        { key: 'upload_mbps', label: 'Upload Limit (Mbps)', type: 'number' },
    ],
    proxy_rule: [
        { key: 'proxy_action', label: 'Action', type: 'select', options: ['allow', 'deny', 'auth_required'] },
        { key: 'domains', label: 'Domain List', type: 'text', placeholder: '*.example.com, blocked.com' },
    ],
};
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Group Policies</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - Assign policies to AD/LDAP groups</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700"
            >
                New Policy
            </button>
        </div>

        <!-- Filters -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 mb-4">
            <div class="flex flex-wrap items-center gap-4">
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Type:</label>
                    <select
                        v-model="filterType"
                        class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm"
                    >
                        <option value="">All Types</option>
                        <option v-for="(label, key) in policyTypes" :key="key" :value="key">{{ label }}</option>
                    </select>
                </div>

                <div class="flex items-center gap-2 flex-1 min-w-[200px]">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Search:</label>
                    <input
                        v-model="searchText"
                        type="text"
                        placeholder="Filter policies..."
                        class="flex-1 px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm"
                    />
                </div>

                <span class="text-xs text-gray-400">{{ filteredPolicies.length }} policies</span>
            </div>
        </div>

        <!-- Policies Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-10">Pri</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Policy Name</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Group</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-20">Members</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-20">Status</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase w-32">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="policy in filteredPolicies"
                            :key="policy.id"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700/50"
                        >
                            <td class="px-4 py-2 text-gray-500 font-mono text-xs">{{ policy.priority }}</td>
                            <td class="px-4 py-2">
                                <div class="font-medium text-gray-900 dark:text-white">{{ policy.name }}</div>
                                <div v-if="policy.description" class="text-xs text-gray-400 mt-0.5">{{ policy.description }}</div>
                            </td>
                            <td class="px-4 py-2">
                                <span class="px-2 py-0.5 rounded text-xs font-medium" :class="policyTypeColors[policy.policy_type]">
                                    {{ policy.policy_type_label }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                <div class="text-gray-700 dark:text-gray-300">{{ policy.group_name }}</div>
                                <div class="text-[10px] text-gray-400">{{ policy.server_name }}</div>
                            </td>
                            <td class="px-4 py-2 text-center">
                                <span class="px-2 py-0.5 bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 rounded text-xs font-medium">
                                    {{ policy.group_members }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                <button
                                    @click.stop="togglePolicy(policy)"
                                    class="px-2 py-0.5 rounded text-xs font-medium"
                                    :class="policy.enabled ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-500'"
                                >
                                    {{ policy.enabled ? 'Active' : 'Disabled' }}
                                </button>
                            </td>
                            <td class="px-4 py-2 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        @click="openEdit(policy)"
                                        class="px-2 py-1 text-xs rounded bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        @click="deletePolicy(policy)"
                                        class="px-2 py-1 text-xs rounded bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-900/30"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="filteredPolicies.length === 0">
                            <td colspan="7" class="px-4 py-8 text-center text-gray-400">
                                No policies configured. Create a new policy to assign rules to AD groups.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Add/Edit Modal -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">
                    {{ editing ? 'Edit Policy' : 'New Policy' }}
                </h2>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Policy Name</label>
                        <input v-model="form.name" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" placeholder="Block social media for Accounting" />
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Directory Group</label>
                        <select v-model="form.directory_group_id" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm">
                            <option value="">Select a group...</option>
                            <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.display_name || g.cn }} ({{ g.member_count }} members) - {{ g.server_name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Policy Type</label>
                        <select v-model="form.policy_type" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm">
                            <option v-for="(label, key) in policyTypes" :key="key" :value="key">{{ label }}</option>
                        </select>
                    </div>

                    <!-- Dynamic config fields based on policy type -->
                    <div v-if="configFields[form.policy_type]" class="space-y-3 p-3 bg-gray-50 dark:bg-gray-900 rounded-lg">
                        <h3 class="text-xs font-semibold text-gray-500 uppercase">Configuration</h3>
                        <div v-for="field in configFields[form.policy_type]" :key="field.key">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ field.label }}</label>
                            <input
                                v-if="field.type === 'text'"
                                v-model="form.config[field.key]"
                                type="text"
                                :placeholder="field.placeholder"
                                class="w-full px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm"
                            />
                            <input
                                v-else-if="field.type === 'number'"
                                v-model.number="form.config[field.key]"
                                type="number"
                                class="w-full px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm"
                            />
                            <select
                                v-else-if="field.type === 'select'"
                                v-model="form.config[field.key]"
                                class="w-full px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm"
                            >
                                <option v-for="opt in field.options" :key="opt" :value="opt">{{ opt }}</option>
                            </select>
                            <label
                                v-else-if="field.type === 'checkbox'"
                                class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300"
                            >
                                <input type="checkbox" v-model="form.config[field.key]" class="rounded border-gray-300 dark:border-gray-600" />
                                {{ field.label }}
                            </label>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Priority</label>
                            <input v-model.number="form.priority" type="number" min="1" max="999" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" />
                        </div>
                        <div class="flex items-end pb-1">
                            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input type="checkbox" v-model="form.enabled" class="rounded border-gray-300 dark:border-gray-600" />
                                Enabled
                            </label>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                        <input v-model="form.description" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" placeholder="Optional description..." />
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-6">
                    <button
                        @click="showModal = false"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
                    >
                        Cancel
                    </button>
                    <button
                        @click="submit"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700"
                    >
                        {{ editing ? 'Update Policy' : 'Create Policy' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
