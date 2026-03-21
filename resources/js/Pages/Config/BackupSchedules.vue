<script setup>
import { ref, reactive, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    destinations: Array,
    schedules: Array,
    logs: Array,
    nodes: Array,
});

// --- Destination Form ---
const showDestForm = ref(false);
const destSaving = ref(false);
const destForm = reactive({
    name: '',
    type: 's3',
    config: {},
});

const destTypeOptions = [
    { value: 's3', label: 'AWS S3' },
    { value: 'gcs', label: 'Google Cloud Storage' },
    { value: 'dropbox', label: 'Dropbox' },
    { value: 'nfs', label: 'NFS' },
    { value: 'smb', label: 'SMB' },
    { value: 'local', label: 'Local' },
];

const destTypeLabel = (type) => destTypeOptions.find(o => o.value === type)?.label || type;

function resetDestForm() {
    destForm.name = '';
    destForm.type = 's3';
    destForm.config = {};
    showDestForm.value = false;
}

function saveDestination() {
    destSaving.value = true;
    router.post(route('config.backup-schedules.destinations.store'), {
        name: destForm.name,
        type: destForm.type,
        config: { ...destForm.config },
    }, {
        preserveScroll: true,
        onFinish: () => { destSaving.value = false; },
        onSuccess: () => { resetDestForm(); },
    });
}

function testDestination(id) {
    router.post(route('config.backup-schedules.destinations.test', id), {}, {
        preserveScroll: true,
    });
}

const confirmDeleteDest = ref(null);
function deleteDestination() {
    if (!confirmDeleteDest.value) return;
    router.delete(route('config.backup-schedules.destinations.destroy', confirmDeleteDest.value), {
        preserveScroll: true,
        onFinish: () => { confirmDeleteDest.value = null; },
    });
}

// --- Schedule Form ---
const showSchedForm = ref(false);
const schedSaving = ref(false);
const schedForm = reactive({
    node_id: '',
    backup_destination_id: '',
    frequency: 'daily',
    cron_expression: '',
    time: '02:00',
    day_of_week: '0',
    day_of_month: '1',
    retention_count: 30,
});

function resetSchedForm() {
    schedForm.node_id = '';
    schedForm.backup_destination_id = '';
    schedForm.frequency = 'daily';
    schedForm.cron_expression = '';
    schedForm.time = '02:00';
    schedForm.day_of_week = '0';
    schedForm.day_of_month = '1';
    schedForm.retention_count = 30;
    showSchedForm.value = false;
}

function saveSchedule() {
    schedSaving.value = true;
    router.post(route('config.backup-schedules.schedules.store'), { ...schedForm }, {
        preserveScroll: true,
        onFinish: () => { schedSaving.value = false; },
        onSuccess: () => { resetSchedForm(); },
    });
}

function toggleScheduleActive(schedule) {
    router.put(route('config.backup-schedules.schedules.update', schedule.id), {
        is_active: !schedule.is_active,
    }, { preserveScroll: true });
}

function deleteSchedule(id) {
    if (!confirm('Delete this backup schedule?')) return;
    router.delete(route('config.backup-schedules.schedules.destroy', id), { preserveScroll: true });
}

// --- Run Now ---
const runNowForm = reactive({ node_id: '', backup_destination_id: '' });
const showRunNow = ref(false);
const runningNow = ref(false);

function openRunNow(schedule) {
    if (schedule) {
        runNowForm.node_id = schedule.node_id;
        runNowForm.backup_destination_id = schedule.backup_destination_id;
    } else {
        runNowForm.node_id = props.node?.id || '';
        runNowForm.backup_destination_id = '';
    }
    showRunNow.value = true;
}

function executeRunNow() {
    runningNow.value = true;
    router.post(route('config.backup-schedules.run-now'), { ...runNowForm }, {
        preserveScroll: true,
        onFinish: () => {
            runningNow.value = false;
            showRunNow.value = false;
        },
    });
}

