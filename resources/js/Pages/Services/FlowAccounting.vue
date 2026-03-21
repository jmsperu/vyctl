<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    flowConfig: Object,
    error: String,
});

const editing = ref(false);
const activeTab = ref('netflow');

function toArray(val) {
    if (!val) return [];
    if (Array.isArray(val)) return [...val];
    if (typeof val === 'object') return Object.keys(val);
    return [val];
}

function parseServers(serversObj) {
    if (!serversObj || typeof serversObj !== 'object') return [];
    return Object.entries(serversObj).map(([address, config]) => ({
        address,
        port: config?.port || '',
    }));
}

// Interfaces
const interfaces = ref(toArray(props.flowConfig?.interface));
const disableImt = ref(props.flowConfig?.['disable-imt'] !== undefined);

// NetFlow
const nf = props.flowConfig?.netflow || {};
const netflowServers = ref(parseServers(nf.server));
const netflowVersion = ref(nf.version || '');
const netflowSamplingRate = ref(nf['sampling-rate'] || '');
const netflowSourceAddress = ref(nf['source-address'] || '');
const netflowEngineId = ref(nf['engine-id'] || '');
const netflowMaxFlows = ref(nf['max-flows'] || '');

const nfTimeout = nf.timeout || {};
const netflowTimeouts = ref({
    expiry_interval: nfTimeout['expiry-interval'] || '',
    flow_generic: nfTimeout['flow-generic'] || '',
    icmp: nfTimeout.icmp || '',
    max_active_life: nfTimeout['max-active-life'] || '',
    tcp_fin: nfTimeout['tcp-fin'] || '',
    tcp_generic: nfTimeout['tcp-generic'] || '',
    tcp_rst: nfTimeout['tcp-rst'] || '',
    udp: nfTimeout.udp || '',
});
const showTimeouts = ref(false);

// sFlow
const sf = props.flowConfig?.sflow || {};
const sflowServers = ref(parseServers(sf.server));
const sflowAgentAddress = ref(sf['agent-address'] || '');
const sflowAgentId = ref(sf['agent-id'] || '');
const sflowSamplingRate = ref(sf['sampling-rate'] || '');
const sflowSourceAddress = ref(sf['source-address'] || '');

// Interface tag input
const newInterface = ref('');
function addInterface() {
    const val = newInterface.value.trim();
    if (val && !interfaces.value.includes(val)) {
        interfaces.value.push(val);
    }
    newInterface.value = '';
}
function removeInterface(idx) {
    interfaces.value.splice(idx, 1);
}

// Server helpers
function addServer(arr) {
    arr.push({ address: '', port: '' });
}
function removeServer(arr, idx) {
    arr.splice(idx, 1);
}

