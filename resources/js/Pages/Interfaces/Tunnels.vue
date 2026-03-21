<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    tunnels: Array,
    error: String,
});

const showForm = ref(false);
const editing = ref(false);

const form = useForm({
    name: '',
    encapsulation: 'gre',
    source_address: '',
    remote: '',
    address: '',
    mtu: '',
    ttl: '',
    key: '',
    multicast: '',
    description: '',
    disabled: false,
});

function openAdd() {
    editing.value = false;
    form.reset();
    form.encapsulation = 'gre';
    showForm.value = true;
}

function openEdit(tun) {
    editing.value = true;
    form.name = tun.name;
    form.encapsulation = tun.encapsulation || 'gre';
    form.source_address = tun.source_address || '';
    form.remote = tun.remote || '';
    form.address = tun.address || '';
    form.mtu = tun.mtu || '';
    form.ttl = tun.ttl || '';
    form.key = tun.key || '';
    form.multicast = tun.multicast || '';
    form.description = tun.description || '';
    form.disabled = tun.disabled || false;
    showForm.value = true;
}

function submit() {
    if (editing.value) {
        form.put(route('interfaces.tunnels.update', form.name), {
            preserveScroll: true,
            onSuccess: () => { showForm.value = false; form.reset(); },
        });
    } else {
        form.post(route('interfaces.tunnels.store'), {
            preserveScroll: true,
            onSuccess: () => { showForm.value = false; form.reset(); },
        });
    }
}

function deleteTunnel(name) {
    if (confirm(`Delete tunnel "${name}"?`)) {
        router.delete(route('interfaces.tunnels.destroy', name), { preserveScroll: true });
    }
}

const encapsulations = ['gre', 'gre-bridge', 'ipip', 'ipip6', 'ip6ip6', 'ip6gre', 'sit'];
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Tunnel Interfaces</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Tunnel
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ editing ? `Edit: ${form.name}` : 'New Tunnel' }}</h2>
                <button @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm">Cancel</button>
            </div>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="tun0"
                            :disabled="editing"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 disabled:bg-gray-100"
                        />
                        <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Encapsulation</label>
                        <select v-model="form.encapsulation" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                            <option v-for="enc in encapsulations" :key="enc" :value="enc">{{ enc }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Address (CIDR)</label>
                        <input v-model="form.address" type="text" placeholder="10.0.0.1/30" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Source Address</label>
                        <input v-model="form.source_address" type="text" placeholder="192.168.1.1" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Remote Address</label>
                        <input v-model="form.remote" type="text" placeholder="192.168.2.1" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">MTU</label>
                        <input v-model="form.mtu" type="number" min="68" max="16000" placeholder="1476" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">TTL</label>
                        <input v-model="form.ttl" type="number" min="0" max="255" placeholder="255" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Key (GRE only)</label>
                        <input v-model="form.key" type="number" placeholder="0" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Multicast</label>
                        <select v-model="form.multicast" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                            <option value="">--</option>
                            <option value="enable">Enable</option>
                            <option value="disable">Disable</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="form.disabled" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Disable interface
                        </label>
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
                        {{ editing ? 'Update Tunnel' : 'Create Tunnel' }}
                    </button>
                </div>
            </form>
        </div>

        <!-- Tunnel List Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-100 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Encapsulation</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Source</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Remote</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Address</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">MTU</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Status</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500 text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                    <tr v-for="tun in tunnels" :key="tun.name" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ tun.name }}</td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                {{ tun.encapsulation }}
                            </span>
                        </td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ tun.source_address || '---' }}</td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ tun.remote || '---' }}</td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ tun.address || '---' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ tun.mtu || '---' }}</td>
                        <td class="px-5 py-3">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="tun.disabled ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800'"
                            >
                                {{ tun.disabled ? 'Disabled' : 'Enabled' }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <button @click="openEdit(tun)" class="text-xs text-primary-600 hover:text-primary-800 mr-3">Edit</button>
                            <button @click="deleteTunnel(tun.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="!tunnels.length" class="p-8 text-center text-gray-400">
                No tunnel interfaces configured.
            </div>
        </div>
    </div>
</template>
