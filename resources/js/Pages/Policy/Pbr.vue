<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    policies: Array,
    policies6: Array,
    error: String,
});

const activeTab = ref('route');
const expanded = ref({});
const showForm = ref(false);

const form = useForm({
    family: 'route',
    name: '',
    rules: [emptyRule()],
});

function emptyRule() {
    return {
        number: 10,
        description: '',
        source_address: '',
        source_port: '',
        destination_address: '',
        destination_port: '',
        protocol: '',
        set_table: '',
        set_mark: '',
        disabled: false,
    };
}

function toggleExpand(name) {
    expanded.value[name] = !expanded.value[name];
}

function openAdd() {
    form.family = activeTab.value;
    form.name = '';
    form.rules = [emptyRule()];
    showForm.value = true;
}

function openEdit(policy) {
    form.family = activeTab.value;
    form.name = policy.name;
    form.rules = policy.rules.map(r => ({
        number: r.number,
        description: r.description || '',
        source_address: r.source_address || '',
        source_port: r.source_port || '',
        destination_address: r.destination_address || '',
        destination_port: r.destination_port || '',
        protocol: r.protocol || '',
        set_table: r.set_table || '',
        set_mark: r.set_mark || '',
        disabled: r.disabled || false,
    }));
    if (!form.rules.length) {
        form.rules = [emptyRule()];
    }
    showForm.value = true;
}

function addRule() {
    const maxNum = form.rules.reduce((max, r) => Math.max(max, r.number), 0);
    const newRule = emptyRule();
    newRule.number = maxNum + 10;
    form.rules.push(newRule);
}

function removeRule(index) {
    form.rules.splice(index, 1);
}

function submit() {
    form.post(route('policy.pbr.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showForm.value = false;
            form.reset();
        },
    });
}

function deletePolicy(family, name) {
    if (confirm(`Delete PBR policy "${name}"?`)) {
        router.delete(route('policy.pbr.destroy', { family, name }), { preserveScroll: true });
    }
}

const currentPolicies = ref(null);
function getPolicies() {
    return activeTab.value === 'route' ? props.policies : props.policies6;
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Policy-Based Routing</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add PBR Policy
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Tabs -->
        <div class="flex gap-1 mb-6 bg-gray-100 p-1 rounded-lg w-fit">
            <button
                @click="activeTab = 'route'"
                class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                :class="activeTab === 'route' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'"
            >
                IPv4 (route)
            </button>
            <button
                @click="activeTab = 'route6'"
                class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                :class="activeTab === 'route6' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'"
            >
                IPv6 (route6)
            </button>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ form.name ? `Edit: ${form.name}` : 'New PBR Policy' }}</h2>
                <button @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm">Cancel</button>
            </div>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Policy Name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="MY-PBR-POLICY"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                        <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Family</label>
                        <select v-model="form.family" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                            <option value="route">IPv4 (route)</option>
                            <option value="route6">IPv6 (route6)</option>
                        </select>
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-medium text-gray-700">Rules</h3>
                        <button type="button" @click="addRule" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Rule</button>
                    </div>

                    <div v-for="(rule, i) in form.rules" :key="i" class="p-4 rounded-lg border border-gray-100 bg-gray-50">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-xs font-medium text-gray-500">Rule {{ rule.number }}</span>
                            <div class="flex items-center gap-3">
                                <label class="flex items-center gap-1 text-xs text-gray-500">
                                    <input v-model="rule.disabled" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                                    Disable
                                </label>
                                <button v-if="form.rules.length > 1" type="button" @click="removeRule(i)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-5 gap-3 mb-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Rule #</label>
                                <input v-model.number="rule.number" type="number" min="1" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Protocol</label>
                                <input v-model="rule.protocol" type="text" placeholder="tcp" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Set Table</label>
                                <input v-model="rule.set_table" type="text" placeholder="100" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Set Mark</label>
                                <input v-model="rule.set_mark" type="text" placeholder="" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                                <input v-model="rule.description" type="text" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Source Address</label>
                                <input v-model="rule.source_address" type="text" placeholder="10.0.0.0/24" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Source Port</label>
                                <input v-model="rule.source_port" type="text" placeholder="" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Destination Address</label>
                                <input v-model="rule.destination_address" type="text" placeholder="0.0.0.0/0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Destination Port</label>
                                <input v-model="rule.destination_port" type="text" placeholder="" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        Save PBR Policy
                    </button>
                </div>
            </form>
        </div>

        <!-- Policy Cards -->
        <div class="space-y-3">
            <div v-for="policy in getPolicies()" :key="policy.name" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 cursor-pointer hover:bg-gray-50" @click="toggleExpand(policy.name)">
                    <div class="flex items-center gap-3">
                        <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-90': expanded[policy.name] }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                        </svg>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">{{ policy.name }}</span>
                        <span class="text-xs text-gray-400">{{ policy.rules.length }} rule{{ policy.rules.length !== 1 ? 's' : '' }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button @click.stop="openEdit(policy)" class="text-xs text-primary-600 hover:text-primary-800">Edit</button>
                        <button @click.stop="deletePolicy(activeTab, policy.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                    </div>
                </div>
                <div v-if="expanded[policy.name]" class="border-t border-gray-200">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 border-b border-gray-100">
                            <tr>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Rule #</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Description</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Source</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Destination</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Protocol</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Table</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Mark</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <tr v-for="rule in policy.rules" :key="rule.number" class="hover:bg-gray-50">
                                <td class="px-5 py-2 text-gray-900 font-mono">{{ rule.number }}</td>
                                <td class="px-5 py-2 text-gray-600">{{ rule.description || '---' }}</td>
                                <td class="px-5 py-2 font-mono text-gray-600">
                                    {{ rule.source_address || '*' }}{{ rule.source_port ? ':' + rule.source_port : '' }}
                                </td>
                                <td class="px-5 py-2 font-mono text-gray-600">
                                    {{ rule.destination_address || '*' }}{{ rule.destination_port ? ':' + rule.destination_port : '' }}
                                </td>
                                <td class="px-5 py-2 text-gray-600">{{ rule.protocol || 'any' }}</td>
                                <td class="px-5 py-2 font-mono text-gray-600">{{ rule.set_table || '---' }}</td>
                                <td class="px-5 py-2 font-mono text-gray-600">{{ rule.set_mark || '---' }}</td>
                                <td class="px-5 py-2">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                        :class="rule.disabled ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800'"
                                    >
                                        {{ rule.disabled ? 'Disabled' : 'Active' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="!getPolicies().length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
                No {{ activeTab === 'route' ? 'IPv4' : 'IPv6' }} PBR policies configured.
            </div>
        </div>
    </div>
</template>
