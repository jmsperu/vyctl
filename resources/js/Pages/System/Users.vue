<script setup>
import { ref, reactive, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: Object,
    loginUsers: [String, Object, Array],
    error: String,
    appUsers: Array,
});

const page = usePage();
const auth = computed(() => page.props.auth);
const isAdmin = computed(() => auth.value?.user?.role === 'admin');

const users = ref([...(props.config?.users ?? [])]);
const radius = reactive({
    servers: [...(props.config?.radius?.servers ?? [])],
    source_address: props.config?.radius?.source_address ?? '',
});

// Modal state
const showUserModal = ref(false);
const editingUser = ref(null);
const userForm = reactive({
    username: '',
    full_name: '',
    password: '',
    role: 'admin',
    ssh_keys: [],
});

const newKeyName = ref('');
const newKeyType = ref('ssh-rsa');
const newKeyValue = ref('');

const saving = ref(false);
const deleting = ref(null);

const keyTypes = [
    'ssh-rsa',
    'ssh-dss',
    'ssh-ed25519',
    'ecdsa-sha2-nistp256',
    'ecdsa-sha2-nistp384',
    'ecdsa-sha2-nistp521',
];

const roleLabels = {
    admin: 'Admin',
    operator: 'Operator',
    readonly: 'Read-Only',
};

const roleBadgeClasses = {
    admin: 'bg-red-100 text-red-700 dark:bg-red-900 dark:text-red-300',
    operator: 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300',
    readonly: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
};

function openAddUser() {
    editingUser.value = null;
    userForm.username = '';
    userForm.full_name = '';
    userForm.password = '';
    userForm.role = 'admin';
    userForm.ssh_keys = [];
    showUserModal.value = true;
}

function openEditUser(user) {
    editingUser.value = user.username;
    userForm.username = user.username;
    userForm.full_name = user.full_name;
    userForm.password = '';
    userForm.role = user.role || 'admin';
    userForm.ssh_keys = [...(user.ssh_keys ?? [])].map(k => ({ ...k }));
    showUserModal.value = true;
}

function addSshKey() {
    const name = newKeyName.value.trim();
    const key = newKeyValue.value.trim();
    if (name && key) {
        userForm.ssh_keys.push({
            name: name,
            type: newKeyType.value,
            key: key,
        });
        newKeyName.value = '';
        newKeyType.value = 'ssh-rsa';
        newKeyValue.value = '';
    }
}

function removeSshKey(index) {
    userForm.ssh_keys.splice(index, 1);
}

function saveUser() {
    saving.value = true;

    if (editingUser.value) {
        router.put(route('system.users.update', editingUser.value), {
            full_name: userForm.full_name,
            password: userForm.password || undefined,
            role: userForm.role,
            ssh_keys: userForm.ssh_keys,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                showUserModal.value = false;
            },
            onFinish: () => { saving.value = false; },
        });
    } else {
        router.post(route('system.users.store'), {
            username: userForm.username,
            full_name: userForm.full_name,
            password: userForm.password,
            role: userForm.role,
            ssh_keys: userForm.ssh_keys,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                showUserModal.value = false;
            },
            onFinish: () => { saving.value = false; },
        });
    }
}

