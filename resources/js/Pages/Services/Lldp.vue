<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    lldpConfig: Object,
    neighbors: Array,
    error: String,
});

const editing = ref(false);

function toArray(val) {
    if (!val) return [];
    if (Array.isArray(val)) return [...val];
    if (typeof val === 'object') return Object.keys(val);
    return [val];
}

const interfaces = ref(toArray(props.lldpConfig?.interface));
const managementAddress = ref(props.lldpConfig?.['management-address'] || '');
const snmpEnable = ref(props.lldpConfig?.snmp?.enable !== undefined);

const legacyProtocols = ref({
    cdp: !!props.lldpConfig?.['legacy-protocols']?.cdp !== undefined && props.lldpConfig?.['legacy-protocols']?.cdp !== undefined,
    edp: !!props.lldpConfig?.['legacy-protocols']?.edp !== undefined && props.lldpConfig?.['legacy-protocols']?.edp !== undefined,
    fdp: !!props.lldpConfig?.['legacy-protocols']?.fdp !== undefined && props.lldpConfig?.['legacy-protocols']?.fdp !== undefined,
    sonmp: !!props.lldpConfig?.['legacy-protocols']?.sonmp !== undefined && props.lldpConfig?.['legacy-protocols']?.sonmp !== undefined,
});

// Simplify: check if legacy-protocols has each key
const lp = props.lldpConfig?.['legacy-protocols'] || {};
legacyProtocols.value = {
    cdp: lp.cdp !== undefined,
    edp: lp.edp !== undefined,
    fdp: lp.fdp !== undefined,
    sonmp: lp.sonmp !== undefined,
};

function addInterface() {
    interfaces.value.push('');
}

function removeInterface(idx) {
    interfaces.value.splice(idx, 1);
}

function refresh() {
    router.reload({ only: ['neighbors'] });
}

function save() {
    const enabledProtocols = Object.entries(legacyProtocols.value)
        .filter(([, v]) => v)
        .map(([k]) => k);

    router.put(route('services.lldp.update'), {
        interfaces: interfaces.value.filter(v => v),
        management_address: managementAddress.value || null,
        snmp_enable: snmpEnable.value,
        legacy_protocols: enabledProtocols,
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">LLDP Service</h1>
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

        <!-- LLDP Neighbors (Status) -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">LLDP Neighbors</h2>
                <button
                    @click="refresh"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200"
                >
                    Refresh
                </button>
            </div>
            <div class="overflow-x-auto">
                <table v-if="neighbors && neighbors.length" class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100">
                            <th class="text-left px-5 py-3 font-medium text-gray-500">Device ID</th>
                            <th class="text-left px-5 py-3 font-medium text-gray-500">Local Interface</th>
                            <th class="text-left px-5 py-3 font-medium text-gray-500">Protocol</th>
                            <th class="text-left px-5 py-3 font-medium text-gray-500">Capabilities</th>
                            <th class="text-left px-5 py-3 font-medium text-gray-500">Platform</th>
                            <th class="text-left px-5 py-3 font-medium text-gray-500">Port ID</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(n, idx) in neighbors" :key="idx" class="border-b border-gray-50 hover:bg-gray-50">
                            <td class="px-5 py-3 font-mono text-gray-900">{{ n.device_id }}</td>
                            <td class="px-5 py-3 font-mono text-gray-700">{{ n.local_interface }}</td>
                            <td class="px-5 py-3 text-gray-700">{{ n.protocol }}</td>
                            <td class="px-5 py-3">
                                <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full bg-blue-100 text-blue-700">
                                    {{ n.capabilities }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-gray-700">{{ n.platform }}</td>
                            <td class="px-5 py-3 font-mono text-gray-700">{{ n.port_id }}</td>
                        </tr>
                    </tbody>
                </table>
                <div v-else class="px-5 py-8 text-center text-sm text-gray-400">
                    No LLDP neighbors discovered.
                </div>
            </div>
        </div>

        <!-- Configuration -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <!-- Interfaces -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Interfaces</h3>
                    <button v-if="editing" @click="addInterface" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                </div>
                <div v-for="(iface, idx) in interfaces" :key="idx" class="flex items-center gap-2 mb-2">
                    <input
                        v-if="editing"
                        v-model="interfaces[idx]"
                        class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm"
                        placeholder="eth0 or all"
                    />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ iface }}</span>
                    <button v-if="editing" @click="removeInterface(idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!interfaces.length" class="text-xs text-gray-400">No interfaces configured. Use "all" to enable on all interfaces.</p>
            </div>

            <!-- Management Address -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 text-sm mb-3">Management Address</h3>
                <input
                    v-if="editing"
                    v-model="managementAddress"
                    type="text"
                    class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm"
                    placeholder="e.g. 192.168.1.1"
                />
                <span v-else class="text-sm text-gray-700 font-mono">
                    {{ managementAddress || 'Not configured' }}
                </span>
            </div>

            <!-- SNMP Enable -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 text-sm mb-3">SNMP</h3>
                <div v-if="editing" class="flex items-center gap-3">
                    <button
                        @click="snmpEnable = !snmpEnable"
                        class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors"
                        :class="snmpEnable ? 'bg-green-500' : 'bg-gray-300'"
                    >
                        <span
                            class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                            :class="snmpEnable ? 'translate-x-6' : 'translate-x-1'"
                        ></span>
                    </button>
                    <span class="text-sm text-gray-700">{{ snmpEnable ? 'Enabled' : 'Disabled' }}</span>
                </div>
                <span v-else class="text-sm" :class="snmpEnable ? 'text-green-600' : 'text-gray-500'">
                    {{ snmpEnable ? 'Enabled' : 'Disabled' }}
                </span>
            </div>

            <!-- Legacy Protocols -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 text-sm mb-3">Legacy Protocols</h3>
                <div class="space-y-2">
                    <label v-for="proto in ['cdp', 'edp', 'fdp', 'sonmp']" :key="proto" class="flex items-center gap-3">
                        <input
                            v-if="editing"
                            type="checkbox"
                            v-model="legacyProtocols[proto]"
                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                        />
                        <span v-else class="w-4 text-center">
                            <span v-if="legacyProtocols[proto]" class="text-green-600 text-sm font-bold">&#10003;</span>
                            <span v-else class="text-gray-300 text-sm">&#8212;</span>
                        </span>
                        <span class="text-sm text-gray-700 uppercase font-mono">{{ proto }}</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Raw Config -->
        <div v-if="!editing && lldpConfig && Object.keys(lldpConfig).length" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(lldpConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
