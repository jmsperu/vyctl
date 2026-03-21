<script setup>
import { ref, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: Object,
    retention: Object,
    error: String,
});

const generalForm = reactive({
    section: 'general',
    hostname: props.config?.hostname ?? '',
    domain: props.config?.domain ?? '',
    timezone: props.config?.timezone ?? 'UTC',
});

const nameServers = ref([...(props.config?.name_servers ?? [])]);
const newNameServer = ref('');

const ntpServers = ref((props.config?.ntp_servers ?? []).map(s => s.name));
const newNtpServer = ref('');

const syslogHosts = ref((props.config?.syslog ?? []).map(s => s.name));
const newSyslogHost = ref('');

const consoleDevices = ref((props.config?.console_devices ?? []).map(d => ({ name: d.name, speed: d.speed })));
const newConsoleName = ref('');
const newConsoleSpeed = ref('9600');

const consoleSpeeds = ['9600', '19200', '38400', '57600', '115200'];

const retentionForm = reactive({
    metrics_retention_days: props.retention?.metrics_retention_days ?? 30,
    alert_history_retention_days: props.retention?.alert_history_retention_days ?? 90,
    audit_log_retention_days: props.retention?.audit_log_retention_days ?? 365,
    notification_retention_days: props.retention?.notification_retention_days ?? 30,
    backup_retention_count: props.retention?.backup_retention_count ?? 10,
});

const saving = reactive({
    general: false,
    name_servers: false,
    ntp: false,
    syslog: false,
    console: false,
    retention: false,
});

const timezones = [
    'UTC', 'Africa/Nairobi', 'Africa/Lagos', 'Africa/Cairo', 'Africa/Johannesburg',
    'America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles',
    'America/Sao_Paulo', 'America/Toronto', 'Asia/Dubai', 'Asia/Kolkata', 'Asia/Shanghai',
    'Asia/Singapore', 'Asia/Tokyo', 'Australia/Sydney', 'Europe/Amsterdam',
    'Europe/Berlin', 'Europe/London', 'Europe/Moscow', 'Europe/Paris',
    'Pacific/Auckland', 'Pacific/Honolulu',
];

function saveGeneral() {
    saving.general = true;
    router.put(route('system.update'), generalForm, {
        preserveScroll: true,
        onFinish: () => { saving.general = false; },
    });
}

function addNameServer() {
    const ns = newNameServer.value.trim();
    if (ns && !nameServers.value.includes(ns)) {
        nameServers.value.push(ns);
        newNameServer.value = '';
    }
}

function removeNameServer(index) {
    nameServers.value.splice(index, 1);
}

function saveNameServers() {
    saving.name_servers = true;
    router.put(route('system.update'), {
        section: 'name_servers',
        name_servers: nameServers.value,
    }, {
        preserveScroll: true,
        onFinish: () => { saving.name_servers = false; },
    });
}

function addNtpServer() {
    const s = newNtpServer.value.trim();
    if (s && !ntpServers.value.includes(s)) {
        ntpServers.value.push(s);
        newNtpServer.value = '';
    }
}

function removeNtpServer(index) {
    ntpServers.value.splice(index, 1);
}

function saveNtp() {
    saving.ntp = true;
    router.put(route('system.update'), {
        section: 'ntp',
        ntp_servers: ntpServers.value,
    }, {
        preserveScroll: true,
        onFinish: () => { saving.ntp = false; },
    });
}

function addSyslogHost() {
    const h = newSyslogHost.value.trim();
    if (h && !syslogHosts.value.includes(h)) {
        syslogHosts.value.push(h);
        newSyslogHost.value = '';
    }
}

function removeSyslogHost(index) {
    syslogHosts.value.splice(index, 1);
}

function saveSyslog() {
    saving.syslog = true;
    router.put(route('system.update'), {
        section: 'syslog',
        syslog_hosts: syslogHosts.value,
    }, {
        preserveScroll: true,
        onFinish: () => { saving.syslog = false; },
    });
}

function addConsoleDevice() {
    const name = newConsoleName.value.trim();
    if (name && !consoleDevices.value.find(d => d.name === name)) {
        consoleDevices.value.push({ name, speed: newConsoleSpeed.value });
        newConsoleName.value = '';
        newConsoleSpeed.value = '9600';
    }
}

function removeConsoleDevice(index) {
    consoleDevices.value.splice(index, 1);
}

function saveConsole() {
    saving.console = true;
    router.put(route('system.update'), {
        section: 'console',
        console_devices: consoleDevices.value,
    }, {
        preserveScroll: true,
        onFinish: () => { saving.console = false; },
    });
}

