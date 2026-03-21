<script setup>
import { ref, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    snapshots: Array,
});

// Quick actions
const snapshotLabel = ref('');
const takingSnapshot = ref(false);
const downloading = ref(false);
const uploading = ref(false);
const fileInput = ref(null);

// Remote operations
const activeRemoteTab = ref('export');
const remoteForm = reactive({
    protocol: 'scp',
    host: '',
    port: '',
    path: '',
    username: '',
    password: '',
});
const exporting = ref(false);
const importing = ref(false);

// Modals
const viewModal = ref(false);
const viewData = ref(null);
const viewLoading = ref(false);

const compareModal = ref(false);
const compareData = ref(null);
const compareLoading = ref(false);

const confirmRestore = ref(null);
const restoring = ref(false);

const confirmDelete = ref(null);
const deleting = ref(false);

// Migration
const migrationFileInput = ref(null);

function downloadConfig() {
    downloading.value = true;
    // Use a form submission approach for file download
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = route('config.backup.download');
    const csrfInput = document.createElement('input');
    csrfInput.type = 'hidden';
    csrfInput.name = '_token';
    csrfInput.value = document.querySelector('meta[name="csrf-token"]')?.content || '';
    form.appendChild(csrfInput);
    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
    setTimeout(() => { downloading.value = false; }, 2000);
}

function triggerUpload() {
    fileInput.value?.click();
}

function handleUpload(event) {
    const file = event.target.files[0];
    if (!file) return;

    uploading.value = true;
    const formData = new FormData();
    formData.append('config_file', file);

    router.post(route('config.backup.upload'), formData, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            uploading.value = false;
            if (fileInput.value) fileInput.value.value = '';
        },
    });
}

function takeSnapshot() {
    takingSnapshot.value = true;
    router.post(route('config.backup.snapshot'), {
        label: snapshotLabel.value || undefined,
    }, {
        preserveScroll: true,
        onFinish: () => {
            takingSnapshot.value = false;
            snapshotLabel.value = '';
        },
    });
}

function exportRemote() {
    exporting.value = true;
    router.post(route('config.backup.export-remote'), { ...remoteForm }, {
        preserveScroll: true,
        onFinish: () => { exporting.value = false; },
    });
}

function importRemote() {
    if (!confirm('This will overwrite the current running configuration. Are you sure?')) return;

    importing.value = true;
    router.post(route('config.backup.import-remote'), { ...remoteForm }, {
        preserveScroll: true,
        onFinish: () => { importing.value = false; },
    });
}

async function viewSnapshot(id) {
    viewLoading.value = true;
    viewModal.value = true;
    try {
        const response = await fetch(route('config.backup.snapshot.show', id));
        viewData.value = await response.json();
    } catch (e) {
        viewData.value = { error: 'Failed to load snapshot.' };
    }
    viewLoading.value = false;
}

function restoreSnapshot(id) {
    confirmRestore.value = id;
}

function doRestore() {
    if (!confirmRestore.value) return;
    restoring.value = true;
    router.post(route('config.backup.snapshot.restore', confirmRestore.value), {}, {
        preserveScroll: true,
        onFinish: () => {
            restoring.value = false;
            confirmRestore.value = null;
        },
    });
}

function deleteSnapshot(id) {
    confirmDelete.value = id;
}

function doDelete() {
    if (!confirmDelete.value) return;
    deleting.value = true;
    router.delete(route('config.backup.snapshot.destroy', confirmDelete.value), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            confirmDelete.value = null;
        },
    });
}

async function compareSnapshot(id) {
    compareLoading.value = true;
    compareModal.value = true;
    try {
        const response = await fetch(route('config.backup.compare') + '?' + new URLSearchParams({ snapshot_id: id }));
        compareData.value = await response.json();
    } catch (e) {
        compareData.value = { error: 'Failed to compare.' };
    }
    compareLoading.value = false;
}

function formatSize(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
}

// Migration
function downloadMigration() {
    downloadConfig();
}

function triggerMigrationUpload() {
    migrationFileInput.value?.click();
}

