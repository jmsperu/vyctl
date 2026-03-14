<script setup>
import { useForm, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const form = useForm({
    name: '',
    host: '',
    port: 443,
    api_key: '',
    verify_ssl: false,
});

function submit() {
    form.post(route('nodes.store'));
}
</script>

<template>
    <div class="max-w-xl">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Add Node</h1>
            <p class="text-sm text-gray-500 mt-1">Connect to a VyOS device via its HTTP API</p>
        </div>

        <form @submit.prevent="submit" class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                <input
                    v-model="form.name"
                    type="text"
                    placeholder="e.g. Karen VyOS"
                    required
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                />
                <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p>
            </div>

            <div class="grid grid-cols-3 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Host / IP</label>
                    <input
                        v-model="form.host"
                        type="text"
                        placeholder="192.168.1.1"
                        required
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                    />
                    <p v-if="form.errors.host" class="mt-1 text-sm text-red-600">{{ form.errors.host }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Port</label>
                    <input
                        v-model.number="form.port"
                        type="number"
                        min="1"
                        max="65535"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                    />
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">API Key</label>
                <input
                    v-model="form.api_key"
                    type="password"
                    required
                    placeholder="VyOS API key from 'set service https api keys ...'"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none font-mono"
                />
                <p v-if="form.errors.api_key" class="mt-1 text-sm text-red-600">{{ form.errors.api_key }}</p>
                <p class="mt-1 text-xs text-gray-400">
                    Configure on VyOS: set service https api keys id mykey key YOUR_KEY
                </p>
            </div>

            <div class="flex items-center">
                <input
                    v-model="form.verify_ssl"
                    type="checkbox"
                    id="verify_ssl"
                    class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                />
                <label for="verify_ssl" class="ml-2 text-sm text-gray-600">Verify SSL certificate</label>
            </div>

            <div class="flex items-center justify-between pt-2">
                <Link :href="route('dashboard')" class="text-sm text-gray-500 hover:text-gray-700">Cancel</Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"
                >
                    <span v-if="form.processing">Testing connection...</span>
                    <span v-else>Add Node</span>
                </button>
            </div>
        </form>
    </div>
</template>
