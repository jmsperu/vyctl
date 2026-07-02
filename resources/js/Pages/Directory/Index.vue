<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    servers: Array,
});

const showAddModal = ref(false);
const showEditModal = ref(false);
const editingServer = ref(null);
const testingId = ref(null);
const testResult = ref(null);
const syncingId = ref(null);
const syncResult = ref(null);

const form = ref({
    name: '',
    type: 'active_directory',
    host: '',
    port: 389,
    use_ssl: false,
    use_tls: false,
    base_dn: '',
    bind_dn: '',
    bind_password: '',
    user_search_base: '',
    user_filter: '(objectClass=user)',
    group_search_base: '',
    group_filter: '(objectClass=group)',
    sync_interval_minutes: 60,
});

function resetForm() {
    form.value = {
        name: '',
        type: 'active_directory',
        host: '',
        port: 389,
        use_ssl: false,
        use_tls: false,
        base_dn: '',
        bind_dn: '',
        bind_password: '',
        user_search_base: '',
        user_filter: '(objectClass=user)',
        group_search_base: '',
        group_filter: '(objectClass=group)',
        sync_interval_minutes: 60,
    };
}

function openAdd() {
    resetForm();
    showAddModal.value = true;
}

function openEdit(server) {
    editingServer.value = server;
    form.value = { ...server };
    showEditModal.value = true;
}

function submitAdd() {
    router.post(route('directory.store'), form.value, {
        onSuccess: () => { showAddModal.value = false; },
    });
}

function submitEdit() {
    router.put(route('directory.update', editingServer.value.id), form.value, {
        onSuccess: () => { showEditModal.value = false; },
    });
}

function deleteServer(server) {
    if (!confirm(`Remove directory server "${server.name}"?`)) return;
    router.delete(route('directory.destroy', server.id));
}

async function testConnection(server) {
    testingId.value = server.id;
    testResult.value = null;
    try {
        const resp = await fetch(route('directory.test', server.id), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content } });
        testResult.value = await resp.json();
    } catch (e) {
        testResult.value = { success: false, message: e.message };
    } finally {
        testingId.value = null;
    }
}

async function syncServer(server) {
    syncingId.value = server.id;
    syncResult.value = null;
    try {
        const resp = await fetch(route('directory.sync', server.id), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content } });
        syncResult.value = await resp.json();
    } catch (e) {
        syncResult.value = { success: false, message: e.message };
    } finally {
        syncingId.value = null;
    }
}

const statusColors = {
    connected: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    disconnected: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400',
    error: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    unchecked: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400',
};

const statusDotColors = {
    connected: 'bg-green-500',
    disconnected: 'bg-gray-400',
    error: 'bg-red-500',
    unchecked: 'bg-yellow-500',
};

