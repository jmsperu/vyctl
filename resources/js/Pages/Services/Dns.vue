<script setup>
import { ref, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    dnsConfig: Object,
    error: String,
});

const editing = ref(false);

const showStats = ref(false);
const statsData = ref(null);
const statsRaw = ref(null);
const topDomains = ref([]);
const statsLoading = ref(false);
const statsError = ref(null);
const autoRefreshStats = ref(false);
let statsTimer = null;

async function fetchDnsStats() {
    statsLoading.value = true;
    statsError.value = null;
    try {
        const res = await axios.get(route('services.dns.stats'));
        statsData.value = res.data.stats || null;
        statsRaw.value = res.data.raw || null;
        topDomains.value = res.data.topDomains || [];
    } catch (e) {
        statsData.value = null;
        statsError.value = e.response?.data?.error || e.message;
    } finally {
        statsLoading.value = false;
    }
}

function toggleStats() {
    showStats.value = !showStats.value;
    if (showStats.value && !statsData.value) fetchDnsStats();
}

function toggleAutoRefreshStats() {
    autoRefreshStats.value = !autoRefreshStats.value;
    if (autoRefreshStats.value) {
        fetchDnsStats();
        statsTimer = setInterval(fetchDnsStats, 5000);
    } else {
        clearInterval(statsTimer);
        statsTimer = null;
    }
}

onUnmounted(() => {
    if (statsTimer) clearInterval(statsTimer);
});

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

// DNS Provider Presets
const dnsPresets = [
    { name: 'Cloudflare', servers: ['1.1.1.1', '1.0.0.1'], desc: 'Fast, privacy-focused' },
    { name: 'Cloudflare (Malware)', servers: ['1.1.1.2', '1.0.0.2'], desc: 'Blocks malware' },
    { name: 'Cloudflare (Family)', servers: ['1.1.1.3', '1.0.0.3'], desc: 'Blocks malware + adult' },
    { name: 'Google', servers: ['8.8.8.8', '8.8.4.4'], desc: 'Google Public DNS' },
    { name: 'Quad9', servers: ['9.9.9.9', '149.112.112.112'], desc: 'Security-focused, blocks threats' },
    { name: 'Quad9 (Unsecured)', servers: ['9.9.9.10', '149.112.112.10'], desc: 'No blocking' },
    { name: 'OpenDNS', servers: ['208.67.222.222', '208.67.220.220'], desc: 'Cisco Umbrella' },
    { name: 'OpenDNS Family', servers: ['208.67.222.123', '208.67.220.123'], desc: 'Blocks adult content' },
    { name: 'AdGuard', servers: ['94.140.14.14', '94.140.15.15'], desc: 'Blocks ads & trackers' },
    { name: 'AdGuard Family', servers: ['94.140.14.15', '94.140.15.16'], desc: 'Blocks ads + adult' },
    { name: 'CleanBrowsing (Security)', servers: ['185.228.168.9', '185.228.169.9'], desc: 'Blocks phishing & malware' },
    { name: 'CleanBrowsing (Family)', servers: ['185.228.168.168', '185.228.169.168'], desc: 'Blocks adult + mixed' },
    { name: 'Comodo Secure', servers: ['8.26.56.26', '8.20.247.20'], desc: 'Blocks malware & phishing' },
    { name: 'NextDNS', servers: ['45.90.28.0', '45.90.30.0'], desc: 'Customizable (needs config ID)' },
    { name: 'Verisign', servers: ['64.6.64.6', '64.6.65.6'], desc: 'Stability & security' },
    { name: 'Level3 / CenturyLink', servers: ['4.2.2.1', '4.2.2.2'], desc: 'Enterprise-grade' },
    { name: 'Control D', servers: ['76.76.2.0', '76.76.10.0'], desc: 'Customizable DNS' },
    { name: 'Mullvad', servers: ['194.242.2.2'], desc: 'Privacy, no logging' },
];

const showPresets = ref(false);

function applyDnsPreset(preset) {
    // Add preset servers without duplicating
    for (const server of preset.servers) {
        if (!nameServers.value.includes(server)) {
            nameServers.value.push(server);
        }
    }
    showPresets.value = false;
}

