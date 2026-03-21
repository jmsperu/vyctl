<script setup>
import { ref, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: Object,
    error: String,
});

const allCapabilities = ['net-admin', 'net-bind-service', 'net-raw', 'sys-admin', 'sys-time'];

const showAddForm = ref(false);
const confirmDelete = ref(null);
const saving = ref(false);

const form = reactive({
    name: '',
    image: '',
    command: '',
    arguments: '',
    allow_host_networks: false,
    memory: '',
    restart: 'no',
    uid: '',
    gid: '',
    cap_add: [],
    environment: [],
    ports: [],
    volumes: [],
    network_name: '',
    network_address: '',
});

function resetForm() {
    form.name = '';
    form.image = '';
    form.command = '';
    form.arguments = '';
    form.allow_host_networks = false;
    form.memory = '';
    form.restart = 'no';
    form.uid = '';
    form.gid = '';
    form.cap_add = [];
    form.environment = [];
    form.ports = [];
    form.volumes = [];
    form.network_name = '';
    form.network_address = '';
}

function addEnvVar() {
    form.environment.push({ name: '', value: '' });
}

function removeEnvVar(index) {
    form.environment.splice(index, 1);
}

function addPort() {
    form.ports.push({ name: '', source: '', destination: '', protocol: 'tcp' });
}

function removePort(index) {
    form.ports.splice(index, 1);
}

function addVolume() {
    form.volumes.push({ name: '', source: '', destination: '', mode: 'rw' });
}

function removeVolume(index) {
    form.volumes.splice(index, 1);
}

function toggleCapability(cap) {
    const idx = form.cap_add.indexOf(cap);
    if (idx >= 0) {
        form.cap_add.splice(idx, 1);
    } else {
        form.cap_add.push(cap);
    }
}

function submitForm() {
    saving.value = true;
    router.post(route('system.containers.store'), form, {
        preserveScroll: true,
        onSuccess: () => {
            showAddForm.value = false;
            resetForm();
        },
        onFinish: () => { saving.value = false; },
    });
}

function deleteContainer(name) {
    router.delete(route('system.containers.destroy', name), {
        preserveScroll: true,
        onSuccess: () => { confirmDelete.value = null; },
    });
}
</script>

