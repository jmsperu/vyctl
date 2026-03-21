<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    ovpnConfig: Object,
    ovpnStatus: String,
    error: String,
});

const showForm = ref(false);
const editingInterface = ref(null);

const defaultForm = () => ({
    interface: '',
    mode: 'site-to-site',
    protocol: 'udp',
    local_port: '',
    remote_port: '',
    remote_host: '',
    local_address: '',
    remote_address: '',
    shared_secret_key: '',
    device_type: 'tun',
    description: '',
    disable: false,
    cipher: 'aes256',
    hash: 'sha256',
    tls: {
        ca_certificate: '',
        certificate: '',
        dh_params_length: '2048',
    },
    server: {
        subnet: '',
        push_routes: [''],
        name_server: '',
        domain_name: '',
        max_connections: '',
        clients: [],
    },
});

const form = ref(defaultForm());

const interfaces = computed(() => {
    if (!props.ovpnConfig || typeof props.ovpnConfig !== 'object') return [];
    return Object.entries(props.ovpnConfig).map(([name, config]) => {
        const pushRoutes = config.server?.['push-route']
            ? (typeof config.server['push-route'] === 'string'
                ? [config.server['push-route']]
                : (Array.isArray(config.server['push-route'])
                    ? config.server['push-route']
                    : Object.keys(config.server['push-route'])))
            : [];

        const clients = [];
        if (config.server?.client) {
            for (const [clientName, clientConfig] of Object.entries(config.server.client)) {
                clients.push({ name: clientName, ip: clientConfig.ip || '' });
            }
        }

        return {
            name,
            mode: config.mode || '',
            protocol: config.protocol || 'udp',
            local_port: config['local-port'] || '',
            remote_port: config['remote-port'] || '',
            remote_host: config['remote-host'] || '',
            local_address: config['local-address'] || '',
            remote_address: config['remote-address'] || '',
            shared_secret_key: config['shared-secret-key'] || '',
            device_type: config['device-type'] || 'tun',
            description: config.description || '',
            disable: 'disable' in config,
            cipher: config.encryption?.cipher || '',
            hash: config.hash || '',
            tls: {
                ca_certificate: config.tls?.['ca-certificate'] || '',
                certificate: config.tls?.certificate || '',
                dh_params_length: config.tls?.['dh-params-length'] || '',
            },
            server: {
                subnet: config.server?.subnet || '',
                push_routes: pushRoutes.length ? pushRoutes : [''],
                name_server: config.server?.['name-server'] || '',
                domain_name: config.server?.['domain-name'] || '',
                max_connections: config.server?.['max-connections'] || '',
                clients,
            },
        };
    });
});

function openAdd() {
    form.value = defaultForm();
    editingInterface.value = null;
    showForm.value = true;
}

function openEdit(iface) {
    editingInterface.value = iface.name;
    form.value = {
        interface: iface.name,
        mode: iface.mode,
        protocol: iface.protocol,
        local_port: iface.local_port,
        remote_port: iface.remote_port,
        remote_host: iface.remote_host,
        local_address: iface.local_address,
        remote_address: iface.remote_address,
        shared_secret_key: iface.shared_secret_key,
        device_type: iface.device_type,
        description: iface.description,
        disable: iface.disable,
        cipher: iface.cipher,
        hash: iface.hash,
        tls: { ...iface.tls },
        server: {
            ...iface.server,
            push_routes: [...iface.server.push_routes],
            clients: iface.server.clients.map(c => ({ ...c })),
        },
    };
    showForm.value = true;
}

function saveInterface() {
    if (editingInterface.value) {
        router.put(route('vpn.openvpn.update', { interface: editingInterface.value }), form.value);
    } else {
        router.post(route('vpn.openvpn.store'), form.value);
    }
    showForm.value = false;
}

function deleteInterface(name) {
    if (confirm(`Delete OpenVPN interface "${name}"? This cannot be undone.`)) {
        router.delete(route('vpn.openvpn.destroy', { interface: name }));
    }
}

function addPushRoute() {
    form.value.server.push_routes.push('');
}

function removePushRoute(idx) {
    form.value.server.push_routes.splice(idx, 1);
}

function addClient() {
    form.value.server.clients.push({ name: '', ip: '' });
}

function removeClient(idx) {
    form.value.server.clients.splice(idx, 1);
}

function modeLabel(mode) {
    const labels = { 'site-to-site': 'Site-to-Site', 'client': 'Client', 'server': 'Server' };
    return labels[mode] || mode;
}

