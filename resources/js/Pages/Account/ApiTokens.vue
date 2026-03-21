<script setup>
import { ref, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    tokens: Array,
    appUrl: String,
});

const page = usePage();
const flash = computed(() => page.props.flash);

const showCreateModal = ref(false);
const showTokenModal = ref(false);
const createdToken = ref('');
const copied = ref(false);

const form = ref({
    name: '',
    abilities: ['*'],
    expires_in: 'never',
});

const availableAbilities = [
    { value: '*', label: 'Full Access' },
    { value: 'read:nodes', label: 'Read Nodes' },
    { value: 'read:interfaces', label: 'Read Interfaces' },
    { value: 'read:firewall', label: 'Read Firewall' },
    { value: 'read:system', label: 'Read System' },
    { value: 'read:alerts', label: 'Read Alerts' },
    { value: 'write:alerts', label: 'Write Alerts' },
];

const expiryOptions = [
    { value: 'never', label: 'Never' },
    { value: '30', label: '30 days' },
    { value: '90', label: '90 days' },
    { value: '365', label: '1 year' },
];

function toggleAbility(ability) {
    if (ability === '*') {
        form.value.abilities = ['*'];
        return;
    }
    // Remove wildcard if selecting specific abilities
    form.value.abilities = form.value.abilities.filter(a => a !== '*');

    const idx = form.value.abilities.indexOf(ability);
    if (idx > -1) {
        form.value.abilities.splice(idx, 1);
    } else {
        form.value.abilities.push(ability);
    }
    // If nothing selected, default to wildcard
    if (form.value.abilities.length === 0) {
        form.value.abilities = ['*'];
    }
}

function createToken() {
    router.post(route('account.api-tokens.store'), form.value, {
        preserveScroll: true,
        onSuccess: (page) => {
            showCreateModal.value = false;
            const flashData = page.props.flash;
            if (flashData?.token) {
                createdToken.value = flashData.token;
                showTokenModal.value = true;
            }
            form.value = { name: '', abilities: ['*'], expires_in: 'never' };
        },
    });
}

function revokeToken(id) {
    if (confirm('Are you sure you want to revoke this token? Any integrations using it will stop working.')) {
        router.delete(route('account.api-tokens.destroy', id), {
            preserveScroll: true,
        });
    }
}

function copyToken() {
    navigator.clipboard.writeText(createdToken.value).then(() => {
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 2000);
    });
}

