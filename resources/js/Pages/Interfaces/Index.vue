<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    interfaces: Array,
    error: String,
});

function statusColor(state) {
    if (!state) return 'bg-gray-100 text-gray-600';
    const parts = state.split('/');
    const admin = parts[0] || '';
    const link = parts[1] || '';

    if (admin === 'u' && link === 'u') return 'bg-green-100 text-green-700';
    if (admin === 'A' || admin === 'D' || link === 'D') return 'bg-red-100 text-red-700';
    return 'bg-yellow-100 text-yellow-700';
}

function statusLabel(state) {
    if (!state) return 'Unknown';
    const parts = state.split('/');
    const admin = parts[0] || '';
    const link = parts[1] || '';

    if (admin === 'u' && link === 'u') return 'Up/Up';
    if (admin === 'A') return 'Admin Down';
    if (admin === 'D' || link === 'D') return 'Down';
    return state;
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Interfaces</h1>
            <p class="text-sm text-gray-500 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Interfaces Table -->
        <div v-else class="bg-white rounded-xl border border-gray-200">
            <div class="px-5 py-4 border-b border-gray-200">
                <h2 class="font-semibold text-gray-900">All Interfaces</h2>
                <p class="text-xs text-gray-500 mt-0.5">{{ interfaces.length }} interface{{ interfaces.length !== 1 ? 's' : '' }} found</p>
            </div>

            <div v-if="interfaces.length === 0" class="p-8 text-center text-sm text-gray-500">
                No interfaces found.
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 text-left">
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wide">Name</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wide">IP Address</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wide">State</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wide">MTU</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wide">Description</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <tr
                            v-for="iface in interfaces"
                            :key="iface.name"
                            class="hover:bg-gray-50 transition-colors"
                        >
                            <td class="px-5 py-3">
                                <div class="font-medium text-gray-900 font-mono">{{ iface.name }}</div>
                                <div class="text-xs text-gray-400">{{ iface.type }}</div>
                            </td>
                            <td class="px-5 py-3 font-mono text-gray-700">
                                {{ iface.ip || '-' }}
                            </td>
                            <td class="px-5 py-3">
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                    :class="statusColor(iface.state)"
                                >
                                    {{ statusLabel(iface.state) }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-gray-700">
                                {{ iface.mtu || '-' }}
                            </td>
                            <td class="px-5 py-3 text-gray-500 max-w-xs truncate">
                                {{ iface.description || '-' }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                <Link
                                    :href="route('interfaces.show', { type: iface.type, name: iface.name })"
                                    class="text-primary-600 hover:text-primary-800 text-sm font-medium"
                                >
                                    Edit
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
