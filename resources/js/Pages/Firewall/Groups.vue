<script setup>
import { ref } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    groups: Object,
    error: String,
});

const showAddForm = ref(false);
const memberInput = ref('');

const form = ref({
    type: 'address-group',
    name: '',
    members: [],
    description: '',
});

const groupTypes = [
    { value: 'address-group', label: 'Address Group', memberLabel: 'Address', placeholder: 'e.g. 10.0.0.1 or 10.0.0.0/24' },
    { value: 'network-group', label: 'Network Group', memberLabel: 'Network', placeholder: 'e.g. 10.0.0.0/24' },
    { value: 'port-group', label: 'Port Group', memberLabel: 'Port', placeholder: 'e.g. 80 or 1024-65535' },
    { value: 'interface-group', label: 'Interface Group', memberLabel: 'Interface', placeholder: 'e.g. eth0' },
];

function currentGroupType() {
    return groupTypes.find(t => t.value === form.value.type) || groupTypes[0];
}

function addMember() {
    const val = memberInput.value.trim();
    if (val && !form.value.members.includes(val)) {
        form.value.members.push(val);
    }
    memberInput.value = '';
}

function removeMember(index) {
    form.value.members.splice(index, 1);
}

function resetForm() {
    form.value = {
        type: 'address-group',
        name: '',
        members: [],
        description: '',
    };
    memberInput.value = '';
}

function sanitizeName(val) {
    return val.replace(/[^a-zA-Z0-9._-]/g, '-');
}

function submitGroup() {
    form.value.name = sanitizeName(form.value.name);
    router.post(route('firewall.groups.store'), form.value, {
        onSuccess: () => {
            showAddForm.value = false;
            resetForm();
        },
    });
}

function deleteGroup(type, name) {
    if (!confirm(`Delete ${type} "${name}"?`)) return;
    router.delete(route('firewall.groups.destroy', [type, name]));
}

function getMemberKey(type) {
    switch (type) {
        case 'address-group': return 'address';
        case 'network-group': return 'network';
        case 'port-group': return 'port';
        case 'interface-group': return 'interface';
        default: return 'address';
    }
}

function getMembers(group, type) {
    const key = getMemberKey(type);
    const val = group[key];
    if (!val) return [];
    return Array.isArray(val) ? val : [val];
}
</script>

<template>
    <div>
        <div class="mb-6 flex items-center justify-between">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <Link :href="route('firewall.index')" class="text-sm text-primary-500 hover:text-primary-600">
                        Firewall
                    </Link>
                    <span class="text-sm text-gray-400">/</span>
                    <span class="text-sm text-gray-500">Groups</span>
                </div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Firewall Groups</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="showAddForm = !showAddForm"
                class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600"
            >
                {{ showAddForm ? 'Cancel' : 'Add Group' }}
            </button>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-4">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add Group Form -->
        <div v-if="showAddForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Add Firewall Group</h3>
            <form @submit.prevent="submitGroup" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Group Type</label>
                        <select v-model="form.type"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            <option v-for="t in groupTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Name</label>
                        <input :value="form.name" @input="form.name = sanitizeName($event.target.value)" type="text" required placeholder="e.g. TRUSTED-HOSTS"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                        <p class="text-[11px] text-gray-400 mt-0.5">Only letters, numbers, hyphens, underscores and dots.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                        <input v-model="form.description" type="text" placeholder="Optional description"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                    </div>
                </div>

                <!-- Members -->
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ currentGroupType().memberLabel }}s</label>
                    <div class="flex gap-2">
                        <input
                            v-model="memberInput"
                            type="text"
                            :placeholder="currentGroupType().placeholder"
                            @keydown.enter.prevent="addMember"
                            class="flex-1 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500"
                        />
                        <button type="button" @click="addMember"
                            class="px-3 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200">
                            Add
                        </button>
                    </div>
                    <div v-if="form.members.length" class="flex flex-wrap gap-2 mt-2">
                        <span v-for="(member, i) in form.members" :key="i"
                            class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-gray-100 dark:bg-gray-700 text-sm font-mono text-gray-700 dark:text-gray-300">
                            {{ member }}
                            <button type="button" @click="removeMember(i)" class="text-gray-400 hover:text-red-500">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </span>
                    </div>
                    <p v-else class="text-xs text-gray-400 mt-1">Add at least one member.</p>
                </div>

                <div class="flex justify-end">
                    <button type="submit" :disabled="form.members.length === 0"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600 disabled:opacity-50 disabled:cursor-not-allowed">
                        Create Group
                    </button>
                </div>
            </form>
        </div>

        <!-- Groups Display -->
        <div v-for="t in groupTypes" :key="t.value" class="mb-6">
            <div v-if="groups?.[t.value]" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ t.label }}s</h3>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    <div v-for="(group, name) in groups[t.value]" :key="name"
                        class="px-5 py-4 flex items-start justify-between">
                        <div>
                            <div class="flex items-center gap-2 mb-1">
                                <span class="font-mono text-sm font-medium text-gray-900 dark:text-gray-100">{{ name }}</span>
                                <span v-if="group.description" class="text-xs text-gray-500">{{ group.description }}</span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <span v-for="member in getMembers(group, t.value)" :key="member"
                                    class="inline-block px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-700 text-xs font-mono text-gray-700 dark:text-gray-300">
                                    {{ member }}
                                </span>
                            </div>
                        </div>
                        <button
                            @click="deleteGroup(t.value, name)"
                            class="text-red-500 hover:text-red-700 text-xs font-medium flex-shrink-0 ml-4"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="!groups || Object.keys(groups).length === 0" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 px-5 py-8 text-center text-sm text-gray-500">
            No firewall groups configured.
        </div>
    </div>
</template>