function saveRetention() {
    saving.retention = true;
    router.put(route('system.retention.update'), retentionForm, {
        preserveScroll: true,
        onFinish: () => { saving.retention = false; },
    });
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">System Configuration</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div v-else class="space-y-6">
            <!-- General Settings -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">General</h2>
                    <button
                        @click="saveGeneral"
                        :disabled="saving.general"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.general ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5 space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Hostname</label>
                            <input
                                v-model="generalForm.hostname"
                                type="text"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Domain Name</label>
                            <input
                                v-model="generalForm.domain"
                                type="text"
                                placeholder="e.g. example.com"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Time Zone</label>
                        <select
                            v-model="generalForm.timezone"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                        >
                            <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Name Servers -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Name Servers</h2>
                    <button
                        @click="saveNameServers"
                        :disabled="saving.name_servers"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.name_servers ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="space-y-2">
                        <div
                            v-for="(ns, i) in nameServers"
                            :key="i"
                            class="flex items-center gap-2"
                        >
                            <span class="flex-1 px-3 py-2 text-sm bg-gray-50 rounded-lg border border-gray-200 font-mono">{{ ns }}</span>
                            <button
                                @click="removeNameServer(i)"
                                class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                title="Remove"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 mt-3">
                        <input
                            v-model="newNameServer"
                            type="text"
                            placeholder="e.g. 8.8.8.8"
                            @keyup.enter="addNameServer"
                            class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                        <button
                            @click="addNameServer"
                            class="px-3 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Add
                        </button>
                    </div>
                </div>
            </div>

            <!-- NTP Servers -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">NTP Servers</h2>
                    <button
                        @click="saveNtp"
                        :disabled="saving.ntp"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.ntp ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="space-y-2">
                        <div
                            v-for="(srv, i) in ntpServers"
                            :key="i"
                            class="flex items-center gap-2"
                        >
                            <span class="flex-1 px-3 py-2 text-sm bg-gray-50 rounded-lg border border-gray-200 font-mono">{{ srv }}</span>
                            <button
                                @click="removeNtpServer(i)"
                                class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                title="Remove"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 mt-3">
                        <input
                            v-model="newNtpServer"
                            type="text"
                            placeholder="e.g. pool.ntp.org"
                            @keyup.enter="addNtpServer"
                            class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                        <button
                            @click="addNtpServer"
                            class="px-3 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Add
                        </button>
                    </div>
                </div>
            </div>

            <!-- Syslog Hosts -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Syslog Hosts</h2>
                    <button
                        @click="saveSyslog"
                        :disabled="saving.syslog"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.syslog ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="space-y-2">
                        <div
                            v-for="(host, i) in syslogHosts"
                            :key="i"
                            class="flex items-center gap-2"
                        >
                            <span class="flex-1 px-3 py-2 text-sm bg-gray-50 rounded-lg border border-gray-200 font-mono">{{ host }}</span>
                            <button
                                @click="removeSyslogHost(i)"
                                class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                title="Remove"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div v-if="syslogHosts.length === 0" class="text-sm text-gray-400 mb-3">
                        No syslog hosts configured.
                    </div>
                    <div class="flex items-center gap-2 mt-3">
                        <input
                            v-model="newSyslogHost"
                            type="text"
                            placeholder="e.g. 10.0.0.1"
                            @keyup.enter="addSyslogHost"
                            class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                        <button
                            @click="addSyslogHost"
                            class="px-3 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Add
                        </button>
                    </div>
                </div>
            </div>

            <!-- Console Devices -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Console Devices</h2>
                    <button
                        @click="saveConsole"
                        :disabled="saving.console"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.console ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="space-y-2">
                        <div
                            v-for="(device, i) in consoleDevices"
                            :key="i"
                            class="flex items-center gap-2"
                        >
                            <span class="flex-1 px-3 py-2 text-sm bg-gray-50 rounded-lg border border-gray-200 font-mono">{{ device.name }}</span>
                            <select
                                v-model="device.speed"
                                class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                            >
                                <option v-for="speed in consoleSpeeds" :key="speed" :value="speed">{{ speed }} baud</option>
                            </select>
                            <button
                                @click="removeConsoleDevice(i)"
                                class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                title="Remove"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div v-if="consoleDevices.length === 0" class="text-sm text-gray-400 mb-3">
                        No console devices configured.
                    </div>
                    <div class="flex items-center gap-2 mt-3">
                        <input
                            v-model="newConsoleName"
                            type="text"
                            placeholder="e.g. ttyS0"
                            @keyup.enter="addConsoleDevice"
                            class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                        <select
                            v-model="newConsoleSpeed"
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                        >
                            <option v-for="speed in consoleSpeeds" :key="speed" :value="speed">{{ speed }} baud</option>
                        </select>
                        <button
                            @click="addConsoleDevice"
                            class="px-3 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Add
                        </button>
                    </div>
                </div>
            </div>

            <!-- Data Retention -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <div>
                        <h2 class="font-semibold text-gray-900 dark:text-gray-100">Data Retention</h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Data older than these limits will be automatically pruned</p>
                    </div>
                    <button
                        @click="saveRetention"
                        :disabled="saving.retention"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.retention ? 'Saving...' : 'Save Retention Settings' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Metrics data (days)</label>
                            <input
                                v-model.number="retentionForm.metrics_retention_days"
                                type="number"
                                min="1"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Alert history (days)</label>
                            <input
                                v-model.number="retentionForm.alert_history_retention_days"
                                type="number"
                                min="1"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Audit log (days)</label>
                            <input
                                v-model.number="retentionForm.audit_log_retention_days"
                                type="number"
                                min="1"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Notifications (days)</label>
                            <input
                                v-model.number="retentionForm.notification_retention_days"
                                type="number"
                                min="1"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Backup snapshots (count)</label>
                            <input
                                v-model.number="retentionForm.backup_retention_count"
                                type="number"
                                min="1"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Conntrack (read-only display) -->
            <div v-if="config?.conntrack && Object.keys(config.conntrack).length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Connection Tracking</h2>
                </div>
                <div class="p-5">
                    <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ JSON.stringify(config.conntrack, null, 2) }}</pre>
                </div>
            </div>
        </div>
    </div>
</template>