function replaceWithPreset(preset) {
    nameServers.value = [...preset.servers];
    showPresets.value = false;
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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">DNS Forwarding</h1>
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

        <!-- Statistics -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <button @click="toggleStats" class="w-full px-5 py-3 flex items-center justify-between text-left hover:bg-gray-50 transition-colors">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">DNS Forwarding Statistics</h3>
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': showStats }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </div>
            </button>
            <div v-if="showStats" class="px-5 pb-5">
                <!-- Controls -->
                <div class="flex items-center gap-3 mb-4">
                    <button
                        @click="fetchDnsStats"
                        :disabled="statsLoading"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 disabled:opacity-50"
                    >
                        {{ statsLoading ? 'Loading...' : 'Refresh' }}
                    </button>
                    <label class="flex items-center gap-1.5 text-xs text-gray-600 cursor-pointer">
                        <input type="checkbox" :checked="autoRefreshStats" @change="toggleAutoRefreshStats" class="rounded border-gray-300 text-primary-600" />
                        Auto-refresh (5s)
                    </label>
                </div>

                <div v-if="statsError" class="text-sm text-red-600 mb-4">{{ statsError }}</div>

                <!-- Stats Cards -->
                <div v-if="statsData" class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                    <div class="bg-blue-50 rounded-lg p-4 border border-blue-100">
                        <div class="text-xs text-blue-600 font-medium uppercase tracking-wide">Total Queries</div>
                        <div class="text-2xl font-bold text-blue-900 mt-1">{{ statsData.total_queries != null ? statsData.total_queries.toLocaleString() : '-' }}</div>
                    </div>
                    <div class="bg-green-50 rounded-lg p-4 border border-green-100">
                        <div class="text-xs text-green-600 font-medium uppercase tracking-wide">Cache Hits</div>
                        <div class="text-2xl font-bold text-green-900 mt-1">{{ statsData.cache_hits != null ? statsData.cache_hits.toLocaleString() : '-' }}</div>
                    </div>
                    <div class="bg-amber-50 rounded-lg p-4 border border-amber-100">
                        <div class="text-xs text-amber-600 font-medium uppercase tracking-wide">Cache Hit Rate</div>
                        <div class="text-2xl font-bold text-amber-900 mt-1">{{ statsData.cache_hit_rate != null ? statsData.cache_hit_rate + '%' : '-' }}</div>
                    </div>
                    <div class="bg-red-50 rounded-lg p-4 border border-red-100">
                        <div class="text-xs text-red-600 font-medium uppercase tracking-wide">Cache Misses</div>
                        <div class="text-2xl font-bold text-red-900 mt-1">{{ statsData.cache_misses != null ? statsData.cache_misses.toLocaleString() : '-' }}</div>
                    </div>
                </div>

                <!-- Upstream Servers -->
                <div v-if="statsData && statsData.upstreams && statsData.upstreams.length" class="mb-4">
                    <h4 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-2">Upstream Servers</h4>
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-4 py-2 font-medium text-gray-500">Server</th>
                                <th class="text-right px-4 py-2 font-medium text-gray-500">Queries</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(upstream, idx) in statsData.upstreams" :key="idx" class="hover:bg-gray-50">
                                <td class="px-4 py-2 text-gray-700 font-mono text-xs">{{ upstream.server }}</td>
                                <td class="px-4 py-2 text-right text-gray-700">{{ upstream.queries.toLocaleString() }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Top Domains -->
                <div v-if="topDomains.length" class="mb-4">
                    <h4 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-2">Top Queried Domains</h4>
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="text-left px-4 py-2 font-medium text-gray-500">Domain</th>
                                <th class="text-right px-4 py-2 font-medium text-gray-500">Queries</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(d, idx) in topDomains" :key="idx" class="hover:bg-gray-50">
                                <td class="px-4 py-2 text-gray-700 font-mono text-xs">{{ d.domain }}</td>
                                <td class="px-4 py-2 text-right text-gray-700">{{ d.count.toLocaleString() }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Raw Output -->
                <details v-if="statsRaw" class="mt-3">
                    <summary class="text-xs text-gray-500 cursor-pointer hover:text-gray-700">Raw Output</summary>
                    <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 rounded-lg p-4 mt-2">{{ statsRaw }}</pre>
                </details>

                <div v-if="!statsData && !statsLoading && !statsError" class="text-sm text-gray-400">No statistics available. Click Refresh to fetch.</div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
            <!-- Listen Addresses -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Listen Addresses</h3>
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
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Allow From</h3>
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
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Name Servers</h3>
                    <div class="flex items-center gap-2">
                        <div v-if="editing" class="relative">
                            <button @click="showPresets = !showPresets" class="px-2.5 py-1 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z" />
                                </svg>
                                DNS Presets
                                <svg class="w-3 h-3 transition-transform" :class="{ 'rotate-180': showPresets }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                            </button>
                            <div v-if="showPresets" class="absolute right-0 z-50 mt-1 w-80 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-600 shadow-xl max-h-80 overflow-y-auto">
                                <div class="px-3 py-2 border-b border-gray-100 dark:border-gray-700">
                                    <p class="text-[10px] text-gray-400 uppercase tracking-wide font-medium">Click to add, hold Shift+click to replace all</p>
                                </div>
                                <button
                                    v-for="(preset, idx) in dnsPresets"
                                    :key="idx"
                                    type="button"
                                    @click.exact="applyDnsPreset(preset)"
                                    @click.shift="replaceWithPreset(preset)"
                                    class="w-full text-left px-3 py-2 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors border-b border-gray-50 dark:border-gray-700 last:border-b-0"
                                >
                                    <div class="flex items-center justify-between">
                                        <div>
                                            <span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ preset.name }}</span>
                                            <span class="text-[10px] text-gray-400 ml-1.5">{{ preset.desc }}</span>
                                        </div>
                                    </div>
                                    <div class="text-xs text-gray-500 font-mono mt-0.5">{{ preset.servers.join(', ') }}</div>
                                </button>
                            </div>
                        </div>
                        <button v-if="editing" @click="addListItem(nameServers)" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                    </div>
                </div>
                <div v-for="(ns, idx) in nameServers" :key="idx" class="flex items-center gap-2 mb-2">
                    <input v-if="editing" v-model="nameServers[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="8.8.8.8" />
                    <span v-else class="text-sm text-gray-700 dark:text-gray-200 font-mono">{{ ns }}</span>
                    <button v-if="editing" @click="removeListItem(nameServers, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!nameServers.length" class="text-xs text-gray-400">None configured.</p>
            </div>

            <!-- Cache Size -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Cache Size</h3>
                <input v-if="editing" v-model="cacheSize" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="10000" />
                <span v-else class="text-sm text-gray-700">{{ cacheSize || 'Default' }}</span>
            </div>
        </div>

        <!-- Authoritative Domains -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Authoritative Domains</h2>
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
        <div v-if="!editing && dnsConfig && Object.keys(dnsConfig).length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(dnsConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
