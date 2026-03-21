<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    neighbors: Array,
    routeMaps: Array,
    prefixLists: Array,
    error: String,
});

const showForm = ref(false);
const editingNeighbor = ref(null);

const form = useForm({
    ip: '',
    remote_as: '',
    description: '',
    update_source: '',
    password: '',
    address_families: ['ipv4-unicast'],
    route_map_in: '',
    route_map_out: '',
});

const addressFamilyOptions = [
    'ipv4-unicast',
    'ipv4-multicast',
    'ipv6-unicast',
    'ipv6-multicast',
];

function openAdd() {
    editingNeighbor.value = null;
    form.reset();
    form.address_families = ['ipv4-unicast'];
    showForm.value = true;
}

function openEdit(neighbor) {
    editingNeighbor.value = neighbor.ip;
    form.ip = neighbor.ip;
    form.remote_as = neighbor.remote_as;
    form.description = neighbor.description;
    form.update_source = neighbor.update_source;
    form.password = neighbor.password;
    form.address_families = Object.keys(neighbor.address_family || {});
    form.route_map_in = neighbor.route_map?.in || '';
    form.route_map_out = neighbor.route_map?.out || '';
    showForm.value = true;
}

function submit() {
    if (editingNeighbor.value) {
        form.put(route('routing.bgp.neighbors.update', editingNeighbor.value), {
            preserveScroll: true,
            onSuccess: () => {
                showForm.value = false;
                form.reset();
            },
        });
    } else {
        form.post(route('routing.bgp.neighbors.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showForm.value = false;
                form.reset();
            },
        });
    }
}

function deleteNeighbor(ip) {
    if (confirm(`Delete BGP neighbor ${ip}?`)) {
        router.delete(route('routing.bgp.neighbors.destroy', ip), {
            preserveScroll: true,
        });
    }
}

function statusColor(status) {
    switch (status) {
        case 'Established': return 'bg-green-100 text-green-800';
        case 'Idle':
        case 'Active': return 'bg-red-100 text-red-800';
        case 'Connect':
        case 'OpenSent':
        case 'OpenConfirm': return 'bg-yellow-100 text-yellow-800';
        default: return 'bg-gray-100 text-gray-800';
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">BGP Neighbors</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Neighbor
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ editingNeighbor ? `Edit ${editingNeighbor}` : 'Add Neighbor' }}</h2>
                <button @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm">Cancel</button>
            </div>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Neighbor IP</label>
                        <input
                            v-model="form.ip"
                            type="text"
                            :disabled="!!editingNeighbor"
                            placeholder="10.0.0.1"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 disabled:bg-gray-50"
                        />
                        <p v-if="form.errors.ip" class="text-xs text-red-600 mt-1">{{ form.errors.ip }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Remote AS</label>
                        <input
                            v-model="form.remote_as"
                            type="number"
                            min="1"
                            placeholder="65000"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                        <p v-if="form.errors.remote_as" class="text-xs text-red-600 mt-1">{{ form.errors.remote_as }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                        <input
                            v-model="form.description"
                            type="text"
                            placeholder="Upstream provider"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Update Source</label>
                        <input
                            v-model="form.update_source"
                            type="text"
                            placeholder="lo or IP address"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Password</label>
                        <input
                            v-model="form.password"
                            type="password"
                            placeholder="MD5 password"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Address Families</label>
                        <div class="flex flex-wrap gap-2 mt-1">
                            <label v-for="af in addressFamilyOptions" :key="af" class="flex items-center gap-1 text-xs">
                                <input
                                    type="checkbox"
                                    :value="af"
                                    v-model="form.address_families"
                                    class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                />
                                {{ af }}
                            </label>
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Route-Map In</label>
                        <select
                            v-model="form.route_map_in"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="">None</option>
                            <option v-for="rm in routeMaps" :key="rm" :value="rm">{{ rm }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Route-Map Out</label>
                        <select
                            v-model="form.route_map_out"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="">None</option>
                            <option v-for="rm in routeMaps" :key="rm" :value="rm">{{ rm }}</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        {{ editingNeighbor ? 'Update Neighbor' : 'Add Neighbor' }}
                    </button>
                </div>
            </form>
        </div>

        <!-- Neighbors Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Neighbor IP</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Remote AS</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Status</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Uptime</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Prefixes</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Description</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="n in neighbors" :key="n.ip" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-mono text-gray-900">{{ n.ip }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ n.remote_as }}</td>
                        <td class="px-5 py-3">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="statusColor(n.status)"
                            >
                                {{ n.status }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ n.uptime || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ n.prefixes_received }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ n.description || '—' }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <button @click="openEdit(n)" class="text-xs text-primary-600 hover:text-primary-800">Edit</button>
                                <button @click="deleteNeighbor(n.ip)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!neighbors.length">
                        <td colspan="7" class="px-5 py-8 text-center text-gray-400">No BGP neighbors configured.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
