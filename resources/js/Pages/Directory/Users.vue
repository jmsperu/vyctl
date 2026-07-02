<script setup>
import { ref, computed, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    servers: Array,
    selectedServerId: Number,
    users: Array,
    error: String,
});

const searchText = ref('');
const selectedServer = ref(props.selectedServerId || '');
const showDisabled = ref(false);
const loading = ref(false);
const userList = ref([...(props.users || [])]);
const fetchError = ref(props.error);

watch(selectedServer, (val) => {
    if (val) {
        fetchUsers(val);
    }
});

async function fetchUsers(serverId) {
    loading.value = true;
    fetchError.value = null;
    try {
        const resp = await fetch(route('directory.fetch-users') + '?server_id=' + serverId);
        const data = await resp.json();
        if (data.error) {
            fetchError.value = data.error;
            userList.value = [];
        } else {
            userList.value = data.users || [];
        }
    } catch (e) {
        fetchError.value = e.message;
    } finally {
        loading.value = false;
    }
}

const filteredUsers = computed(() => {
    let result = userList.value;

    if (!showDisabled.value) {
        result = result.filter(u => !u.disabled);
    }

    if (searchText.value) {
        const q = searchText.value.toLowerCase();
        result = result.filter(u =>
            u.display_name?.toLowerCase().includes(q) ||
            u.username?.toLowerCase().includes(q) ||
            u.email?.toLowerCase().includes(q) ||
            u.upn?.toLowerCase().includes(q)
        );
    }

    return result;
});

function formatTime(dt) {
    if (!dt) return 'Never';
    return new Date(dt).toLocaleString(undefined, {
        month: 'short', day: 'numeric', year: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Directory Users</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - Browse AD/LDAP users</p>
            </div>
        </div>

        <!-- Error -->
        <div v-if="fetchError" class="mb-4 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-red-700 dark:text-red-400 text-sm">
            {{ fetchError }}
        </div>

        <!-- Filters -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 mb-4">
            <div class="flex flex-wrap items-center gap-4">
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Server:</label>
                    <select
                        v-model="selectedServer"
                        class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm"
                    >
                        <option value="">Select server...</option>
                        <option v-for="s in servers" :key="s.id" :value="s.id">{{ s.name }} ({{ s.type === 'active_directory' ? 'AD' : 'LDAP' }})</option>
                    </select>
                </div>

                <div class="flex items-center gap-2 flex-1 min-w-[200px]">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Search:</label>
                    <input
                        v-model="searchText"
                        type="text"
                        placeholder="Filter by name, username, email..."
                        class="flex-1 px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm"
                    />
                </div>

                <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                    <input type="checkbox" v-model="showDisabled" class="rounded border-gray-300 dark:border-gray-600" />
                    Show disabled
                </label>

                <button
                    v-if="selectedServer"
                    @click="fetchUsers(selectedServer)"
                    :disabled="loading"
                    class="px-3 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50"
                >
                    {{ loading ? 'Loading...' : 'Refresh' }}
                </button>
            </div>
            <div class="mt-2 text-xs text-gray-400">
                Showing {{ filteredUsers.length }} of {{ userList.length }} users
            </div>
        </div>

        <!-- Users Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="overflow-x-auto max-h-[calc(100vh-340px)] overflow-y-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900 sticky top-0 z-10">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">User</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Username</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Email</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Groups</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Last Logon</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="(user, idx) in filteredUsers"
                            :key="idx"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700/50"
                        >
                            <td class="px-4 py-2">
                                <div class="font-medium text-gray-900 dark:text-white">{{ user.display_name }}</div>
                                <div class="text-xs text-gray-400">{{ user.description }}</div>
                            </td>
                            <td class="px-4 py-2 font-mono text-xs text-gray-700 dark:text-gray-300">{{ user.username }}</td>
                            <td class="px-4 py-2 text-xs text-gray-600 dark:text-gray-400">{{ user.email || '-' }}</td>
                            <td class="px-4 py-2">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="(group, gi) in (user.groups || []).slice(0, 3)"
                                        :key="gi"
                                        class="px-1.5 py-0.5 text-[10px] font-medium bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 rounded"
                                    >
                                        {{ group }}
                                    </span>
                                    <span
                                        v-if="(user.groups || []).length > 3"
                                        class="px-1.5 py-0.5 text-[10px] text-gray-400"
                                    >
                                        +{{ user.groups.length - 3 }} more
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-2 text-xs text-gray-500 whitespace-nowrap">{{ formatTime(user.last_logon) }}</td>
                            <td class="px-4 py-2">
                                <span
                                    class="px-2 py-0.5 rounded text-xs font-medium"
                                    :class="user.disabled ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400' : 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400'"
                                >
                                    {{ user.disabled ? 'Disabled' : 'Active' }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="filteredUsers.length === 0">
                            <td colspan="6" class="px-4 py-8 text-center text-gray-400">
                                {{ loading ? 'Loading users...' : selectedServer ? 'No users found.' : 'Select a directory server to browse users.' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
