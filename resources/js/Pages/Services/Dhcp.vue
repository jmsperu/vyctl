<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    dhcpConfig: Object,
    error: String,
});

const editing = ref(false);

const sharedNetworks = ref(buildNetworks(props.dhcpConfig));

function buildNetworks(config) {
    if (!config || !config['shared-network-name']) return [];
    const networks = [];
    for (const [name, net] of Object.entries(config['shared-network-name'])) {
        const subnets = [];
        if (net.subnet) {
            for (const [cidr, sub] of Object.entries(net.subnet)) {
                const ranges = [];
                if (sub.range) {
                    for (const [id, r] of Object.entries(sub.range)) {
                        ranges.push({ id, start: r.start || '', stop: r.stop || '' });
                    }
                }
                const staticMappings = [];
                if (sub['static-mapping']) {
                    for (const [hostname, m] of Object.entries(sub['static-mapping'])) {
                        staticMappings.push({ hostname, ip: m['ip-address'] || '', mac: m.mac || '' });
                    }
                }
                subnets.push({
                    cidr,
                    default_router: sub?.option?.['default-router'] || '',
                    dns_server: sub?.option?.['name-server'] || '',
                    domain_name: sub?.option?.['domain-name'] || '',
                    lease: sub?.lease || '',
                    ranges,
                    static_mappings: staticMappings,
                });
            }
        }
        networks.push({ name, subnets });
    }
    return networks;
}

function addNetwork() {
    sharedNetworks.value.push({
        name: '',
        subnets: [{ cidr: '', default_router: '', dns_server: '', domain_name: '', lease: '', ranges: [], static_mappings: [] }],
    });
}

function removeNetwork(idx) {
    sharedNetworks.value.splice(idx, 1);
}

function addSubnet(netIdx) {
    sharedNetworks.value[netIdx].subnets.push({
        cidr: '', default_router: '', dns_server: '', domain_name: '', lease: '', ranges: [], static_mappings: [],
    });
}

function removeSubnet(netIdx, subIdx) {
    sharedNetworks.value[netIdx].subnets.splice(subIdx, 1);
}

function addRange(netIdx, subIdx) {
    sharedNetworks.value[netIdx].subnets[subIdx].ranges.push({ id: '', start: '', stop: '' });
}

function removeRange(netIdx, subIdx, rIdx) {
    sharedNetworks.value[netIdx].subnets[subIdx].ranges.splice(rIdx, 1);
}

function addStaticMapping(netIdx, subIdx) {
    sharedNetworks.value[netIdx].subnets[subIdx].static_mappings.push({ hostname: '', ip: '', mac: '' });
}

function removeStaticMapping(netIdx, subIdx, mIdx) {
    sharedNetworks.value[netIdx].subnets[subIdx].static_mappings.splice(mIdx, 1);
}