function statusBadge(iface) {
    if (iface.disable) return { text: 'Disabled', cls: 'bg-gray-100 text-gray-600' };
    return { text: 'Enabled', cls: 'bg-green-100 text-green-700' };
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">OpenVPN</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700"
            >
                Add Interface
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div v-if="!interfaces.length && !error" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
            No OpenVPN interfaces configured.
        </div>

        <!-- Interface Cards -->
        <div class="grid gap-4 mb-6">
            <div v-for="iface in interfaces" :key="iface.name" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ iface.name }}</h2>
                        <span
                            class="text-xs font-medium px-2 py-0.5 rounded-full"
                            :class="statusBadge(iface).cls"
                        >
                            {{ statusBadge(iface).text }}
                        </span>
                        <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">
                            {{ modeLabel(iface.mode) }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button @click="openEdit(iface)" class="px-3 py-1.5 text-xs font-medium text-primary-600 hover:text-primary-800 bg-primary-50 rounded-lg hover:bg-primary-100">
                            Edit
                        </button>
                        <button @click="deleteInterface(iface.name)" class="px-3 py-1.5 text-xs font-medium text-red-600 hover:text-red-800 bg-red-50 rounded-lg hover:bg-red-100">
                            Delete
                        </button>
                    </div>
                </div>
                <div class="px-5 py-4">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                        <div>
                            <span class="text-gray-500">Protocol</span>
                            <p class="font-mono text-gray-900">{{ iface.protocol || '--' }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Device Type</span>
                            <p class="font-mono text-gray-900">{{ iface.device_type || '--' }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Local Address</span>
                            <p class="font-mono text-gray-900">{{ iface.local_address || '--' }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Remote Address</span>
                            <p class="font-mono text-gray-900">{{ iface.remote_address || '--' }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Local Port</span>
                            <p class="font-mono text-gray-900">{{ iface.local_port || '--' }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Remote Port</span>
                            <p class="font-mono text-gray-900">{{ iface.remote_port || '--' }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Remote Host</span>
                            <p class="font-mono text-gray-900">{{ iface.remote_host || '--' }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Encryption</span>
                            <p class="font-mono text-gray-900">{{ iface.cipher || '--' }} / {{ iface.hash || '--' }}</p>
                        </div>
                    </div>
                    <div v-if="iface.description" class="mt-3 text-sm text-gray-500">
                        {{ iface.description }}
                    </div>
                    <!-- TLS info -->
                    <div v-if="iface.tls.ca_certificate || iface.tls.certificate" class="mt-3 pt-3 border-t border-gray-100 dark:border-gray-700">
                        <span class="text-xs font-medium text-gray-500 uppercase tracking-wider">TLS</span>
                        <div class="grid grid-cols-3 gap-4 mt-1 text-sm">
                            <div v-if="iface.tls.ca_certificate">
                                <span class="text-gray-500">CA</span>
                                <p class="font-mono text-gray-900">{{ iface.tls.ca_certificate }}</p>
                            </div>
                            <div v-if="iface.tls.certificate">
                                <span class="text-gray-500">Certificate</span>
                                <p class="font-mono text-gray-900">{{ iface.tls.certificate }}</p>
                            </div>
                            <div v-if="iface.tls.dh_params_length">
                                <span class="text-gray-500">DH Params</span>
                                <p class="font-mono text-gray-900">{{ iface.tls.dh_params_length }}</p>
                            </div>
                        </div>
                    </div>
                    <!-- Server info -->
                    <div v-if="iface.mode === 'server' && iface.server.subnet" class="mt-3 pt-3 border-t border-gray-100 dark:border-gray-700">
                        <span class="text-xs font-medium text-gray-500 uppercase tracking-wider">Server</span>
                        <div class="grid grid-cols-3 gap-4 mt-1 text-sm">
                            <div>
                                <span class="text-gray-500">Subnet</span>
                                <p class="font-mono text-gray-900">{{ iface.server.subnet }}</p>
                            </div>
                            <div v-if="iface.server.push_routes.filter(r => r).length">
                                <span class="text-gray-500">Push Routes</span>
                                <p class="font-mono text-gray-900">{{ iface.server.push_routes.filter(r => r).join(', ') }}</p>
                            </div>
                            <div v-if="iface.server.max_connections">
                                <span class="text-gray-500">Max Connections</span>
                                <p class="font-mono text-gray-900">{{ iface.server.max_connections }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add/Edit Modal -->
        <div v-if="showForm" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 overflow-y-auto py-8">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-2xl mx-4 p-6 max-h-[90vh] overflow-y-auto">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">
                    {{ editingInterface ? 'Edit' : 'Add' }} OpenVPN Interface
                </h3>

                <div class="space-y-4">
                    <!-- Interface name (only for new) -->
                    <div v-if="!editingInterface">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Interface Name</label>
                        <input v-model="form.interface" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="vtun0" />
                    </div>

                    <!-- Mode -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Mode</label>
                        <select v-model="form.mode" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="site-to-site">Site-to-Site</option>
                            <option value="client">Client</option>
                            <option value="server">Server</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <!-- Protocol -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Protocol</label>
                            <select v-model="form.protocol" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="udp">UDP</option>
                                <option value="tcp-passive">TCP Passive</option>
                                <option value="tcp-active">TCP Active</option>
                            </select>
                        </div>
                        <!-- Device Type -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Device Type</label>
                            <select v-model="form.device_type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="tun">tun</option>
                                <option value="tap">tap</option>
                            </select>
                        </div>
                    </div>

                    <!-- Addresses -->
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Local Address</label>
                            <input v-model="form.local_address" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="10.0.0.1" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Remote Address</label>
                            <input v-model="form.remote_address" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="10.0.0.2" />
                        </div>
                    </div>

                    <!-- Ports & Remote Host -->
                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Local Port</label>
                            <input v-model="form.local_port" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="1194" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Remote Port</label>
                            <input v-model="form.remote_port" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="1194" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Remote Host</label>
                            <input v-model="form.remote_host" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="203.0.113.1" />
                        </div>
                    </div>

                    <!-- Shared Secret -->
                    <div v-if="form.mode === 'site-to-site'">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Shared Secret Key</label>
                        <input v-model="form.shared_secret_key" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="Key name" />
                    </div>

                    <!-- Encryption -->
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Cipher</label>
                            <select v-model="form.cipher" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="">-- None --</option>
                                <option value="aes128">AES-128</option>
                                <option value="aes192">AES-192</option>
                                <option value="aes256">AES-256</option>
                                <option value="des">DES</option>
                                <option value="3des">3DES</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Hash</label>
                            <select v-model="form.hash" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="">-- None --</option>
                                <option value="md5">MD5</option>
                                <option value="sha1">SHA1</option>
                                <option value="sha256">SHA256</option>
                                <option value="sha384">SHA384</option>
                                <option value="sha512">SHA512</option>
                            </select>
                        </div>
                    </div>

                    <!-- Description -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                        <input v-model="form.description" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Optional description" />
                    </div>

                    <!-- Disable -->
                    <div class="flex items-center gap-2">
                        <input type="checkbox" v-model="form.disable" id="disable" class="rounded border-gray-300 text-primary-600" />
                        <label for="disable" class="text-sm text-gray-700">Disable interface</label>
                    </div>

                    <!-- TLS Section -->
                    <div v-if="form.mode === 'server' || form.mode === 'client'" class="border-t border-gray-200 dark:border-gray-700 pt-4">
                        <h4 class="text-sm font-semibold text-gray-900 mb-3">TLS Settings</h4>
                        <div class="grid grid-cols-3 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">CA Certificate</label>
                                <input v-model="form.tls.ca_certificate" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="CA name" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Certificate</label>
                                <input v-model="form.tls.certificate" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="Cert name" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">DH Params Length</label>
                                <select v-model="form.tls.dh_params_length" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                    <option value="">-- None --</option>
                                    <option value="2048">2048</option>
                                    <option value="4096">4096</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Server Section -->
                    <div v-if="form.mode === 'server'" class="border-t border-gray-200 dark:border-gray-700 pt-4">
                        <h4 class="text-sm font-semibold text-gray-900 mb-3">Server Settings</h4>
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Subnet</label>
                                    <input v-model="form.server.subnet" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="10.8.0.0/24" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Max Connections</label>
                                    <input v-model="form.server.max_connections" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="100" />
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Name Server</label>
                                    <input v-model="form.server.name_server" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="8.8.8.8" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Domain Name</label>
                                    <input v-model="form.server.domain_name" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="example.com" />
                                </div>
                            </div>
                            <!-- Push Routes -->
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Push Routes</label>
                                    <button @click="addPushRoute" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                                </div>
                                <div v-for="(rt, idx) in form.server.push_routes" :key="idx" class="flex gap-2 mb-2">
                                    <input v-model="form.server.push_routes[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="192.168.0.0/24" />
                                    <button v-if="form.server.push_routes.length > 1" @click="removePushRoute(idx)" class="text-red-500 text-xs px-2">X</button>
                                </div>
                            </div>
                            <!-- Clients -->
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Static Clients</label>
                                    <button @click="addClient" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                                </div>
                                <div v-for="(client, idx) in form.server.clients" :key="idx" class="flex gap-2 mb-2">
                                    <input v-model="client.name" class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Client name" />
                                    <input v-model="client.ip" class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="10.8.0.10" />
                                    <button @click="removeClient(idx)" class="text-red-500 text-xs px-2">X</button>
                                </div>
                                <p v-if="!form.server.clients.length" class="text-xs text-gray-400">No static clients configured.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <button @click="showForm = false" class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                        Cancel
                    </button>
                    <button @click="saveInterface" class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700">
                        {{ editingInterface ? 'Update' : 'Create' }} Interface
                    </button>
                </div>
            </div>
        </div>

        <!-- Status -->
        <div v-if="ovpnStatus" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">OpenVPN Status</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ ovpnStatus }}</pre>
            </div>
        </div>
    </div>
</template>
