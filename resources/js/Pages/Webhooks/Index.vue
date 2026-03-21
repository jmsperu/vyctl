<script setup>
import { ref, computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const props = defineProps({
    endpoints: Array,
});

const localEndpoints = ref([...(props.endpoints || [])]);
const showCreateModal = ref(false);
const showLogsPanel = ref(null);
const endpointLogs = ref([]);
const loadingLogs = ref(false);

const toast = ref(null);
let toastTimeout = null;
function showToast(message, type = 'success') {
    if (toastTimeout) clearTimeout(toastTimeout);
    toast.value = { message, type };
    toastTimeout = setTimeout(() => { toast.value = null; }, 4000);
}

// ── Form ──
const form = ref(newForm());

function newForm() {
    return {
        name: '',
        slug: '',
        secret: '',
        action_type: 'create_alert',
        action_config: {},
        enabled: true,
    };
}

function autoSlug() {
    form.value.slug = form.value.name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
}

function generateSecret() {
    const arr = new Uint8Array(32);
    crypto.getRandomValues(arr);
    form.value.secret = Array.from(arr, b => b.toString(16).padStart(2, '0')).join('');
}

const actionTypes = [
    { value: 'create_alert', label: 'Create Alert', color: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
    { value: 'run_command', label: 'Run Command', color: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' },
    { value: 'trigger_backup', label: 'Trigger Backup', color: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' },
    { value: 'custom', label: 'Custom (Log Only)', color: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300' },
];

function actionTypeBadge(type) {
    return actionTypes.find(t => t.value === type) || actionTypes[3];
}

function webhookUrl(endpoint) {
    return `${window.location.origin}/webhooks/${endpoint.slug}`;
}

async function copyUrl(endpoint) {
    try {
        await navigator.clipboard.writeText(webhookUrl(endpoint));
        showToast('URL copied to clipboard');
    } catch {
        showToast('Failed to copy', 'error');
    }
}

function openCreate() {
    form.value = newForm();
    showCreateModal.value = true;
}

async function saveEndpoint() {
    try {
        const res = await axios.post(route('webhook-endpoints.store'), form.value);
        localEndpoints.value.unshift(res.data);
        showCreateModal.value = false;
        showToast('Endpoint created');
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to create endpoint', 'error');
    }
}

async function toggleEndpoint(ep) {
    try {
        await axios.put(route('webhook-endpoints.update', ep.id), { enabled: !ep.enabled });
        ep.enabled = !ep.enabled;
        showToast(`Endpoint ${ep.enabled ? 'enabled' : 'disabled'}`);
    } catch (e) {
        showToast('Failed to update endpoint', 'error');
    }
}

async function deleteEndpoint(ep) {
    if (!confirm(`Delete endpoint "${ep.name}"?`)) return;
    try {
        await axios.delete(route('webhook-endpoints.destroy', ep.id));
        localEndpoints.value = localEndpoints.value.filter(e => e.id !== ep.id);
        showToast('Endpoint deleted');
    } catch (e) {
        showToast('Failed to delete endpoint', 'error');
    }
}

async function viewLogs(ep) {
    if (showLogsPanel.value === ep.id) {
        showLogsPanel.value = null;
        return;
    }
    showLogsPanel.value = ep.id;
    loadingLogs.value = true;
    try {
        const res = await axios.get(route('webhook-endpoints.logs', ep.id));
        endpointLogs.value = res.data;
    } catch {
        endpointLogs.value = [];
    } finally {
        loadingLogs.value = false;
    }
}

function formatTime(ts) {
    if (!ts) return '-';
    return new Date(ts).toLocaleString();
}

function statusClasses(status) {
    const map = {
        success: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
        failed: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
        rejected: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300',
    };
    return map[status] || map.failed;
}

const curlExample = computed(() => {
    return `curl -X POST ${window.location.origin}/webhooks/YOUR-SLUG \\
  -H "Content-Type: application/json" \\
  -H "X-Signature: <hmac-sha256-hex>" \\
  -d '{"title":"Test Alert","message":"Something happened","severity":"warning"}'`;
});
</script>

<template>
    <div>
        <!-- Page Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Webhook Endpoints</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Receive inbound webhooks to trigger alerts, commands, or backups.</p>
        </div>

        <!-- Toast -->
        <Transition name="toast">
            <div
                v-if="toast"
                class="mb-4 px-4 py-3 rounded-xl text-sm font-medium"
                :class="toast.type === 'error'
                    ? 'bg-red-50 text-red-700 border border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800'
                    : 'bg-green-50 text-green-700 border border-green-200 dark:bg-green-900/30 dark:text-green-300 dark:border-green-800'"
            >
                {{ toast.message }}
            </div>
        </Transition>

        <!-- Actions -->
        <div class="flex items-center justify-between mb-4">
            <span class="text-sm text-gray-500 dark:text-gray-400">{{ localEndpoints.length }} endpoint(s)</span>
            <button
                @click="openCreate"
                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
            >
                + Create Endpoint
            </button>
        </div>

        <!-- Empty state -->
        <div v-if="!localEndpoints.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
            <svg class="mx-auto w-12 h-12 text-gray-300 dark:text-gray-600 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
            </svg>
            <p class="text-gray-500 dark:text-gray-400 mb-4">No webhook endpoints configured yet.</p>
            <div class="bg-gray-50 dark:bg-gray-700/50 rounded-lg p-4 text-left max-w-xl mx-auto">
                <p class="text-xs font-medium text-gray-600 dark:text-gray-300 mb-2">Example curl command:</p>
                <pre class="text-xs text-gray-500 dark:text-gray-400 whitespace-pre-wrap break-all">{{ curlExample }}</pre>
            </div>
        </div>

        <!-- Endpoint Cards -->
        <div v-else class="space-y-4">
            <div
                v-for="ep in localEndpoints"
                :key="ep.id"
                class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5"
            >
                <div class="flex items-start justify-between">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-3 mb-2">
                            <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ ep.name }}</h3>
                            <span
                                class="px-2 py-0.5 text-xs font-medium rounded-full"
                                :class="actionTypeBadge(ep.action_type).color"
                            >
                                {{ actionTypeBadge(ep.action_type).label }}
                            </span>
                            <span
                                v-if="!ep.enabled"
                                class="px-2 py-0.5 text-xs font-medium rounded-full bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400"
                            >
                                Disabled
                            </span>
                        </div>

                        <!-- URL -->
                        <div class="flex items-center gap-2 mb-2">
                            <code class="text-xs bg-gray-100 dark:bg-gray-700 px-2 py-1 rounded text-gray-600 dark:text-gray-300 truncate max-w-md">
                                {{ webhookUrl(ep) }}
                            </code>
                            <button
                                @click="copyUrl(ep)"
                                class="text-xs text-primary-600 dark:text-primary-400 hover:underline flex-shrink-0"
                            >
                                Copy
                            </button>
                        </div>

                        <!-- Stats -->
                        <div class="flex flex-wrap gap-4 text-xs text-gray-500 dark:text-gray-400">
                            <span>Triggered: <strong class="text-gray-700 dark:text-gray-300">{{ ep.trigger_count }}</strong> times</span>
                            <span v-if="ep.last_triggered_at">Last: <strong class="text-gray-700 dark:text-gray-300">{{ formatTime(ep.last_triggered_at) }}</strong></span>
                            <span v-if="ep.secret" class="text-green-600 dark:text-green-400">HMAC verified</span>
                            <span v-if="ep.creator">by {{ ep.creator.name }}</span>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 flex-shrink-0 ml-4">
                        <!-- Toggle -->
                        <button
                            @click="toggleEndpoint(ep)"
                            class="relative w-10 h-5 rounded-full transition-colors"
                            :class="ep.enabled ? 'bg-primary-500' : 'bg-gray-300 dark:bg-gray-600'"
                        >
                            <span
                                class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform"
                                :class="ep.enabled ? 'translate-x-5' : 'translate-x-0'"
                            ></span>
                        </button>
                        <button
                            @click="viewLogs(ep)"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                        >
                            {{ showLogsPanel === ep.id ? 'Hide Logs' : 'Logs' }}
                        </button>
                        <button
                            @click="deleteEndpoint(ep)"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors"
                        >
                            Delete
                        </button>
                    </div>
                </div>

                <!-- Logs Panel -->
                <div v-if="showLogsPanel === ep.id" class="mt-4 border-t border-gray-100 dark:border-gray-700 pt-4">
                    <h4 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Recent Logs</h4>
                    <div v-if="loadingLogs" class="text-sm text-gray-500 dark:text-gray-400">Loading...</div>
                    <div v-else-if="!endpointLogs.length" class="text-sm text-gray-500 dark:text-gray-400">No logs yet.</div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-700/50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">Time</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">Source IP</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">Status</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">Payload</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">Response</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <tr v-for="log in endpointLogs" :key="log.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-300 whitespace-nowrap">{{ formatTime(log.created_at) }}</td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-300">{{ log.source_ip || '-' }}</td>
                                    <td class="px-3 py-2">
                                        <span class="px-2 py-0.5 text-xs font-medium rounded-full" :class="statusClasses(log.status)">
                                            {{ log.status }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-300 max-w-xs truncate">
                                        {{ typeof log.payload === 'object' ? JSON.stringify(log.payload).substring(0, 80) : (log.payload || '-') }}
                                    </td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-300 max-w-xs truncate">{{ log.response || '-' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Help -->
        <div class="mt-6 bg-gray-50 dark:bg-gray-800/50 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <p class="text-xs font-medium text-gray-600 dark:text-gray-300 mb-2">Test with curl:</p>
            <pre class="text-xs text-gray-500 dark:text-gray-400 whitespace-pre-wrap break-all">{{ curlExample }}</pre>
        </div>

        <!-- ═══════════════════════════════════════ -->
        <!-- CREATE MODAL                            -->
        <!-- ═══════════════════════════════════════ -->
        <Teleport to="body">
            <Transition name="modal">
                <div v-if="showCreateModal" class="fixed inset-0 z-[80] flex items-center justify-center p-4" @click.self="showCreateModal = false">
                    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showCreateModal = false"></div>
                    <div class="relative w-full max-w-lg max-h-[85vh] overflow-y-auto bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Create Webhook Endpoint</h3>

                        <div class="space-y-4">
                            <!-- Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Name</label>
                                <input v-model="form.name" @input="autoSlug" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. Grafana Alerts" />
                            </div>

                            <!-- Slug -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Slug (URL path)</label>
                                <div class="flex items-center gap-2">
                                    <span class="text-xs text-gray-400 dark:text-gray-500">/webhooks/</span>
                                    <input v-model="form.slug" type="text" class="flex-1 px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="grafana-alerts" />
                                </div>
                            </div>

                            <!-- Secret -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Secret (HMAC-SHA256, optional)</label>
                                <div class="flex gap-2">
                                    <input v-model="form.secret" type="text" class="flex-1 px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent font-mono" placeholder="Leave empty for no verification" />
                                    <button @click="generateSecret" class="px-3 py-2 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors whitespace-nowrap">
                                        Generate
                                    </button>
                                </div>
                            </div>

                            <!-- Action Type -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Action Type</label>
                                <select v-model="form.action_type" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-for="t in actionTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                                </select>
                            </div>

                            <!-- Dynamic Config -->
                            <div v-if="form.action_type === 'run_command'">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node ID</label>
                                <input v-model="form.action_config.node_id" type="number" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent mb-2" placeholder="Node ID" />
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Commands (one per line)</label>
                                <textarea v-model="form.action_config._commandsText" rows="3" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent font-mono" placeholder="show interfaces&#10;show ip route"></textarea>
                            </div>

                            <div v-if="form.action_type === 'trigger_backup'">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node ID</label>
                                <input v-model="form.action_config.node_id" type="number" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="Node ID" />
                            </div>

                            <div v-if="form.action_type === 'create_alert'" class="text-sm text-gray-500 dark:text-gray-400">
                                Incoming webhook payload should include <code class="bg-gray-100 dark:bg-gray-700 px-1 rounded">title</code>, <code class="bg-gray-100 dark:bg-gray-700 px-1 rounded">message</code>, and optionally <code class="bg-gray-100 dark:bg-gray-700 px-1 rounded">severity</code>.
                            </div>

                            <div v-if="form.action_type === 'custom'" class="text-sm text-gray-500 dark:text-gray-400">
                                Custom endpoints only log the webhook -- no automated action is taken.
                            </div>

                            <!-- Enabled -->
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input v-model="form.enabled" type="checkbox" class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-primary-600 focus:ring-primary-500" />
                                <span class="text-sm text-gray-700 dark:text-gray-300">Enabled</span>
                            </label>
                        </div>

                        <div class="flex justify-end gap-3 mt-6">
                            <button
                                @click="showCreateModal = false"
                                class="px-4 py-2 text-sm font-medium rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                @click="saveEndpoint"
                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                            >
                                Create
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.toast-enter-active, .toast-leave-active { transition: all 0.3s ease; }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translateY(-8px); }
.modal-enter-active, .modal-leave-active { transition: all 0.2s ease; }
.modal-enter-from, .modal-leave-to { opacity: 0; }
</style>
