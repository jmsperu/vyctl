<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    nodes: Array,
});

function deleteNode(node) {
    if (confirm(`Delete node "${node.name}"?`)) {
        router.delete(route('nodes.destroy', node.id));
    }
}

function setDefault(node) {
    router.post(route('nodes.default', node.id));
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Nodes</h1>
                <p class="text-sm text-gray-500 mt-1">Manage your VyOS devices</p>
            </div>
            <Link
                :href="route('nodes.create')"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Node
            </Link>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Host</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Port</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Version</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Last Seen</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="node in nodes" :key="node.id" class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-gray-900">{{ node.name }}</span>
                                <span v-if="node.is_default" class="text-[10px] bg-primary-100 text-primary-700 px-1.5 py-0.5 rounded font-medium">Default</span>
                            </div>
                        </td>
                        <td class="px-5 py-3 text-gray-600 font-mono">{{ node.host }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ node.port }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ node.version || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ node.last_seen_at || '—' }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <button
                                    v-if="!node.is_default"
                                    @click="setDefault(node)"
                                    class="text-xs text-gray-500 hover:text-primary-600"
                                >
                                    Set Default
                                </button>
                                <Link
                                    :href="route('nodes.edit', node.id)"
                                    class="text-xs text-primary-600 hover:text-primary-800"
                                >
                                    Edit
                                </Link>
                                <button
                                    @click="deleteNode(node)"
                                    class="text-xs text-red-600 hover:text-red-800"
                                >
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!nodes.length">
                        <td colspan="6" class="px-5 py-8 text-center text-gray-400">
                            No nodes configured. <Link :href="route('nodes.create')" class="text-primary-600 hover:underline">Add one</Link>.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
