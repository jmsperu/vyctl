<script setup>
import { ref, computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const props = defineProps({
    rules: Array,
    recentLogs: Array,
    nodes: Array,
});

const activeTab = ref('rules');
const tabs = [
    { key: 'rules', label: 'Rules' },
    { key: 'logs', label: 'Execution Log' },
];

const localRules = ref([...(props.rules || [])]);
const localLogs = ref([...(props.recentLogs || [])]);
const showRuleModal = ref(false);
const editingRule = ref(null);

const toast = ref(null);
let toastTimeout = null;
function showToast(message, type = 'success') {
    if (toastTimeout) clearTimeout(toastTimeout);
    toast.value = { message, type };
    toastTimeout = setTimeout(() => { toast.value = null; }, 4000);
}

// ── Metrics (same as alert rules) ──
const metrics = [
    { value: 'cpu', label: 'CPU Usage' },
    { value: 'memory', label: 'Memory Usage' },
    { value: 'interface_down', label: 'Interface Down' },
    { value: 'bgp_session_down', label: 'BGP Session Down' },
    { value: 'node_offline', label: 'Node Offline' },
    { value: 'ntp_unsync', label: 'NTP Not Synced' },
    { value: 'vpn_tunnel_down', label: 'VPN Tunnel Down' },
    { value: 'wireguard_peer_down', label: 'WireGuard Peer Down' },
    { value: 'firewall_drops', label: 'Firewall Drops' },
    { value: 'disk_usage', label: 'Disk Usage' },
];

const severities = [
    { value: '', label: 'Any Severity' },
    { value: 'critical', label: 'Critical' },
    { value: 'warning', label: 'Warning' },
    { value: 'info', label: 'Info' },
];

const actionTypes = [
    { value: 'run_command', label: 'Run Command', color: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' },
    { value: 'restart_service', label: 'Restart Service', color: 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300' },
    { value: 'failover_route', label: 'Failover Route', color: 'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300' },
    { value: 'notify_only', label: 'Notify Only', color: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300' },
];

function actionTypeBadge(type) {
    return actionTypes.find(t => t.value === type) || actionTypes[3];
}

function metricLabel(val) {
    return metrics.find(m => m.value === val)?.label || val;
}

// ── Rule Form ──
const ruleForm = ref(newRuleForm());

function newRuleForm() {
    return {
        name: '',
        alert_metric: 'cpu',
        alert_severity: '',
        node_id: null,
        action_type: 'run_command',
        action_config: { commands: [], service: '', prefix: '', next_hop: '' },
        cooldown_minutes: 30,
        enabled: true,
        _commandsText: '',
    };
}

function openAddRule() {
    editingRule.value = null;
    ruleForm.value = newRuleForm();
    showRuleModal.value = true;
}

function openEditRule(rule) {
    editingRule.value = rule;
    const config = rule.action_config || {};
    ruleForm.value = {
        name: rule.name,
        alert_metric: rule.alert_metric,
        alert_severity: rule.alert_severity || '',
        node_id: rule.node_id || null,
        action_type: rule.action_type,
        action_config: { ...config },
        cooldown_minutes: rule.cooldown_minutes ?? 30,
        enabled: rule.enabled,
        _commandsText: (config.commands || []).join('\n'),
    };
    showRuleModal.value = true;
}

async function saveRule() {
    const payload = { ...ruleForm.value };
    // Parse commands text
    if (payload.action_type === 'run_command') {
        payload.action_config = {
            commands: payload._commandsText.split('\n').map(s => s.trim()).filter(Boolean),
        };
    } else if (payload.action_type === 'restart_service') {
        payload.action_config = { service: payload.action_config.service || '' };
    } else if (payload.action_type === 'failover_route') {
        payload.action_config = { prefix: payload.action_config.prefix || '', next_hop: payload.action_config.next_hop || '' };
    } else {
        payload.action_config = {};
    }
    delete payload._commandsText;
    if (!payload.alert_severity) payload.alert_severity = null;
    if (!payload.node_id) payload.node_id = null;

    try {
        if (editingRule.value) {
            const res = await axios.put(route('remediation.update', editingRule.value.id), payload);
            const idx = localRules.value.findIndex(r => r.id === editingRule.value.id);
            if (idx !== -1) localRules.value[idx] = { ...localRules.value[idx], ...res.data };
            showToast('Rule updated');
        } else {
            const res = await axios.post(route('remediation.store'), payload);
            localRules.value.unshift(res.data);
            showToast('Rule created');
        }
        showRuleModal.value = false;
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to save rule', 'error');
    }
}

async function toggleRule(rule) {
    try {
        await axios.put(route('remediation.update', rule.id), { enabled: !rule.enabled });
        rule.enabled = !rule.enabled;
    } catch (e) {
        showToast('Failed to toggle rule', 'error');
    }
}

async function deleteRule(rule) {
    if (!confirm(`Delete rule "${rule.name}"?`)) return;
    try {
        await axios.delete(route('remediation.destroy', rule.id));
        localRules.value = localRules.value.filter(r => r.id !== rule.id);
        showToast('Rule deleted');
    } catch (e) {
        showToast('Failed to delete rule', 'error');
    }
}

// ── Logs ──
const logFilter = ref({ rule_id: '', node_id: '', status: '' });
const expandedLog = ref(null);

function toggleLogExpand(logId) {
    expandedLog.value = expandedLog.value === logId ? null : logId;
}

function formatTime(ts) {
    if (!ts) return '-';
    return new Date(ts).toLocaleString();
}

function statusClasses(status) {
    const map = {
        success: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
        failed: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
        skipped: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300',
    };
    return map[status] || map.failed;
}

const filteredLogs = computed(() => {
    return localLogs.value.filter(l => {
        if (logFilter.value.rule_id && l.rule_id != logFilter.value.rule_id) return false;
        if (logFilter.value.node_id && l.node_id != logFilter.value.node_id) return false;
        if (logFilter.value.status && l.status !== logFilter.value.status) return false;
        return true;
    });
});

function ruleNodeName(rule) {
    if (!rule.node_id) return 'All Nodes';
    const n = props.nodes?.find(x => x.id === rule.node_id);
    return n?.name || `Node #${rule.node_id}`;
}
</script>

<template>
    <div>
        <!-- Page Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Auto-Remediation</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Automatically respond to alerts with corrective actions.</p>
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

        <!-- Tabs -->
        <div class="border-b border-gray-200 dark:border-gray-700 mb-6">
            <nav class="flex gap-6">
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    @click="activeTab = tab.key"
                    class="pb-3 text-sm font-medium border-b-2 transition-colors"
                    :class="activeTab === tab.key
                        ? 'border-primary-500 text-primary-600 dark:text-primary-400'
                        : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 hover:border-gray-300 dark:hover:border-gray-600'"
                >
                    {{ tab.label }}
                </button>
            </nav>
        </div>

        <!-- ═══════════════════════════════════════ -->
        <!-- RULES TAB                               -->
        <!-- ═══════════════════════════════════════ -->
        <div v-if="activeTab === 'rules'">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200">Remediation Rules</h2>
                <button
                    @click="openAddRule"
                    class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                >
                    + Create Rule
                </button>
            </div>

            <!-- Empty state -->
            <div v-if="!localRules.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <svg class="mx-auto w-12 h-12 text-gray-300 dark:text-gray-600 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                </svg>
                <p class="text-gray-500 dark:text-gray-400">No remediation rules configured yet.</p>
            </div>

            <!-- Rule Cards -->
            <div v-else class="space-y-3">
                <div
                    v-for="rule in localRules"
                    :key="rule.id"
                    class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        <!-- Toggle -->
                        <button
                            @click="toggleRule(rule)"
                            class="relative w-10 h-5 rounded-full transition-colors flex-shrink-0"
                            :class="rule.enabled ? 'bg-primary-500' : 'bg-gray-300 dark:bg-gray-600'"
                        >
                            <span
                                class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform"
                                :class="rule.enabled ? 'translate-x-5' : 'translate-x-0'"
                            ></span>
                        </button>

                        <!-- Name -->
                        <span class="font-semibold text-gray-900 dark:text-gray-100">{{ rule.name }}</span>

                        <!-- Trigger -->
                        <div class="text-sm text-gray-600 dark:text-gray-400">
                            When <strong>{{ metricLabel(rule.alert_metric) }}</strong>
                            <span v-if="rule.alert_severity"> ({{ rule.alert_severity }})</span>
                        </div>

                        <!-- Node -->
                        <span class="text-xs text-gray-500 dark:text-gray-500 bg-gray-100 dark:bg-gray-700 px-2 py-0.5 rounded-full">
                            {{ ruleNodeName(rule) }}
                        </span>

                        <!-- Action type badge -->
                        <span
                            class="px-2 py-0.5 text-xs font-medium rounded-full"
                            :class="actionTypeBadge(rule.action_type).color"
                        >
                            {{ actionTypeBadge(rule.action_type).label }}
                        </span>

                        <!-- Cooldown -->
                        <span class="text-xs text-gray-400 dark:text-gray-500">
                            Cooldown: {{ rule.cooldown_minutes }}m
                        </span>

                        <!-- Trigger count -->
                        <span class="text-xs text-gray-400 dark:text-gray-500">
                            Triggered: {{ rule.trigger_count }}x
                        </span>

                        <div class="ml-auto flex items-center gap-2 flex-shrink-0">
                            <span v-if="rule.last_triggered_at" class="text-xs text-gray-400 dark:text-gray-500">
                                Last: {{ formatTime(rule.last_triggered_at) }}
                            </span>
                            <button
                                @click="openEditRule(rule)"
                                class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                            >
                                Edit
                            </button>
                            <button
                                @click="deleteRule(rule)"
                                class="px-3 py-1.5 text-xs font-medium rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════ -->
        <!-- EXECUTION LOG TAB                       -->
        <!-- ═══════════════════════════════════════ -->
        <div v-if="activeTab === 'logs'">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200">Execution Log</h2>
                <div class="flex gap-2">
                    <select v-model="logFilter.status" class="px-3 py-1.5 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100">
                        <option value="">All Status</option>
                        <option value="success">Success</option>
                        <option value="failed">Failed</option>
                        <option value="skipped">Skipped</option>
                    </select>
                </div>
            </div>

            <div v-if="!filteredLogs.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <p class="text-gray-500 dark:text-gray-400">No remediation executions yet.</p>
            </div>

            <div v-else class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Time</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Rule</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Node</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Trigger</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Action</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <template v-for="log in filteredLogs" :key="log.id">
                                <tr
                                    class="hover:bg-gray-50 dark:hover:bg-gray-700/30 cursor-pointer"
                                    @click="toggleLogExpand(log.id)"
                                >
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300 whitespace-nowrap">{{ formatTime(log.created_at) }}</td>
                                    <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ log.rule?.name || `Rule #${log.rule_id}` }}</td>
                                    <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ log.node?.name || `Node #${log.node_id}` }}</td>
                                    <td class="px-4 py-3 text-gray-700 dark:text-gray-300">
                                        {{ metricLabel(log.trigger_metric) }}
                                        <span v-if="log.trigger_value" class="text-gray-500"> = {{ log.trigger_value }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-gray-700 dark:text-gray-300 max-w-xs truncate">{{ log.action_taken }}</td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-0.5 text-xs font-medium rounded-full" :class="statusClasses(log.status)">
                                            {{ log.status }}
                                        </span>
                                    </td>
                                </tr>
                                <!-- Expanded output -->
                                <tr v-if="expandedLog === log.id">
                                    <td colspan="6" class="px-4 py-3 bg-gray-50 dark:bg-gray-700/30">
                                        <div class="text-xs">
                                            <p class="font-medium text-gray-700 dark:text-gray-300 mb-1">Output:</p>
                                            <pre class="whitespace-pre-wrap text-gray-600 dark:text-gray-400 bg-gray-100 dark:bg-gray-800 rounded-lg p-3 max-h-48 overflow-y-auto">{{ log.output || '(no output)' }}</pre>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════ -->
        <!-- RULE MODAL                              -->
        <!-- ═══════════════════════════════════════ -->
        <Teleport to="body">
            <Transition name="modal">
                <div v-if="showRuleModal" class="fixed inset-0 z-[80] flex items-center justify-center p-4" @click.self="showRuleModal = false">
                    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showRuleModal = false"></div>
                    <div class="relative w-full max-w-lg max-h-[85vh] overflow-y-auto bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">
                            {{ editingRule ? 'Edit Rule' : 'Create Remediation Rule' }}
                        </h3>

                        <div class="space-y-4">
                            <!-- Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Name</label>
                                <input v-model="ruleForm.name" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. Restart BGP on session down" />
                            </div>

                            <!-- Metric -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Alert Metric</label>
                                <select v-model="ruleForm.alert_metric" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-for="m in metrics" :key="m.value" :value="m.value">{{ m.label }}</option>
                                </select>
                            </div>

                            <!-- Severity filter -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Severity Filter (optional)</label>
                                <select v-model="ruleForm.alert_severity" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-for="s in severities" :key="s.value" :value="s.value">{{ s.label }}</option>
                                </select>
                            </div>

                            <!-- Node -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node</label>
                                <select v-model="ruleForm.node_id" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option :value="null">All Nodes</option>
                                    <option v-for="node in props.nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                                </select>
                            </div>

                            <!-- Action Type -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Action Type</label>
                                <select v-model="ruleForm.action_type" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-for="t in actionTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                                </select>
                            </div>

                            <!-- Dynamic config -->
                            <div v-if="ruleForm.action_type === 'run_command'">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">VyOS Commands (one per line)</label>
                                <textarea v-model="ruleForm._commandsText" rows="3" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent font-mono" placeholder="show ip bgp summary&#10;restart bgp"></textarea>
                            </div>

                            <div v-if="ruleForm.action_type === 'restart_service'">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Service Name</label>
                                <input v-model="ruleForm.action_config.service" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. bgp, ospf, wireguard" />
                            </div>

                            <div v-if="ruleForm.action_type === 'failover_route'" class="space-y-2">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Route Prefix</label>
                                    <input v-model="ruleForm.action_config.prefix" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. 0.0.0.0/0" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">New Next-Hop</label>
                                    <input v-model="ruleForm.action_config.next_hop" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. 10.0.0.1" />
                                </div>
                            </div>

                            <div v-if="ruleForm.action_type === 'notify_only'" class="text-sm text-gray-500 dark:text-gray-400">
                                Creates a notification when the alert fires, but takes no corrective action.
                            </div>

                            <!-- Cooldown -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Cooldown (minutes)</label>
                                <input v-model.number="ruleForm.cooldown_minutes" type="number" min="1" max="1440" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                            </div>

                            <!-- Enabled -->
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input v-model="ruleForm.enabled" type="checkbox" class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-primary-600 focus:ring-primary-500" />
                                <span class="text-sm text-gray-700 dark:text-gray-300">Enabled</span>
                            </label>
                        </div>

                        <div class="flex justify-end gap-3 mt-6">
                            <button
                                @click="showRuleModal = false"
                                class="px-4 py-2 text-sm font-medium rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                @click="saveRule"
                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                            >
                                {{ editingRule ? 'Update' : 'Create' }}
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
