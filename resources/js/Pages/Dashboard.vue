<script setup>
import AppLayout from '../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    systemInfo: Object,
    interfaces: Object,
    error: String,
});

function parseInterfaces(data) {
    if (!data?.data) return [];
    const lines = data.data.split('\n').filter(l => l.trim());
    const interfaces = [];
    let current = null;

    for (const line of lines) {
        // Parse interface blocks from show interfaces output
        const ifMatch = line.match(/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(.*)/);
        if (ifMatch) {
            interfaces.push({
                name: ifMatch[1],
                ip: ifMatch[2],
                state: ifMatch[3],
                link: ifMatch[4],
                description: ifMatch[5] || '',
            });
        }
    }
    return interfaces;
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Dashboard</h1>
            <p class="text-sm text-gray-500 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Stats Grid -->
        <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Hostname</div>
                <div class="mt-1 text-lg font-semibold text-gray-900">
                    {{ systemInfo?.data?.['host-name'] || 'N/A' }}
                </div>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Domain</div>
                <div class="mt-1 text-lg font-semibold text-gray-900">
                    {{ systemInfo?.data?.['domain-name'] || 'N/A' }}
                </div>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Name Servers</div>
                <div class="mt-1 text-lg font-semibold text-gray-900">
                    {{ Array.isArray(systemInfo?.data?.['name-server']) ? systemInfo.data['name-server'].join(', ') : 'N/A' }}
                </div>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Time Zone</div>
                <div class="mt-1 text-lg font-semibold text-gray-900">
                    {{ systemInfo?.data?.['time-zone'] || 'N/A' }}
                </div>
            </div>
        </div>

        <!-- Interfaces -->
        <div v-if="interfaces" class="bg-white rounded-xl border border-gray-200">
            <div class="px-5 py-4 border-b border-gray-200">
                <h2 class="font-semibold text-gray-900">Interfaces</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ interfaces?.data || 'No interface data' }}</pre>
            </div>
        </div>

        <!-- Raw System Config -->
        <div v-if="systemInfo?.data" class="mt-4 bg-white rounded-xl border border-gray-200">
            <div class="px-5 py-4 border-b border-gray-200">
                <h2 class="font-semibold text-gray-900">System Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(systemInfo.data, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
