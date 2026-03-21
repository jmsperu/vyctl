<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    teams: Array,
    isAdmin: { type: Boolean, default: false },
});

function deleteTeam(team) {
    if (confirm(`Delete team "${team.name}"? All nodes in this team will be deleted.`)) {
        router.delete(route('teams.destroy', team.id));
    }
}

function switchTeam(team) {
    router.post(route('teams.switch', team.id));
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Teams</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Manage your teams and workspaces</p>
            </div>
            <Link
                :href="route('teams.create')"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Create Team
            </Link>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Team</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Slug</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Role</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Members</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Nodes</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="team in teams" :key="team.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-gray-900 dark:text-gray-100">{{ team.name }}</span>
                                <span v-if="team.is_active" class="text-[10px] bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300 px-1.5 py-0.5 rounded font-medium">Active</span>
                            </div>
                        </td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400 font-mono text-xs">{{ team.slug }}</td>
                        <td class="px-5 py-3">
                            <span class="text-xs px-2 py-0.5 rounded font-medium"
                                :class="{
                                    'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300': team.role === 'owner' || team.role === 'admin',
                                    'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300': team.role === 'operator',
                                    'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300': team.role === 'readonly',
                                }"
                            >
                                {{ team.role }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ team.members_count }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ team.nodes_count }}/{{ team.max_nodes }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <button
                                    v-if="!team.is_active"
                                    @click="switchTeam(team)"
                                    class="text-xs text-primary-600 hover:text-primary-800"
                                >
                                    Switch
                                </button>
                                <Link
                                    :href="route('teams.members', team.id)"
                                    class="text-xs text-primary-600 hover:text-primary-800"
                                >
                                    Members
                                </Link>
                                <Link
                                    v-if="team.role === 'owner' || isAdmin"
                                    :href="route('teams.edit', team.id)"
                                    class="text-xs text-primary-600 hover:text-primary-800"
                                >
                                    Edit
                                </Link>
                                <button
                                    v-if="team.role === 'owner' || isAdmin"
                                    @click="deleteTeam(team)"
                                    class="text-xs text-red-600 hover:text-red-800"
                                >
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!teams.length">
                        <td colspan="6" class="px-5 py-8 text-center text-gray-400">
                            No teams yet. <Link :href="route('teams.create')" class="text-primary-600 hover:underline">Create your first team</Link>.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
