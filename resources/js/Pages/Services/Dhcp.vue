<script setup>
import { ref, computed, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    dhcpConfig: Object,
    error: String,
});

const editing = ref(false);
const activeTab = ref('config');

// ── Static Mappings (dedicated section) ──
const staticMappings = ref([]);
const availableSubnets = ref([]);
const loadingMappings = ref(false);
const showAddMappingModal = ref(false);
const mappingForm = ref({ subnet: '', hostname: '', mac: '', ip: '' });
const mappingError = ref('');
const savingMapping = ref(false);

async function fetchStaticMappings() {
    loadingMappings.value = true;
    try {
        const res = await axios.get(route('services.dhcp.static-mappings'));
        staticMappings.value = res.data.mappings || [];
        availableSubnets.value = res.data.subnets || [];
    } catch (e) {
        console.error('Failed to fetch static mappings', e);
    } finally {
        loadingMappings.value = false;
    }
}

async function addMapping() {
    mappingError.value = '';
    savingMapping.value = true;
    try {
        await axios.post(route('services.dhcp.static-mappings.store'), mappingForm.value);
        showAddMappingModal.value = false;
        mappingForm.value = { subnet: '', hostname: '', mac: '', ip: '' };
        await fetchStaticMappings();
    } catch (e) {
        mappingError.value = e.response?.data?.message || 'Failed to add mapping.';
    } finally {
        savingMapping.value = false;
    }
}

async function deleteMapping(mapping) {
    if (!confirm(`Delete static mapping "${mapping.hostname}"?`)) return;
    try {
        await axios.delete(route('services.dhcp.static-mappings.destroy'), {
            data: { subnet: mapping.subnet, hostname: mapping.hostname },
        });
        await fetchStaticMappings();
    } catch (e) {
        alert(e.response?.data?.message || 'Failed to delete mapping.');
    }
}

function openAddMappingModal() {
    mappingForm.value = {
        subnet: availableSubnets.value.length ? availableSubnets.value[0].network : '',
        hostname: '',
        mac: '',
        ip: '',
    };
    mappingError.value = '';
    showAddMappingModal.value = true;
}

onMounted(() => {
    fetchStaticMappings();
});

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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">DHCP Server</h1>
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

        <!-- Tabs -->
        <div class="flex gap-1 mb-6 bg-gray-100 dark:bg-gray-800 rounded-lg p-1 w-fit">
            <button
                @click="activeTab = 'config'"
                class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                :class="activeTab === 'config' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm' : 'text-gray-500 hover:text-gray-700'"
            >
                Configuration
            </button>
            <button
                @click="activeTab = 'static-mappings'"
                class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                :class="activeTab === 'static-mappings' ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm' : 'text-gray-500 hover:text-gray-700'"
            >
                Static Mappings
                <span v-if="staticMappings.length" class="ml-1 px-1.5 py-0.5 rounded-full text-[11px] bg-primary-100 text-primary-700 dark:bg-primary-900 dark:text-primary-300">{{ staticMappings.length }}</span>
            </button>
        </div>

        <!-- ═══════════ Static Mappings Tab ═══════════ -->
        <div v-if="activeTab === 'static-mappings'">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Static Mappings</h2>
                    <div class="flex gap-2">
                        <button @click="fetchStaticMappings" :disabled="loadingMappings" class="px-3 py-1.5 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 disabled:opacity-50 transition-colors">
                            {{ loadingMappings ? 'Loading...' : 'Refresh' }}
                        </button>
                        <button @click="openAddMappingModal" class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors">
                            Add Mapping
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table v-if="staticMappings.length" class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-5 py-3 font-medium text-gray-500">Subnet</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500">Hostname</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500">MAC Address</th>
                                <th class="text-left px-5 py-3 font-medium text-gray-500">IP Address</th>
                                <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="mapping in staticMappings" :key="mapping.subnet + mapping.hostname" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ mapping.subnet }}</td>
                                <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ mapping.hostname }}</td>
                                <td class="px-5 py-3 font-mono text-gray-700 dark:text-gray-300">{{ mapping.mac }}</td>
                                <td class="px-5 py-3 font-mono text-gray-700 dark:text-gray-300">{{ mapping.ip }}</td>
                                <td class="px-5 py-3 text-right">
                                    <button @click="deleteMapping(mapping)" class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300 text-sm font-medium">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div v-else class="p-8 text-center text-gray-400">
                        {{ loadingMappings ? 'Loading static mappings...' : 'No static mappings configured.' }}
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════ Configuration Tab ═══════════ -->
        <div v-if="activeTab === 'config'">

        <!-- No config -->
        <div v-if="!sharedNetworks.length && !editing" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
            No DHCP shared networks configured.
            <button @click="editing = true; addNetwork()" class="ml-2 text-primary-600 hover:underline">Add one</button>
        </div>

        <!-- Shared Networks -->
        <div v-for="(net, nIdx) in sharedNetworks" :key="nIdx" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div v-if="editing" class="flex items-center gap-2 flex-1">
                    <label class="text-xs font-medium text-gray-500">Network Name</label>
                    <input v-model="net.name" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1" placeholder="LAN" />
                </div>
                <h2 v-else class="font-semibold text-gray-900 dark:text-gray-100">{{ net.name }}</h2>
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
        <div v-if="!editing && dhcpConfig && Object.keys(dhcpConfig).length" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(dhcpConfig, null, 2) }}</pre>
            </div>
        </div>

        </div><!-- end config tab -->

        <!-- ═══════════ Add Static Mapping Modal ═══════════ -->
        <div v-if="showAddMappingModal" class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/50" @click="showAddMappingModal = false"></div>
            <div class="relative bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-md mx-4 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Add Static Mapping</h2>

                <div v-if="mappingError" class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-sm text-red-700">
                    {{ mappingError }}
                </div>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Shared Network</label>
                        <select
                            v-model="mappingForm.subnet"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option value="" disabled>Select a subnet</option>
                            <option v-for="s in availableSubnets" :key="s.network" :value="s.network">{{ s.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Hostname</label>
                        <input
                            v-model="mappingForm.hostname"
                            type="text"
                            placeholder="e.g. printer-01"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">MAC Address</label>
                        <input
                            v-model="mappingForm.mac"
                            type="text"
                            placeholder="e.g. 00:11:22:33:44:55"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm font-mono focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">IP Address</label>
                        <input
                            v-model="mappingForm.ip"
                            type="text"
                            placeholder="e.g. 192.168.1.100"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm font-mono focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-6">
                    <button
                        @click="showAddMappingModal = false"
                        class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600"
                    >
                        Cancel
                    </button>
                    <button
                        @click="addMapping"
                        :disabled="savingMapping || !mappingForm.subnet || !mappingForm.hostname || !mappingForm.mac || !mappingForm.ip"
                        class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {{ savingMapping ? 'Adding...' : 'Add Mapping' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
