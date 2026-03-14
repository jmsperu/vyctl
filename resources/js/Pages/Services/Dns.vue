<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    dnsConfig: Object,
    error: String,
});

const editing = ref(false);

function toArray(val) {
    if (!val) return [];
    if (Array.isArray(val)) return [...val];
    if (typeof val === 'object') return Object.keys(val);
    return [val];
}

const listenAddresses = ref(toArray(props.dnsConfig?.['listen-address']));
const allowFrom = ref(toArray(props.dnsConfig?.['allow-from']));
const nameServers = ref(toArray(props.dnsConfig?.['name-server']));
const cacheSize = ref(props.dnsConfig?.['cache-size'] || '');

const domains = ref(buildDomains(props.dnsConfig?.['authoritative-domain']));

function buildDomains(data) {
    if (!data) return [];
    return Object.entries(data).map(([name, config]) => {
        const records = [];
        if (config?.records) {
            for (const [type, recs] of Object.entries(config.records)) {
                for (const [recName, recData] of Object.entries(recs)) {
                    records.push({ name: recName, type, value: recData?.value || '' });
                }
            }
        }
        return { name, records };
    });
}

function addListItem(arr) {
    arr.push('');
}

function removeListItem(arr, idx) {
    arr.splice(idx, 1);
}

function addDomain() {
    domains.value.push({ name: '', records: [] });
}

function removeDomain(idx) {
    domains.value.splice(idx, 1);
}

function addRecord(domIdx) {
    domains.value[domIdx].records.push({ name: '', type: 'a', value: '' });
}

function removeRecord(domIdx, recIdx) {
    domains.value[domIdx].records.splice(recIdx, 1);
}

function save() {
    router.put(route('services.dns.update'), {
        listen_addresses: listenAddresses.value.filter(v => v),
        allow_from: allowFrom.value.filter(v => v),
        name_servers: nameServers.value.filter(v => v),
        cache_size: cacheSize.value || null,
        domains: domains.value,
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">DNS Forwarding</h1>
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

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
            <!-- Listen Addresses -->
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 text-sm">Listen Addresses</h3>
                    <button v-if="editing" @click="addListItem(listenAddresses)" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                </div>
                <div v-for="(addr, idx) in listenAddresses" :key="idx" class="flex items-center gap-2 mb-2">
                    <input v-if="editing" v-model="listenAddresses[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="0.0.0.0" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ addr }}</span>
                    <button v-if="editing" @click="removeListItem(listenAddresses, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!listenAddresses.length" class="text-xs text-gray-400">None configured.</p>
            </div>

            <!-- Allow From -->
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 text-sm">Allow From</h3>
                    <button v-if="editing" @click="addListItem(allowFrom)" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                </div>
                <div v-for="(cidr, idx) in allowFrom" :key="idx" class="flex items-center gap-2 mb-2">
                    <input v-if="editing" v-model="allowFrom[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="10.0.0.0/8" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ cidr }}</span>
                    <button v-if="editing" @click="removeListItem(allowFrom, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!allowFrom.length" class="text-xs text-gray-400">None configured.</p>
            </div>

            <!-- Name Servers -->
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 text-sm">Name Servers</h3>
                    <button v-if="editing" @click="addListItem(nameServers)" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                </div>
                <div v-for="(ns, idx) in nameServers" :key="idx" class="flex items-center gap-2 mb-2">
                    <input v-if="editing" v-model="nameServers[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="8.8.8.8" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ ns }}</span>
                    <button v-if="editing" @click="removeListItem(nameServers, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!nameServers.length" class="text-xs text-gray-400">None configured.</p>
            </div>

            <!-- Cache Size -->
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <h3 class="font-semibold text-gray-900 text-sm mb-3">Cache Size</h3>
                <input v-if="editing" v-model="cacheSize" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="10000" />
                <span v-else class="text-sm text-gray-700">{{ cacheSize || 'Default' }}</span>
            </div>
        </div>

        <!-- Authoritative Domains -->
        <div class="bg-white rounded-xl border border-gray-200 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900">Authoritative Domains</h2>
                <button v-if="editing" @click="addDomain" class="text-xs text-primary-600 hover:text-primary-800">+ Add Domain</button>
            </div>
            <div v-for="(domain, dIdx) in domains" :key="dIdx" class="p-5 border-b border-gray-100 last:border-0">
                <div class="flex items-center justify-between mb-3">
                    <input v-if="editing" v-model="domain.name" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm w-64" placeholder="example.com" />
                    <h3 v-else class="text-sm font-medium text-gray-700">{{ domain.name }}</h3>
                    <div class="flex gap-2">
                        <button v-if="editing" @click="addRecord(dIdx)" class="text-xs text-primary-600 hover:text-primary-800">+ Record</button>
                        <button v-if="editing" @click="removeDomain(dIdx)" class="text-xs text-red-500 hover:text-red-700">Remove</button>
                    </div>
                </div>
                <table v-if="domain.records.length" class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="text-left px-3 py-2 font-medium text-gray-500">Name</th>
                            <th class="text-left px-3 py-2 font-medium text-gray-500">Type</th>
                            <th class="text-left px-3 py-2 font-medium text-gray-500">Value</th>
                            <th v-if="editing" class="w-16"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="(rec, rIdx) in domain.records" :key="rIdx">
                            <td class="px-3 py-2">
                                <input v-if="editing" v-model="rec.name" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                <span v-else>{{ rec.name }}</span>
                            </td>
                            <td class="px-3 py-2">
                                <select v-if="editing" v-model="rec.type" class="border border-gray-300 rounded px-2 py-1 text-sm">
                                    <option value="a">A</option>
                                    <option value="aaaa">AAAA</option>
                                    <option value="cname">CNAME</option>
                                    <option value="mx">MX</option>
                                    <option value="txt">TXT</option>
                                    <option value="ns">NS</option>
                                </select>
                                <span v-else class="uppercase">{{ rec.type }}</span>
                            </td>
                            <td class="px-3 py-2">
                                <input v-if="editing" v-model="rec.value" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" />
                                <span v-else class="font-mono">{{ rec.value }}</span>
                            </td>
                            <td v-if="editing" class="px-3 py-2 text-right">
                                <button @click="removeRecord(dIdx, rIdx)" class="text-red-500 hover:text-red-700 text-xs">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="text-xs text-gray-400">No records.</p>
            </div>
            <div v-if="!domains.length" class="p-5 text-center text-xs text-gray-400">
                No authoritative domains configured.
            </div>
        </div>

        <!-- Raw Config -->
        <div v-if="!editing && dnsConfig && Object.keys(dnsConfig).length" class="bg-white rounded-xl border border-gray-200">
            <div class="px-5 py-4 border-b border-gray-200">
                <h2 class="font-semibold text-gray-900">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(dnsConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
