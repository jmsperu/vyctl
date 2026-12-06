<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');

const props = defineProps({
    channels: Array,
    rules: Array,
    nodes: Array,
    recentHistory: Array,
});

// ── Tabs ──
const activeTab = ref('channels');
const tabs = [
    { key: 'channels', label: 'Notification Channels' },
    { key: 'rules', label: 'Alert Rules' },
    { key: 'history', label: 'Alert History' },
    { key: 'maintenance', label: 'Maintenance' },
];

// ── Toast ──
const toast = ref(null);
let toastTimeout = null;
function showToast(message, type = 'success') {
    if (toastTimeout) clearTimeout(toastTimeout);
    toast.value = { message, type };
    toastTimeout = setTimeout(() => { toast.value = null; }, 4000);
}

// ═══════════════════════════════════════════
// TAB 1: NOTIFICATION CHANNELS
// ═══════════════════════════════════════════
const localChannels = ref([...(props.channels || [])]);
const showChannelModal = ref(false);
const channelForm = ref(newChannelForm());

const channelTypes = [
    { value: 'slack', label: 'Slack', color: 'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300' },
    { value: 'email', label: 'Email', color: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' },
    { value: 'sms', label: 'SMS', color: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' },
    { value: 'webhook', label: 'Webhook', color: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300' },
    { value: 'xcobean_sms', label: 'XcoBean SMS', color: 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300' },
    { value: 'twilio', label: 'Twilio', color: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
    { value: 'telegram', label: 'Telegram', color: 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300' },
    { value: 'teams', label: 'Microsoft Teams', color: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300' },
    { value: 'discord', label: 'Discord', color: 'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300' },
    { value: 'pagerduty', label: 'PagerDuty', color: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' },
    { value: 'pushover', label: 'Pushover', color: 'bg-cyan-100 text-cyan-700 dark:bg-cyan-900/40 dark:text-cyan-300' },
    { value: 'ntfy', label: 'Ntfy', color: 'bg-lime-100 text-lime-700 dark:bg-lime-900/40 dark:text-lime-300' },
    { value: 'fcm', label: 'Firebase (Mobile)', color: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' },
];

function newChannelForm() {
    return {
        name: '',
        type: 'slack',
        enabled: true,
        config: {
            // Slack
            webhook_url: '',
            // Email
            to_addresses: '',
            smtp_host: '',
            smtp_port: '587',
            smtp_username: '',
            smtp_password: '',
            smtp_encryption: 'tls',
            from_name: '',
            from_address: '',
            // SMS
            api_url: '',
            method: 'POST',
            headers: '',
            body_template: '',
            phone_numbers: '',
            // Webhook
            url: '',
            webhook_method: 'POST',
            webhook_headers: '',
            webhook_body_template: '',
            // XcoBean SMS
            api_key: '',
            sender_id: '',
            xcobean_phones: '',
            // Twilio
            account_sid: '',
            auth_token: '',
            from_number: '',
            to_numbers: '',
            // Telegram
            bot_token: '',
            chat_id: '',
            // Microsoft Teams
            teams_webhook_url: '',
            // Discord
            discord_webhook_url: '',
            // PagerDuty
            routing_key: '',
            pd_component: 'network',
            pd_group: 'vyos',
            dedup_key: '',
            // Pushover
            app_token: '',
            user_key: '',
            pushover_device: '',
            pushover_sound: 'pushover',
            // Ntfy
            ntfy_server_url: 'https://ntfy.sh',
            ntfy_topic: '',
            ntfy_token: '',
            ntfy_click_url: '',
            // Firebase Cloud Messaging
            fcm_server_key: '',
            fcm_device_tokens: '',
        },
    };
}

function channelTypeBadge(type) {
    return channelTypes.find(t => t.value === type) || channelTypes[3];
}

function openAddChannel() {
    channelForm.value = newChannelForm();
    showChannelModal.value = true;
}

async function saveChannel() {
    try {
        const res = await axios.post(route('alerting.channels.store'), {
            name: channelForm.value.name,
            type: channelForm.value.type,
            enabled: channelForm.value.enabled,
            config: channelForm.value.config,
        });
        localChannels.value.push(res.data.channel || res.data);
        showChannelModal.value = false;
        showToast('Channel created successfully');
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to create channel', 'error');
    }
}

async function toggleChannel(channel) {
    try {
        await axios.put(route('alerting.channels.update', channel.id), {
            enabled: !channel.enabled,
        });
        channel.enabled = !channel.enabled;
        showToast(`Channel ${channel.enabled ? 'enabled' : 'disabled'}`);
    } catch (e) {
        showToast('Failed to update channel', 'error');
    }
}

async function testChannel(channel) {
    channel._testing = true;
    try {
        await axios.post(route('alerting.channels.test', channel.id));
        showToast('Test notification sent successfully');
    } catch (e) {
        showToast(e.response?.data?.message || 'Test notification failed', 'error');
    } finally {
        channel._testing = false;
    }
}

async function deleteChannel(channel) {
    if (!confirm(`Delete channel "${channel.name}"?`)) return;
    try {
        await axios.delete(route('alerting.channels.destroy', channel.id));
        localChannels.value = localChannels.value.filter(c => c.id !== channel.id);
        showToast('Channel deleted');
    } catch (e) {
        showToast('Failed to delete channel', 'error');
    }
}

// ═══════════════════════════════════════════
// TAB 2: ALERT RULES
// ═══════════════════════════════════════════
const localRules = ref([...(props.rules || [])]);
const showRuleModal = ref(false);
const editingRule = ref(null);
const ruleForm = ref(newRuleForm());

const severities = [
    { value: 'critical', label: 'Critical', color: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
    { value: 'warning', label: 'Warning', color: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300' },
    { value: 'info', label: 'Info', color: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' },
];

const metrics = [
    { value: 'cpu_usage', label: 'CPU Usage', suffix: '%', boolean: false },
    { value: 'memory_usage', label: 'Memory Usage', suffix: '%', boolean: false },
    { value: 'interface_down', label: 'Interface Down', suffix: '', boolean: true },
    { value: 'bgp_session_down', label: 'BGP Session Down', suffix: '', boolean: true },
    { value: 'node_offline', label: 'Node Offline', suffix: '', boolean: true },
    { value: 'ntp_not_synced', label: 'NTP Not Synced', suffix: '', boolean: true },
    { value: 'vpn_tunnel_down', label: 'VPN Tunnel Down', suffix: '', boolean: true },
    { value: 'wireguard_peer_down', label: 'WireGuard Peer Down', suffix: '', boolean: true },
    { value: 'firewall_drops', label: 'Firewall Drops', suffix: 'packets', boolean: false },
];

const operators = [
    { value: 'gt', label: 'Greater than' },
    { value: 'lt', label: 'Less than' },
    { value: 'eq', label: 'Equal to' },
    { value: 'ne', label: 'Not equal to' },
];

function newRuleForm() {
    return {
        name: '',
        severity: 'warning',
        metric: 'cpu_usage',
        operator: 'gt',
        threshold: 80,
        node_id: null,
        cooldown: 30,
        channel_ids: [],
        description: '',
        enabled: true,
    };
}

const selectedMetric = computed(() => metrics.find(m => m.value === ruleForm.value.metric));
const isBoolean = computed(() => selectedMetric.value?.boolean ?? false);

watch(() => ruleForm.value.metric, (val) => {
    const m = metrics.find(x => x.value === val);
    if (m?.boolean) {
        ruleForm.value.operator = 'gt';
        ruleForm.value.threshold = 0;
    }
});

function severityBadge(sev) {
    return severities.find(s => s.value === sev) || severities[2];
}

function metricLabel(val) {
    return metrics.find(m => m.value === val)?.label || val;
}

function operatorLabel(val) {
    const map = { gt: '>', lt: '<', eq: '=', ne: '!=' };
    return map[val] || val;
}

function ruleCondition(rule) {
    const m = metrics.find(x => x.value === rule.metric);
    if (m?.boolean) return 'is triggered';
    const op = operatorLabel(rule.operator);
    const suffix = m?.suffix || '';
    return `${op} ${rule.threshold}${suffix}`;
}

function ruleNodeName(rule) {
    if (!rule.node_id) return 'All Nodes';
    const n = props.nodes?.find(x => x.id === rule.node_id);
    return n?.name || `Node #${rule.node_id}`;
}

function ruleChannelNames(rule) {
    if (!rule.channel_ids?.length) return [];
    return rule.channel_ids.map(id => {
        const ch = localChannels.value.find(c => c.id === id);
        return ch?.name || `#${id}`;
    });
}

function openAddRule() {
    editingRule.value = null;
    ruleForm.value = newRuleForm();
    showRuleModal.value = true;
}

function openEditRule(rule) {
    editingRule.value = rule;
    ruleForm.value = {
        name: rule.name,
        severity: rule.severity,
        metric: rule.metric,
        operator: rule.operator || 'gt',
        threshold: rule.threshold ?? 0,
        node_id: rule.node_id || null,
        cooldown: rule.cooldown ?? 30,
        channel_ids: rule.channel_ids ? [...rule.channel_ids] : [],
        description: rule.description || '',
        enabled: rule.enabled,
    };
    showRuleModal.value = true;
}

async function saveRule() {
    try {
        if (editingRule.value) {
            const res = await axios.put(route('alerting.rules.update', editingRule.value.id), ruleForm.value);
            const idx = localRules.value.findIndex(r => r.id === editingRule.value.id);
            if (idx !== -1) localRules.value[idx] = res.data.rule || res.data;
            showToast('Rule updated');
        } else {
            const res = await axios.post(route('alerting.rules.store'), ruleForm.value);
            localRules.value.push(res.data.rule || res.data);
            showToast('Rule created');
        }
        showRuleModal.value = false;
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to save rule', 'error');
    }
}

async function toggleRule(rule) {
    try {
        await axios.put(route('alerting.rules.update', rule.id), { enabled: !rule.enabled });
        rule.enabled = !rule.enabled;
    } catch (e) {
        showToast('Failed to toggle rule', 'error');
    }
}

async function deleteRule(rule) {
    if (!confirm(`Delete rule "${rule.name}"?`)) return;
    try {
        await axios.delete(route('alerting.rules.destroy', rule.id));
        localRules.value = localRules.value.filter(r => r.id !== rule.id);
        showToast('Rule deleted');
    } catch (e) {
        showToast('Failed to delete rule', 'error');
    }
}

function toggleChannelId(id) {
    const idx = ruleForm.value.channel_ids.indexOf(id);
    if (idx === -1) ruleForm.value.channel_ids.push(id);
    else ruleForm.value.channel_ids.splice(idx, 1);
}

// ═══════════════════════════════════════════
// TAB 3: ALERT HISTORY
// ═══════════════════════════════════════════
const localHistory = ref([...(props.recentHistory || [])]);
const historySortKey = ref('timestamp');
const historySortDir = ref('desc');
const historyPage = ref(1);
const historyPerPage = 50;
let historyPoll = null;

const sortedHistory = computed(() => {
    const arr = [...localHistory.value];
    arr.sort((a, b) => {
        let va = a[historySortKey.value];
        let vb = b[historySortKey.value];
        if (historySortKey.value === 'timestamp') {
            va = new Date(va).getTime();
            vb = new Date(vb).getTime();
        }
        if (va < vb) return historySortDir.value === 'asc' ? -1 : 1;
        if (va > vb) return historySortDir.value === 'asc' ? 1 : -1;
        return 0;
    });
    return arr;
});

const totalPages = computed(() => Math.max(1, Math.ceil(sortedHistory.value.length / historyPerPage)));
const pagedHistory = computed(() => {
    const start = (historyPage.value - 1) * historyPerPage;
    return sortedHistory.value.slice(start, start + historyPerPage);
});

function toggleSort(key) {
    if (historySortKey.value === key) {
        historySortDir.value = historySortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        historySortKey.value = key;
        historySortDir.value = 'desc';
    }
}

function sortIcon(key) {
    if (historySortKey.value !== key) return '';
    return historySortDir.value === 'asc' ? '\u25B2' : '\u25BC';
}

function statusClasses(status) {
    const map = {
        active: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
        acknowledged: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300',
        resolved: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    };
    return map[status] || map.active;
}

async function acknowledgeAlert(alert) {
    try {
        await axios.put(route('alerting.history.acknowledge', alert.id));
        alert.status = 'acknowledged';
        showToast('Alert acknowledged');
    } catch (e) {
        showToast('Failed to acknowledge', 'error');
    }
}

async function resolveAlert(alert) {
    try {
        await axios.put(route('alerting.history.resolve', alert.id));
        alert.status = 'resolved';
        showToast('Alert resolved');
    } catch (e) {
        showToast('Failed to resolve', 'error');
    }
}

async function fetchHistory() {
    try {
        const res = await axios.get(route('alerting.history'));
        localHistory.value = res.data;
    } catch {}
}

function formatTime(ts) {
    if (!ts) return '-';
    const d = new Date(ts);
    return d.toLocaleString();
}

onMounted(() => {
    historyPoll = setInterval(fetchHistory, 10000);
    fetchMaintenanceWindows();
    fetchScheduledReboots();
});

onUnmounted(() => {
    if (historyPoll) clearInterval(historyPoll);
    if (toastTimeout) clearTimeout(toastTimeout);
});

// ═══════════════════════════════════════════
// TAB 4: MAINTENANCE WINDOWS
// ═══════════════════════════════════════════
const maintenanceWindows = ref([]);
const showMaintenanceModal = ref(false);
const maintenanceForm = ref(newMaintenanceForm());

function newMaintenanceForm() {
    return {
        title: '',
        node_id: null,
        starts_at: '',
        ends_at: '',
        description: '',
        suppress_alerts: true,
    };
}

async function fetchMaintenanceWindows() {
    try {
        const res = await axios.get(route('maintenance-windows.index'));
        maintenanceWindows.value = res.data;
    } catch {}
}

function maintenanceStatus(w) {
    const now = new Date();
    const start = new Date(w.starts_at);
    const end = new Date(w.ends_at);
    if (now >= start && now <= end) return 'active';
    if (now < start) return 'upcoming';
    return 'past';
}

function maintenanceStatusClasses(status) {
    const map = {
        active: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
        upcoming: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
        past: 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400',
    };
    return map[status] || map.past;
}

function maintenanceNodeName(w) {
    if (!w.node_id) return 'All Nodes';
    return w.node?.name || `Node #${w.node_id}`;
}

function openScheduleMaintenance() {
    maintenanceForm.value = newMaintenanceForm();
    showMaintenanceModal.value = true;
}

async function saveMaintenance() {
    try {
        const res = await axios.post(route('maintenance-windows.store'), maintenanceForm.value);
        maintenanceWindows.value.unshift(res.data);
        showMaintenanceModal.value = false;
        showToast('Maintenance window scheduled');
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to schedule maintenance', 'error');
    }
}

async function deleteMaintenance(w) {
    if (!confirm(`Delete maintenance window "${w.title}"?`)) return;
    try {
        await axios.delete(route('maintenance-windows.destroy', w.id));
        maintenanceWindows.value = maintenanceWindows.value.filter(x => x.id !== w.id);
        showToast('Maintenance window deleted');
    } catch (e) {
        showToast('Failed to delete maintenance window', 'error');
    }
}

// ═══════════════════════════════════════════
// SCHEDULED REBOOTS (within Maintenance tab)
// ═══════════════════════════════════════════
const scheduledReboots = ref([]);
const showRebootModal = ref(false);
const rebootForm = ref(newRebootForm());

function newRebootForm() {
    return {
        node_id: null,
        scheduled_at: '',
        reason: '',
    };
}

async function fetchScheduledReboots() {
    try {
        const res = await axios.get(route('scheduled-reboots.index'));
        scheduledReboots.value = res.data;
    } catch {}
}

function rebootStatusClasses(status) {
    const map = {
        pending: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
        executing: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300',
        completed: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
        cancelled: 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400',
        failed: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
    };
    return map[status] || map.pending;
}

function openScheduleReboot() {
    rebootForm.value = newRebootForm();
    showRebootModal.value = true;
}

async function saveReboot() {
    try {
        const res = await axios.post(route('scheduled-reboots.store'), rebootForm.value);
        scheduledReboots.value.unshift(res.data);
        showRebootModal.value = false;
        showToast('Reboot scheduled');
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to schedule reboot', 'error');
    }
}

async function cancelReboot(r) {
    if (!confirm('Cancel this scheduled reboot?')) return;
    try {
        await axios.post(route('scheduled-reboots.cancel', r.id));
        r.status = 'cancelled';
        showToast('Reboot cancelled');
    } catch (e) {
        showToast('Failed to cancel reboot', 'error');
    }
}


</script>

<template>
    <div>
        <!-- Page Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Alerting &amp; Notifications</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Configure notification channels, alert rules, and view alert history.</p>
        </div>

        <!-- Inline Toast -->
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
        <!-- TAB 1: NOTIFICATION CHANNELS            -->
        <!-- ═══════════════════════════════════════ -->
        <div v-if="activeTab === 'channels'">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200">Notification Channels</h2>
                <button
                    @click="openAddChannel"
                    class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                >
                    + Add Channel
                </button>
            </div>

            <!-- Empty state -->
            <div v-if="!localChannels.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <svg class="mx-auto w-12 h-12 text-gray-300 dark:text-gray-600 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                <p class="text-gray-500 dark:text-gray-400">No notification channels configured yet.</p>
            </div>

            <!-- Channel Cards -->
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="ch in localChannels"
                    :key="ch.id"
                    class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5"
                >
                    <div class="flex items-start justify-between mb-3">
                        <div>
                            <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ ch.name }}</h3>
                            <span
                                class="inline-block mt-1 px-2 py-0.5 text-xs font-medium rounded-full"
                                :class="channelTypeBadge(ch.type).color"
                            >
                                {{ channelTypeBadge(ch.type).label }}
                            </span>
                        </div>
                        <!-- Toggle -->
                        <button
                            @click="toggleChannel(ch)"
                            class="relative w-10 h-5 rounded-full transition-colors"
                            :class="ch.enabled ? 'bg-primary-500' : 'bg-gray-300 dark:bg-gray-600'"
                        >
                            <span
                                class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform"
                                :class="ch.enabled ? 'translate-x-5' : 'translate-x-0'"
                            ></span>
                        </button>
                    </div>
                    <div class="flex items-center gap-2 mt-3">
                        <button
                            @click="testChannel(ch)"
                            :disabled="ch._testing"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors disabled:opacity-50"
                        >
                            {{ ch._testing ? 'Sending...' : 'Test' }}
                        </button>
                        <button
                            @click="deleteChannel(ch)"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════ -->
        <!-- TAB 2: ALERT RULES                      -->
        <!-- ═══════════════════════════════════════ -->
        <div v-if="activeTab === 'rules'">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200">Alert Rules</h2>
                <button
                    @click="openAddRule"
                    class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                >
                    + Add Rule
                </button>
            </div>

            <!-- Empty state -->
            <div v-if="!localRules.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <svg class="mx-auto w-12 h-12 text-gray-300 dark:text-gray-600 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <p class="text-gray-500 dark:text-gray-400">No alert rules configured yet.</p>
            </div>

            <!-- Rule Cards -->
            <div class="space-y-3">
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

                        <!-- Name + severity -->
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="font-semibold text-gray-900 dark:text-gray-100 truncate">{{ rule.name }}</span>
                            <span
                                class="px-2 py-0.5 text-xs font-medium rounded-full flex-shrink-0"
                                :class="severityBadge(rule.severity).color"
                            >
                                {{ severityBadge(rule.severity).label }}
                            </span>
                        </div>

                        <!-- Metric + condition -->
                        <div class="text-sm text-gray-600 dark:text-gray-400">
                            {{ metricLabel(rule.metric) }} {{ ruleCondition(rule) }}
                        </div>

                        <!-- Node -->
                        <span class="text-xs text-gray-500 dark:text-gray-500 bg-gray-100 dark:bg-gray-700 px-2 py-0.5 rounded-full">
                            {{ ruleNodeName(rule) }}
                        </span>

                        <!-- Cooldown -->
                        <span class="text-xs text-gray-400 dark:text-gray-500">
                            Cooldown: {{ rule.cooldown ?? 30 }}m
                        </span>

                        <!-- Channel badges -->
                        <div class="flex flex-wrap gap-1">
                            <span
                                v-for="name in ruleChannelNames(rule)"
                                :key="name"
                                class="text-xs px-2 py-0.5 rounded-full bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300"
                            >
                                {{ name }}
                            </span>
                        </div>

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
        <!-- TAB 3: ALERT HISTORY                    -->
        <!-- ═══════════════════════════════════════ -->
        <div v-if="activeTab === 'history'">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200">Alert History</h2>
                <a :href="route('export.alert-history')" class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                    Export CSV
                </a>
            </div>

            <div v-if="!localHistory.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <p class="text-gray-500 dark:text-gray-400">No alerts recorded yet.</p>
            </div>

            <div v-else class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                            <tr>
                                <th
                                    v-for="col in [
                                        { key: 'timestamp', label: 'Timestamp' },
                                        { key: 'severity', label: 'Severity' },
                                        { key: 'node_name', label: 'Node' },
                                        { key: 'metric', label: 'Metric' },
                                        { key: 'value', label: 'Value' },
                                        { key: 'message', label: 'Message' },
                                        { key: 'status', label: 'Status' },
                                    ]"
                                    :key="col.key"
                                    @click="toggleSort(col.key)"
                                    class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider cursor-pointer hover:text-gray-700 dark:hover:text-gray-200 select-none"
                                >
                                    {{ col.label }} {{ sortIcon(col.key) }}
                                </th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            <tr v-for="alert in pagedHistory" :key="alert.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300 whitespace-nowrap">{{ formatTime(alert.timestamp) }}</td>
                                <td class="px-4 py-3">
                                    <span
                                        class="px-2 py-0.5 text-xs font-medium rounded-full"
                                        :class="severityBadge(alert.severity).color"
                                    >
                                        {{ severityBadge(alert.severity).label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ alert.node_name || '-' }}</td>
                                <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ metricLabel(alert.metric) }}</td>
                                <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ alert.value ?? '-' }}</td>
                                <td class="px-4 py-3 text-gray-700 dark:text-gray-300 max-w-xs truncate">{{ alert.message || '-' }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1.5">
                                        <span
                                            v-if="alert.status === 'active'"
                                            class="w-2 h-2 rounded-full bg-red-500 animate-pulse"
                                        ></span>
                                        <span
                                            class="px-2 py-0.5 text-xs font-medium rounded-full"
                                            :class="statusClasses(alert.status)"
                                        >
                                            {{ alert.status ? alert.status.charAt(0).toUpperCase() + alert.status.slice(1) : 'Active' }}
                                        </span>
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1">
                                        <button
                                            v-if="alert.status === 'active'"
                                            @click="acknowledgeAlert(alert)"
                                            class="px-2 py-1 text-xs font-medium rounded-lg bg-yellow-50 text-yellow-700 hover:bg-yellow-100 dark:bg-yellow-900/20 dark:text-yellow-300 dark:hover:bg-yellow-900/40 transition-colors"
                                        >
                                            Ack
                                        </button>
                                        <button
                                            v-if="alert.status !== 'resolved'"
                                            @click="resolveAlert(alert)"
                                            class="px-2 py-1 text-xs font-medium rounded-lg bg-green-50 text-green-700 hover:bg-green-100 dark:bg-green-900/20 dark:text-green-300 dark:hover:bg-green-900/40 transition-colors"
                                        >
                                            Resolve
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="totalPages > 1" class="flex items-center justify-between px-4 py-3 border-t border-gray-100 dark:border-gray-700">
                    <span class="text-xs text-gray-500 dark:text-gray-400">
                        Page {{ historyPage }} of {{ totalPages }} ({{ sortedHistory.length }} alerts)
                    </span>
                    <div class="flex gap-1">
                        <button
                            @click="historyPage = Math.max(1, historyPage - 1)"
                            :disabled="historyPage <= 1"
                            class="px-3 py-1 text-xs rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-40 transition-colors"
                        >
                            Prev
                        </button>
                        <button
                            @click="historyPage = Math.min(totalPages, historyPage + 1)"
                            :disabled="historyPage >= totalPages"
                            class="px-3 py-1 text-xs rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-40 transition-colors"
                        >
                            Next
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════ -->
        <!-- TAB 4: MAINTENANCE WINDOWS                -->
        <!-- ═══════════════════════════════════════ -->
        <div v-if="activeTab === 'maintenance'">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200">Maintenance Windows</h2>
                <button
                    @click="openScheduleMaintenance"
                    class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                >
                    + Schedule Maintenance
                </button>
            </div>

            <!-- Empty state -->
            <div v-if="!maintenanceWindows.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <svg class="mx-auto w-12 h-12 text-gray-300 dark:text-gray-600 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.573-1.066z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <p class="text-gray-500 dark:text-gray-400">No maintenance windows scheduled.</p>
            </div>

            <!-- Maintenance list -->
            <div v-else class="space-y-3">
                <div
                    v-for="w in maintenanceWindows"
                    :key="w.id"
                    class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5"
                >
                    <div class="flex items-start justify-between">
                        <div class="flex items-center gap-3">
                            <span
                                v-if="maintenanceStatus(w) === 'active'"
                                class="w-3 h-3 rounded-full bg-green-500 animate-pulse flex-shrink-0"
                            ></span>
                            <span
                                v-else-if="maintenanceStatus(w) === 'upcoming'"
                                class="w-3 h-3 rounded-full bg-blue-400 flex-shrink-0"
                            ></span>
                            <span
                                v-else
                                class="w-3 h-3 rounded-full bg-gray-300 dark:bg-gray-600 flex-shrink-0"
                            ></span>
                            <div>
                                <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ w.title }}</h3>
                                <p v-if="w.description" class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">{{ w.description }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span
                                class="px-2 py-0.5 text-xs font-medium rounded-full capitalize"
                                :class="maintenanceStatusClasses(maintenanceStatus(w))"
                            >
                                {{ maintenanceStatus(w) }}
                            </span>
                            <button
                                @click="deleteMaintenance(w)"
                                class="p-1.5 text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 rounded-lg transition-colors"
                                title="Delete"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-4 text-xs text-gray-500 dark:text-gray-400">
                        <span>Node: <strong class="text-gray-700 dark:text-gray-300">{{ maintenanceNodeName(w) }}</strong></span>
                        <span>Start: <strong class="text-gray-700 dark:text-gray-300">{{ formatTime(w.starts_at) }}</strong></span>
                        <span>End: <strong class="text-gray-700 dark:text-gray-300">{{ formatTime(w.ends_at) }}</strong></span>
                        <span v-if="w.suppress_alerts" class="text-yellow-600 dark:text-yellow-400">Alerts suppressed</span>
                        <span v-if="w.creator" class="text-gray-400">by {{ w.creator.name }}</span>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════ -->
            <!-- SCHEDULED REBOOTS (within Maintenance)  -->
            <!-- ═══════════════════════════════════════ -->
            <div class="mt-8">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200">Scheduled Reboots</h2>
                    <button
                        @click="openScheduleReboot"
                        class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                    >
                        + Schedule Reboot
                    </button>
                </div>

                <div v-if="!scheduledReboots.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center">
                    <p class="text-gray-500 dark:text-gray-400">No scheduled reboots.</p>
                </div>

                <div v-else class="space-y-3">
                    <div
                        v-for="r in scheduledReboots"
                        :key="r.id"
                        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5"
                    >
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <span class="font-semibold text-gray-900 dark:text-gray-100">
                                    {{ r.node?.name || `Node #${r.node_id}` }}
                                </span>
                                <span
                                    class="px-2 py-0.5 text-xs font-medium rounded-full capitalize"
                                    :class="rebootStatusClasses(r.status)"
                                >
                                    {{ r.status }}
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    v-if="r.status === 'pending'"
                                    @click="cancelReboot(r)"
                                    class="px-3 py-1.5 text-xs font-medium rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors"
                                >
                                    Cancel
                                </button>
                            </div>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-4 text-xs text-gray-500 dark:text-gray-400">
                            <span>Scheduled: <strong class="text-gray-700 dark:text-gray-300">{{ formatTime(r.scheduled_at) }}</strong></span>
                            <span v-if="r.executed_at">Executed: <strong class="text-gray-700 dark:text-gray-300">{{ formatTime(r.executed_at) }}</strong></span>
                            <span v-if="r.reason">Reason: <strong class="text-gray-700 dark:text-gray-300">{{ r.reason }}</strong></span>
                            <span v-if="r.creator">by {{ r.creator.name }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════ -->
        <!-- MAINTENANCE MODAL                       -->
        <!-- ═══════════════════════════════════════ -->
        <Teleport to="body">
            <Transition name="modal">
                <div v-if="showMaintenanceModal" class="fixed inset-0 z-[80] flex items-center justify-center p-4" @click.self="showMaintenanceModal = false">
                    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showMaintenanceModal = false"></div>
                    <div class="relative w-full max-w-lg max-h-[85vh] overflow-y-auto bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Schedule Maintenance Window</h3>

                        <div class="space-y-4">
                            <!-- Title -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Title</label>
                                <input v-model="maintenanceForm.title" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. Router firmware upgrade" />
                            </div>

                            <!-- Node -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node</label>
                                <select v-model="maintenanceForm.node_id" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-if="isAdmin" :value="null">All Nodes</option>
                                    <option v-else :value="null" disabled>Choose a node</option>
                                    <option v-for="node in props.nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                                </select>
                            </div>

                            <!-- Start / End -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Start</label>
                                    <input v-model="maintenanceForm.starts_at" type="datetime-local" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">End</label>
                                    <input v-model="maintenanceForm.ends_at" type="datetime-local" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                                </div>
                            </div>

                            <!-- Description -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description (optional)</label>
                                <textarea v-model="maintenanceForm.description" rows="3" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="Details about the maintenance..."></textarea>
                            </div>

                            <!-- Suppress Alerts -->
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input v-model="maintenanceForm.suppress_alerts" type="checkbox" class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-primary-600 focus:ring-primary-500" />
                                <span class="text-sm text-gray-700 dark:text-gray-300">Suppress alerts during maintenance</span>
                            </label>
                        </div>

                        <div class="flex justify-end gap-3 mt-6">
                            <button
                                @click="showMaintenanceModal = false"
                                class="px-4 py-2 text-sm font-medium rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                @click="saveMaintenance"
                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                            >
                                Schedule
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- ═══════════════════════════════════════ -->
        <!-- CHANNEL MODAL                           -->
        <!-- ═══════════════════════════════════════ -->
        <Teleport to="body">
            <Transition name="modal">
                <div v-if="showChannelModal" class="fixed inset-0 z-[80] flex items-center justify-center p-4" @click.self="showChannelModal = false">
                    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showChannelModal = false"></div>
                    <div class="relative w-full max-w-lg max-h-[85vh] overflow-y-auto bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Add Notification Channel</h3>

                        <div class="space-y-4">
                            <!-- Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Channel Name</label>
                                <input v-model="channelForm.name" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. Ops Slack" />
                            </div>

                            <!-- Type -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Channel Type</label>
                                <select v-model="channelForm.type" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-for="ct in channelTypes" :key="ct.value" :value="ct.value">{{ ct.label }}</option>
                                </select>
                            </div>

                            <!-- Slack fields -->
                            <template v-if="channelForm.type === 'slack'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Webhook URL</label>
                                    <input v-model="channelForm.config.webhook_url" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="https://hooks.slack.com/services/..." />
                                </div>
                            </template>

                            <!-- Email fields -->
                            <template v-if="channelForm.type === 'email'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">To Addresses (one per line)</label>
                                    <textarea v-model="channelForm.config.to_addresses" rows="3" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="admin@example.com&#10;ops@example.com"></textarea>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">SMTP Host</label>
                                        <input v-model="channelForm.config.smtp_host" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="smtp.gmail.com" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">SMTP Port</label>
                                        <input v-model="channelForm.config.smtp_port" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="587" />
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Username</label>
                                        <input v-model="channelForm.config.smtp_username" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Password</label>
                                        <input v-model="channelForm.config.smtp_password" type="password" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Encryption</label>
                                    <select v-model="channelForm.config.smtp_encryption" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                        <option value="none">None</option>
                                        <option value="tls">TLS</option>
                                        <option value="ssl">SSL</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">From Name</label>
                                        <input v-model="channelForm.config.from_name" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="VyOS Alerts" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">From Address</label>
                                        <input v-model="channelForm.config.from_address" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="alerts@example.com" />
                                    </div>
                                </div>
                            </template>

                            <!-- SMS (Generic REST API) fields -->
                            <template v-if="channelForm.type === 'sms'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">API URL</label>
                                    <input v-model="channelForm.config.api_url" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="https://api.smsprovider.com/send" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Method</label>
                                    <select v-model="channelForm.config.method" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                        <option value="GET">GET</option>
                                        <option value="POST">POST</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Headers (JSON)</label>
                                    <textarea v-model="channelForm.config.headers" rows="3" class="w-full px-3 py-2 text-sm font-mono rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder='{"Content-Type": "application/json", "Authorization": "Bearer ..."}'></textarea>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Body Template</label>
                                    <textarea v-model="channelForm.config.body_template" rows="3" class="w-full px-3 py-2 text-sm font-mono rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder='{"to": "{phone}", "message": "{message}"}'></textarea>
                                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Placeholders: {message}, {severity}, {phone}</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Phone Numbers (one per line)</label>
                                    <textarea v-model="channelForm.config.phone_numbers" rows="3" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="+254700000000&#10;+254711111111"></textarea>
                                </div>
                            </template>

                            <!-- Webhook fields -->
                            <template v-if="channelForm.type === 'webhook'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">URL</label>
                                    <input v-model="channelForm.config.url" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="https://example.com/webhook" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Method</label>
                                    <select v-model="channelForm.config.webhook_method" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                        <option value="GET">GET</option>
                                        <option value="POST">POST</option>
                                        <option value="PUT">PUT</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Headers (JSON)</label>
                                    <textarea v-model="channelForm.config.webhook_headers" rows="3" class="w-full px-3 py-2 text-sm font-mono rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder='{"Content-Type": "application/json"}'></textarea>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Body Template</label>
                                    <textarea v-model="channelForm.config.webhook_body_template" rows="4" class="w-full px-3 py-2 text-sm font-mono rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder='{"text": "{message}", "severity": "{severity}", "node": "{node}"}'></textarea>
                                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Placeholders: {message}, {severity}, {node}, {metric}, {value}</p>
                                </div>
                            </template>

                            <!-- XcoBean SMS fields -->
                            <template v-if="channelForm.type === 'xcobean_sms'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">API Key</label>
                                    <input v-model="channelForm.config.api_key" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Sender ID</label>
                                    <input v-model="channelForm.config.sender_id" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="VYOS" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Phone Numbers (one per line)</label>
                                    <textarea v-model="channelForm.config.xcobean_phones" rows="3" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="+254700000000&#10;+254711111111"></textarea>
                                </div>
                            </template>

                            <!-- Twilio fields -->
                            <template v-if="channelForm.type === 'twilio'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Account SID</label>
                                    <input v-model="channelForm.config.account_sid" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="AC..." />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Auth Token</label>
                                    <input v-model="channelForm.config.auth_token" type="password" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">From Number</label>
                                    <input v-model="channelForm.config.from_number" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="+1234567890" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">To Numbers (one per line)</label>
                                    <textarea v-model="channelForm.config.to_numbers" rows="3" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="+254700000000&#10;+254711111111"></textarea>
                                </div>
                            </template>

                            <!-- Telegram -->
                            <template v-if="channelForm.type === 'telegram'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Bot Token</label>
                                    <input v-model="channelForm.config.bot_token" type="password" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="123456:ABC-DEF..." />
                                    <p class="text-xs text-gray-400 mt-1">Get from @BotFather on Telegram</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Chat ID</label>
                                    <input v-model="channelForm.config.chat_id" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="-1001234567890 or @channelname" />
                                    <p class="text-xs text-gray-400 mt-1">Group/channel ID or @username. Use @userinfobot to find your ID.</p>
                                </div>
                            </template>

                            <!-- Microsoft Teams -->
                            <template v-if="channelForm.type === 'teams'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Webhook URL</label>
                                    <input v-model="channelForm.config.teams_webhook_url" type="url" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="https://...webhook.office.com/..." />
                                    <p class="text-xs text-gray-400 mt-1">Create via Workflows app in Teams (Post to a channel when a webhook request is received)</p>
                                </div>
                            </template>

                            <!-- Discord -->
                            <template v-if="channelForm.type === 'discord'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Webhook URL</label>
                                    <input v-model="channelForm.config.discord_webhook_url" type="url" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="https://discord.com/api/webhooks/..." />
                                    <p class="text-xs text-gray-400 mt-1">Channel Settings > Integrations > Webhooks > New Webhook</p>
                                </div>
                            </template>

                            <!-- PagerDuty -->
                            <template v-if="channelForm.type === 'pagerduty'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Integration/Routing Key</label>
                                    <input v-model="channelForm.config.routing_key" type="password" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="Events API v2 integration key" />
                                    <p class="text-xs text-gray-400 mt-1">Service > Integrations > Events API v2</p>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Component</label>
                                        <input v-model="channelForm.config.pd_component" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="network" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Group</label>
                                        <input v-model="channelForm.config.pd_group" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="vyos" />
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Dedup Key (optional)</label>
                                    <input v-model="channelForm.config.dedup_key" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="Auto-generated if empty" />
                                    <p class="text-xs text-gray-400 mt-1">Used to group/deduplicate incidents</p>
                                </div>
                            </template>

                            <!-- Pushover -->
                            <template v-if="channelForm.type === 'pushover'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Application Token</label>
                                    <input v-model="channelForm.config.app_token" type="password" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                                    <p class="text-xs text-gray-400 mt-1">Create an app at pushover.net/apps/build</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">User/Group Key</label>
                                    <input v-model="channelForm.config.user_key" type="password" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Device (optional)</label>
                                        <input v-model="channelForm.config.pushover_device" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="All devices if empty" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Sound</label>
                                        <select v-model="channelForm.config.pushover_sound" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                            <option value="pushover">Pushover (default)</option>
                                            <option value="siren">Siren</option>
                                            <option value="bike">Bike</option>
                                            <option value="bugle">Bugle</option>
                                            <option value="cashregister">Cash Register</option>
                                            <option value="classical">Classical</option>
                                            <option value="cosmic">Cosmic</option>
                                            <option value="falling">Falling</option>
                                            <option value="gamelan">Gamelan</option>
                                            <option value="incoming">Incoming</option>
                                            <option value="intermission">Intermission</option>
                                            <option value="magic">Magic</option>
                                            <option value="mechanical">Mechanical</option>
                                            <option value="pianobar">Piano Bar</option>
                                            <option value="tugboat">Tugboat</option>
                                            <option value="alien">Alien</option>
                                            <option value="climb">Climb</option>
                                            <option value="persistent">Persistent</option>
                                            <option value="echo">Echo</option>
                                            <option value="updown">Up Down</option>
                                            <option value="vibrate">Vibrate Only</option>
                                            <option value="none">None (silent)</option>
                                        </select>
                                    </div>
                                </div>
                            </template>

                            <!-- Ntfy -->
                            <template v-if="channelForm.type === 'ntfy'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Server URL</label>
                                    <input v-model="channelForm.config.ntfy_server_url" type="url" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="https://ntfy.sh" />
                                    <p class="text-xs text-gray-400 mt-1">Default: ntfy.sh (free). Use your own for self-hosted.</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Topic</label>
                                    <input v-model="channelForm.config.ntfy_topic" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="vyos-alerts" />
                                    <p class="text-xs text-gray-400 mt-1">Subscribe to this topic in the ntfy app on your phone</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Access Token (optional)</label>
                                    <input v-model="channelForm.config.ntfy_token" type="password" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="Required if topic is protected" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Click URL (optional)</label>
                                    <input v-model="channelForm.config.ntfy_click_url" type="url" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="URL to open when notification is clicked" />
                                </div>
                            </template>

                            <template v-if="channelForm.type === 'fcm'">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">FCM Server Key</label>
                                    <input v-model="channelForm.config.fcm_server_key" type="password" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="From Firebase Console > Project Settings > Cloud Messaging" />
                                    <p class="text-xs text-gray-400 mt-1">Firebase Console > Project Settings > Cloud Messaging > Server key</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Device Tokens (one per line)</label>
                                    <textarea v-model="channelForm.config.fcm_device_tokens" rows="4" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="Device registration tokens from mobile app..."></textarea>
                                    <p class="text-xs text-gray-400 mt-1">Mobile app will register tokens automatically. Add manually here for testing.</p>
                                </div>
                            </template>
                        </div>

                        <!-- Modal footer -->
                        <div class="flex items-center justify-end gap-3 mt-6 pt-4 border-t border-gray-200 dark:border-gray-700">
                            <button
                                @click="showChannelModal = false"
                                class="px-4 py-2 text-sm font-medium rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                @click="saveChannel"
                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                            >
                                Save Channel
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- ═══════════════════════════════════════ -->
        <!-- RULE MODAL                              -->
        <!-- ═══════════════════════════════════════ -->
        <Teleport to="body">
            <Transition name="modal">
                <div v-if="showRuleModal" class="fixed inset-0 z-[80] flex items-center justify-center p-4" @click.self="showRuleModal = false">
                    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showRuleModal = false"></div>
                    <div class="relative w-full max-w-lg max-h-[85vh] overflow-y-auto bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">
                            {{ editingRule ? 'Edit Alert Rule' : 'Add Alert Rule' }}
                        </h3>

                        <div class="space-y-4">
                            <!-- Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Rule Name</label>
                                <input v-model="ruleForm.name" type="text" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. High CPU Alert" />
                            </div>

                            <!-- Severity -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Severity</label>
                                <select v-model="ruleForm.severity" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-for="s in severities" :key="s.value" :value="s.value">{{ s.label }}</option>
                                </select>
                            </div>

                            <!-- Metric -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Metric</label>
                                <select v-model="ruleForm.metric" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-for="m in metrics" :key="m.value" :value="m.value">{{ m.label }}</option>
                                </select>
                            </div>

                            <!-- Operator + Threshold (hidden for boolean metrics) -->
                            <template v-if="!isBoolean">
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Operator</label>
                                        <select v-model="ruleForm.operator" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                            <option v-for="op in operators" :key="op.value" :value="op.value">{{ op.label }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Threshold</label>
                                        <div class="relative">
                                            <input v-model.number="ruleForm.threshold" type="number" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent pr-16" />
                                            <span v-if="selectedMetric?.suffix" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-gray-400 dark:text-gray-500">
                                                {{ selectedMetric.suffix }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <div v-else class="px-3 py-2 bg-gray-50 dark:bg-gray-700/50 rounded-lg text-xs text-gray-500 dark:text-gray-400">
                                Boolean metric: triggers when condition is detected (operator and threshold auto-configured).
                            </div>

                            <!-- Node -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node</label>
                                <select v-model="ruleForm.node_id" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option v-if="isAdmin" :value="null">All Nodes</option>
                                    <option v-else :value="null" disabled>Choose a node</option>
                                    <option v-for="n in nodes" :key="n.id" :value="n.id">{{ n.name }}</option>
                                </select>
                            </div>

                            <!-- Cooldown -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Cooldown (minutes)</label>
                                <input v-model.number="ruleForm.cooldown" type="number" min="1" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                            </div>

                            <!-- Notification Channels -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Notification Channels</label>
                                <div v-if="localChannels.length" class="space-y-2">
                                    <label
                                        v-for="ch in localChannels"
                                        :key="ch.id"
                                        class="flex items-center gap-2 px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-700/50 cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="ruleForm.channel_ids.includes(ch.id)"
                                            @change="toggleChannelId(ch.id)"
                                            class="rounded border-gray-300 dark:border-gray-600 text-primary-600 focus:ring-primary-500"
                                        />
                                        <span class="text-sm text-gray-700 dark:text-gray-300">{{ ch.name }}</span>
                                        <span
                                            class="ml-auto px-2 py-0.5 text-xs font-medium rounded-full"
                                            :class="channelTypeBadge(ch.type).color"
                                        >
                                            {{ channelTypeBadge(ch.type).label }}
                                        </span>
                                    </label>
                                </div>
                                <p v-else class="text-xs text-gray-400 dark:text-gray-500">No channels configured. Add channels in the Notification Channels tab first.</p>
                            </div>

                            <!-- Description -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description (optional)</label>
                                <textarea v-model="ruleForm.description" rows="2" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="Optional description..."></textarea>
                            </div>
                        </div>

                        <!-- Modal footer -->
                        <div class="flex items-center justify-end gap-3 mt-6 pt-4 border-t border-gray-200 dark:border-gray-700">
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
                                {{ editingRule ? 'Update Rule' : 'Save Rule' }}
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- ═══════════════════════════════════════ -->
        <!-- REBOOT MODAL                            -->
        <!-- ═══════════════════════════════════════ -->
        <Teleport to="body">
            <Transition name="modal">
                <div v-if="showRebootModal" class="fixed inset-0 z-[80] flex items-center justify-center p-4" @click.self="showRebootModal = false">
                    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showRebootModal = false"></div>
                    <div class="relative w-full max-w-lg max-h-[85vh] overflow-y-auto bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Schedule Reboot</h3>

                        <div class="space-y-4">
                            <!-- Node -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node</label>
                                <select v-model="rebootForm.node_id" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                    <option :value="null" disabled>Select a node</option>
                                    <option v-for="node in props.nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                                </select>
                            </div>

                            <!-- Scheduled At -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Scheduled Time</label>
                                <input v-model="rebootForm.scheduled_at" type="datetime-local" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" />
                            </div>

                            <!-- Reason -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reason (optional)</label>
                                <textarea v-model="rebootForm.reason" rows="2" class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500 focus:border-transparent" placeholder="e.g. Firmware upgrade maintenance window"></textarea>
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 mt-6">
                            <button
                                @click="showRebootModal = false"
                                class="px-4 py-2 text-sm font-medium rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                @click="saveReboot"
                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition-colors"
                            >
                                Schedule
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active {
    transition: opacity 0.2s ease, transform 0.2s ease;
}
.toast-enter-from,
.toast-leave-to {
    opacity: 0;
    transform: translateY(-8px);
}
.modal-enter-active,
.modal-leave-active {
    transition: opacity 0.15s ease;
}
.modal-enter-from,
.modal-leave-to {
    opacity: 0;
}
</style>
