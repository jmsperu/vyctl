<script setup>
import { ref, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: Object,
    stats: [Object, String, Array],
    error: String,
});

const allModules = ['ftp', 'h323', 'nfs', 'pptp', 'sip', 'sqlnet', 'tftp'];

const tableForm = reactive({
    section: 'table',
    table_size: props.config?.table_size ?? '',
    hash_size: props.config?.hash_size ?? '',
    expect_table_size: props.config?.expect_table_size ?? '',
});

const selectedModules = ref([...(props.config?.modules ?? [])]);

const tcpForm = reactive({
    section: 'tcp',
    half_open_connections: props.config?.tcp?.half_open_connections ?? '',
    loose: props.config?.tcp?.loose ?? '',
    max_retrans: props.config?.tcp?.max_retrans ?? '',
});

const timeoutForm = reactive({
    section: 'timeouts',
    timeout_icmp: props.config?.timeout?.icmp ?? '',
    timeout_other: props.config?.timeout?.other ?? '',
    timeout_tcp_close: props.config?.timeout?.tcp?.close ?? '',
    timeout_tcp_close_wait: props.config?.timeout?.tcp?.close_wait ?? '',
    timeout_tcp_established: props.config?.timeout?.tcp?.established ?? '',
    timeout_tcp_fin_wait: props.config?.timeout?.tcp?.fin_wait ?? '',
    timeout_tcp_last_ack: props.config?.timeout?.tcp?.last_ack ?? '',
    timeout_tcp_syn_recv: props.config?.timeout?.tcp?.syn_recv ?? '',
    timeout_tcp_syn_sent: props.config?.timeout?.tcp?.syn_sent ?? '',
    timeout_tcp_time_wait: props.config?.timeout?.tcp?.time_wait ?? '',
    timeout_udp_other: props.config?.timeout?.udp?.other ?? '',
    timeout_udp_stream: props.config?.timeout?.udp?.stream ?? '',
});

const saving = reactive({
    table: false,
    modules: false,
    tcp: false,
    timeouts: false,
});

function saveTable() {
    saving.table = true;
    router.put(route('system.conntrack.update'), tableForm, {
        preserveScroll: true,
        onFinish: () => { saving.table = false; },
    });
}

function saveModules() {
    saving.modules = true;
    router.put(route('system.conntrack.update'), {
        section: 'modules',
        modules: selectedModules.value,
    }, {
        preserveScroll: true,
        onFinish: () => { saving.modules = false; },
    });
}

function saveTcp() {
    saving.tcp = true;
    router.put(route('system.conntrack.update'), tcpForm, {
        preserveScroll: true,
        onFinish: () => { saving.tcp = false; },
    });
}

function saveTimeouts() {
    saving.timeouts = true;
    router.put(route('system.conntrack.update'), timeoutForm, {
        preserveScroll: true,
        onFinish: () => { saving.timeouts = false; },
    });
}

