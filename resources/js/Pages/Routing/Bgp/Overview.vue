<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: Object,
    neighborCount: Number,
    establishedCount: Number,
    bgpSummary: String,
    error: String,
});

const form = useForm({
    system_as: props.config?.system_as || '',
    router_id: props.config?.router_id || '',
});

function updateGeneral() {
    form.put(route('routing.bgp.update'), {
        preserveScroll: true,
    });
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">BGP Overview</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Stats -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Local AS</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ config?.system_as || 'Not set' }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Total Neighbors</div>
                <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ neighborCount }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Established</div>
                <div class="mt-1 text-2xl font-semibold" :class="establishedCount > 0 ? 'text-green-600' : 'text-gray-900'">
                    {{ establishedCount }}
                </div>
            </div>
        </div>

        <!-- General Config -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">General Settings</h2>
            <form @submit.prevent="updateGeneral" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">System AS Number</label>
                    <input
                        v-model="form.system_as"
                        type="number"
                        min="1"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                    <p v-if="form.errors.system_as" class="text-xs text-red-600 mt-1">{{ form.errors.system_as }}</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Router ID</label>
                    <input
                        v-model="form.router_id"
                        type="text"
                        placeholder="e.g. 10.0.0.1"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                    <p v-if="form.errors.router_id" class="text-xs text-red-600 mt-1">{{ form.errors.router_id }}</p>
                </div>
                <div class="flex items-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        Update
                    </button>
                </div>
            </form>
        </div>

        <!-- Quick Links -->
        <div class="flex gap-3 mb-6">
            <Link
                :href="route('routing.bgp.neighbors')"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Manage Neighbors
            </Link>
            <Link
                :href="route('policy.route-maps')"
                class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors"
            >
                Route Maps
            </Link>
            <Link
                :href="route('policy.prefix-lists')"
                class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors"
            >
                Prefix Lists
            </Link>
        </div>

        <!-- BGP Summary Output -->
        <div v-if="bgpSummary" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">BGP Summary</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ bgpSummary }}</pre>
            </div>
        </div>
    </div>
</template>