function save() {
    router.put(route('services.dhcp.update'), {
        shared_networks: sharedNetworks.value,
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">DHCP Server</h1>
                <p class="text-sm text-gray-500 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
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
                    @click="save"
                    class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700"
                >
                    Save Changes
                </button>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- No config -->
        <div v-if="!sharedNetworks.length && !editing" class="bg-white rounded-xl border border-gray-200 p-8 text-center text-gray-400">
            No DHCP shared networks configured.
            <button @click="editing = true; addNetwork()" class="ml-2 text-primary-600 hover:underline">Add one</button>
        </div>

        <!-- Shared Networks -->
        <div v-for="(net, nIdx) in sharedNetworks" :key="nIdx" class="bg-white rounded-xl border border-gray-200 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
                <div v-if="editing" class="flex items-center gap-2 flex-1">
                    <label class="text-xs font-medium text-gray-500">Network Name</label>
                    <input v-model="net.name" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1" placeholder="LAN" />
                </div>
                <h2 v-else class="font-semibold text-gray-900">{{ net.name }}</h2>
                <button v-if="editing" @click="removeNetwork(nIdx)" class="text-red-500 hover:text-red-700 text-xs ml-4">Remove Network</button>
            </div>

            <div v-for="(subnet, sIdx) in net.subnets" :key="sIdx" class="p-5 border-b border-gray-100 last:border-0">
                <div class="flex items-center justify-between mb-3">
                    <div v-if="editing" class="flex items-center gap-2">
                        <label class="text-xs font-medium text-gray-500">Subnet</label>
                        <input v-model="subnet.cidr" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm w-48" placeholder="192.168.1.0/24" />
                    </div>
                    <h3 v-else class="text-sm font-medium text-gray-700">Subnet: {{ subnet.cidr }}</h3>
                    <button v-if="editing" @click="removeSubnet(nIdx, sIdx)" class="text-red-500 hover:text-red-700 text-xs">Remove Subnet</button>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Default Router</label>
                        <input v-if="editing" v-model="subnet.default_router" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ subnet.default_router || '—' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">DNS Server</label>
                        <input v-if="editing" v-model="subnet.dns_server" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ subnet.dns_server || '—' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Domain Name</label>
                        <input v-if="editing" v-model="subnet.domain_name" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ subnet.domain_name || '—' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Lease Time (s)</label>
                        <input v-if="editing" v-model="subnet.lease" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ subnet.lease || '—' }}</span>
                    </div>
                </div>

                <!-- Ranges -->
                <div class="mb-4">
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Address Ranges</h4>
                        <button v-if="editing" @click="addRange(nIdx, sIdx)" class="text-xs text-primary-600 hover:text-primary-800">+ Add Range</button>
                    </div>
                    <table v-if="subnet.ranges.length" class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Start</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Stop</th>
                                <th v-if="editing" class="w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(range, rIdx) in subnet.ranges" :key="rIdx">
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="range.start" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ range.start }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="range.stop" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ range.stop }}</span>
                                </td>
                                <td v-if="editing" class="px-3 py-2 text-right">
                                    <button @click="removeRange(nIdx, sIdx, rIdx)" class="text-red-500 hover:text-red-700 text-xs">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-xs text-gray-400">No ranges configured.</p>
                </div>

                <!-- Static Mappings -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Static Mappings</h4>
                        <button v-if="editing" @click="addStaticMapping(nIdx, sIdx)" class="text-xs text-primary-600 hover:text-primary-800">+ Add Mapping</button>
                    </div>
                    <table v-if="subnet.static_mappings.length" class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Hostname</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">IP Address</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">MAC Address</th>
                                <th v-if="editing" class="w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(mapping, mIdx) in subnet.static_mappings" :key="mIdx">
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="mapping.hostname" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ mapping.hostname }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="mapping.ip" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ mapping.ip }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="mapping.mac" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ mapping.mac }}</span>
                                </td>
                                <td v-if="editing" class="px-3 py-2 text-right">
                                    <button @click="removeStaticMapping(nIdx, sIdx, mIdx)" class="text-red-500 hover:text-red-700 text-xs">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-xs text-gray-400">No static mappings.</p>
                </div>
            </div>

            <div v-if="editing" class="px-5 py-3 border-t border-gray-100">
                <button @click="addSubnet(nIdx)" class="text-xs text-primary-600 hover:text-primary-800">+ Add Subnet</button>
            </div>
        </div>

        <div v-if="editing" class="mt-4">
            <button @click="addNetwork" class="px-4 py-2 border border-dashed border-gray-300 rounded-xl text-sm text-gray-500 hover:border-primary-400 hover:text-primary-600 w-full">
                + Add Shared Network
            </button>
        </div>

        <!-- Raw Config -->
        <div v-if="!editing && dhcpConfig && Object.keys(dhcpConfig).length" class="mt-4 bg-white rounded-xl border border-gray-200">
            <div class="px-5 py-4 border-b border-gray-200">
                <h2 class="font-semibold text-gray-900">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(dhcpConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
