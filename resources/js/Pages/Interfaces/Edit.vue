<script setup>
import { ref, reactive, computed } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    interfaceType: String,
    interfaceName: String,
    config: Object,
    error: String,
});

// Parse addresses from config
function parseAddresses(config) {
    if (!config?.address) return [];
    if (Array.isArray(config.address)) return [...config.address];
    if (typeof config.address === 'string') return [config.address];
    return [];
}

// Parse offload options
function parseOffload(config) {
    const offload = config?.offload ?? {};
    return {
        gro: offload.gro !== undefined,
        gso: offload.gso !== undefined,
        lro: offload.lro !== undefined,
        rps: offload.rps !== undefined,
        sg: offload.sg !== undefined,
        tso: offload.tso !== undefined,
    };
}

// Parse WireGuard peers
function parsePeers(config) {
    if (!config?.peer) return [];
    return Object.entries(config.peer).map(([name, opts]) => ({
        name,
        public_key: opts?.['public-key'] ?? '',
        allowed_ips: opts?.['allowed-ips'] ?? [],
        endpoint: opts?.endpoint ?? '',
        persistent_keepalive: opts?.['persistent-keepalive'] ?? '',
    }));
}

const addresses = ref(parseAddresses(props.config));
const newAddress = ref('');
const description = ref(props.config?.description ?? '');
const mtu = ref(props.config?.mtu ?? '');
const disabled = ref(props.config?.disable !== undefined);
const speed = ref(props.config?.speed ?? 'auto');
const duplex = ref(props.config?.duplex ?? 'auto');
const offload = reactive(parseOffload(props.config));
const listenPort = ref(props.config?.port ?? '');
const peers = ref(parsePeers(props.config));
const saving = ref(false);

const offloadOptions = [
    { key: 'gro', hint: 'Generic Receive Offload — combines small packets into larger ones on receive' },
    { key: 'gso', hint: 'Generic Segmentation Offload — delays segmentation of large packets for better CPU usage' },
    { key: 'lro', hint: 'Large Receive Offload — aggregates TCP packets at the NIC before the kernel sees them' },
    { key: 'rps', hint: 'Receive Packet Steering — distributes incoming traffic across multiple CPU cores' },
    { key: 'sg', hint: 'Scatter-Gather — lets the NIC assemble packets from non-contiguous memory' },
    { key: 'tso', hint: 'TCP Segmentation Offload — offloads TCP segmentation to the NIC hardware' },
];

const isEthernet = computed(() => props.interfaceType === 'ethernet');
const isWireguard = computed(() => props.interfaceType === 'wireguard');
const isVlan = computed(() => props.interfaceType === 'vlan' || props.interfaceName?.includes('.'));

// VLAN info
const vlanParent = computed(() => {
    if (!isVlan.value || !props.interfaceName) return '';
    const parts = props.interfaceName.split('.');
    return parts[0] || '';
});
const vlanId = computed(() => {
    if (!isVlan.value || !props.interfaceName) return '';
    const parts = props.interfaceName.split('.');
    return parts[1] || props.config?.['vlan-id'] || '';
});

function addAddress() {
    const addr = newAddress.value.trim();
    if (addr && !addresses.value.includes(addr)) {
        addresses.value.push(addr);
        newAddress.value = '';
    }
}

function removeAddress(index) {
    addresses.value.splice(index, 1);
}

function save() {
    saving.value = true;

    const data = {
        addresses: addresses.value,
        description: description.value,
        mtu: mtu.value ? parseInt(mtu.value) : null,
        disabled: disabled.value,
    };

    if (isEthernet.value) {
        data.speed = speed.value;
        data.duplex = duplex.value;
        data.offload = { ...offload };
    }

    if (isWireguard.value && listenPort.value) {
        data.listen_port = parseInt(listenPort.value);
    }

    router.put(
        route('interfaces.update', { type: props.interfaceType, name: props.interfaceName }),
        data,
        {
            preserveScroll: true,
            onFinish: () => { saving.value = false; },
        }
    );
}
</script>