<template>
    <div>
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Containers</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="showAddForm = !showAddForm; if (!showAddForm) resetForm()"
                class="px-4 py-2 text-sm font-medium rounded-lg transition-colors"
                :class="showAddForm ? 'bg-gray-200 text-gray-700 hover:bg-gray-300' : 'bg-primary-600 text-white hover:bg-primary-700'"
            >
                {{ showAddForm ? 'Cancel' : 'Add Container' }}
            </button>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div v-else class="space-y-6">
            <!-- Add Container Form -->
            <div v-if="showAddForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">New Container</h2>
                </div>
                <div class="p-5 space-y-5">
                    <!-- Basic fields -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Name *</label>
                            <input
                                v-model="form.name"
                                type="text"
                                placeholder="e.g. my-container"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Image *</label>
                            <input
                                v-model="form.image"
                                type="text"
                                placeholder="e.g. docker.io/library/nginx:latest"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Command</label>
                            <input
                                v-model="form.command"
                                type="text"
                                placeholder="e.g. /bin/sh -c 'nginx -g daemon off;'"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Arguments</label>
                            <input
                                v-model="form.arguments"
                                type="text"
                                placeholder="Optional arguments"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Memory (MB)</label>
                            <input
                                v-model="form.memory"
                                type="number"
                                min="1"
                                placeholder="e.g. 512"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Restart Policy</label>
                            <select
                                v-model="form.restart"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                            >
                                <option value="no">No</option>
                                <option value="on-failure">On Failure</option>
                                <option value="always">Always</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">UID</label>
                            <input
                                v-model="form.uid"
                                type="number"
                                min="0"
                                placeholder="e.g. 1000"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">GID</label>
                            <input
                                v-model="form.gid"
                                type="number"
                                min="0"
                                placeholder="e.g. 1000"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>

                    <!-- Allow host networks -->
                    <div class="flex items-center gap-2">
                        <input
                            v-model="form.allow_host_networks"
                            type="checkbox"
                            id="allow-host-networks"
                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                        />
                        <label for="allow-host-networks" class="text-sm font-medium text-gray-700">Allow host networks</label>
                    </div>

                    <!-- Capabilities -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Capabilities</label>
                        <div class="flex flex-wrap gap-3">
                            <label
                                v-for="cap in allCapabilities"
                                :key="cap"
                                class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer transition-colors"
                                :class="form.cap_add.includes(cap) ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:bg-gray-50'"
                            >
                                <input
                                    type="checkbox"
                                    :checked="form.cap_add.includes(cap)"
                                    @change="toggleCapability(cap)"
                                    class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                />
                                <span class="text-sm font-mono text-gray-700">{{ cap }}</span>
                            </label>
                        </div>
                    </div>

                    <!-- Network -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Network</label>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <input
                                    v-model="form.network_name"
                                    type="text"
                                    placeholder="Network name"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <input
                                    v-model="form.network_address"
                                    type="text"
                                    placeholder="Address (e.g. 172.20.0.10)"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Environment Variables -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">Environment Variables</label>
                            <button
                                @click="addEnvVar"
                                class="px-3 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                            >
                                Add Variable
                            </button>
                        </div>
                        <div class="space-y-2">
                            <div
                                v-for="(env, i) in form.environment"
                                :key="i"
                                class="flex items-center gap-2"
                            >
                                <input
                                    v-model="env.name"
                                    type="text"
                                    placeholder="Variable name"
                                    class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <input
                                    v-model="env.value"
                                    type="text"
                                    placeholder="Value"
                                    class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <button
                                    @click="removeEnvVar(i)"
                                    class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Port Mappings -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">Port Mappings</label>
                            <button
                                @click="addPort"
                                class="px-3 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                            >
                                Add Port
                            </button>
                        </div>
                        <div class="space-y-2">
                            <div
                                v-for="(port, i) in form.ports"
                                :key="i"
                                class="flex items-center gap-2"
                            >
                                <input
                                    v-model="port.name"
                                    type="text"
                                    placeholder="Port name"
                                    class="w-32 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <input
                                    v-model="port.source"
                                    type="number"
                                    min="1"
                                    max="65535"
                                    placeholder="Source"
                                    class="w-24 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <span class="text-gray-400 text-sm">-></span>
                                <input
                                    v-model="port.destination"
                                    type="number"
                                    min="1"
                                    max="65535"
                                    placeholder="Dest"
                                    class="w-24 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <select
                                    v-model="port.protocol"
                                    class="w-20 rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                                >
                                    <option value="tcp">TCP</option>
                                    <option value="udp">UDP</option>
                                </select>
                                <button
                                    @click="removePort(i)"
                                    class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Volume Mounts -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-medium text-gray-700">Volume Mounts</label>
                            <button
                                @click="addVolume"
                                class="px-3 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                            >
                                Add Volume
                            </button>
                        </div>
                        <div class="space-y-2">
                            <div
                                v-for="(vol, i) in form.volumes"
                                :key="i"
                                class="flex items-center gap-2"
                            >
                                <input
                                    v-model="vol.name"
                                    type="text"
                                    placeholder="Volume name"
                                    class="w-32 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <input
                                    v-model="vol.source"
                                    type="text"
                                    placeholder="Source path"
                                    class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <input
                                    v-model="vol.destination"
                                    type="text"
                                    placeholder="Dest path"
                                    class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <select
                                    v-model="vol.mode"
                                    class="w-16 rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                                >
                                    <option value="rw">RW</option>
                                    <option value="ro">RO</option>
                                </select>
                                <button
                                    @click="removeVolume(i)"
                                    class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Submit -->
                    <div class="flex justify-end pt-2 border-t border-gray-100 dark:border-gray-700">
                        <button
                            @click="submitForm"
                            :disabled="saving || !form.name || !form.image"
                            class="px-6 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                        >
                            {{ saving ? 'Creating...' : 'Create Container' }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Container List -->
            <div v-if="config?.containers?.length" class="space-y-4">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Containers ({{ config.containers.length }})</h2>
                <div
                    v-for="container in config.containers"
                    :key="container.name"
                    class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700"
                >
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <span
                                class="w-2.5 h-2.5 rounded-full"
                                :class="container.disabled ? 'bg-gray-400' : 'bg-green-400'"
                            ></span>
                            <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ container.name }}</h3>
                            <span class="text-xs font-mono text-gray-500 bg-gray-100 px-2 py-0.5 rounded">{{ container.image }}</span>
                            <span
                                v-if="container.restart && container.restart !== 'no'"
                                class="text-xs text-blue-600 bg-blue-50 px-2 py-0.5 rounded"
                            >
                                restart: {{ container.restart }}
                            </span>
                            <span
                                v-if="container.disabled"
                                class="text-xs text-orange-600 bg-orange-50 px-2 py-0.5 rounded"
                            >
                                disabled
                            </span>
                        </div>
                        <div>
                            <button
                                v-if="confirmDelete === container.name"
                                @click="deleteContainer(container.name)"
                                class="px-3 py-1.5 text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700 transition-colors"
                            >
                                Confirm Delete
                            </button>
                            <button
                                v-else
                                @click="confirmDelete = container.name"
                                class="px-3 py-1.5 text-xs font-medium rounded-lg text-red-600 hover:bg-red-50 transition-colors"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                    <div class="p-5 space-y-3">
                        <!-- Details grid -->
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                            <div v-if="container.memory">
                                <span class="text-gray-500">Memory:</span>
                                <span class="ml-1 font-medium">{{ container.memory }} MB</span>
                            </div>
                            <div v-if="container.command">
                                <span class="text-gray-500">Command:</span>
                                <span class="ml-1 font-mono text-xs">{{ container.command }}</span>
                            </div>
                            <div v-if="container.uid">
                                <span class="text-gray-500">UID:</span>
                                <span class="ml-1 font-medium">{{ container.uid }}</span>
                            </div>
                            <div v-if="container.gid">
                                <span class="text-gray-500">GID:</span>
                                <span class="ml-1 font-medium">{{ container.gid }}</span>
                            </div>
                        </div>

                        <!-- Ports -->
                        <div v-if="container.ports.length" class="text-sm">
                            <span class="text-gray-500 font-medium">Ports:</span>
                            <div class="flex flex-wrap gap-2 mt-1">
                                <span
                                    v-for="port in container.ports"
                                    :key="port.name"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-blue-50 text-blue-700 rounded text-xs font-mono"
                                >
                                    {{ port.source }} -> {{ port.destination }}/{{ port.protocol }}
                                </span>
                            </div>
                        </div>

                        <!-- Networks -->
                        <div v-if="container.networks.length" class="text-sm">
                            <span class="text-gray-500 font-medium">Networks:</span>
                            <div class="flex flex-wrap gap-2 mt-1">
                                <span
                                    v-for="net in container.networks"
                                    :key="net.name"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-purple-50 text-purple-700 rounded text-xs font-mono"
                                >
                                    {{ net.name }}<template v-if="net.address"> ({{ net.address }})</template>
                                </span>
                            </div>
                        </div>

                        <!-- Environment -->
                        <div v-if="container.environment.length" class="text-sm">
                            <span class="text-gray-500 font-medium">Environment:</span>
                            <div class="flex flex-wrap gap-2 mt-1">
                                <span
                                    v-for="env in container.environment"
                                    :key="env.name"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-gray-100 text-gray-700 rounded text-xs font-mono"
                                >
                                    {{ env.name }}={{ env.value }}
                                </span>
                            </div>
                        </div>

                        <!-- Volumes -->
                        <div v-if="container.volumes.length" class="text-sm">
                            <span class="text-gray-500 font-medium">Volumes:</span>
                            <div class="flex flex-wrap gap-2 mt-1">
                                <span
                                    v-for="vol in container.volumes"
                                    :key="vol.name"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-amber-50 text-amber-700 rounded text-xs font-mono"
                                >
                                    {{ vol.source }}:{{ vol.destination }} ({{ vol.mode }})
                                </span>
                            </div>
                        </div>

                        <!-- Capabilities -->
                        <div v-if="container.cap_add.length" class="text-sm">
                            <span class="text-gray-500 font-medium">Capabilities:</span>
                            <div class="flex flex-wrap gap-2 mt-1">
                                <span
                                    v-for="cap in container.cap_add"
                                    :key="cap"
                                    class="inline-flex items-center px-2 py-1 bg-red-50 text-red-700 rounded text-xs font-mono"
                                >
                                    {{ cap }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else-if="!showAddForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center">
                <p class="text-gray-500 text-sm">No containers configured.</p>
                <button
                    @click="showAddForm = true"
                    class="mt-3 px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                >
                    Add Container
                </button>
            </div>

            <!-- Networks -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Container Networks</h2>
                </div>
                <div class="p-5">
                    <div v-if="config?.networks?.length">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-100">
                                    <th class="text-left py-2 px-3 font-medium text-gray-600">Name</th>
                                    <th class="text-left py-2 px-3 font-medium text-gray-600">Prefix</th>
                                    <th class="text-left py-2 px-3 font-medium text-gray-600">Description</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="net in config.networks"
                                    :key="net.name"
                                    class="border-b border-gray-50"
                                >
                                    <td class="py-2 px-3 font-mono">{{ net.name }}</td>
                                    <td class="py-2 px-3 font-mono">{{ net.prefix }}</td>
                                    <td class="py-2 px-3 text-gray-600">{{ net.description || '-' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-sm text-gray-400">
                        No container networks configured.
                    </div>
                </div>
            </div>

            <!-- Registries -->
            <div v-if="config?.registries?.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Registries</h2>
                </div>
                <div class="p-5">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100">
                                <th class="text-left py-2 px-3 font-medium text-gray-600">Registry</th>
                                <th class="text-left py-2 px-3 font-medium text-gray-600">Username</th>
                                <th class="text-left py-2 px-3 font-medium text-gray-600">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="reg in config.registries"
                                :key="reg.name"
                                class="border-b border-gray-50"
                            >
                                <td class="py-2 px-3 font-mono">{{ reg.name }}</td>
                                <td class="py-2 px-3">{{ reg.username || '-' }}</td>
                                <td class="py-2 px-3">
                                    <span
                                        class="text-xs px-2 py-0.5 rounded"
                                        :class="reg.disabled ? 'bg-orange-50 text-orange-600' : 'bg-green-50 text-green-600'"
                                    >
                                        {{ reg.disabled ? 'Disabled' : 'Active' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
