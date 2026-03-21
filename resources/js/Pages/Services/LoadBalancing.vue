<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    wanConfig: Object,
    error: String,
});

const editing = ref(false);

// Global options
const stickyInbound = ref(!!props.wanConfig?.['sticky-connections']?.inbound !== undefined && props.wanConfig?.['sticky-connections']?.inbound !== null && Object.keys(props.wanConfig?.['sticky-connections'] || {}).includes('inbound'));
const disableSourceNat = ref(props.wanConfig?.['disable-source-nat'] !== undefined && props.wanConfig?.['disable-source-nat'] !== null);
const enableLocalTraffic = ref(props.wanConfig?.['enable-local-traffic'] !== undefined && props.wanConfig?.['enable-local-traffic'] !== null);
const flushConnections = ref(props.wanConfig?.['flush-connections'] !== undefined && props.wanConfig?.['flush-connections'] !== null);

// Interface health
const interfaceHealth = ref(buildInterfaceHealth(props.wanConfig));

function buildInterfaceHealth(config) {
    if (!config || !config['interface-health']) return [];
    const items = [];
    for (const [name, ih] of Object.entries(config['interface-health'])) {
        const tests = [];
        if (ih.test) {
            for (const [id, t] of Object.entries(ih.test)) {
                tests.push({
                    id,
                    type: t.type || 'ping',
                    target: t.target || '',
                    resp_time: t['resp-time'] || '',
                    ttl_limit: t['ttl-limit'] || '',
                    test_script: t['test-script'] || '',
                });
            }
        }
        items.push({
            name,
            nexthop: ih.nexthop || '',
            failure_count: ih['failure-count'] || '',
            success_count: ih['success-count'] || '',
            tests,
        });
    }
    return items;
}

// Rules
const rules = ref(buildRules(props.wanConfig));

function buildRules(config) {
    if (!config || !config.rule) return [];
    const items = [];
    for (const [num, r] of Object.entries(config.rule)) {
        const interfaces = [];
        if (r.interface) {
            for (const [ifName, ifData] of Object.entries(r.interface)) {
                interfaces.push({
                    name: ifName,
                    weight: ifData?.weight || '',
                });
            }
        }
        items.push({
            number: parseInt(num),
            description: r.description || '',
            protocol: r.protocol || '',
            inbound_interface: r['inbound-interface'] || '',
            failover: r.failover !== undefined,
            exclude: r.exclude !== undefined,
            source_address: r.source?.address || '',
            source_port: r.source?.port || '',
            destination_address: r.destination?.address || '',
            destination_port: r.destination?.port || '',
            interfaces,
            limit_burst: r.limit?.burst || '',
            limit_period: r.limit?.period || '',
            limit_rate: r.limit?.rate || '',
            limit_threshold: r.limit?.threshold || '',
        });
    }
    return items.sort((a, b) => a.number - b.number);
}

function addInterfaceHealth() {
    interfaceHealth.value.push({
        name: '',
        nexthop: '',
        failure_count: '',
        success_count: '',
        tests: [],
    });
}

function removeInterfaceHealth(idx) {
    interfaceHealth.value.splice(idx, 1);
}

function addTest(ihIdx) {
    interfaceHealth.value[ihIdx].tests.push({
        id: String(interfaceHealth.value[ihIdx].tests.length + 1),
        type: 'ping',
        target: '',
        resp_time: '',
        ttl_limit: '',
        test_script: '',
    });
}

function removeTest(ihIdx, tIdx) {
    interfaceHealth.value[ihIdx].tests.splice(tIdx, 1);
}

function addRule() {
    const maxNum = rules.value.reduce((max, r) => Math.max(max, r.number), 0);
    rules.value.push({
        number: maxNum + 10,
        description: '',
        protocol: '',
        inbound_interface: '',
        failover: false,
        exclude: false,
        source_address: '',
        source_port: '',
        destination_address: '',
        destination_port: '',
        interfaces: [],
        limit_burst: '',
        limit_period: '',
        limit_rate: '',
        limit_threshold: '',
    });
}

function removeRule(idx) {
    rules.value.splice(idx, 1);
}

function addRuleInterface(rIdx) {
    rules.value[rIdx].interfaces.push({ name: '', weight: '' });
}

