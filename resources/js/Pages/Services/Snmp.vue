<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    snmpConfig: Object,
    error: String,
});

const editing = ref(false);
const showV3 = ref(false);

function toArray(val) {
    if (!val) return [];
    if (Array.isArray(val)) return [...val];
    if (typeof val === 'object') return Object.keys(val);
    return [val];
}

// General
const contact = ref(props.snmpConfig?.contact || '');
const location = ref(props.snmpConfig?.location || '');

// Listen addresses
const listenAddresses = ref(buildListenAddresses(props.snmpConfig?.['listen-address']));

function buildListenAddresses(data) {
    if (!data) return [];
    if (typeof data !== 'object') return [{ address: String(data), port: '' }];
    return Object.entries(data).map(([addr, config]) => ({
        address: addr,
        port: config?.port || '',
    }));
}

// Communities
const communities = ref(buildCommunities(props.snmpConfig?.community));

function buildCommunities(data) {
    if (!data) return [];
    return Object.entries(data).map(([name, config]) => ({
        name,
        authorization: config?.authorization || 'ro',
        networks: toArray(config?.network),
    }));
}

// Trap targets
const trapTargets = ref(buildTrapTargets(props.snmpConfig?.['trap-target']));

function buildTrapTargets(data) {
    if (!data) return [];
    return Object.entries(data).map(([addr, config]) => ({
        address: addr,
        community: config?.community || '',
        port: config?.port || '',
    }));
}

// SNMPv3 users
const v3Users = ref(buildV3Users(props.snmpConfig?.v3?.user));

function buildV3Users(data) {
    if (!data) return [];
    return Object.entries(data).map(([username, config]) => ({
        username,
        auth_type: config?.auth?.type || 'sha',
        auth_password: '',
        privacy_type: config?.privacy?.type || 'aes',
        privacy_password: '',
        mode: config?.mode || 'ro',
    }));
}

// Check if v3 has any data
if (v3Users.value.length > 0) {
    showV3.value = true;
}

// Add/remove helpers
function addListenAddress() {
    listenAddresses.value.push({ address: '', port: '' });
}

function removeListenAddress(idx) {
    listenAddresses.value.splice(idx, 1);
}

function addCommunity() {
    communities.value.push({ name: '', authorization: 'ro', networks: [] });
}

function removeCommunity(idx) {
    communities.value.splice(idx, 1);
}

function addNetwork(commIdx) {
    communities.value[commIdx].networks.push('');
}

function removeNetwork(commIdx, netIdx) {
    communities.value[commIdx].networks.splice(netIdx, 1);
}

function addTrapTarget() {
    trapTargets.value.push({ address: '', community: '', port: '162' });
}

function removeTrapTarget(idx) {
    trapTargets.value.splice(idx, 1);
}

function addV3User() {
    v3Users.value.push({
        username: '',
        auth_type: 'sha',
        auth_password: '',
        privacy_type: 'aes',
        privacy_password: '',
        mode: 'ro',
    });
}

function removeV3User(idx) {
    v3Users.value.splice(idx, 1);
}

