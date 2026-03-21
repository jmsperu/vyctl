<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    routes4: Array,
    routes6: Array,
    error: String,
});

const activeTab = ref('ipv4');

const form = useForm({
    destination: '',
    next_hop: '',
    distance: '',
    description: '',
    family: 'ipv4',
});

function addRoute() {
    form.family = activeTab.value;
    form.post(route('routing.static.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function deleteRoute(prefix) {
    if (confirm(`Delete route ${prefix}?`)) {
        router.delete(route('routing.static.destroy', encodeURIComponent(prefix)), {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Static Routes</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add Route Form -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Add Static Route</h2>
            <form @submit.prevent="addRoute" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Destination Prefix</label>
                    <input
                        v-model="form.destination"
                        type="text"
                        placeholder="10.0.0.0/24"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                    <p v-if="form.errors.destination" class="text-xs text-red-600 mt-1">{{ form.errors.destination }}</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Next-Hop</label>
                    <input
                        v-model="form.next_hop"
                        type="text"
                        placeholder="192.168.1.1 or blackhole"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                    <p v-if="form.errors.next_hop" class="text-xs text-red-600 mt-1">{{ form.errors.next_hop }}</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Distance</label>
                    <input
                        v-model="form.distance"
                        type="number"
                        min="1"
                        max="255"
                        placeholder="1"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                    <input
                        v-model="form.description"
                        type="text"
                        placeholder="Optional"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>
                <div class="flex items-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        Add Route
                    </button>
                </div>
            </form>
        </div>

        <!-- Tabs -->
        <div class="flex gap-1 mb-4">
            <button
                @click="activeTab = 'ipv4'"
                class="px-4 py-2 text-sm font-medium rounded-lg transition-colors"
                :class="activeTab === 'ipv4' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
            >
                IPv4 Routes ({{ routes4.length }})
            </button>
            <button
                @click="activeTab = 'ipv6'"
                class="px-4 py-2 text-sm font-medium rounded-lg transition-colors"
                :class="activeTab === 'ipv6' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
            >
                IPv6 Routes ({{ routes6.length }})
            </button>
        </div>

        <!-- Routes Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Destination</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Next-Hop</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Distance</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Interface</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Description</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template v-if="activeTab === 'ipv4'">
                        <tr v-for="r in routes4" :key="r.destination" class="hover:bg-gray-50">
                            <td class="px-5 py-3 font-mono text-gray-900">{{ r.destination }}</td>
                            <td class="px-5 py-3 font-mono text-gray-600">{{ r.next_hop }}</td>
                            <td class="px-5 py-3 text-gray-600">{{ r.distance || '—' }}</td>
                            <td class="px-5 py-3 text-gray-600">{{ r.interface || '—' }}</td>
                            <td class="px-5 py-3 text-gray-600">{{ r.description || '—' }}</td>
                            <td class="px-5 py-3 text-right">
                                <button @click="deleteRoute(r.destination)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                            </td>
                        </tr>
                        <tr v-if="!routes4.length">
                            <td colspan="6" class="px-5 py-8 text-center text-gray-400">No IPv4 static routes configured.</td>
                        </tr>
                    </template>
                    <template v-else>
                        <tr v-for="r in routes6" :key="r.destination" class="hover:bg-gray-50">
                            <td class="px-5 py-3 font-mono text-gray-900">{{ r.destination }}</td>
                            <td class="px-5 py-3 font-mono text-gray-600">{{ r.next_hop }}</td>
                            <td class="px-5 py-3 text-gray-600">{{ r.distance || '—' }}</td>
                            <td class="px-5 py-3 text-gray-600">{{ r.interface || '—' }}</td>
                            <td class="px-5 py-3 text-gray-600">{{ r.description || '—' }}</td>
                            <td class="px-5 py-3 text-right">
                                <button @click="deleteRoute(r.destination)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                            </td>
                        </tr>
                        <tr v-if="!routes6.length">
                            <td colspan="6" class="px-5 py-8 text-center text-gray-400">No IPv6 static routes configured.</td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</template>
