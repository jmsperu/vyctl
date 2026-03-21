<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: String,
    error: String,
});

const configText = ref(props.config || '');
const editing = ref(false);

function loadConfig() {
    if (confirm('Load this configuration? This will replace the current running config. You will still need to commit and save.')) {
        router.post(route('config.editor.update'), {
            config: configText.value,
        });
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Configuration Editor</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <div class="flex gap-2">
                <button
                    @click="editing = !editing"
                    class="px-4 py-2 text-sm font-medium rounded-lg"
                    :class="editing ? 'bg-gray-200 text-gray-700' : 'bg-primary-600 text-white hover:bg-primary-700'"
                >
                    {{ editing ? 'Cancel' : 'Edit' }}
                </button>
                <button
                    v-if="editing"
                    @click="loadConfig"
                    class="px-4 py-2 bg-orange-600 text-white text-sm font-medium rounded-lg hover:bg-orange-700"
                >
                    Load Config
                </button>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Warning -->
        <div v-if="editing" class="mb-4 px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
            <strong>Warning:</strong> Direct configuration editing is an advanced operation. Incorrect configuration may lock you out of the device.
            Loading this config will replace the current running configuration. You will still need to commit and save.
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Full Configuration</h2>
                <span class="text-xs text-gray-400">{{ configText.split('\n').length }} lines</span>
            </div>
            <div class="p-0">
                <textarea
                    v-if="editing"
                    v-model="configText"
                    class="w-full h-[calc(100vh-300px)] p-5 font-mono text-xs text-gray-800 dark:text-gray-200 bg-gray-50 dark:bg-gray-900 border-0 resize-none focus:ring-0 focus:outline-none"
                    spellcheck="false"
                ></textarea>
                <pre
                    v-else
                    class="w-full h-[calc(100vh-300px)] p-5 font-mono text-xs text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-900 overflow-auto whitespace-pre-wrap"
                >{{ configText || 'No configuration loaded.' }}</pre>
            </div>
        </div>
    </div>
</template>