function deleteUser(username) {
    if (!confirm(`Are you sure you want to delete user "${username}"? This action cannot be undone.`)) return;
    deleting.value = username;
    router.delete(route('system.users.destroy', username), {
        preserveScroll: true,
        onFinish: () => { deleting.value = null; },
    });
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">User Management</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div v-else class="space-y-6">
            <!-- Warning -->
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                <div class="flex items-start gap-3">
                    <svg class="w-5 h-5 text-amber-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
                    </svg>
                    <div class="text-sm text-amber-800">
                        <p class="font-medium">Be careful when modifying users</p>
                        <p class="mt-1">Do not delete your own account or the last remaining user. You may lose access to the device.</p>
                    </div>
                </div>
            </div>

            <!-- App Users (RBAC) - Admin only -->
            <div v-if="isAdmin && appUsers?.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Application Users (RBAC)</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-700">
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="appUser in appUsers" :key="appUser.id" class="border-b border-gray-50 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ appUser.name }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ appUser.email }}</td>
                                <td class="px-5 py-3">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium"
                                        :class="roleBadgeClasses[appUser.role] || roleBadgeClasses.readonly"
                                    >
                                        {{ roleLabels[appUser.role] || appUser.role }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Logged-in Users -->
            <div v-if="loginUsers" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Currently Logged-in Users</h2>
                </div>
                <div class="p-5">
                    <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ typeof loginUsers === 'string' ? loginUsers : JSON.stringify(loginUsers, null, 2) }}</pre>
                </div>
            </div>

            <!-- Users Table -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">System Users</h2>
                    <button
                        v-if="isAdmin"
                        @click="openAddUser"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        Add User
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-700">
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Username</th>
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Full Name</th>
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">SSH Keys</th>
                                <th v-if="isAdmin" class="text-right px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="user in config.users" :key="user.username" class="border-b border-gray-50 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-5 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ user.username }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ user.full_name || '-' }}</td>
                                <td class="px-5 py-3 text-gray-600 dark:text-gray-400">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                                        {{ user.ssh_keys?.length ?? 0 }} key{{ (user.ssh_keys?.length ?? 0) !== 1 ? 's' : '' }}
                                    </span>
                                </td>
                                <td v-if="isAdmin" class="px-5 py-3 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <button
                                            @click="openEditUser(user)"
                                            class="px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            @click="deleteUser(user.username)"
                                            :disabled="deleting === user.username"
                                            class="px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition-colors disabled:opacity-50"
                                        >
                                            {{ deleting === user.username ? 'Deleting...' : 'Delete' }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!config.users?.length">
                                <td :colspan="isAdmin ? 4 : 3" class="px-5 py-8 text-center text-gray-400">No users configured.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- RADIUS Section -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">RADIUS Authentication</h2>
                </div>
                <div class="p-5">
                    <div v-if="config.radius?.source_address" class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Source Address</label>
                        <span class="px-3 py-2 text-sm bg-gray-50 rounded-lg border border-gray-200 font-mono inline-block">
                            {{ config.radius.source_address }}
                        </span>
                    </div>

                    <div v-if="config.radius?.servers?.length" class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-100 dark:border-gray-700">
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 uppercase tracking-wider">Address</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 uppercase tracking-wider">Secret</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 uppercase tracking-wider">Port</th>
                                    <th class="text-left px-4 py-2 text-xs font-medium text-gray-500 uppercase tracking-wider">Timeout</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="server in config.radius.servers" :key="server.address" class="border-b border-gray-50">
                                    <td class="px-4 py-2 font-mono">{{ server.address }}</td>
                                    <td class="px-4 py-2 font-mono text-gray-400">********</td>
                                    <td class="px-4 py-2">{{ server.port }}</td>
                                    <td class="px-4 py-2">{{ server.timeout }}s</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-sm text-gray-400">No RADIUS servers configured.</div>
                </div>
            </div>
        </div>

        <!-- Add/Edit User Modal -->
        <div v-if="showUserModal" class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="fixed inset-0 bg-black/50" @click="showUserModal = false"></div>
            <div class="relative bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                        {{ editingUser ? `Edit User: ${editingUser}` : 'Add User' }}
                    </h3>
                    <button @click="showUserModal = false" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="p-6 space-y-4">
                    <!-- Username -->
                    <div v-if="!editingUser">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Username</label>
                        <input
                            v-model="userForm.username"
                            type="text"
                            placeholder="e.g. admin"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                    </div>

                    <!-- Full Name -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Full Name</label>
                        <input
                            v-model="userForm.full_name"
                            type="text"
                            placeholder="e.g. John Doe"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                    </div>

                    <!-- Role -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Role</label>
                        <select
                            v-model="userForm.role"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-700"
                        >
                            <option value="admin">Admin</option>
                            <option value="operator">Operator</option>
                            <option value="readonly">Read-Only</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-400">
                            Admin: full access. Operator: can modify config. Read-Only: view only.
                        </p>
                    </div>

                    <!-- Password -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Password
                            <span v-if="editingUser" class="text-gray-400 font-normal">(leave blank to keep current)</span>
                        </label>
                        <input
                            v-model="userForm.password"
                            type="password"
                            placeholder="Enter password"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                    </div>

                    <!-- SSH Keys -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">SSH Public Keys</label>

                        <div v-if="userForm.ssh_keys.length" class="space-y-2 mb-3">
                            <div
                                v-for="(key, i) in userForm.ssh_keys"
                                :key="i"
                                class="flex items-start gap-2 p-2 bg-gray-50 dark:bg-gray-700 rounded-lg border border-gray-200 dark:border-gray-600"
                            >
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 mb-1">
                                        <span class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ key.name }}</span>
                                        <span class="text-xs px-1.5 py-0.5 bg-gray-200 dark:bg-gray-600 rounded text-gray-600 dark:text-gray-300">{{ key.type }}</span>
                                    </div>
                                    <p class="text-xs text-gray-400 font-mono truncate">{{ key.key.substring(0, 60) }}...</p>
                                </div>
                                <button
                                    @click="removeSshKey(i)"
                                    class="text-red-500 hover:text-red-700 p-1"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="space-y-2 p-3 bg-gray-50 dark:bg-gray-700 rounded-lg border border-gray-200 dark:border-gray-600">
                            <div class="grid grid-cols-2 gap-2">
                                <input
                                    v-model="newKeyName"
                                    type="text"
                                    placeholder="Key name (e.g. laptop)"
                                    class="rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 px-3 py-1.5 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                                <select
                                    v-model="newKeyType"
                                    class="rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 px-3 py-1.5 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-800"
                                >
                                    <option v-for="t in keyTypes" :key="t" :value="t">{{ t }}</option>
                                </select>
                            </div>
                            <textarea
                                v-model="newKeyValue"
                                rows="2"
                                placeholder="Paste public key (base64 part only, no type prefix)"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 px-3 py-1.5 text-sm font-mono focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            ></textarea>
                            <button
                                @click="addSshKey"
                                class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-200 text-gray-700 hover:bg-gray-300 transition-colors"
                            >
                                Add Key
                            </button>
                        </div>
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex items-center justify-end gap-3">
                    <button
                        @click="showUserModal = false"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                    >
                        Cancel
                    </button>
                    <button
                        @click="saveUser"
                        :disabled="saving"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving ? 'Saving...' : (editingUser ? 'Update User' : 'Create User') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
