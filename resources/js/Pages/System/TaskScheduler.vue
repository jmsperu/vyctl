<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    tasks: Array,
    error: String,
});

const showForm = ref(false);

const form = useForm({
    name: '',
    schedule_type: 'interval',
    crontab_spec: '',
    interval: '',
    executable_path: '',
    executable_arguments: '',
});

function openAdd() {
    form.reset();
    form.schedule_type = 'interval';
    showForm.value = true;
}

function openEdit(task) {
    form.name = task.name;
    form.schedule_type = task.crontab_spec ? 'crontab' : 'interval';
    form.crontab_spec = task.crontab_spec || '';
    form.interval = task.interval || '';
    form.executable_path = task.executable_path || '';
    form.executable_arguments = task.executable_arguments || '';
    showForm.value = true;
}

function submit() {
    form.post(route('system.scheduler.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showForm.value = false;
            form.reset();
        },
    });
}

function deleteTask(name) {
    if (confirm(`Delete task "${name}"?`)) {
        router.delete(route('system.scheduler.destroy', name), { preserveScroll: true });
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Task Scheduler</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Task
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ form.name ? `Edit: ${form.name}` : 'New Task' }}</h2>
                <button @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm">Cancel</button>
            </div>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Task Name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="backup-config"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                        <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Schedule Type</label>
                        <select v-model="form.schedule_type" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                            <option value="interval">Interval (e.g. 1h, 30m, 1d)</option>
                            <option value="crontab">Crontab Expression</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div v-if="form.schedule_type === 'crontab'">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Crontab Spec</label>
                        <input
                            v-model="form.crontab_spec"
                            type="text"
                            placeholder="0 */6 * * *"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm font-mono focus:ring-primary-500 focus:border-primary-500"
                        />
                        <p class="text-xs text-gray-400 mt-1">min hour day month weekday</p>
                        <p v-if="form.errors.crontab_spec" class="text-xs text-red-600 mt-1">{{ form.errors.crontab_spec }}</p>
                    </div>
                    <div v-else>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Interval</label>
                        <input
                            v-model="form.interval"
                            type="text"
                            placeholder="1h"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                        <p class="text-xs text-gray-400 mt-1">e.g. 30m, 1h, 6h, 1d</p>
                        <p v-if="form.errors.interval" class="text-xs text-red-600 mt-1">{{ form.errors.interval }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Executable Path</label>
                        <input
                            v-model="form.executable_path"
                            type="text"
                            placeholder="/config/scripts/my-script.sh"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm font-mono focus:ring-primary-500 focus:border-primary-500"
                        />
                        <p v-if="form.errors.executable_path" class="text-xs text-red-600 mt-1">{{ form.errors.executable_path }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Arguments</label>
                        <input
                            v-model="form.executable_arguments"
                            type="text"
                            placeholder="--verbose --output /tmp/log"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        Save Task
                    </button>
                </div>
            </form>
        </div>

        <!-- Tasks Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-100 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Schedule</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Executable</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Arguments</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500 text-xs">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                    <tr v-for="task in tasks" :key="task.name" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-medium text-gray-900 dark:text-gray-100">{{ task.name }}</td>
                        <td class="px-5 py-3">
                            <span v-if="task.crontab_spec" class="inline-flex items-center gap-1">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800">cron</span>
                                <span class="font-mono text-gray-600">{{ task.crontab_spec }}</span>
                            </span>
                            <span v-else class="inline-flex items-center gap-1">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">interval</span>
                                <span class="text-gray-600">{{ task.interval }}</span>
                            </span>
                        </td>
                        <td class="px-5 py-3 font-mono text-gray-600 text-xs">{{ task.executable_path }}</td>
                        <td class="px-5 py-3 text-gray-600 text-xs">{{ task.executable_arguments || '---' }}</td>
                        <td class="px-5 py-3 text-right">
                            <button @click="openEdit(task)" class="text-xs text-primary-600 hover:text-primary-800 mr-3">Edit</button>
                            <button @click="deleteTask(task.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="!tasks.length" class="p-8 text-center text-gray-400">
                No scheduled tasks configured.
            </div>
        </div>
    </div>
</template>
