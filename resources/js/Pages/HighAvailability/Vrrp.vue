<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    vrrpConfig: Object,
    vrrpStatus: String,
    error: String,
});

const showForm = ref(false);
const editingGroup = ref(null);

const groups = computed(() => {
    if (!props.vrrpConfig?.group) return [];
    return Object.entries(props.vrrpConfig.group).map(([name, config]) => ({
        name,
        interface: config.interface || '',
        vrid: config.vrid || '',
        virtual_addresses: config['virtual-address']
            ? (Array.isArray(config['virtual-address']) ? config['virtual-address'] : Object.keys(config['virtual-address']))
            : [],
        priority: config.priority || '100',
        preempt: !config['no-preempt'],
        preempt_delay: config['preempt-delay'] || '',
    }));
});

const form = ref({
    name: '',
    interface: '',
    vrid: '',
    virtual_addresses: [''],
    priority: '100',
    preempt: true,
    preempt_delay: '',
});

function openAddForm() {
    form.value = { name: '', interface: '', vrid: '', virtual_addresses: [''], priority: '100', preempt: true, preempt_delay: '' };
    editingGroup.value = null;
    showForm.value = true;
}

function openEditForm(group) {
    form.value = {
        name: group.name,
        interface: group.interface,
        vrid: group.vrid,
        virtual_addresses: group.virtual_addresses.length ? [...group.virtual_addresses] : [''],
        priority: group.priority,
        preempt: group.preempt,
        preempt_delay: group.preempt_delay,
    };
    editingGroup.value = group.name;
    showForm.value = true;
}

function addVirtualAddress() {
    form.value.virtual_addresses.push('');
}

function removeVirtualAddress(idx) {
    form.value.virtual_addresses.splice(idx, 1);
}

function saveGroup() {
    const data = {
        interface: form.value.interface,
        vrid: parseInt(form.value.vrid),
        virtual_addresses: form.value.virtual_addresses.filter(v => v),
        priority: parseInt(form.value.priority) || null,
        preempt: form.value.preempt,
        preempt_delay: form.value.preempt_delay ? parseInt(form.value.preempt_delay) : null,
    };

    if (editingGroup.value) {
        router.put(route('ha.vrrp.update', editingGroup.value), data);
    } else {
        data.name = form.value.name;
        router.post(route('ha.vrrp.store'), data);
    }
    showForm.value = false;
}

function deleteGroup(name) {
    if (confirm(`Delete VRRP group "${name}"?`)) {
        router.delete(route('ha.vrrp.destroy', name));
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">VRRP (High Availability)</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAddForm"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700"
            >
                Add VRRP Group
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Groups Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden mb-4">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Group</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Interface</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">VRID</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Virtual Addresses</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Priority</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Preempt</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="group in groups" :key="group.name" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ group.name }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400 font-mono text-xs">{{ group.interface }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ group.vrid }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400 font-mono text-xs">{{ group.virtual_addresses.join(', ') }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ group.priority }}</td>
                        <td class="px-5 py-3">
                            <span :class="group.preempt ? 'text-green-600' : 'text-gray-400'" class="text-xs font-medium">
                                {{ group.preempt ? 'Yes' : 'No' }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <button @click="openEditForm(group)" class="text-xs text-primary-600 hover:text-primary-800">Edit</button>
                                <button @click="deleteGroup(group.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!groups.length">
                        <td colspan="7" class="px-5 py-8 text-center text-gray-400">
                            No VRRP groups configured.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Add/Edit Form Modal -->
        <div v-if="showForm" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-lg mx-4 p-6">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">
                    {{ editingGroup ? 'Edit VRRP Group' : 'Add VRRP Group' }}
                </h3>

                <div class="space-y-4">
                    <div v-if="!editingGroup">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group Name</label>
                        <input v-model="form.name" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="VRRP-GROUP-1" />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Interface</label>
                            <input v-model="form.interface" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="eth0" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">VRID</label>
                            <input v-model="form.vrid" type="number" min="1" max="255" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="10" />
                        </div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-sm font-medium text-gray-700">Virtual Addresses</label>
                            <button @click="addVirtualAddress" class="text-xs text-primary-600">+ Add</button>
                        </div>
                        <div v-for="(addr, idx) in form.virtual_addresses" :key="idx" class="flex gap-2 mb-2">
                            <input v-model="form.virtual_addresses[idx]" class="flex-1 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg px-3 py-2 text-sm font-mono" placeholder="10.0.0.1/24" />
                            <button v-if="form.virtual_addresses.length > 1" @click="removeVirtualAddress(idx)" class="text-red-500 text-xs">X</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Priority</label>
                            <input v-model="form.priority" type="number" min="1" max="255" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="100" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Preempt Delay</label>
                            <input v-model="form.preempt_delay" type="number" min="0" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="0" />
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <button
                            @click="form.preempt = !form.preempt"
                            class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors"
                            :class="form.preempt ? 'bg-green-500' : 'bg-gray-300'"
                        >
                            <span
                                class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                                :class="form.preempt ? 'translate-x-6' : 'translate-x-1'"
                            ></span>
                        </button>
                        <span class="text-sm text-gray-700 dark:text-gray-300">Preempt</span>
                    </div>
                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <button @click="showForm = false" class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200">Cancel</button>
                    <button @click="saveGroup" class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700">
                        {{ editingGroup ? 'Update' : 'Create' }} Group
                    </button>
                </div>
            </div>
        </div>

        <!-- VRRP Status -->
        <div v-if="vrrpStatus" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">VRRP Status</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 dark:text-gray-300 font-mono whitespace-pre-wrap overflow-x-auto">{{ vrrpStatus }}</pre>
            </div>
        </div>
    </div>
</template>