function toggleModule(mod) {
    const idx = selectedModules.value.indexOf(mod);
    if (idx >= 0) {
        selectedModules.value.splice(idx, 1);
    } else {
        selectedModules.value.push(mod);
    }
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Connection Tracking</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div v-else class="space-y-6">
            <!-- Statistics -->
            <div v-if="stats && typeof stats === 'string'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Statistics</h2>
                </div>
                <div class="p-5">
                    <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto">{{ stats }}</pre>
                </div>
            </div>

            <!-- Table Settings -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Table Settings</h2>
                    <button
                        @click="saveTable"
                        :disabled="saving.table"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.table ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Table Size</label>
                            <input
                                v-model="tableForm.table_size"
                                type="number"
                                min="1"
                                placeholder="e.g. 262144"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Hash Size</label>
                            <input
                                v-model="tableForm.hash_size"
                                type="number"
                                min="1"
                                placeholder="e.g. 32768"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Expect Table Size</label>
                            <input
                                v-model="tableForm.expect_table_size"
                                type="number"
                                min="1"
                                placeholder="e.g. 2048"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modules -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Modules</h2>
                    <button
                        @click="saveModules"
                        :disabled="saving.modules"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.modules ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-7 gap-3">
                        <label
                            v-for="mod in allModules"
                            :key="mod"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer transition-colors"
                            :class="selectedModules.includes(mod) ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:bg-gray-50'"
                        >
                            <input
                                type="checkbox"
                                :checked="selectedModules.includes(mod)"
                                @change="toggleModule(mod)"
                                class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                            />
                            <span class="text-sm font-medium text-gray-700 uppercase">{{ mod }}</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- TCP Settings -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">TCP Settings</h2>
                    <button
                        @click="saveTcp"
                        :disabled="saving.tcp"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.tcp ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Half-Open Connections</label>
                            <input
                                v-model="tcpForm.half_open_connections"
                                type="number"
                                min="1"
                                placeholder="e.g. 512"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Loose</label>
                            <select
                                v-model="tcpForm.loose"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white"
                            >
                                <option value="">-- Not set --</option>
                                <option value="enable">Enable</option>
                                <option value="disable">Disable</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Max Retransmissions</label>
                            <input
                                v-model="tcpForm.max_retrans"
                                type="number"
                                min="1"
                                placeholder="e.g. 3"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Timeouts -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Timeouts</h2>
                    <button
                        @click="saveTimeouts"
                        :disabled="saving.timeouts"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.timeouts ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5 space-y-6">
                    <!-- General Timeouts -->
                    <div>
                        <h3 class="text-sm font-semibold text-gray-600 mb-3">General</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">ICMP (seconds)</label>
                                <input
                                    v-model="timeoutForm.timeout_icmp"
                                    type="number"
                                    min="1"
                                    placeholder="e.g. 30"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Other (seconds)</label>
                                <input
                                    v-model="timeoutForm.timeout_other"
                                    type="number"
                                    min="1"
                                    placeholder="e.g. 600"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- TCP Timeouts -->
                    <div>
                        <h3 class="text-sm font-semibold text-gray-600 mb-3">TCP</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Established</label>
                                <input
                                    v-model="timeoutForm.timeout_tcp_established"
                                    type="number"
                                    min="1"
                                    placeholder="e.g. 432000"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Close</label>
                                <input
                                    v-model="timeoutForm.timeout_tcp_close"
                                    type="number"
                                    min="0"
                                    placeholder="e.g. 10"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Close Wait</label>
                                <input
                                    v-model="timeoutForm.timeout_tcp_close_wait"
                                    type="number"
                                    min="0"
                                    placeholder="e.g. 60"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">FIN Wait</label>
                                <input
                                    v-model="timeoutForm.timeout_tcp_fin_wait"
                                    type="number"
                                    min="0"
                                    placeholder="e.g. 120"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Last ACK</label>
                                <input
                                    v-model="timeoutForm.timeout_tcp_last_ack"
                                    type="number"
                                    min="0"
                                    placeholder="e.g. 30"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">SYN Received</label>
                                <input
                                    v-model="timeoutForm.timeout_tcp_syn_recv"
                                    type="number"
                                    min="0"
                                    placeholder="e.g. 60"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">SYN Sent</label>
                                <input
                                    v-model="timeoutForm.timeout_tcp_syn_sent"
                                    type="number"
                                    min="0"
                                    placeholder="e.g. 120"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Time Wait</label>
                                <input
                                    v-model="timeoutForm.timeout_tcp_time_wait"
                                    type="number"
                                    min="0"
                                    placeholder="e.g. 120"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- UDP Timeouts -->
                    <div>
                        <h3 class="text-sm font-semibold text-gray-600 mb-3">UDP</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Other (seconds)</label>
                                <input
                                    v-model="timeoutForm.timeout_udp_other"
                                    type="number"
                                    min="1"
                                    placeholder="e.g. 30"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Stream (seconds)</label>
                                <input
                                    v-model="timeoutForm.timeout_udp_stream"
                                    type="number"
                                    min="1"
                                    placeholder="e.g. 180"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
