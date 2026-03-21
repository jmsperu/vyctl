<script setup>
import { ref, reactive, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    settings: Object,
});

const form = reactive({
    repo_url: props.settings?.repo_url || '',
    branch: props.settings?.branch || 'main',
    auth_method: props.settings?.auth_method || 'ssh',
    ssh_private_key: '',
    username: props.settings?.username || '',
    token: '',
    auto_backup: props.settings?.auto_backup || false,
});

const saving = ref(false);
const pushing = ref(false);
const testing = ref(false);
const testResult = ref(null);
const history = ref([]);
const historyLoading = ref(false);

function saveSettings() {
    saving.value = true;
    router.put(route('config.git-backup.update'), { ...form }, {
        preserveScroll: true,
        onFinish: () => { saving.value = false; },
    });
}

async function testConnection() {
    testing.value = true;
    testResult.value = null;

    try {
        const res = await fetch(route('config.git-backup.test'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({}),
        });
        const data = await res.json();
        testResult.value = data;
    } catch (e) {
        testResult.value = { success: false, message: e.message };
    } finally {
        testing.value = false;
    }
}

function pushNow() {
    pushing.value = true;
    router.post(route('config.git-backup.push'), {}, {
        preserveScroll: true,
        onFinish: () => {
            pushing.value = false;
            fetchHistory();
        },
    });
}

async function fetchHistory() {
    historyLoading.value = true;
    try {
        const res = await fetch(route('config.git-backup.history'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json();
        history.value = data.history || [];
    } catch (e) {
        // ignore
    } finally {
        historyLoading.value = false;
    }
}

onMounted(() => {
    if (props.settings) {
        fetchHistory();
    }
});
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Git Config Backup</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Push VyOS configurations to a Git repository for version control.</p>
        </div>

        <div class="space-y-6">
            <!-- Settings Form -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Repository Settings</h2>
                </div>
                <div class="p-5 space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Repository URL</label>
                            <input
                                v-model="form.repo_url"
                                type="text"
                                placeholder="git@github.com:org/vyos-configs.git"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Branch</label>
                            <input
                                v-model="form.branch"
                                type="text"
                                placeholder="main"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>

                    <!-- Auth Method -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Authentication Method</label>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input v-model="form.auth_method" type="radio" value="ssh" class="text-primary-600" />
                                SSH Key
                            </label>
                            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input v-model="form.auth_method" type="radio" value="https" class="text-primary-600" />
                                HTTPS Token
                            </label>
                        </div>
                    </div>

                    <!-- SSH Key -->
                    <div v-if="form.auth_method === 'ssh'">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            SSH Private Key
                            <span v-if="settings?.ssh_private_key" class="text-green-600 ml-1">(configured)</span>
                        </label>
                        <textarea
                            v-model="form.ssh_private_key"
                            rows="4"
                            placeholder="-----BEGIN OPENSSH PRIVATE KEY-----&#10;...&#10;-----END OPENSSH PRIVATE KEY-----"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm font-mono focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        ></textarea>
                        <p class="text-xs text-gray-400 mt-1">Leave blank to keep existing key.</p>
                    </div>

                    <!-- HTTPS Token -->
                    <div v-if="form.auth_method === 'https'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Username</label>
                            <input
                                v-model="form.username"
                                type="text"
                                placeholder="github-username"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Personal Access Token
                                <span v-if="settings?.token" class="text-green-600 ml-1">(configured)</span>
                            </label>
                            <input
                                v-model="form.token"
                                type="password"
                                placeholder="ghp_xxxx..."
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                            <p class="text-xs text-gray-400 mt-1">Leave blank to keep existing token.</p>
                        </div>
                    </div>

                    <!-- Auto Backup -->
                    <div>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input v-model="form.auto_backup" type="checkbox" class="rounded text-primary-600" />
                            Enable automatic backup (push on hourly schedule)
                        </label>
                    </div>

                    <!-- Save -->
                    <div class="flex items-center gap-3">
                        <button
                            @click="saveSettings"
                            :disabled="saving || !form.repo_url"
                            class="px-4 py-2.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                        >
                            {{ saving ? 'Saving...' : 'Save Settings' }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Actions -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Actions</h2>
                </div>
                <div class="p-5">
                    <div class="flex flex-wrap gap-3 items-center">
                        <button
                            @click="testConnection"
                            :disabled="testing || !settings"
                            class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-50 transition-colors"
                        >
                            {{ testing ? 'Testing...' : 'Test Connection' }}
                        </button>

                        <button
                            @click="pushNow"
                            :disabled="pushing || !settings"
                            class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-green-600 text-white hover:bg-green-700 disabled:opacity-50 transition-colors"
                        >
                            {{ pushing ? 'Pushing...' : 'Push Now' }}
                        </button>

                        <!-- Test Result -->
                        <div v-if="testResult" class="text-sm">
                            <span v-if="testResult.success" class="text-green-600 font-medium">
                                Connection successful
                            </span>
                            <span v-else class="text-red-600 font-medium">
                                Failed: {{ testResult.message }}
                            </span>
                        </div>
                    </div>

                    <!-- Status -->
                    <div v-if="settings" class="mt-4 text-sm text-gray-600 dark:text-gray-400 space-y-1">
                        <p v-if="settings.last_pushed_at">
                            <span class="font-medium">Last Push:</span> {{ settings.last_pushed_at }}
                        </p>
                        <p v-if="settings.last_error" class="text-red-600">
                            <span class="font-medium">Last Error:</span> {{ settings.last_error }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Push History -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Recent Commits</h2>
                    <button
                        @click="fetchHistory"
                        :disabled="historyLoading"
                        class="text-xs text-primary-600 hover:text-primary-700"
                    >
                        {{ historyLoading ? 'Loading...' : 'Refresh' }}
                    </button>
                </div>
                <div class="p-5">
                    <div v-if="!settings" class="text-sm text-gray-400 text-center py-6">
                        Configure repository settings to view commit history.
                    </div>
                    <div v-else-if="history.length === 0 && !historyLoading" class="text-sm text-gray-400 text-center py-6">
                        No commits found. Push a backup to get started.
                    </div>
                    <div v-else-if="historyLoading" class="text-sm text-gray-400 text-center py-6">
                        Loading commit history...
                    </div>
                    <div v-else class="space-y-2">
                        <div
                            v-for="entry in history"
                            :key="entry.hash"
                            class="flex items-start gap-3 py-2 border-b border-gray-100 dark:border-gray-700 last:border-0"
                        >
                            <code class="text-xs text-gray-500 font-mono flex-shrink-0 mt-0.5">
                                {{ entry.hash?.substring(0, 8) }}
                            </code>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm text-gray-900 dark:text-gray-100 truncate">{{ entry.message }}</p>
                                <p class="text-xs text-gray-400">{{ entry.date }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