function formatTime(dt) {
    if (!dt) return 'Never';
    return new Date(dt).toLocaleString(undefined, {
        month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Directory Services</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - AD/LDAP integration</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700"
            >
                Add Directory Server
            </button>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                <div class="text-sm text-gray-500 dark:text-gray-400">Total Servers</div>
                <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ servers.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                <div class="text-sm text-gray-500 dark:text-gray-400">Total Groups</div>
                <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ servers.reduce((s, srv) => s + srv.group_count, 0) }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                <div class="text-sm text-gray-500 dark:text-gray-400">Active Policies</div>
                <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ servers.reduce((s, srv) => s + srv.policy_count, 0) }}</div>
            </div>
        </div>

        <!-- Test/Sync Results -->
        <div v-if="testResult" class="mb-4 p-3 rounded-lg text-sm" :class="testResult.success ? 'bg-green-50 text-green-700 dark:bg-green-900/20 dark:text-green-400' : 'bg-red-50 text-red-700 dark:bg-red-900/20 dark:text-red-400'">
            {{ testResult.message }}
            <button @click="testResult = null" class="ml-2 underline">dismiss</button>
        </div>
        <div v-if="syncResult" class="mb-4 p-3 rounded-lg text-sm" :class="syncResult.success ? 'bg-green-50 text-green-700 dark:bg-green-900/20 dark:text-green-400' : 'bg-red-50 text-red-700 dark:bg-red-900/20 dark:text-red-400'">
            {{ syncResult.message }}
            <button @click="syncResult = null" class="ml-2 underline">dismiss</button>
        </div>

        <!-- Server List -->
        <div v-if="servers.length === 0" class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-12 text-center">
            <div class="text-gray-400 dark:text-gray-500 mb-4">
                <svg class="w-12 h-12 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                </svg>
            </div>
            <p class="text-gray-600 dark:text-gray-400 mb-2">No directory servers configured</p>
            <p class="text-sm text-gray-400 dark:text-gray-500">Add an Active Directory or LDAP server to manage users and group policies.</p>
        </div>

        <div v-else class="space-y-4">
            <div
                v-for="server in servers"
                :key="server.id"
                class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-5"
            >
                <div class="flex items-start justify-between">
                    <div class="flex items-start gap-4">
                        <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center">
                            <svg class="w-5 h-5 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="font-semibold text-gray-900 dark:text-white">{{ server.name }}</h3>
                                <span class="px-2 py-0.5 rounded text-xs font-medium" :class="statusColors[server.status]">
                                    {{ server.status }}
                                </span>
                                <span class="px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                                    {{ server.type === 'active_directory' ? 'Active Directory' : 'LDAP' }}
                                </span>
                            </div>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                                {{ server.host }}:{{ server.port }}
                            </p>
                            <div class="flex items-center gap-4 mt-2 text-xs text-gray-400">
                                <span>{{ server.group_count }} groups</span>
                                <span>{{ server.policy_count }} policies</span>
                                <span>Last sync: {{ formatTime(server.last_sync_at) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            @click="testConnection(server)"
                            :disabled="testingId === server.id"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-50"
                        >
                            {{ testingId === server.id ? 'Testing...' : 'Test' }}
                        </button>
                        <button
                            @click="syncServer(server)"
                            :disabled="syncingId === server.id"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 hover:bg-blue-200 dark:hover:bg-blue-900/50 disabled:opacity-50"
                        >
                            {{ syncingId === server.id ? 'Syncing...' : 'Sync' }}
                        </button>
                        <button
                            @click="openEdit(server)"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
                        >
                            Edit
                        </button>
                        <button
                            @click="deleteServer(server)"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-900/30"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add/Edit Modal -->
        <div v-if="showAddModal || showEditModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">
                    {{ showEditModal ? 'Edit Directory Server' : 'Add Directory Server' }}
                </h2>

                <div class="grid grid-cols-2 gap-4">
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Name</label>
                        <input v-model="form.name" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" placeholder="Main AD Server" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Type</label>
                        <select v-model="form.type" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm">
                            <option value="active_directory">Active Directory</option>
                            <option value="ldap">LDAP</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Port</label>
                        <input v-model.number="form.port" type="number" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" />
                    </div>
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Host</label>
                        <input v-model="form.host" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" placeholder="dc.example.com" />
                    </div>
                    <div class="flex items-center gap-4 col-span-2">
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" v-model="form.use_ssl" class="rounded border-gray-300 dark:border-gray-600" />
                            SSL (LDAPS)
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" v-model="form.use_tls" class="rounded border-gray-300 dark:border-gray-600" />
                            STARTTLS
                        </label>
                    </div>
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Base DN</label>
                        <input v-model="form.base_dn" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" placeholder="DC=example,DC=com" />
                    </div>
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Bind DN</label>
                        <input v-model="form.bind_dn" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" placeholder="CN=admin,CN=Users,DC=example,DC=com" />
                    </div>
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Bind Password</label>
                        <input v-model="form.bind_password" type="password" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">User Search Base</label>
                        <input v-model="form.user_search_base" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" placeholder="OU=Users,DC=example,DC=com" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">User Filter</label>
                        <input v-model="form.user_filter" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group Search Base</label>
                        <input v-model="form.group_search_base" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" placeholder="OU=Groups,DC=example,DC=com" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group Filter</label>
                        <input v-model="form.group_filter" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Sync Interval (min)</label>
                        <input v-model.number="form.sync_interval_minutes" type="number" min="5" max="1440" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm" />
                    </div>
                </div>

                <div class="flex justify-end gap-3 mt-6">
                    <button
                        @click="showAddModal = false; showEditModal = false"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
                    >
                        Cancel
                    </button>
                    <button
                        @click="showEditModal ? submitEdit() : submitAdd()"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700"
                    >
                        {{ showEditModal ? 'Update' : 'Add Server' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