<template>
    <div class="max-w-3xl">
        <div class="mb-6">
            <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
                <Link :href="route('interfaces.index')" class="hover:text-primary-600">Interfaces</Link>
                <span>/</span>
                <span class="text-gray-900">{{ interfaceName }}</span>
            </div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Edit {{ interfaceType }} {{ interfaceName }}</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div class="space-y-6">
            <!-- VLAN Info (read-only) -->
            <div v-if="isVlan" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">VLAN Information</h2>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">Parent Interface</div>
                        <div class="mt-1 text-sm font-mono text-gray-900">{{ vlanParent }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-medium text-gray-500 uppercase tracking-wide">VLAN ID</div>
                        <div class="mt-1 text-sm font-mono text-gray-900">{{ vlanId }}</div>
                    </div>
                </div>
            </div>

            <!-- Addresses -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Addresses</h2>
                </div>
                <div class="p-5">
                    <div class="space-y-2">
                        <div
                            v-for="(addr, i) in addresses"
                            :key="i"
                            class="flex items-center gap-2"
                        >
                            <span class="flex-1 px-3 py-2 text-sm bg-gray-50 rounded-lg border border-gray-200 font-mono">{{ addr }}</span>
                            <button
                                @click="removeAddress(i)"
                                class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                title="Remove"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div v-if="addresses.length === 0" class="text-sm text-gray-400 mb-3">
                        No addresses configured.
                    </div>
                    <div class="flex items-center gap-2 mt-3">
                        <input
                            v-model="newAddress"
                            type="text"
                            placeholder="e.g. 192.168.1.1/24 or dhcp"
                            @keyup.enter="addAddress"
                            class="flex-1 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none font-mono"
                        />
                        <button
                            @click="addAddress"
                            class="px-3 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Add
                        </button>
                    </div>
                </div>
            </div>

            <!-- General Settings -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Settings</h2>
                </div>
                <div class="p-5 space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                        <input
                            v-model="description"
                            type="text"
                            placeholder="Interface description"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">MTU</label>
                            <input
                                v-model="mtu"
                                type="number"
                                min="68"
                                max="16000"
                                placeholder="1500"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div class="flex items-end pb-1">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input
                                    v-model="disabled"
                                    type="checkbox"
                                    class="rounded border-gray-300 text-red-600 focus:ring-red-500"
                                />
                                <span class="text-sm text-gray-700">Disable interface</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ethernet Options -->
            <div v-if="isEthernet" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Ethernet Options</h2>
                </div>
                <div class="p-5 space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Speed</label>
                            <select
                                v-model="speed"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                            >
                                <option value="auto">Auto</option>
                                <option value="10">10 Mbps</option>
                                <option value="100">100 Mbps</option>
                                <option value="1000">1 Gbps</option>
                                <option value="2500">2.5 Gbps</option>
                                <option value="10000">10 Gbps</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Duplex</label>
                            <select
                                v-model="duplex"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                            >
                                <option value="auto">Auto</option>
                                <option value="full">Full</option>
                                <option value="half">Half</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Offload</label>
                        <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                            <label v-for="opt in offloadOptions" :key="opt.key" class="flex items-start gap-2 cursor-pointer p-2 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700">
                                <input
                                    v-model="offload[opt.key]"
                                    type="checkbox"
                                    class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 mt-0.5"
                                />
                                <div>
                                    <span class="text-sm font-medium text-gray-700 uppercase">{{ opt.key }}</span>
                                    <p class="text-[11px] text-gray-400 leading-tight">{{ opt.hint }}</p>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- WireGuard Options -->
            <div v-if="isWireguard" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">WireGuard Options</h2>
                </div>
                <div class="p-5 space-y-4">
                    <div v-if="config?.['private-key']">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Private Key</label>
                        <div class="px-3 py-2 text-sm bg-gray-50 rounded-lg border border-gray-200 font-mono text-gray-500">
                            ********** (configured)
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Listen Port</label>
                        <input
                            v-model="listenPort"
                            type="number"
                            min="1"
                            max="65535"
                            placeholder="51820"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                    </div>

                    <!-- Peers table -->
                    <div v-if="peers.length > 0">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Peers</label>
                        <div class="overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="border-b border-gray-100 bg-gray-50 text-left">
                                        <th class="px-4 py-2 text-xs font-medium text-gray-500 uppercase">Peer</th>
                                        <th class="px-4 py-2 text-xs font-medium text-gray-500 uppercase">Public Key</th>
                                        <th class="px-4 py-2 text-xs font-medium text-gray-500 uppercase">Endpoint</th>
                                        <th class="px-4 py-2 text-xs font-medium text-gray-500 uppercase">Allowed IPs</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    <tr v-for="peer in peers" :key="peer.name">
                                        <td class="px-4 py-2 font-mono font-medium text-gray-900">{{ peer.name }}</td>
                                        <td class="px-4 py-2 font-mono text-gray-600 max-w-[200px] truncate">{{ peer.public_key }}</td>
                                        <td class="px-4 py-2 font-mono text-gray-600">{{ peer.endpoint || '-' }}</td>
                                        <td class="px-4 py-2 font-mono text-gray-600">
                                            {{ Array.isArray(peer.allowed_ips) ? peer.allowed_ips.join(', ') : peer.allowed_ips || '-' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Save / Cancel -->
            <div class="flex items-center justify-between">
                <Link
                    :href="route('interfaces.index')"
                    class="text-sm text-gray-500 hover:text-gray-700"
                >
                    Cancel
                </Link>
                <button
                    @click="save"
                    :disabled="saving"
                    class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"
                >
                    {{ saving ? 'Saving...' : 'Save Changes' }}
                </button>
            </div>
        </div>
    </div>
</template>