function formatDate(iso) {
    if (!iso) return '--';
    return new Date(iso).toLocaleDateString('en-US', {
        year: 'numeric', month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}

function isExpired(expiresAt) {
    if (!expiresAt) return false;
    return new Date(expiresAt) < new Date();
}

const endpoints = [
    { method: 'GET', path: '/api/v1/nodes', desc: 'List all nodes' },
    { method: 'GET', path: '/api/v1/nodes/{id}', desc: 'Get node details' },
    { method: 'GET', path: '/api/v1/nodes/{id}/status', desc: 'Get node status (CPU, memory, uptime, BGP, etc.)' },
    { method: 'GET', path: '/api/v1/nodes/{id}/interfaces', desc: 'List node interfaces' },
    { method: 'GET', path: '/api/v1/nodes/{id}/system', desc: 'Get system info (version, uptime, memory, CPU)' },
    { method: 'GET', path: '/api/v1/nodes/{id}/routes', desc: 'Get IP route table' },
    { method: 'GET', path: '/api/v1/nodes/{id}/connections', desc: 'Get conntrack table' },
    { method: 'GET', path: '/api/v1/nodes/{id}/firewall', desc: 'Get firewall config and statistics' },
    { method: 'GET', path: '/api/v1/alerts', desc: 'List recent alerts' },
    { method: 'GET', path: '/api/v1/alerts/active', desc: 'List unresolved alerts' },
    { method: 'POST', path: '/api/v1/alerts/{id}/acknowledge', desc: 'Acknowledge an alert' },
];
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">API Tokens</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Manage API tokens for external integrations</p>
            </div>
            <button
                @click="showCreateModal = true"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Create Token
            </button>
        </div>

        <!-- Tokens List -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden mb-8">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Abilities</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Created</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Last Used</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Expires</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-if="tokens.length === 0">
                        <td colspan="6" class="px-5 py-8 text-center text-gray-400">
                            No API tokens yet. Create one to get started with the API.
                        </td>
                    </tr>
                    <tr v-for="token in tokens" :key="token.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3">
                            <span class="font-medium text-gray-900 dark:text-gray-100">{{ token.name }}</span>
                        </td>
                        <td class="px-5 py-3">
                            <div class="flex flex-wrap gap-1">
                                <span
                                    v-for="ability in token.abilities"
                                    :key="ability"
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium"
                                    :class="ability === '*'
                                        ? 'bg-purple-100 text-purple-700 dark:bg-purple-900 dark:text-purple-300'
                                        : 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300'"
                                >
                                    {{ ability === '*' ? 'Full Access' : ability }}
                                </span>
                            </div>
                        </td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ formatDate(token.created_at) }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ formatDate(token.last_used_at) }}</td>
                        <td class="px-5 py-3">
                            <span v-if="!token.expires_at" class="text-gray-400">Never</span>
                            <span v-else-if="isExpired(token.expires_at)" class="text-red-600 dark:text-red-400 font-medium">Expired</span>
                            <span v-else class="text-gray-600 dark:text-gray-300">{{ formatDate(token.expires_at) }}</span>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <button
                                @click="revokeToken(token.id)"
                                class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300 text-sm font-medium"
                            >
                                Revoke
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- API Documentation -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">API Documentation</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Quick reference for the REST API</p>
            </div>
            <div class="p-5 space-y-4">
                <!-- Base URL -->
                <div>
                    <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Base URL</h3>
                    <code class="block px-3 py-2 bg-gray-50 dark:bg-gray-900 rounded-lg text-sm text-gray-800 dark:text-gray-200 font-mono">
                        {{ appUrl }}/api/v1
                    </code>
                </div>

                <!-- Authentication -->
                <div>
                    <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Authentication</h3>
                    <code class="block px-3 py-2 bg-gray-50 dark:bg-gray-900 rounded-lg text-sm text-gray-800 dark:text-gray-200 font-mono">
                        Authorization: Bearer {token}
                    </code>
                </div>

                <!-- Example -->
                <div>
                    <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Example Request</h3>
                    <code class="block px-3 py-2 bg-gray-50 dark:bg-gray-900 rounded-lg text-sm text-gray-800 dark:text-gray-200 font-mono whitespace-pre">curl -H "Authorization: Bearer YOUR_TOKEN" \
  {{ appUrl }}/api/v1/nodes</code>
                </div>

                <!-- Endpoints -->
                <div>
                    <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Available Endpoints</h3>
                    <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-900">
                                <tr>
                                    <th class="text-left px-4 py-2 font-medium text-gray-500 w-20">Method</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-500">Endpoint</th>
                                    <th class="text-left px-4 py-2 font-medium text-gray-500">Description</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <tr v-for="ep in endpoints" :key="ep.path" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <td class="px-4 py-2">
                                        <span
                                            class="inline-flex px-2 py-0.5 rounded text-[11px] font-bold"
                                            :class="ep.method === 'GET'
                                                ? 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300'
                                                : 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900 dark:text-yellow-300'"
                                        >
                                            {{ ep.method }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-800 dark:text-gray-200">{{ ep.path }}</td>
                                    <td class="px-4 py-2 text-gray-600 dark:text-gray-400">{{ ep.desc }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create Token Modal -->
        <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/50" @click="showCreateModal = false"></div>
            <div class="relative bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-md mx-4 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Create API Token</h2>

                <div class="space-y-4">
                    <!-- Name -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Token Name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="e.g. Monitoring Integration"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>

                    <!-- Abilities -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Abilities</label>
                        <div class="space-y-2">
                            <label
                                v-for="ability in availableAbilities"
                                :key="ability.value"
                                class="flex items-center gap-2 cursor-pointer"
                            >
                                <input
                                    type="checkbox"
                                    :checked="form.abilities.includes(ability.value)"
                                    @change="toggleAbility(ability.value)"
                                    class="rounded border-gray-300 dark:border-gray-600 text-primary-600 focus:ring-primary-500"
                                />
                                <span class="text-sm text-gray-700 dark:text-gray-300">{{ ability.label }}</span>
                            </label>
                        </div>
                    </div>

                    <!-- Expiry -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Expiry</label>
                        <select
                            v-model="form.expires_in"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        >
                            <option v-for="opt in expiryOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-6">
                    <button
                        @click="showCreateModal = false"
                        class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600"
                    >
                        Cancel
                    </button>
                    <button
                        @click="createToken"
                        :disabled="!form.name"
                        class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        Create Token
                    </button>
                </div>
            </div>
        </div>

        <!-- Token Display Modal (shown once after creation) -->
        <div v-if="showTokenModal" class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/50"></div>
            <div class="relative bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-lg mx-4 p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2">API Token Created</h2>
                <p class="text-sm text-amber-600 dark:text-amber-400 font-medium mb-4">
                    This token will only be shown once. Copy it now and store it securely.
                </p>

                <div class="flex items-center gap-2">
                    <input
                        :value="createdToken"
                        readonly
                        class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm font-mono select-all"
                    />
                    <button
                        @click="copyToken"
                        class="px-3 py-2 text-sm font-medium rounded-lg transition-colors"
                        :class="copied
                            ? 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300'
                            : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600'"
                    >
                        {{ copied ? 'Copied!' : 'Copy' }}
                    </button>
                </div>

                <div class="flex justify-end mt-6">
                    <button
                        @click="showTokenModal = false; createdToken = '';"
                        class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700"
                    >
                        Done
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