// --- Logs ---
const logFilter = reactive({
    status: '',
});

const filteredLogs = computed(() => {
    let result = props.logs || [];
    if (logFilter.status) {
        result = result.filter(l => l.status === logFilter.status);
    }
    return result;
});

const autoRefresh = ref(false);
let refreshInterval = null;

function toggleAutoRefresh() {
    autoRefresh.value = !autoRefresh.value;
    if (autoRefresh.value) {
        refreshInterval = setInterval(() => {
            router.reload({ only: ['logs'], preserveScroll: true });
        }, 10000);
    } else {
        clearInterval(refreshInterval);
        refreshInterval = null;
    }
}

// --- Helpers ---
function formatSize(bytes) {
    if (!bytes) return '-';
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
}

function formatDuration(seconds) {
    if (!seconds) return '-';
    return parseFloat(seconds).toFixed(2) + 's';
}

const daysOfWeek = [
    { value: '0', label: 'Sunday' },
    { value: '1', label: 'Monday' },
    { value: '2', label: 'Tuesday' },
    { value: '3', label: 'Wednesday' },
    { value: '4', label: 'Thursday' },
    { value: '5', label: 'Friday' },
    { value: '6', label: 'Saturday' },
];

function frequencyLabel(freq) {
    return { hourly: 'Hourly', daily: 'Daily', weekly: 'Weekly', monthly: 'Monthly', custom: 'Custom' }[freq] || freq;
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Scheduled Backups</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Configure automated backups to cloud and network storage destinations</p>
        </div>

        <div class="space-y-6">
            <!-- Storage Destinations -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Storage Destinations</h2>
                    <button
                        @click="showDestForm = true"
                        class="inline-flex items-center gap-2 px-3 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Add Destination
                    </button>
                </div>
                <div class="p-5">
                    <div v-if="destinations.length === 0" class="text-sm text-gray-400 text-center py-8">
                        No storage destinations configured. Add one to start scheduling backups.
                    </div>
                    <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div
                            v-for="dest in destinations"
                            :key="dest.id"
                            class="border border-gray-200 rounded-lg p-4 hover:border-gray-300 transition-colors"
                        >
                            <div class="flex items-start justify-between mb-3">
                                <div>
                                    <h3 class="font-medium text-gray-900">{{ dest.name }}</h3>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium mt-1"
                                        :class="{
                                            'bg-orange-100 text-orange-700': dest.type === 's3',
                                            'bg-blue-100 text-blue-700': dest.type === 'gcs',
                                            'bg-indigo-100 text-indigo-700': dest.type === 'dropbox',
                                            'bg-green-100 text-green-700': dest.type === 'nfs',
                                            'bg-purple-100 text-purple-700': dest.type === 'smb',
                                            'bg-gray-100 text-gray-700': dest.type === 'local',
                                        }"
                                    >
                                        {{ destTypeLabel(dest.type) }}
                                    </span>
                                </div>
                                <span
                                    class="w-2.5 h-2.5 rounded-full flex-shrink-0 mt-1"
                                    :class="dest.is_active ? 'bg-green-400' : 'bg-gray-300'"
                                ></span>
                            </div>
                            <div class="text-xs text-gray-500 mb-3">
                                <template v-if="dest.type === 's3' || dest.type === 'gcs'">
                                    Bucket: {{ dest.config.bucket || '-' }}
                                </template>
                                <template v-else-if="dest.type === 'nfs' || dest.type === 'smb'">
                                    Path: {{ dest.config.mount_path || '-' }}
                                </template>
                                <template v-else-if="dest.type === 'local'">
                                    Path: {{ dest.config.path || 'backups' }}
                                </template>
                                <template v-else-if="dest.type === 'dropbox'">
                                    Prefix: {{ dest.config.path_prefix || '/' }}
                                </template>
                            </div>
                            <div v-if="dest.last_tested_at" class="text-xs text-gray-400 mb-3">
                                Last tested: {{ dest.last_tested_at }}
                            </div>
                            <div class="flex items-center gap-1">
                                <button
                                    @click="testDestination(dest.id)"
                                    class="px-2 py-1 text-xs font-medium rounded bg-blue-100 text-blue-700 hover:bg-blue-200 transition-colors"
                                >
                                    Test
                                </button>
                                <button
                                    @click="confirmDeleteDest = dest.id"
                                    class="px-2 py-1 text-xs font-medium rounded bg-red-100 text-red-700 hover:bg-red-200 transition-colors"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Backup Schedules -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Backup Schedules</h2>
                    <div class="flex items-center gap-2">
                        <button
                            @click="openRunNow(null)"
                            class="inline-flex items-center gap-2 px-3 py-1.5 text-sm font-medium rounded-lg bg-green-600 text-white hover:bg-green-700 transition-colors"
                        >
                            Run Now
                        </button>
                        <button
                            @click="showSchedForm = true"
                            class="inline-flex items-center gap-2 px-3 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            Add Schedule
                        </button>
                    </div>
                </div>
                <div class="p-5">
                    <div v-if="schedules.length === 0" class="text-sm text-gray-400 text-center py-8">
                        No backup schedules configured.
                    </div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-gray-500 border-b border-gray-200 dark:border-gray-700">
                                    <th class="pb-2 pr-4 font-medium">Node</th>
                                    <th class="pb-2 pr-4 font-medium">Destination</th>
                                    <th class="pb-2 pr-4 font-medium">Frequency</th>
                                    <th class="pb-2 pr-4 font-medium">Next Run</th>
                                    <th class="pb-2 pr-4 font-medium">Last Run</th>
                                    <th class="pb-2 pr-4 font-medium">Retention</th>
                                    <th class="pb-2 font-medium text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <tr v-for="sched in schedules" :key="sched.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                    <td class="py-3 pr-4 font-medium text-gray-900">{{ sched.node_name }}</td>
                                    <td class="py-3 pr-4 text-gray-600">
                                        <span>{{ sched.destination_name }}</span>
                                        <span class="ml-1 text-xs text-gray-400">({{ destTypeLabel(sched.destination_type) }})</span>
                                    </td>
                                    <td class="py-3 pr-4 text-gray-600">
                                        {{ frequencyLabel(sched.frequency) }}
                                        <span v-if="sched.frequency === 'custom'" class="text-xs text-gray-400 ml-1">{{ sched.cron_expression }}</span>
                                        <span v-else-if="sched.frequency !== 'hourly'" class="text-xs text-gray-400 ml-1">@ {{ sched.time }}</span>
                                    </td>
                                    <td class="py-3 pr-4 text-gray-600 font-mono text-xs">{{ sched.next_run_at || '-' }}</td>
                                    <td class="py-3 pr-4 text-gray-600 font-mono text-xs">{{ sched.last_run_at || 'Never' }}</td>
                                    <td class="py-3 pr-4 text-gray-600">{{ sched.retention_count }}</td>
                                    <td class="py-3 text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            <button
                                                @click="toggleScheduleActive(sched)"
                                                class="px-2 py-1 text-xs font-medium rounded transition-colors"
                                                :class="sched.is_active ? 'bg-green-100 text-green-700 hover:bg-green-200' : 'bg-gray-100 text-gray-500 hover:bg-gray-200'"
                                            >
                                                {{ sched.is_active ? 'Active' : 'Paused' }}
                                            </button>
                                            <button
                                                @click="openRunNow(sched)"
                                                class="px-2 py-1 text-xs font-medium rounded bg-blue-100 text-blue-700 hover:bg-blue-200 transition-colors"
                                            >
                                                Run
                                            </button>
                                            <button
                                                @click="deleteSchedule(sched.id)"
                                                class="px-2 py-1 text-xs font-medium rounded bg-red-100 text-red-700 hover:bg-red-200 transition-colors"
                                            >
                                                Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Backup History -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Backup History</h2>
                    <div class="flex items-center gap-3">
                        <select
                            v-model="logFilter.status"
                            class="rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                        >
                            <option value="">All Status</option>
                            <option value="success">Success</option>
                            <option value="failed">Failed</option>
                            <option value="running">Running</option>
                        </select>
                        <button
                            @click="toggleAutoRefresh"
                            class="px-2 py-1 text-xs font-medium rounded transition-colors"
                            :class="autoRefresh ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                        >
                            {{ autoRefresh ? 'Auto-refresh ON' : 'Auto-refresh' }}
                        </button>
                    </div>
                </div>
                <div class="p-5">
                    <div v-if="filteredLogs.length === 0" class="text-sm text-gray-400 text-center py-8">
                        No backup history yet.
                    </div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-gray-500 border-b border-gray-200 dark:border-gray-700">
                                    <th class="pb-2 pr-4 font-medium">Date</th>
                                    <th class="pb-2 pr-4 font-medium">Node</th>
                                    <th class="pb-2 pr-4 font-medium">Destination</th>
                                    <th class="pb-2 pr-4 font-medium">Status</th>
                                    <th class="pb-2 pr-4 font-medium">File</th>
                                    <th class="pb-2 pr-4 font-medium">Size</th>
                                    <th class="pb-2 pr-4 font-medium">Duration</th>
                                    <th class="pb-2 font-medium">Type</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <tr v-for="log in filteredLogs" :key="log.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                    <td class="py-3 pr-4 text-gray-600 font-mono text-xs">{{ log.created_at }}</td>
                                    <td class="py-3 pr-4 font-medium text-gray-900">{{ log.node_name }}</td>
                                    <td class="py-3 pr-4 text-gray-600">{{ log.destination_name }}</td>
                                    <td class="py-3 pr-4">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                            :class="{
                                                'bg-green-100 text-green-700': log.status === 'success',
                                                'bg-red-100 text-red-700': log.status === 'failed',
                                                'bg-blue-100 text-blue-700': log.status === 'running',
                                            }"
                                        >
                                            {{ log.status }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4 text-gray-600 font-mono text-xs max-w-[200px] truncate" :title="log.filename">
                                        {{ log.filename || '-' }}
                                    </td>
                                    <td class="py-3 pr-4 text-gray-600 font-mono text-xs">{{ formatSize(log.size_bytes) }}</td>
                                    <td class="py-3 pr-4 text-gray-600 font-mono text-xs">{{ formatDuration(log.duration_seconds) }}</td>
                                    <td class="py-3 text-gray-500 text-xs">{{ log.is_manual ? 'Manual' : 'Scheduled' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add Destination Modal -->
        <Teleport to="body">
            <div v-if="showDestForm" class="fixed inset-0 z-50 flex items-center justify-center">
                <div class="absolute inset-0 bg-black/50" @click="resetDestForm"></div>
                <div class="relative bg-white rounded-xl shadow-xl w-full max-w-lg m-4 max-h-[80vh] overflow-y-auto">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100">Add Storage Destination</h3>
                        <button @click="resetDestForm" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Name</label>
                            <input v-model="destForm.name" type="text" placeholder="e.g. Production S3 Backups"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Type</label>
                            <select v-model="destForm.type" @change="destForm.config = {}"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white">
                                <option v-for="opt in destTypeOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                            </select>
                        </div>

                        <!-- S3 fields -->
                        <template v-if="destForm.type === 's3'">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Bucket</label>
                                <input v-model="destForm.config.bucket" type="text" placeholder="my-backup-bucket"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Region</label>
                                <input v-model="destForm.config.region" type="text" placeholder="us-east-1"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Access Key ID</label>
                                <input v-model="destForm.config.access_key_id" type="text" placeholder="AKIAIOSFODNN7EXAMPLE"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Secret Access Key</label>
                                <input v-model="destForm.config.secret_access_key" type="password"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Path Prefix <span class="text-gray-400">(optional)</span></label>
                                <input v-model="destForm.config.path_prefix" type="text" placeholder="vyos-backups"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Endpoint <span class="text-gray-400">(optional, for S3-compatible)</span></label>
                                <input v-model="destForm.config.endpoint" type="text" placeholder="https://s3.example.com"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                        </template>

                        <!-- GCS fields -->
                        <template v-if="destForm.type === 'gcs'">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Bucket</label>
                                <input v-model="destForm.config.bucket" type="text" placeholder="my-gcs-bucket"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Project ID</label>
                                <input v-model="destForm.config.project_id" type="text" placeholder="my-project-id"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Access Key ID (S3 Interop)</label>
                                <input v-model="destForm.config.access_key_id" type="text"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Secret Access Key (S3 Interop)</label>
                                <input v-model="destForm.config.secret_access_key" type="password"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Path Prefix <span class="text-gray-400">(optional)</span></label>
                                <input v-model="destForm.config.path_prefix" type="text" placeholder="vyos-backups"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                        </template>

                        <!-- Dropbox fields -->
                        <template v-if="destForm.type === 'dropbox'">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Access Token</label>
                                <input v-model="destForm.config.access_token" type="password"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Path Prefix <span class="text-gray-400">(optional)</span></label>
                                <input v-model="destForm.config.path_prefix" type="text" placeholder="vyos-backups"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                        </template>

                        <!-- NFS fields -->
                        <template v-if="destForm.type === 'nfs'">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Mount Path</label>
                                <input v-model="destForm.config.mount_path" type="text" placeholder="/mnt/nfs/backups"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div class="bg-amber-50 border border-amber-200 rounded-lg p-3">
                                <p class="text-xs text-amber-700">The NFS share must be pre-mounted on the server at the specified path.</p>
                            </div>
                        </template>

                        <!-- SMB fields -->
                        <template v-if="destForm.type === 'smb'">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Mount Path</label>
                                <input v-model="destForm.config.mount_path" type="text" placeholder="/mnt/smb/backups"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            </div>
                            <div class="bg-amber-50 border border-amber-200 rounded-lg p-3">
                                <p class="text-xs text-amber-700">The SMB share must be pre-mounted on the server at the specified path.</p>
                            </div>
                        </template>

                        <!-- Local fields -->
                        <template v-if="destForm.type === 'local'">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Storage Path</label>
                                <input v-model="destForm.config.path" type="text" placeholder="backups"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                                <p class="text-xs text-gray-400 mt-1">Relative to storage/app/</p>
                            </div>
                        </template>
                    </div>
                    <div class="flex justify-end gap-3 px-5 py-4 border-t border-gray-200">
                        <button @click="resetDestForm"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors">
                            Cancel
                        </button>
                        <button @click="saveDestination" :disabled="destSaving || !destForm.name"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors">
                            {{ destSaving ? 'Saving...' : 'Save Destination' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Add Schedule Modal -->
        <Teleport to="body">
            <div v-if="showSchedForm" class="fixed inset-0 z-50 flex items-center justify-center">
                <div class="absolute inset-0 bg-black/50" @click="resetSchedForm"></div>
                <div class="relative bg-white rounded-xl shadow-xl w-full max-w-lg m-4 max-h-[80vh] overflow-y-auto">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100">Add Backup Schedule</h3>
                        <button @click="resetSchedForm" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node</label>
                            <select v-model="schedForm.node_id"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white">
                                <option value="">Select a node...</option>
                                <option v-for="n in nodes" :key="n.id" :value="n.id">{{ n.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Destination</label>
                            <select v-model="schedForm.backup_destination_id"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white">
                                <option value="">Select a destination...</option>
                                <option v-for="d in destinations" :key="d.id" :value="d.id">{{ d.name }} ({{ destTypeLabel(d.type) }})</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Frequency</label>
                            <select v-model="schedForm.frequency"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white">
                                <option value="hourly">Hourly</option>
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                                <option value="custom">Custom Cron</option>
                            </select>
                        </div>
                        <div v-if="schedForm.frequency !== 'hourly' && schedForm.frequency !== 'custom'">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Time</label>
                            <input v-model="schedForm.time" type="time"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                        </div>
                        <div v-if="schedForm.frequency === 'weekly'">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Day of Week</label>
                            <select v-model="schedForm.day_of_week"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white">
                                <option v-for="d in daysOfWeek" :key="d.value" :value="d.value">{{ d.label }}</option>
                            </select>
                        </div>
                        <div v-if="schedForm.frequency === 'monthly'">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Day of Month</label>
                            <select v-model="schedForm.day_of_month"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white">
                                <option v-for="d in 28" :key="d" :value="String(d)">{{ d }}</option>
                            </select>
                        </div>
                        <div v-if="schedForm.frequency === 'custom'">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Cron Expression</label>
                            <input v-model="schedForm.cron_expression" type="text" placeholder="*/30 * * * *"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-mono focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            <p class="text-xs text-gray-400 mt-1">Standard cron format: minute hour day month weekday</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Retention Count</label>
                            <input v-model.number="schedForm.retention_count" type="number" min="1" max="9999"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                            <p class="text-xs text-gray-400 mt-1">Number of backups to keep (older ones are automatically deleted)</p>
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 px-5 py-4 border-t border-gray-200">
                        <button @click="resetSchedForm"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors">
                            Cancel
                        </button>
                        <button @click="saveSchedule" :disabled="schedSaving || !schedForm.node_id || !schedForm.backup_destination_id"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors">
                            {{ schedSaving ? 'Saving...' : 'Create Schedule' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Run Now Modal -->
        <Teleport to="body">
            <div v-if="showRunNow" class="fixed inset-0 z-50 flex items-center justify-center">
                <div class="absolute inset-0 bg-black/50" @click="showRunNow = false"></div>
                <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md m-4 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Run Backup Now</h3>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node</label>
                            <select v-model="runNowForm.node_id"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white">
                                <option value="">Select a node...</option>
                                <option v-for="n in nodes" :key="n.id" :value="n.id">{{ n.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Destination</label>
                            <select v-model="runNowForm.backup_destination_id"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white">
                                <option value="">Select a destination...</option>
                                <option v-for="d in destinations" :key="d.id" :value="d.id">{{ d.name }} ({{ destTypeLabel(d.type) }})</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 mt-6">
                        <button @click="showRunNow = false"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors">
                            Cancel
                        </button>
                        <button @click="executeRunNow" :disabled="runningNow || !runNowForm.node_id || !runNowForm.backup_destination_id"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-green-600 text-white hover:bg-green-700 disabled:opacity-50 transition-colors">
                            {{ runningNow ? 'Running...' : 'Run Backup' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Delete Destination Confirmation -->
        <Teleport to="body">
            <div v-if="confirmDeleteDest" class="fixed inset-0 z-50 flex items-center justify-center">
                <div class="absolute inset-0 bg-black/50" @click="confirmDeleteDest = null"></div>
                <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md m-4 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-2">Delete Destination</h3>
                    <p class="text-sm text-gray-600 mb-4">
                        This will delete the storage destination and all associated schedules. Existing backup logs will be preserved. This action cannot be undone.
                    </p>
                    <div class="flex justify-end gap-3">
                        <button @click="confirmDeleteDest = null"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors">
                            Cancel
                        </button>
                        <button @click="deleteDestination"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-red-600 text-white hover:bg-red-700 transition-colors">
                            Delete
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