function handleMigrationUpload(event) {
    const file = event.target.files[0];
    if (!file) return;

    if (!confirm('Importing a configuration from another VyOS instance may cause issues if hardware differs (interface names, etc.). Continue?')) {
        if (migrationFileInput.value) migrationFileInput.value.value = '';
        return;
    }

    uploading.value = true;
    const formData = new FormData();
    formData.append('config_file', file);

    router.post(route('config.backup.upload'), formData, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            uploading.value = false;
            if (migrationFileInput.value) migrationFileInput.value.value = '';
        },
    });
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Backup & Restore</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <div class="space-y-6">
            <!-- Quick Actions -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Quick Actions</h2>
                </div>
                <div class="p-5">
                    <div class="flex flex-wrap gap-3">
                        <button
                            @click="downloadConfig"
                            :disabled="downloading"
                            class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            {{ downloading ? 'Downloading...' : 'Download Config' }}
                        </button>

                        <button
                            @click="triggerUpload"
                            :disabled="uploading"
                            class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-amber-600 text-white hover:bg-amber-700 disabled:opacity-50 transition-colors"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                            </svg>
                            {{ uploading ? 'Uploading...' : 'Upload Config' }}
                        </button>
                        <input ref="fileInput" type="file" accept=".json,.conf,.boot" class="hidden" @change="handleUpload" />

                        <div class="flex items-center gap-2">
                            <input
                                v-model="snapshotLabel"
                                type="text"
                                placeholder="Snapshot label (optional)"
                                class="rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2.5 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                            <button
                                @click="takeSnapshot"
                                :disabled="takingSnapshot"
                                class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-green-600 text-white hover:bg-green-700 disabled:opacity-50 transition-colors"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                {{ takingSnapshot ? 'Saving...' : 'Take Snapshot' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Remote Operations -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Remote Operations</h2>
                </div>
                <div class="p-5">
                    <!-- Tabs -->
                    <div class="flex border-b border-gray-200 dark:border-gray-700 mb-4">
                        <button
                            @click="activeRemoteTab = 'export'"
                            class="px-4 py-2 text-sm font-medium border-b-2 transition-colors"
                            :class="activeRemoteTab === 'export' ? 'border-primary-500 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                        >
                            Export to Remote
                        </button>
                        <button
                            @click="activeRemoteTab = 'import'"
                            class="px-4 py-2 text-sm font-medium border-b-2 transition-colors"
                            :class="activeRemoteTab === 'import' ? 'border-primary-500 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                        >
                            Import from Remote
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Protocol</label>
                            <select
                                v-model="remoteForm.protocol"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                            >
                                <option value="scp">SFTP / SCP</option>
                                <option value="ftp">FTP</option>
                                <option value="tftp">TFTP</option>
                                <option value="http">HTTP</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Host</label>
                            <input
                                v-model="remoteForm.host"
                                type="text"
                                placeholder="e.g. backup.example.com"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Port <span class="text-gray-400">(optional)</span></label>
                            <input
                                v-model="remoteForm.port"
                                type="number"
                                placeholder="Default"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Path</label>
                            <input
                                v-model="remoteForm.path"
                                type="text"
                                placeholder="e.g. /backups/vyos-config.json"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div v-if="remoteForm.protocol === 'scp' || remoteForm.protocol === 'ftp'">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Username</label>
                            <input
                                v-model="remoteForm.username"
                                type="text"
                                placeholder="Username"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div v-if="remoteForm.protocol === 'scp' || remoteForm.protocol === 'ftp'">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Password</label>
                            <input
                                v-model="remoteForm.password"
                                type="password"
                                placeholder="Password"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>

                    <div class="mt-4">
                        <div v-if="activeRemoteTab === 'export'">
                            <button
                                @click="exportRemote"
                                :disabled="exporting || !remoteForm.host || !remoteForm.path"
                                class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                            >
                                {{ exporting ? 'Exporting...' : 'Export Config' }}
                            </button>
                        </div>
                        <div v-else>
                            <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 mb-3">
                                <p class="text-sm text-amber-700">Importing will overwrite the current running configuration. A backup will be saved automatically before import.</p>
                            </div>
                            <button
                                @click="importRemote"
                                :disabled="importing || !remoteForm.host || !remoteForm.path"
                                class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-amber-600 text-white hover:bg-amber-700 disabled:opacity-50 transition-colors"
                            >
                                {{ importing ? 'Importing...' : 'Import Config' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Local Snapshots -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Local Snapshots</h2>
                </div>
                <div class="p-5">
                    <div v-if="snapshots.length === 0" class="text-sm text-gray-400 text-center py-8">
                        No snapshots yet. Take a snapshot to save the current configuration.
                    </div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-gray-500 border-b border-gray-200 dark:border-gray-700">
                                    <th class="pb-2 pr-4 font-medium">ID</th>
                                    <th class="pb-2 pr-4 font-medium">Label</th>
                                    <th class="pb-2 pr-4 font-medium">Date</th>
                                    <th class="pb-2 pr-4 font-medium">Created By</th>
                                    <th class="pb-2 pr-4 font-medium">Size</th>
                                    <th class="pb-2 font-medium text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <tr v-for="snapshot in snapshots" :key="snapshot.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                    <td class="py-3 pr-4 font-mono text-gray-500">{{ snapshot.id }}</td>
                                    <td class="py-3 pr-4 font-medium text-gray-900 dark:text-gray-100">{{ snapshot.label }}</td>
                                    <td class="py-3 pr-4 text-gray-600 dark:text-gray-400">{{ snapshot.created_at }}</td>
                                    <td class="py-3 pr-4 text-gray-600 dark:text-gray-400">{{ snapshot.created_by }}</td>
                                    <td class="py-3 pr-4 text-gray-600 dark:text-gray-400 font-mono">{{ formatSize(snapshot.size) }}</td>
                                    <td class="py-3 text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            <button
                                                @click="viewSnapshot(snapshot.id)"
                                                class="px-2 py-1 text-xs font-medium rounded bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                                                title="View"
                                            >
                                                View
                                            </button>
                                            <button
                                                @click="compareSnapshot(snapshot.id)"
                                                class="px-2 py-1 text-xs font-medium rounded bg-blue-100 text-blue-700 hover:bg-blue-200 transition-colors"
                                                title="Compare with current"
                                            >
                                                Compare
                                            </button>
                                            <button
                                                @click="restoreSnapshot(snapshot.id)"
                                                class="px-2 py-1 text-xs font-medium rounded bg-green-100 text-green-700 hover:bg-green-200 transition-colors"
                                                title="Restore"
                                            >
                                                Restore
                                            </button>
                                            <button
                                                @click="deleteSnapshot(snapshot.id)"
                                                class="px-2 py-1 text-xs font-medium rounded bg-red-100 text-red-700 hover:bg-red-200 transition-colors"
                                                title="Delete"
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

            <!-- Migration -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Migration</h2>
                </div>
                <div class="p-5">
                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 mb-4">
                        <p class="text-sm text-amber-700">
                            Migration exports/imports are intended for moving configurations between VyOS instances.
                            Be aware that hardware differences (interface names, disk paths, etc.) may require manual adjustments after import.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <button
                            @click="downloadMigration"
                            class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Export for Migration
                        </button>
                        <button
                            @click="triggerMigrationUpload"
                            class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium rounded-lg bg-amber-600 text-white hover:bg-amber-700 transition-colors"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                            </svg>
                            Import from Migration
                        </button>
                        <input ref="migrationFileInput" type="file" accept=".json,.conf,.boot" class="hidden" @change="handleMigrationUpload" />
                    </div>
                </div>
            </div>
        </div>

        <!-- View Snapshot Modal -->
        <Teleport to="body">
            <div v-if="viewModal" class="fixed inset-0 z-50 flex items-center justify-center">
                <div class="absolute inset-0 bg-black/50" @click="viewModal = false; viewData = null"></div>
                <div class="relative bg-white rounded-xl shadow-xl w-full max-w-4xl max-h-[80vh] m-4 flex flex-col">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100">
                            {{ viewData?.label || 'Snapshot' }}
                            <span v-if="viewData?.created_at" class="text-sm font-normal text-gray-500 ml-2">{{ viewData.created_at }}</span>
                        </h3>
                        <button @click="viewModal = false; viewData = null" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="flex-1 overflow-auto p-5">
                        <div v-if="viewLoading" class="text-center text-gray-500 py-8">Loading...</div>
                        <div v-else-if="viewData?.error" class="text-center text-red-500 py-8">{{ viewData.error }}</div>
                        <pre v-else class="text-xs text-gray-700 font-mono whitespace-pre-wrap">{{ viewData?.config_text }}</pre>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Compare Modal -->
        <Teleport to="body">
            <div v-if="compareModal" class="fixed inset-0 z-50 flex items-center justify-center">
                <div class="absolute inset-0 bg-black/50" @click="compareModal = false; compareData = null"></div>
                <div class="relative bg-white rounded-xl shadow-xl w-full max-w-6xl max-h-[80vh] m-4 flex flex-col">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100">
                            Compare: Current Config vs {{ compareData?.snapshot_label || 'Snapshot' }}
                        </h3>
                        <button @click="compareModal = false; compareData = null" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="flex-1 overflow-auto p-5">
                        <div v-if="compareLoading" class="text-center text-gray-500 py-8">Loading...</div>
                        <div v-else-if="compareData?.error" class="text-center text-red-500 py-8">{{ compareData.error }}</div>
                        <div v-else class="grid grid-cols-2 gap-4">
                            <div>
                                <h4 class="text-sm font-medium text-gray-700 mb-2">Current Running Config</h4>
                                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap bg-gray-50 rounded-lg p-3 border border-gray-200 max-h-[60vh] overflow-auto">{{ compareData?.current }}</pre>
                            </div>
                            <div>
                                <h4 class="text-sm font-medium text-gray-700 mb-2">Snapshot: {{ compareData?.snapshot_label }} ({{ compareData?.snapshot_date }})</h4>
                                <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap bg-gray-50 rounded-lg p-3 border border-gray-200 max-h-[60vh] overflow-auto">{{ compareData?.snapshot }}</pre>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Restore Confirmation Modal -->
        <Teleport to="body">
            <div v-if="confirmRestore" class="fixed inset-0 z-50 flex items-center justify-center">
                <div class="absolute inset-0 bg-black/50" @click="confirmRestore = null"></div>
                <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md m-4 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2">Restore Snapshot</h3>
                    <p class="text-sm text-gray-600 mb-4">
                        This will overwrite the current running configuration with the selected snapshot.
                        A backup of the current config will be saved automatically before restoring.
                    </p>
                    <div class="flex justify-end gap-3">
                        <button
                            @click="confirmRestore = null"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            @click="doRestore"
                            :disabled="restoring"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-green-600 text-white hover:bg-green-700 disabled:opacity-50 transition-colors"
                        >
                            {{ restoring ? 'Restoring...' : 'Restore' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Delete Confirmation Modal -->
        <Teleport to="body">
            <div v-if="confirmDelete" class="fixed inset-0 z-50 flex items-center justify-center">
                <div class="absolute inset-0 bg-black/50" @click="confirmDelete = null"></div>
                <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md m-4 p-6">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2">Delete Snapshot</h3>
                    <p class="text-sm text-gray-600 mb-4">
                        Are you sure you want to delete this snapshot? This action cannot be undone.
                    </p>
                    <div class="flex justify-end gap-3">
                        <button
                            @click="confirmDelete = null"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            @click="doDelete"
                            :disabled="deleting"
                            class="px-4 py-2 text-sm font-medium rounded-lg bg-red-600 text-white hover:bg-red-700 disabled:opacity-50 transition-colors"
                        >
                            {{ deleting ? 'Deleting...' : 'Delete' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
