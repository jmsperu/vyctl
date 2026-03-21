<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    team: Object,
    members: Array,
    canManage: { type: Boolean, default: false },
});

const showInvite = ref(false);

const inviteForm = useForm({
    email: '',
    role: 'operator',
});

function invite() {
    inviteForm.post(route('teams.members.add', props.team.id), {
        onSuccess: () => {
            inviteForm.reset();
            showInvite.value = false;
        },
    });
}

function updateRole(member, newRole) {
    router.put(route('teams.members.update', [props.team.id, member.id]), {
        role: newRole,
    });
}

function removeMember(member) {
    if (confirm(`Remove ${member.name} from this team?`)) {
        router.delete(route('teams.members.remove', [props.team.id, member.id]));
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <Link :href="route('teams.index')" class="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">Teams</Link>
                    <span class="text-gray-400">/</span>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ team.name }}</h1>
                </div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Manage team members and their roles</p>
            </div>
            <button
                v-if="canManage"
                @click="showInvite = !showInvite"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Member
            </button>
        </div>

        <!-- Invite form -->
        <div v-if="showInvite" class="mb-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <form @submit.prevent="invite" class="flex items-end gap-3">
                <div class="flex-1">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Email Address</label>
                    <input
                        v-model="inviteForm.email"
                        type="email"
                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 focus:ring-primary-500 focus:border-primary-500 text-sm"
                        placeholder="user@example.com"
                        required
                    />
                    <p v-if="inviteForm.errors.email" class="text-xs text-red-600 mt-1">{{ inviteForm.errors.email }}</p>
                </div>
                <div class="w-40">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Role</label>
                    <select
                        v-model="inviteForm.role"
                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 focus:ring-primary-500 focus:border-primary-500 text-sm"
                    >
                        <option value="admin">Admin</option>
                        <option value="operator">Operator</option>
                        <option value="readonly">Read-only</option>
                    </select>
                </div>
                <button
                    type="submit"
                    :disabled="inviteForm.processing"
                    class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50"
                >
                    Add
                </button>
                <button
                    type="button"
                    @click="showInvite = false"
                    class="px-4 py-2 text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900"
                >
                    Cancel
                </button>
            </form>
        </div>

        <!-- Members table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Email</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Role</th>
                        <th v-if="canManage" class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="member in members" :key="member.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ member.name }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ member.email }}</td>
                        <td class="px-5 py-3">
                            <select
                                v-if="canManage && member.role !== 'owner'"
                                :value="member.role"
                                @change="updateRole(member, $event.target.value)"
                                class="text-xs rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 focus:ring-primary-500 py-1"
                            >
                                <option value="admin">Admin</option>
                                <option value="operator">Operator</option>
                                <option value="readonly">Read-only</option>
                            </select>
                            <span v-else class="text-xs px-2 py-0.5 rounded font-medium"
                                :class="{
                                    'bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-300': member.role === 'owner',
                                    'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300': member.role === 'admin',
                                    'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300': member.role === 'operator',
                                    'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300': member.role === 'readonly',
                                }"
                            >
                                {{ member.role }}
                            </span>
                        </td>
                        <td v-if="canManage" class="px-5 py-3 text-right">
                            <button
                                v-if="member.role !== 'owner'"
                                @click="removeMember(member)"
                                class="text-xs text-red-600 hover:text-red-800"
                            >
                                Remove
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
