<script setup>
import { useForm, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({ node: Object });

const form = useForm({
    name: props.node.name,
    host: props.node.host,
    port: props.node.port,
    api_key: '',
    verify_ssl: props.node.verify_ssl,
});

function submit() {
    form.put(route('nodes.update', props.node.id));
}
</script>

<template>
    <div class="max-w-xl">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Edit Node</h1>
        </div>

        <form @submit.prevent="submit" class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                <input v-model="form.name" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
            </div>

            <div class="grid grid-cols-3 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Host / IP</label>
                    <input v-model="form.host" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Port</label>
                    <input v-model.number="form.port" type="number" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">API Key</label>
                <input v-model="form.api_key" type="password" placeholder="Leave blank to keep current" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none font-mono" />
            </div>

            <div class="flex items-center">
                <input v-model="form.verify_ssl" type="checkbox" id="verify_ssl" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                <label for="verify_ssl" class="ml-2 text-sm text-gray-600">Verify SSL certificate</label>
            </div>

            <div class="flex items-center justify-between pt-2">
                <Link :href="route('nodes.index')" class="text-sm text-gray-500 hover:text-gray-700">Cancel</Link>
                <button type="submit" :disabled="form.processing" class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</template>