function save() {
    router.put(route('services.snmp.update'), {
        contact: contact.value || null,
        location: location.value || null,
        listen_addresses: listenAddresses.value.filter(l => l.address),
        communities: communities.value.filter(c => c.name),
        trap_targets: trapTargets.value.filter(t => t.address),
        v3_users: v3Users.value.filter(u => u.username),
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">SNMP</h1>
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

        <!-- General Settings -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 text-sm mb-3">Contact</h3>
                <input
                    v-if="editing"
                    v-model="contact"
                    class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm"
                    placeholder="admin@example.com"
                />
                <span v-else class="text-sm text-gray-700">{{ contact || 'Not set' }}</span>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 text-sm mb-3">Location</h3>
                <input
                    v-if="editing"
                    v-model="location"
                    class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm"
                    placeholder="Server Room, Building A"
                />
                <span v-else class="text-sm text-gray-700">{{ location || 'Not set' }}</span>
            </div>
        </div>

        <!-- Listen Addresses -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Listen Addresses</h2>
                <button v-if="editing" @click="addListenAddress" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
            </div>
            <div class="p-5">
                <div v-for="(listen, idx) in listenAddresses" :key="idx" class="flex items-center gap-2 mb-2">
                    <template v-if="editing">
                        <input v-model="listen.address" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="0.0.0.0" />
                        <input v-model="listen.port" class="w-24 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="161" />
                        <button @click="removeListenAddress(idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                    </template>
                    <template v-else>
                        <span class="text-sm text-gray-700 font-mono">{{ listen.address }}<span v-if="listen.port">:{{ listen.port }}</span></span>
                    </template>
                </div>
                <p v-if="!listenAddresses.length" class="text-xs text-gray-400">None configured.</p>
            </div>
        </div>

        <!-- Communities (SNMPv2c) -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Communities (SNMPv2c)</h2>
                <button v-if="editing" @click="addCommunity" class="text-xs text-primary-600 hover:text-primary-800">+ Add Community</button>
            </div>
            <div v-if="communities.length">
                <div v-for="(comm, cIdx) in communities" :key="cIdx" class="p-5 border-b border-gray-100 dark:border-gray-700 last:border-0">
                    <div class="flex items-center gap-3 mb-3">
                        <template v-if="editing">
                            <input v-model="comm.name" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm w-48" placeholder="public" />
                            <select v-model="comm.authorization" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                                <option value="ro">Read Only (ro)</option>
                                <option value="rw">Read Write (rw)</option>
                            </select>
                            <button @click="removeCommunity(cIdx)" class="text-xs text-red-500 hover:text-red-700 ml-auto">Remove</button>
                        </template>
                        <template v-else>
                            <span class="text-sm font-medium text-gray-900 font-mono">{{ comm.name }}</span>
                            <span class="text-xs px-2 py-0.5 rounded-full" :class="comm.authorization === 'rw' ? 'bg-amber-100 text-amber-700' : 'bg-blue-100 text-blue-700'">
                                {{ comm.authorization === 'rw' ? 'Read/Write' : 'Read Only' }}
                            </span>
                        </template>
                    </div>
                    <!-- Networks -->
                    <div class="ml-4">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">Allowed Networks</span>
                            <button v-if="editing" @click="addNetwork(cIdx)" class="text-xs text-primary-600 hover:text-primary-800">+ Add Network</button>
                        </div>
                        <div v-for="(net, nIdx) in comm.networks" :key="nIdx" class="flex items-center gap-2 mb-1">
                            <input v-if="editing" v-model="comm.networks[nIdx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="10.0.0.0/8" />
                            <span v-else class="text-sm text-gray-700 font-mono">{{ net }}</span>
                            <button v-if="editing" @click="removeNetwork(cIdx, nIdx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                        </div>
                        <p v-if="!comm.networks.length" class="text-xs text-gray-400">No network restrictions.</p>
                    </div>
                </div>
            </div>
            <div v-else class="p-5 text-center text-xs text-gray-400">
                No communities configured.
            </div>
        </div>

        <!-- Trap Targets -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Trap Targets</h2>
                <button v-if="editing" @click="addTrapTarget" class="text-xs text-primary-600 hover:text-primary-800">+ Add Target</button>
            </div>
            <div v-if="trapTargets.length">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="text-left px-5 py-2 font-medium text-gray-500">Address</th>
                            <th class="text-left px-5 py-2 font-medium text-gray-500">Community</th>
                            <th class="text-left px-5 py-2 font-medium text-gray-500">Port</th>
                            <th v-if="editing" class="w-16"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="(trap, idx) in trapTargets" :key="idx">
                            <td class="px-5 py-2">
                                <input v-if="editing" v-model="trap.address" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" placeholder="10.0.0.1" />
                                <span v-else class="font-mono">{{ trap.address }}</span>
                            </td>
                            <td class="px-5 py-2">
                                <input v-if="editing" v-model="trap.community" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" placeholder="public" />
                                <span v-else class="font-mono">{{ trap.community || '-' }}</span>
                            </td>
                            <td class="px-5 py-2">
                                <input v-if="editing" v-model="trap.port" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" placeholder="162" />
                                <span v-else>{{ trap.port || '162' }}</span>
                            </td>
                            <td v-if="editing" class="px-5 py-2 text-right">
                                <button @click="removeTrapTarget(idx)" class="text-red-500 hover:text-red-700 text-xs">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="p-5 text-center text-xs text-gray-400">
                No trap targets configured.
            </div>
        </div>

        <!-- SNMPv3 Section -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <button @click="showV3 = !showV3" class="flex items-center gap-2">
                    <svg
                        class="w-4 h-4 text-gray-500 transition-transform"
                        :class="{ 'rotate-90': showV3 }"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">SNMPv3 Users</h2>
                    <span class="text-xs text-gray-400">(Advanced)</span>
                </button>
                <button v-if="editing && showV3" @click="addV3User" class="text-xs text-primary-600 hover:text-primary-800">+ Add User</button>
            </div>
            <div v-if="showV3">
                <div v-if="v3Users.length">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-5 py-2 font-medium text-gray-500">Username</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500">Auth Type</th>
                                <th v-if="editing" class="text-left px-5 py-2 font-medium text-gray-500">Auth Password</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500">Privacy Type</th>
                                <th v-if="editing" class="text-left px-5 py-2 font-medium text-gray-500">Privacy Password</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500">Mode</th>
                                <th v-if="editing" class="w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="(user, idx) in v3Users" :key="idx">
                                <td class="px-5 py-2">
                                    <input v-if="editing" v-model="user.username" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" placeholder="snmpuser" />
                                    <span v-else class="font-mono">{{ user.username }}</span>
                                </td>
                                <td class="px-5 py-2">
                                    <select v-if="editing" v-model="user.auth_type" class="border border-gray-300 rounded px-2 py-1 text-sm">
                                        <option value="md5">MD5</option>
                                        <option value="sha">SHA</option>
                                    </select>
                                    <span v-else class="uppercase">{{ user.auth_type }}</span>
                                </td>
                                <td v-if="editing" class="px-5 py-2">
                                    <input v-model="user.auth_password" type="password" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" placeholder="password" />
                                </td>
                                <td class="px-5 py-2">
                                    <select v-if="editing" v-model="user.privacy_type" class="border border-gray-300 rounded px-2 py-1 text-sm">
                                        <option value="des">DES</option>
                                        <option value="aes">AES</option>
                                    </select>
                                    <span v-else class="uppercase">{{ user.privacy_type }}</span>
                                </td>
                                <td v-if="editing" class="px-5 py-2">
                                    <input v-model="user.privacy_password" type="password" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" placeholder="password" />
                                </td>
                                <td class="px-5 py-2">
                                    <select v-if="editing" v-model="user.mode" class="border border-gray-300 rounded px-2 py-1 text-sm">
                                        <option value="ro">Read Only</option>
                                        <option value="rw">Read Write</option>
                                    </select>
                                    <span v-else>{{ user.mode === 'rw' ? 'Read/Write' : 'Read Only' }}</span>
                                </td>
                                <td v-if="editing" class="px-5 py-2 text-right">
                                    <button @click="removeV3User(idx)" class="text-red-500 hover:text-red-700 text-xs">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="p-5 text-center text-xs text-gray-400">
                    No SNMPv3 users configured.
                </div>
            </div>
        </div>

        <!-- Raw Config -->
        <div v-if="!editing && snmpConfig && Object.keys(snmpConfig).length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(snmpConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
