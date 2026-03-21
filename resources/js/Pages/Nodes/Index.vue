<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    nodes: Array,
    canAddNodes: { type: Boolean, default: true },
    maxNodes: { type: Number, default: 2 },
    ownedCount: { type: Number, default: null },
    isAdmin: { type: Boolean, default: false },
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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Nodes</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage your VyOS devices
                    <span v-if="ownedCount !== null" class="ml-2 text-xs text-gray-400">({{ ownedCount }}/{{ maxNodes }} routers)</span>
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a :href="route('export.node-inventory')" class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                    Export CSV
                </a>
                <Link
                    v-if="canAddNodes"
                    :href="route('nodes.create')"
                    class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
                >
                    Add Router
                </Link>
                <span v-else class="px-4 py-2 text-sm text-gray-400 bg-gray-100 dark:bg-gray-700 rounded-lg">
                    Node limit reached
                </span>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Location</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Host</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Port</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Version</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Last Seen</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="node in nodes" :key="node.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-gray-900 dark:text-gray-100">{{ node.name }}</span>
                                <span v-if="node.is_default" class="text-[10px] bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300 px-1.5 py-0.5 rounded font-medium">Default</span>
                                <span v-if="node.is_demo" class="text-[10px] bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300 px-1.5 py-0.5 rounded font-medium">Demo</span>
                            </div>
                        </td>
                        <td class="px-5 py-3">
                            <div class="text-gray-600 dark:text-gray-300">{{ node.location || '—' }}</div>
                            <div v-if="node.contact_name" class="text-xs text-gray-400 mt-0.5">{{ node.contact_name }}</div>
                        </td>
                        <td class="px-5 py-3 text-gray-600 font-mono">{{ node.is_demo ? 'demo' : node.host }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ node.is_demo ? '—' : node.port }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ node.version || '—' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ node.last_seen_at || '—' }}</td>
                        <td class="px-5 py-3 text-right">
                            <div v-if="!node.is_demo" class="flex items-center justify-end gap-2">
                                <button
                                    v-if="isAdmin && !node.is_default"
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
                            <span v-else class="text-xs text-gray-400">Read-only</span>
                        </td>
                    </tr>
                    <tr v-if="!nodes.length">
                        <td colspan="7" class="px-5 py-8 text-center text-gray-400">
                            No nodes configured. <Link v-if="canAddNodes" :href="route('nodes.create')" class="text-primary-600 hover:underline">Add your first router</Link>.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Help text for new users -->
        <div v-if="!isAdmin && nodes.length === 0" class="mt-6 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg p-4">
            <h3 class="text-sm font-medium text-blue-800 dark:text-blue-200">Connect your VyOS router</h3>
            <p class="text-xs text-blue-600 dark:text-blue-300 mt-1">
                To add your own router, you'll need the VyOS API enabled. On your VyOS device, run:
            </p>
            <pre class="mt-2 text-xs font-mono bg-blue-100 dark:bg-blue-900/40 rounded p-2 text-blue-800 dark:text-blue-200 overflow-x-auto">set service https api keys id mykey key 'YOUR-API-KEY'
set service https api
commit
save</pre>
            <p class="text-xs text-blue-600 dark:text-blue-300 mt-2">
                Then click <strong>Add Router</strong> and enter your router's IP, port (443), and API key.
            </p>
        </div>
    </div>
</template>
