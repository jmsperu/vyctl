<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    sshConfig: Object,
    error: String,
});

const editing = ref(false);

function toArray(val) {
    if (!val) return [];
    if (Array.isArray(val)) return [...val];
    if (typeof val === 'object') return Object.keys(val);
    return [val];
}

const port = ref(props.sshConfig?.port || '22');
const listenAddresses = ref(toArray(props.sshConfig?.['listen-address']));
const disablePasswordAuth = ref(props.sshConfig?.['disable-password-authentication'] !== undefined);
const ciphers = ref(toArray(props.sshConfig?.ciphers));
const keyExchange = ref(toArray(props.sshConfig?.['key-exchange']));
const mac = ref(toArray(props.sshConfig?.mac));

function addListItem(arr) {
    arr.push('');
}

function removeListItem(arr, idx) {
    arr.splice(idx, 1);
}

function save() {
    router.put(route('services.ssh.update'), {
        port: parseInt(port.value) || 22,
        listen_addresses: listenAddresses.value.filter(v => v),
        disable_password_auth: disablePasswordAuth.value,
        ciphers: ciphers.value.filter(v => v),
        key_exchange: keyExchange.value.filter(v => v),
        mac: mac.value.filter(v => v),
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">SSH Service</h1>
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

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <!-- Port -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Port</h3>
                <input v-if="editing" v-model="port" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                <span v-else class="text-sm text-gray-700 font-mono">{{ port }}</span>
            </div>

            <!-- Password Auth -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm mb-3">Password Authentication</h3>
                <div v-if="editing" class="flex items-center gap-3">
                    <button
                        @click="disablePasswordAuth = !disablePasswordAuth"
                        class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors"
                        :class="disablePasswordAuth ? 'bg-red-500' : 'bg-green-500'"
                    >
                        <span
                            class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                            :class="disablePasswordAuth ? 'translate-x-6' : 'translate-x-1'"
                        ></span>
                    </button>
                    <span class="text-sm text-gray-700">{{ disablePasswordAuth ? 'Disabled' : 'Enabled' }}</span>
                </div>
                <span v-else class="text-sm" :class="disablePasswordAuth ? 'text-red-600' : 'text-green-600'">
                    {{ disablePasswordAuth ? 'Disabled' : 'Enabled' }}
                </span>
            </div>

            <!-- Listen Addresses -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Listen Addresses</h3>
                    <button v-if="editing" @click="addListItem(listenAddresses)" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                </div>
                <div v-for="(addr, idx) in listenAddresses" :key="idx" class="flex items-center gap-2 mb-2">
                    <input v-if="editing" v-model="listenAddresses[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ addr }}</span>
                    <button v-if="editing" @click="removeListItem(listenAddresses, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!listenAddresses.length" class="text-xs text-gray-400">All interfaces (default).</p>
            </div>

            <!-- Ciphers -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Ciphers</h3>
                    <button v-if="editing" @click="addListItem(ciphers)" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                </div>
                <div v-for="(c, idx) in ciphers" :key="idx" class="flex items-center gap-2 mb-2">
                    <input v-if="editing" v-model="ciphers[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="aes256-ctr" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ c }}</span>
                    <button v-if="editing" @click="removeListItem(ciphers, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!ciphers.length" class="text-xs text-gray-400">System defaults.</p>
            </div>

            <!-- Key Exchange -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Key Exchange Algorithms</h3>
                    <button v-if="editing" @click="addListItem(keyExchange)" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                </div>
                <div v-for="(kex, idx) in keyExchange" :key="idx" class="flex items-center gap-2 mb-2">
                    <input v-if="editing" v-model="keyExchange[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="diffie-hellman-group-exchange-sha256" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ kex }}</span>
                    <button v-if="editing" @click="removeListItem(keyExchange, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!keyExchange.length" class="text-xs text-gray-400">System defaults.</p>
            </div>

            <!-- MACs -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">MACs</h3>
                    <button v-if="editing" @click="addListItem(mac)" class="text-xs text-primary-600 hover:text-primary-800">+ Add</button>
                </div>
                <div v-for="(m, idx) in mac" :key="idx" class="flex items-center gap-2 mb-2">
                    <input v-if="editing" v-model="mac[idx]" class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm" placeholder="hmac-sha2-256" />
                    <span v-else class="text-sm text-gray-700 font-mono">{{ m }}</span>
                    <button v-if="editing" @click="removeListItem(mac, idx)" class="text-red-500 hover:text-red-700 text-xs">X</button>
                </div>
                <p v-if="!mac.length" class="text-xs text-gray-400">System defaults.</p>
            </div>
        </div>

        <!-- Raw Config -->
        <div v-if="!editing && sshConfig && Object.keys(sshConfig).length" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Raw Configuration</h2>
            </div>
            <div class="p-5">
                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(sshConfig, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