function save() {
    const t = netflowTimeouts.value;
    router.put(route('services.flow-accounting.update'), {
        interfaces: interfaces.value.filter(v => v),
        disable_imt: disableImt.value,
        // NetFlow
        netflow_servers: netflowServers.value.filter(s => s.address),
        netflow_version: netflowVersion.value || null,
        netflow_sampling_rate: netflowSamplingRate.value ? parseInt(netflowSamplingRate.value) : null,
        netflow_source_address: netflowSourceAddress.value || null,
        netflow_engine_id: netflowEngineId.value || null,
        netflow_max_flows: netflowMaxFlows.value ? parseInt(netflowMaxFlows.value) : null,
        netflow_timeout_expiry_interval: t.expiry_interval ? parseInt(t.expiry_interval) : null,
        netflow_timeout_flow_generic: t.flow_generic ? parseInt(t.flow_generic) : null,
        netflow_timeout_icmp: t.icmp ? parseInt(t.icmp) : null,
        netflow_timeout_max_active_life: t.max_active_life ? parseInt(t.max_active_life) : null,
        netflow_timeout_tcp_fin: t.tcp_fin ? parseInt(t.tcp_fin) : null,
        netflow_timeout_tcp_generic: t.tcp_generic ? parseInt(t.tcp_generic) : null,
        netflow_timeout_tcp_rst: t.tcp_rst ? parseInt(t.tcp_rst) : null,
        netflow_timeout_udp: t.udp ? parseInt(t.udp) : null,
        // sFlow
        sflow_servers: sflowServers.value.filter(s => s.address),
        sflow_agent_address: sflowAgentAddress.value || null,
        sflow_agent_id: sflowAgentId.value || null,
        sflow_sampling_rate: sflowSamplingRate.value ? parseInt(sflowSamplingRate.value) : null,
        sflow_source_address: sflowSourceAddress.value || null,
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Flow Accounting</h1>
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

        <!-- Interfaces -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-4">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Monitored Interfaces</h3>
            </div>
            <div class="flex flex-wrap gap-2 mb-2">
                <span
                    v-for="(iface, idx) in interfaces"
                    :key="idx"
                    class="inline-flex items-center gap-1 px-3 py-1 bg-primary-50 text-primary-700 text-sm font-mono rounded-lg"
                >
                    {{ iface }}
                    <button
                        v-if="editing"
                        @click="removeInterface(idx)"
                        class="text-primary-400 hover:text-red-600 ml-1"
                    >&times;</button>
                </span>
                <span v-if="!interfaces.length" class="text-xs text-gray-400">No interfaces configured.</span>
            </div>
            <div v-if="editing" class="flex gap-2 mt-2">
                <input
                    v-model="newInterface"
                    @keyup.enter="addInterface"
                    placeholder="e.g. eth0"
                    class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm"
                />
                <button @click="addInterface" class="px-3 py-1.5 bg-primary-600 text-white text-sm rounded-lg hover:bg-primary-700">Add</button>
            </div>
        </div>

        <!-- Disable IMT -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-4">
            <div class="flex items-center gap-3">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Disable IMT</h3>
                <div v-if="editing">
                    <button
                        @click="disableImt = !disableImt"
                        class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors"
                        :class="disableImt ? 'bg-red-500' : 'bg-gray-300'"
                    >
                        <span
                            class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                            :class="disableImt ? 'translate-x-6' : 'translate-x-1'"
                        ></span>
                    </button>
                </div>
                <span v-else class="text-sm" :class="disableImt ? 'text-red-600' : 'text-gray-500'">
                    {{ disableImt ? 'Yes' : 'No' }}
                </span>
            </div>
        </div>

        <!-- Tabs -->
        <div class="mb-4 border-b border-gray-200 dark:border-gray-700">
            <nav class="flex gap-4">
                <button
                    @click="activeTab = 'netflow'"
                    class="px-1 pb-3 text-sm font-medium border-b-2 transition-colors"
                    :class="activeTab === 'netflow' ? 'border-primary-600 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                >
                    NetFlow
                </button>
                <button
                    @click="activeTab = 'sflow'"
                    class="px-1 pb-3 text-sm font-medium border-b-2 transition-colors"
                    :class="activeTab === 'sflow' ? 'border-primary-600 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                >
                    sFlow
                </button>
            </nav>
        </div>

        <!-- NetFlow Tab -->
        <div v-if="activeTab === 'netflow'" class="space-y-4">
            <!-- NetFlow Servers -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">NetFlow Servers</h3>
                    <button v-if="editing" @click="addServer(netflowServers)" class="text-xs text-primary-600 hover:text-primary-800">+ Add Server</button>
                </div>
                <div v-if="netflowServers.length" class="space-y-2">
                    <div v-for="(srv, idx) in netflowServers" :key="idx" class="flex items-center gap-2">
                        <template v-if="editing">
                            <input v-model="srv.address" placeholder="Server address" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                            <input v-model="srv.port" placeholder="Port (2055)" type="number" class="w-28 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                            <button @click="removeServer(netflowServers, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                        </template>
                        <template v-else>
                            <span class="text-sm text-gray-700 font-mono">{{ srv.address }}{{ srv.port ? ':' + srv.port : '' }}</span>
                        </template>
                    </div>
                </div>
                <p v-else class="text-xs text-gray-400">No NetFlow servers configured.</p>
            </div>

            <!-- NetFlow Settings -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Version</h3>
                    <select v-if="editing" v-model="netflowVersion" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                        <option value="">Default</option>
                        <option value="5">5</option>
                        <option value="9">9</option>
                        <option value="10">10 (IPFIX)</option>
                    </select>
                    <span v-else class="text-sm text-gray-700 font-mono">{{ netflowVersion || 'Default' }}</span>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Sampling Rate</h3>
                    <input v-if="editing" v-model="netflowSamplingRate" type="number" placeholder="e.g. 1000" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ netflowSamplingRate || 'Not set' }}</span>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Source Address</h3>
                    <input v-if="editing" v-model="netflowSourceAddress" placeholder="e.g. 10.0.0.1" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ netflowSourceAddress || 'Not set' }}</span>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Engine ID</h3>
                    <input v-if="editing" v-model="netflowEngineId" placeholder="e.g. 0" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ netflowEngineId || 'Not set' }}</span>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Max Flows</h3>
                    <input v-if="editing" v-model="netflowMaxFlows" type="number" placeholder="e.g. 8192" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ netflowMaxFlows || 'Not set' }}</span>
                </div>
            </div>

            <!-- Timeouts (collapsible) -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <button
                    @click="showTimeouts = !showTimeouts"
                    class="w-full flex items-center justify-between p-5"
                >
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Timeouts</h3>
                    <svg
                        class="w-4 h-4 text-gray-500 transition-transform"
                        :class="showTimeouts ? 'rotate-180' : ''"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <div v-if="showTimeouts" class="px-5 pb-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div v-for="(label, key) in {
                        expiry_interval: 'Expiry Interval',
                        flow_generic: 'Flow Generic',
                        icmp: 'ICMP',
                        max_active_life: 'Max Active Life',
                        tcp_fin: 'TCP FIN',
                        tcp_generic: 'TCP Generic',
                        tcp_rst: 'TCP RST',
                        udp: 'UDP',
                    }" :key="key">
                        <div>
                            <label class="block text-xs text-gray-500 mb-1">{{ label }}</label>
                            <input
                                v-if="editing"
                                v-model="netflowTimeouts[key]"
                                type="number"
                                class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm"
                                placeholder="seconds"
                            />
                            <span v-else class="text-sm text-gray-700 font-mono">{{ netflowTimeouts[key] || 'Not set' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- sFlow Tab -->
        <div v-if="activeTab === 'sflow'" class="space-y-4">
            <!-- sFlow Servers -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">sFlow Servers</h3>
                    <button v-if="editing" @click="addServer(sflowServers)" class="text-xs text-primary-600 hover:text-primary-800">+ Add Server</button>
                </div>
                <div v-if="sflowServers.length" class="space-y-2">
                    <div v-for="(srv, idx) in sflowServers" :key="idx" class="flex items-center gap-2">
                        <template v-if="editing">
                            <input v-model="srv.address" placeholder="Server address" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                            <input v-model="srv.port" placeholder="Port (6343)" type="number" class="w-28 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                            <button @click="removeServer(sflowServers, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                        </template>
                        <template v-else>
                            <span class="text-sm text-gray-700 font-mono">{{ srv.address }}{{ srv.port ? ':' + srv.port : '' }}</span>
                        </template>
                    </div>
                </div>
                <p v-else class="text-xs text-gray-400">No sFlow servers configured.</p>
            </div>

            <!-- sFlow Settings -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Agent Address</h3>
                    <input v-if="editing" v-model="sflowAgentAddress" placeholder="e.g. 10.0.0.1" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ sflowAgentAddress || 'Not set' }}</span>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Agent ID</h3>
                    <input v-if="editing" v-model="sflowAgentId" placeholder="e.g. 1" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ sflowAgentId || 'Not set' }}</span>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Sampling Rate</h3>
                    <input v-if="editing" v-model="sflowSamplingRate" type="number" placeholder="e.g. 1000" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ sflowSamplingRate || 'Not set' }}</span>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Source Address</h3>
                    <input v-if="editing" v-model="sflowSourceAddress" placeholder="e.g. 10.0.0.1" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ sflowSourceAddress || 'Not set' }}</span>
                </div>
            </div>
        </div>

        <!-- Raw Config -->
        <div v-if="!editing && flowConfig && Object.keys(flowConfig).length" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(flowConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
