<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    addressSources: Array,
    statusEntries: Array,
    error: String,
});

const form = useForm({
    address_sources: props.addressSources?.length
        ? props.addressSources.map(s => ({
            name: s.name,
            web_url: s.web_url || '',
            services: s.services?.length
                ? s.services.map(svc => ({ ...svc }))
                : [],
        }))
        : [],
});

const protocols = [
    'dyndns2', 'noip', 'cloudflare', 'afraid', 'namecheap',
    'zoneedit', 'duckdns', 'google', 'he', 'freedns',
    'dynu', 'ovh', 'sitelutions', 'dnsmadeeasy',
];

function addSource() {
    form.address_sources.push({
        name: '',
        web_url: '',
        services: [],
    });
}

function removeSource(index) {
    form.address_sources.splice(index, 1);
}

function addService(sourceIndex) {
    form.address_sources[sourceIndex].services.push({
        name: '',
        host_name: '',
        login: '',
        password: '',
        protocol: '',
        server: '',
        zone: '',
    });
}

function removeService(sourceIndex, serviceIndex) {
    form.address_sources[sourceIndex].services.splice(serviceIndex, 1);
}

function submit() {
    form.put(route('services.ddns.update'), {
        preserveScroll: true,
    });
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Dynamic DNS</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- DDNS Status -->
        <div v-if="statusEntries.length" class="mb-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">DDNS Update Status</h2>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Interface</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Service</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Hostname</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">IP</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Status</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Last Update</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="(entry, i) in statusEntries" :key="i" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 text-gray-900">{{ entry.interface }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ entry.service }}</td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ entry.hostname }}</td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ entry.ip }}</td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="entry.status === 'good' || entry.status === 'nochg'
                                    ? 'bg-green-100 text-green-800'
                                    : 'bg-yellow-100 text-yellow-800'">
                                {{ entry.status }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-gray-600 text-xs">{{ entry.last_update }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- Address Sources -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Address Sources</h2>
                    <button type="button" @click="addSource" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Source</button>
                </div>

                <div v-for="(source, si) in form.address_sources" :key="si" class="mb-5 p-4 rounded-lg border border-gray-100 bg-gray-50">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-gray-700">Source {{ si + 1 }}</span>
                        <button type="button" @click="removeSource(si)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Address Source *</label>
                            <input v-model="source.name" type="text" placeholder="eth0 or web"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            <p class="text-xs text-gray-400 mt-1">Interface name (e.g. eth0) or "web"</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Web Options URL</label>
                            <input v-model="source.web_url" type="text" placeholder="https://api.ipify.org"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            <p class="text-xs text-gray-400 mt-1">Only for "web" address source</p>
                        </div>
                    </div>

                    <!-- Services within this source -->
                    <div class="ml-2 border-l-2 border-gray-200 pl-4">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Services</span>
                            <button type="button" @click="addService(si)" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Service</button>
                        </div>

                        <div v-for="(svc, svi) in source.services" :key="svi" class="mb-3 p-3 rounded-lg bg-white border border-gray-200">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-xs font-medium text-gray-600">Service {{ svi + 1 }}</span>
                                <button type="button" @click="removeService(si, svi)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-2">
                                <div>
                                    <label class="block text-xs font-medium text-gray-500 mb-1">Service Name *</label>
                                    <input v-model="svc.name" type="text" placeholder="myservice"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-500 mb-1">Protocol</label>
                                    <select v-model="svc.protocol"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                                        <option value="">Select protocol</option>
                                        <option v-for="p in protocols" :key="p" :value="p">{{ p }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-500 mb-1">Hostname</label>
                                    <input v-model="svc.host_name" type="text" placeholder="myhost.example.com"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-2">
                                <div>
                                    <label class="block text-xs font-medium text-gray-500 mb-1">Login</label>
                                    <input v-model="svc.login" type="text" placeholder="username"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-500 mb-1">Password</label>
                                    <input v-model="svc.password" type="password" placeholder="password"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-500 mb-1">Server</label>
                                    <input v-model="svc.server" type="text" placeholder="members.dyndns.org"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-gray-500 mb-1">Zone</label>
                                    <input v-model="svc.zone" type="text" placeholder="example.com (for Cloudflare)"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                                </div>
                            </div>
                        </div>

                        <p v-if="!source.services.length" class="text-sm text-gray-400">No services configured for this source.</p>
                    </div>
                </div>

                <p v-if="!form.address_sources.length" class="text-sm text-gray-400">No Dynamic DNS address sources configured.</p>
            </div>

            <!-- Submit -->
            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-6 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                >
                    Save Dynamic DNS Configuration
                </button>
            </div>
        </form>
    </div>
</template>