function removeRuleInterface(rIdx, iIdx) {
    rules.value[rIdx].interfaces.splice(iIdx, 1);
}

function save() {
    router.put(route('services.load-balancing.update'), {
        interface_health: interfaceHealth.value,
        rules: rules.value,
        sticky_connections_inbound: stickyInbound.value,
        disable_source_nat: disableSourceNat.value,
        enable_local_traffic: enableLocalTraffic.value,
        flush_connections: flushConnections.value,
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">WAN Load Balancing</h1>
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

        <!-- Global Options -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Global Options</h2>
            </div>
            <div class="p-5 grid grid-cols-2 lg:grid-cols-4 gap-4">
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" v-model="stickyInbound" :disabled="!editing" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                    Sticky Connections (Inbound)
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" v-model="disableSourceNat" :disabled="!editing" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                    Disable Source NAT
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" v-model="enableLocalTraffic" :disabled="!editing" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                    Enable Local Traffic
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" v-model="flushConnections" :disabled="!editing" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                    Flush Connections
                </label>
            </div>
        </div>

        <!-- Interface Health -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Interface Health Checks</h2>
                <button v-if="editing" @click="addInterfaceHealth" class="text-xs text-primary-600 hover:text-primary-800">+ Add Interface</button>
            </div>

            <div v-if="!interfaceHealth.length" class="p-5 text-center text-sm text-gray-400">
                No interface health checks configured.
                <button v-if="!editing" @click="editing = true; addInterfaceHealth()" class="ml-1 text-primary-600 hover:underline">Add one</button>
            </div>

            <div v-for="(ih, ihIdx) in interfaceHealth" :key="ihIdx" class="p-5 border-b border-gray-100 dark:border-gray-700 last:border-0">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-medium text-gray-700">
                        <span v-if="!editing">{{ ih.name }}</span>
                    </h3>
                    <button v-if="editing" @click="removeInterfaceHealth(ihIdx)" class="text-red-500 hover:text-red-700 text-xs">Remove</button>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Interface</label>
                        <input v-if="editing" v-model="ih.name" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="eth0" />
                        <span v-else class="text-sm text-gray-700">{{ ih.name || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Nexthop</label>
                        <input v-if="editing" v-model="ih.nexthop" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="192.168.1.1" />
                        <span v-else class="text-sm text-gray-700">{{ ih.nexthop || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Failure Count</label>
                        <input v-if="editing" v-model="ih.failure_count" type="number" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ ih.failure_count || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Success Count</label>
                        <input v-if="editing" v-model="ih.success_count" type="number" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ ih.success_count || '---' }}</span>
                    </div>
                </div>

                <!-- Health Tests -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Health Tests</h4>
                        <button v-if="editing" @click="addTest(ihIdx)" class="text-xs text-primary-600 hover:text-primary-800">+ Add Test</button>
                    </div>
                    <table v-if="ih.tests.length" class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">ID</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Type</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Target</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Resp Time</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">TTL Limit</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Script</th>
                                <th v-if="editing" class="w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="(test, tIdx) in ih.tests" :key="tIdx">
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="test.id" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ test.id }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <select v-if="editing" v-model="test.type" class="w-full border border-gray-300 rounded px-2 py-1 text-sm">
                                        <option value="ping">ping</option>
                                        <option value="user-defined">user-defined</option>
                                    </select>
                                    <span v-else>{{ test.type }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="test.target" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" placeholder="8.8.8.8" />
                                    <span v-else>{{ test.target || '---' }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="test.resp_time" type="number" min="1" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ test.resp_time || '---' }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="test.ttl_limit" type="number" min="1" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ test.ttl_limit || '---' }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="test.test_script" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ test.test_script || '---' }}</span>
                                </td>
                                <td v-if="editing" class="px-3 py-2 text-right">
                                    <button @click="removeTest(ihIdx, tIdx)" class="text-red-500 hover:text-red-700 text-xs">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-xs text-gray-400">No health tests configured.</p>
                </div>
            </div>
        </div>

        <!-- Rules -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Rules</h2>
                <button v-if="editing" @click="addRule" class="text-xs text-primary-600 hover:text-primary-800">+ Add Rule</button>
            </div>

            <div v-if="!rules.length" class="p-5 text-center text-sm text-gray-400">
                No rules configured.
                <button v-if="!editing" @click="editing = true; addRule()" class="ml-1 text-primary-600 hover:underline">Add one</button>
            </div>

            <div v-for="(rule, rIdx) in rules" :key="rIdx" class="p-5 border-b border-gray-100 dark:border-gray-700 last:border-0">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-medium text-gray-700">
                        Rule {{ rule.number }}
                        <span v-if="rule.description && !editing" class="text-gray-400 ml-2">{{ rule.description }}</span>
                    </h3>
                    <button v-if="editing" @click="removeRule(rIdx)" class="text-red-500 hover:text-red-700 text-xs">Remove</button>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Rule Number</label>
                        <input v-if="editing" v-model.number="rule.number" type="number" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ rule.number }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Description</label>
                        <input v-if="editing" v-model="rule.description" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ rule.description || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Protocol</label>
                        <input v-if="editing" v-model="rule.protocol" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="tcp" />
                        <span v-else class="text-sm text-gray-700">{{ rule.protocol || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Inbound Interface</label>
                        <input v-if="editing" v-model="rule.inbound_interface" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="eth0" />
                        <span v-else class="text-sm text-gray-700">{{ rule.inbound_interface || '---' }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Source Address</label>
                        <input v-if="editing" v-model="rule.source_address" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="0.0.0.0/0" />
                        <span v-else class="text-sm text-gray-700">{{ rule.source_address || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Source Port</label>
                        <input v-if="editing" v-model="rule.source_port" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ rule.source_port || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Destination Address</label>
                        <input v-if="editing" v-model="rule.destination_address" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="0.0.0.0/0" />
                        <span v-else class="text-sm text-gray-700">{{ rule.destination_address || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Destination Port</label>
                        <input v-if="editing" v-model="rule.destination_port" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ rule.destination_port || '---' }}</span>
                    </div>
                </div>

                <div class="flex gap-6 mb-4">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" v-model="rule.failover" :disabled="!editing" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                        Failover
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" v-model="rule.exclude" :disabled="!editing" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                        Exclude
                    </label>
                </div>

                <!-- Limit -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Limit Burst</label>
                        <input v-if="editing" v-model="rule.limit_burst" type="number" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                        <span v-else class="text-sm text-gray-700">{{ rule.limit_burst || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Limit Period</label>
                        <input v-if="editing" v-model="rule.limit_period" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="seconds" />
                        <span v-else class="text-sm text-gray-700">{{ rule.limit_period || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Limit Rate</label>
                        <input v-if="editing" v-model="rule.limit_rate" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="5/second" />
                        <span v-else class="text-sm text-gray-700">{{ rule.limit_rate || '---' }}</span>
                    </div>
                    <div>
                        <label class="text-xs font-medium text-gray-500 block mb-1">Limit Threshold</label>
                        <select v-if="editing" v-model="rule.limit_threshold" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                            <option value="">--</option>
                            <option value="above">above</option>
                            <option value="below">below</option>
                        </select>
                        <span v-else class="text-sm text-gray-700">{{ rule.limit_threshold || '---' }}</span>
                    </div>
                </div>

                <!-- Rule Interfaces -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Outbound Interfaces</h4>
                        <button v-if="editing" @click="addRuleInterface(rIdx)" class="text-xs text-primary-600 hover:text-primary-800">+ Add Interface</button>
                    </div>
                    <table v-if="rule.interfaces.length" class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Interface</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Weight</th>
                                <th v-if="editing" class="w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="(iface, iIdx) in rule.interfaces" :key="iIdx">
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="iface.name" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" placeholder="eth0" />
                                    <span v-else>{{ iface.name }}</span>
                                </td>
                                <td class="px-3 py-2">
                                    <input v-if="editing" v-model="iface.weight" type="number" min="1" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                    <span v-else>{{ iface.weight || '---' }}</span>
                                </td>
                                <td v-if="editing" class="px-3 py-2 text-right">
                                    <button @click="removeRuleInterface(rIdx, iIdx)" class="text-red-500 hover:text-red-700 text-xs">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-xs text-gray-400">No outbound interfaces configured.</p>
                </div>
            </div>
        </div>

        <!-- Raw Config -->
        <div v-if="!editing && wanConfig && Object.keys(wanConfig).length" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(wanConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
