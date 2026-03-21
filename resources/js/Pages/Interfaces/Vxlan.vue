<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    vxlans: Array,
    error: String,
});

const showForm = ref(false);
const editing = ref(false);

const form = useForm({
    name: '',
    vni: '',
    address: '',
    remote: [],
    source_address: '',
    source_interface: '',
    group: '',
    port: '4789',
    mtu: '',
    description: '',
    disabled: false,
});

const newRemote = ref('');

function openAdd() {
    editing.value = false;
    form.reset();
    form.port = '4789';
    form.remote = [];
    showForm.value = true;
}

function openEdit(vx) {
    editing.value = true;
    form.name = vx.name;
    form.vni = vx.vni || '';
    form.address = vx.address || '';
    form.remote = [...(vx.remote || [])];
    form.source_address = vx.source_address || '';
    form.source_interface = vx.source_interface || '';
    form.group = vx.group || '';
    form.port = vx.port || '4789';
    form.mtu = vx.mtu || '';
    form.description = vx.description || '';
    form.disabled = vx.disabled || false;
    showForm.value = true;
}

function addRemotePeer() {
    if (newRemote.value.trim()) {
        form.remote.push(newRemote.value.trim());
        newRemote.value = '';
    }
}

function removeRemotePeer(index) {
    form.remote.splice(index, 1);
}

function submit() {
    if (editing.value) {
        form.put(route('interfaces.vxlan.update', form.name), {
            preserveScroll: true,
            onSuccess: () => { showForm.value = false; form.reset(); },
        });
    } else {
        form.post(route('interfaces.vxlan.store'), {
            preserveScroll: true,
            onSuccess: () => { showForm.value = false; form.reset(); },
        });
    }
}

function deleteVxlan(name) {
    if (confirm(`Delete VXLAN "${name}"?`)) {
        router.delete(route('interfaces.vxlan.destroy', name), { preserveScroll: true });
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">VXLAN Interfaces</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add VXLAN
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ editing ? `Edit: ${form.name}` : 'New VXLAN' }}</h2>
                <button @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm">Cancel</button>
            </div>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="vxlan0"
                            :disabled="editing"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 disabled:bg-gray-100"
                        />
                        <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">VNI</label>
                        <input v-model="form.vni" type="number" min="1" max="16777215" placeholder="100" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        <p v-if="form.errors.vni" class="text-xs text-red-600 mt-1">{{ form.errors.vni }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Address (CIDR)</label>
                        <input v-model="form.address" type="text" placeholder="10.0.0.1/24" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Source Address</label>
                        <input v-model="form.source_address" type="text" placeholder="192.168.1.1" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Source Interface</label>
                        <input v-model="form.source_interface" type="text" placeholder="eth0" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Multicast Group</label>
                        <input v-model="form.group" type="text" placeholder="239.1.1.1" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Port</label>
                        <input v-model="form.port" type="number" min="1" max="65535" placeholder="4789" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">MTU</label>
                        <input v-model="form.mtu" type="number" min="68" max="16000" placeholder="1500" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div class="flex items-end">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="form.disabled" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Disable interface
                        </label>
                    </div>
                </div>

                <!-- Remote Peers -->
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Remote Peers</label>
                    <div class="flex gap-2 mb-2">
                        <input
                            v-model="newRemote"
                            type="text"
                            placeholder="10.0.0.2"
                            @keydown.enter.prevent="addRemotePeer"
                            class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                        <button type="button" @click="addRemotePeer" class="px-3 py-2 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg">Add</button>
                    </div>
                    <div v-if="form.remote.length" class="flex flex-wrap gap-2">
                        <span v-for="(peer, i) in form.remote" :key="i" class="inline-flex items-center gap-1 px-2 py-1 bg-gray-100 rounded-lg text-sm font-mono">
                            {{ peer }}
                            <button type="button" @click="removeRemotePeer(i)" class="text-gray-400 hover:text-red-600">&times;</button>
                        </span>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                    <input v-model="form.description" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        {{ editing ? 'Update VXLAN' : 'Create VXLAN' }}
                    </button>
                </div>
            </form>
        </div>

        <!-- VXLAN List Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-100 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">VNI</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Remote Peers</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Source</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Port</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Status</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500 text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                    <tr v-for="vx in vxlans" :key="vx.name" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ vx.name }}</td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ vx.vni || '---' }}</td>
                        <td class="px-5 py-3">
                            <div class="flex flex-wrap gap-1">
                                <span v-for="peer in vx.remote" :key="peer" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-mono bg-gray-100 text-gray-700">{{ peer }}</span>
                                <span v-if="!vx.remote.length" class="text-gray-400">---</span>
                            </div>
                        </td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ vx.source_address || vx.source_interface || '---' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ vx.port }}</td>
                        <td class="px-5 py-3">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="vx.disabled ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800'"
                            >
                                {{ vx.disabled ? 'Disabled' : 'Enabled' }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <button @click="openEdit(vx)" class="text-xs text-primary-600 hover:text-primary-800 mr-3">Edit</button>
                            <button @click="deleteVxlan(vx.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="!vxlans.length" class="p-8 text-center text-gray-400">
                No VXLAN interfaces configured.
            </div>
        </div>
    </div>
</template>
