<script setup>
import { ref, computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    groups: Array,
});

const searchText = ref('');
const expandedGroup = ref(null);

const filteredGroups = computed(() => {
    if (!searchText.value) return props.groups;
    const q = searchText.value.toLowerCase();
    return props.groups.filter(g =>
        g.cn.toLowerCase().includes(q) ||
        g.display_name?.toLowerCase().includes(q) ||
        g.description?.toLowerCase().includes(q) ||
        g.server_name?.toLowerCase().includes(q)
    );
});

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
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Directory Groups</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} - AD/LDAP groups</p>
            </div>
        </div>

        <!-- Search -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 mb-4">
            <div class="flex items-center gap-4">
                <div class="flex items-center gap-2 flex-1">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Search:</label>
                    <input
                        v-model="searchText"
                        type="text"
                        placeholder="Filter groups..."
                        class="flex-1 px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm"
                    />
                </div>
                <span class="text-xs text-gray-400">{{ filteredGroups.length }} groups</span>
            </div>
        </div>

        <!-- Groups Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="overflow-x-auto max-h-[calc(100vh-320px)] overflow-y-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900 sticky top-0 z-10">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Group</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Server</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-24">Members</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-24">Policies</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-36">Last Synced</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="group in filteredGroups"
                            :key="group.id"
                            @click="expandedGroup = expandedGroup === group.id ? null : group.id"
                            class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50"
                        >
                            <td class="px-4 py-2">
                                <div class="font-medium text-gray-900 dark:text-white">{{ group.display_name || group.cn }}</div>
                                <div v-if="group.description" class="text-xs text-gray-400 mt-0.5">{{ group.description }}</div>
                            </td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-gray-700 dark:text-gray-300">{{ group.server_name }}</span>
                                    <span class="px-1.5 py-0.5 text-[10px] font-medium bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 rounded">
                                        {{ group.server_type === 'active_directory' ? 'AD' : 'LDAP' }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-300">
                                <span class="px-2 py-0.5 bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 rounded text-xs font-medium">
                                    {{ group.member_count }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-gray-700 dark:text-gray-300">
                                <span
                                    class="px-2 py-0.5 rounded text-xs font-medium"
                                    :class="group.policy_count > 0 ? 'bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-400' : 'bg-gray-100 dark:bg-gray-700 text-gray-500'"
                                >
                                    {{ group.policy_count }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-xs text-gray-500 whitespace-nowrap">
                                {{ formatTime(group.last_synced_at) }}
                            </td>
                        </tr>
                        <tr v-if="filteredGroups.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-gray-400">
                                No groups found. Sync a directory server first.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
