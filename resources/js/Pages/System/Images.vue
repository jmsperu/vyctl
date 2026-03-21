<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    images: Array,
    error: String,
});

const urlForm = useForm({
    url: '',
});

function setDefault(imageName) {
    router.post(route('system.images.default'), { image: imageName }, {
        preserveScroll: true,
    });
}

function deleteImage(imageName) {
    if (confirm(`Delete image "${imageName}"? This cannot be undone.`)) {
        router.delete(route('system.images.delete', imageName), {
            preserveScroll: true,
        });
    }
}

function installFromUrl() {
    urlForm.post(route('system.images.add'), {
        preserveScroll: true,
        onSuccess: () => urlForm.reset(),
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">System Images</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 p-6 mb-6">
            <h3 class="font-medium text-red-800 dark:text-red-300">Error</h3>
            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ error }}</p>
        </div>

        <!-- Image List -->
        <div class="grid gap-4 mb-8">
            <div
                v-for="image in images"
                :key="image.name"
                class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5"
            >
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <!-- Chip/CPU icon -->
                        <div class="w-10 h-10 rounded-lg bg-gray-100 dark:bg-gray-700 flex items-center justify-center">
                            <svg class="w-5 h-5 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" />
                            </svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-gray-900 dark:text-gray-100 font-mono text-sm">{{ image.name }}</span>
                                <span
                                    v-if="image.active"
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 dark:bg-green-900/30 text-green-800 dark:text-green-300"
                                >
                                    Active
                                </span>
                                <span
                                    v-if="image.default"
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 dark:bg-blue-900/30 text-blue-800 dark:text-blue-300"
                                >
                                    Default Boot
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            v-if="!image.default"
                            @click="setDefault(image.name)"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-50 dark:bg-blue-900/20 text-blue-700 dark:text-blue-300 hover:bg-blue-100 dark:hover:bg-blue-900/40 transition-colors"
                        >
                            Set as Default
                        </button>
                        <button
                            v-if="!image.active"
                            @click="deleteImage(image.name)"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300 hover:bg-red-100 dark:hover:bg-red-900/40 transition-colors"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="!images.length && !error" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400 dark:text-gray-500">
                No system images found.
            </div>
        </div>

        <!-- Add Image from URL -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
            <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Add Image from URL</h2>
            <form @submit.prevent="installFromUrl" class="space-y-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Image URL</label>
                    <input
                        v-model="urlForm.url"
                        type="url"
                        placeholder="https://github.com/vyos/vyos-rolling-nightly-builds/releases/download/..."
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                    <p v-if="urlForm.errors.url" class="text-xs text-red-600 mt-1">{{ urlForm.errors.url }}</p>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">
                        This will download and install the image. It may take several minutes.
                    </p>
                </div>
                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="urlForm.processing || !urlForm.url"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        <span v-if="urlForm.processing">Installing...</span>
                        <span v-else>Install Image</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
