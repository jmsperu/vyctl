<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import SystemHealthWidget from '../Components/Dashboard/SystemHealthWidget.vue';
import InterfaceStatusWidget from '../Components/Dashboard/InterfaceStatusWidget.vue';
import BgpStatusWidget from '../Components/Dashboard/BgpStatusWidget.vue';
import ActiveConnectionsWidget from '../Components/Dashboard/ActiveConnectionsWidget.vue';
import UptimeVersionWidget from '../Components/Dashboard/UptimeVersionWidget.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
});
</script>

<template>
    <div>
        <!-- Page header -->
        <div class="mb-6 flex items-start justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Overview Dashboard</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    {{ node?.name }} &mdash; {{ node?.host }}
                </p>
            </div>
            <Link
                :href="route('dashboard')"
                class="inline-flex items-center gap-2 px-3 py-2 text-sm font-medium text-gray-600 dark:text-gray-400 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25a2.25 2.25 0 0 1-2.25-2.25v-2.25Z" />
                </svg>
                Classic Dashboard
            </Link>
        </div>

        <!-- Widget grid -->
        <div class="space-y-6">
            <!-- Row 1: Uptime & Version + System Health -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <UptimeVersionWidget
                    :node-name="node?.name"
                    :node-host="node?.host"
                />
                <SystemHealthWidget :node-id="node?.id" />
            </div>

            <!-- Row 2: Interface Status (full width) -->
            <InterfaceStatusWidget />

            <!-- Row 3: BGP Status (full width) -->
            <BgpStatusWidget />

            <!-- Row 4: Active Connections (full width) -->
            <ActiveConnectionsWidget />
        </div>
    </div>
</template>
