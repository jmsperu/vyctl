<script setup>
import { ref, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: Object,
    error: String,
});

const facilities = [
    'all', 'auth', 'authpriv', 'cron', 'daemon', 'kern', 'lpr', 'mail', 'mark',
    'news', 'protocols', 'security', 'syslog', 'user', 'uucp',
    'local0', 'local1', 'local2', 'local3', 'local4', 'local5', 'local6', 'local7',
];

const levels = ['emerg', 'alert', 'crit', 'err', 'warning', 'notice', 'info', 'debug'];

// Remote hosts
const hosts = ref((props.config?.hosts ?? []).map(h => ({
    address: h.address,
    port: h.port || '514',
    protocol: h.protocol || 'udp',
    octet_counted: h.octet_counted || false,
    facilities: [...(h.facilities ?? [])].map(f => ({ ...f })),
})));

const showHostModal = ref(false);
const editingHostIndex = ref(null);
const hostForm = reactive({
    address: '',
    port: '514',
    protocol: 'udp',
    octet_counted: false,
    facilities: [],
});

// Global settings
const globalFacilities = ref((props.config?.global?.facilities ?? []).map(f => ({ ...f })));
const archiveFile = ref(props.config?.global?.archive?.file ?? '');
const archiveSize = ref(props.config?.global?.archive?.size ?? '');
const preserveFqdn = ref(props.config?.global?.preserve_fqdn ?? false);

// Console settings
const consoleFacilities = ref((props.config?.console?.facilities ?? []).map(f => ({ ...f })));

const saving = reactive({
    hosts: false,
    global: false,
    console: false,
});

// Host modal helpers
function openAddHost() {
    editingHostIndex.value = null;
    hostForm.address = '';
    hostForm.port = '514';
    hostForm.protocol = 'udp';
    hostForm.octet_counted = false;
    hostForm.facilities = [{ facility: 'all', level: 'info' }];
    showHostModal.value = true;
}

function openEditHost(index) {
    editingHostIndex.value = index;
    const h = hosts.value[index];
    hostForm.address = h.address;
    hostForm.port = h.port;
    hostForm.protocol = h.protocol;
    hostForm.octet_counted = h.octet_counted;
    hostForm.facilities = [...h.facilities].map(f => ({ ...f }));
    showHostModal.value = true;
}

function addHostFacility() {
    hostForm.facilities.push({ facility: 'all', level: 'info' });
}

function removeHostFacility(index) {
    hostForm.facilities.splice(index, 1);
}

function saveHostToList() {
    const entry = {
        address: hostForm.address,
        port: hostForm.port,
        protocol: hostForm.protocol,
        octet_counted: hostForm.octet_counted,
        facilities: [...hostForm.facilities].map(f => ({ ...f })),
    };

    if (editingHostIndex.value !== null) {
        hosts.value[editingHostIndex.value] = entry;
    } else {
        hosts.value.push(entry);
    }
    showHostModal.value = false;
}

function removeHost(index) {
    hosts.value.splice(index, 1);
}

function saveHosts() {
    saving.hosts = true;
    router.put(route('system.syslog.update'), {
        section: 'hosts',
        hosts: hosts.value,
    }, {
        preserveScroll: true,
        onFinish: () => { saving.hosts = false; },
    });
}

// Global helpers
function addGlobalFacility() {
    globalFacilities.value.push({ facility: 'all', level: 'info' });
}

function removeGlobalFacility(index) {
    globalFacilities.value.splice(index, 1);
}

function saveGlobal() {
    saving.global = true;
    router.put(route('system.syslog.update'), {
        section: 'global',
        global_facilities: globalFacilities.value,
        archive_file: archiveFile.value,
        archive_size: archiveSize.value,
        preserve_fqdn: preserveFqdn.value,
    }, {
        preserveScroll: true,
        onFinish: () => { saving.global = false; },
    });
}

// Console helpers
function addConsoleFacility() {
    consoleFacilities.value.push({ facility: 'all', level: 'emerg' });
}

function removeConsoleFacility(index) {
    consoleFacilities.value.splice(index, 1);
}

function saveConsole() {
    saving.console = true;
    router.put(route('system.syslog.update'), {
        section: 'console',
        console_facilities: consoleFacilities.value,
    }, {
        preserveScroll: true,
        onFinish: () => { saving.console = false; },
    });
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Syslog Configuration</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div v-else class="space-y-6">
            <!-- Remote Hosts -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Remote Hosts</h2>
                    <div class="flex items-center gap-2">
                        <button
                            @click="openAddHost"
                            class="px-3 py-1.5 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Add Host
                        </button>
                        <button
                            @click="saveHosts"
                            :disabled="saving.hosts"
                            class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                        >
                            {{ saving.hosts ? 'Saving...' : 'Save' }}
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-700">
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Address</th>
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Port</th>
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Protocol</th>
                                <th class="text-left px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Facilities</th>
                                <th class="text-right px-5 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(host, i) in hosts" :key="i" class="border-b border-gray-50 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-5 py-3 font-mono font-medium text-gray-900">{{ host.address }}</td>
                                <td class="px-5 py-3 text-gray-600">{{ host.port }}</td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                          :class="host.protocol === 'tcp' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-700'">
                                        {{ host.protocol.toUpperCase() }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-600">
                                    <div class="flex flex-wrap gap-1">
                                        <span v-for="(f, fi) in host.facilities" :key="fi"
                                              class="inline-flex items-center px-2 py-0.5 rounded text-xs bg-gray-100 text-gray-600">
                                            {{ f.facility }}:{{ f.level }}
                                        </span>
                                        <span v-if="!host.facilities?.length" class="text-gray-400">-</span>
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <button
                                            @click="openEditHost(i)"
                                            class="px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            @click="removeHost(i)"
                                            class="px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition-colors"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!hosts.length">
                                <td colspan="5" class="px-5 py-8 text-center text-gray-400">No remote syslog hosts configured.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Global Settings -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Global Settings</h2>
                    <button
                        @click="saveGlobal"
                        :disabled="saving.global"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.global ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5 space-y-4">
                    <!-- Archive settings -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Archive File Count</label>
                            <input
                                v-model="archiveFile"
                                type="text"
                                placeholder="e.g. 5"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Archive Size (KB)</label>
                            <input
                                v-model="archiveSize"
                                type="text"
                                placeholder="e.g. 256"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div class="flex items-end">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input
                                    v-model="preserveFqdn"
                                    type="checkbox"
                                    class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                />
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Preserve FQDN</span>
                            </label>
                        </div>
                    </div>

                    <!-- Facility/Level pairs -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Facility / Level</label>
                            <button
                                @click="addGlobalFacility"
                                class="px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                            >
                                Add
                            </button>
                        </div>
                        <div class="space-y-2">
                            <div v-for="(fac, i) in globalFacilities" :key="i" class="flex items-center gap-2">
                                <select
                                    v-model="fac.facility"
                                    class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
                                >
                                    <option v-for="f in facilities" :key="f" :value="f">{{ f }}</option>
                                </select>
                                <select
                                    v-model="fac.level"
                                    class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
                                >
                                    <option v-for="l in levels" :key="l" :value="l">{{ l }}</option>
                                </select>
                                <button
                                    @click="removeGlobalFacility(i)"
                                    class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                            <div v-if="!globalFacilities.length" class="text-sm text-gray-400">No global facilities configured.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Console Settings -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Console</h2>
                    <button
                        @click="saveConsole"
                        :disabled="saving.console"
                        class="px-4 py-1.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        {{ saving.console ? 'Saving...' : 'Save' }}
                    </button>
                </div>
                <div class="p-5">
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Facility / Level</label>
                        <button
                            @click="addConsoleFacility"
                            class="px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                        >
                            Add
                        </button>
                    </div>
                    <div class="space-y-2">
                        <div v-for="(fac, i) in consoleFacilities" :key="i" class="flex items-center gap-2">
                            <select
                                v-model="fac.facility"
                                class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
                            >
                                <option v-for="f in facilities" :key="f" :value="f">{{ f }}</option>
                            </select>
                            <select
                                v-model="fac.level"
                                class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
                            >
                                <option v-for="l in levels" :key="l" :value="l">{{ l }}</option>
                            </select>
                            <button
                                @click="removeConsoleFacility(i)"
                                class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                        <div v-if="!consoleFacilities.length" class="text-sm text-gray-400">No console facilities configured.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Host Add/Edit Modal -->
        <div v-if="showHostModal" class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="fixed inset-0 bg-black/50" @click="showHostModal = false"></div>
            <div class="relative bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-lg mx-4 max-h-[90vh] overflow-y-auto">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                        {{ editingHostIndex !== null ? 'Edit Remote Host' : 'Add Remote Host' }}
                    </h3>
                    <button @click="showHostModal = false" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="p-6 space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Address</label>
                        <input
                            v-model="hostForm.address"
                            type="text"
                            placeholder="e.g. 10.0.0.1 or syslog.example.com"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Port</label>
                            <input
                                v-model="hostForm.port"
                                type="text"
                                placeholder="514"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Protocol</label>
                            <select
                                v-model="hostForm.protocol"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
                            >
                                <option value="udp">UDP</option>
                                <option value="tcp">TCP</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input
                                v-model="hostForm.octet_counted"
                                type="checkbox"
                                class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                            />
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Octet-counted framing</span>
                        </label>
                    </div>

                    <!-- Facilities -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Facilities</label>
                            <button
                                @click="addHostFacility"
                                class="px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                            >
                                Add
                            </button>
                        </div>
                        <div class="space-y-2">
                            <div v-for="(fac, i) in hostForm.facilities" :key="i" class="flex items-center gap-2">
                                <select
                                    v-model="fac.facility"
                                    class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
                                >
                                    <option v-for="f in facilities" :key="f" :value="f">{{ f }}</option>
                                </select>
                                <select
                                    v-model="fac.level"
                                    class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none bg-white dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600"
                                >
                                    <option v-for="l in levels" :key="l" :value="l">{{ l }}</option>
                                </select>
                                <button
                                    @click="removeHostFacility(i)"
                                    class="px-2 py-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition-colors"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex items-center justify-end gap-3">
                    <button
                        @click="showHostModal = false"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                    >
                        Cancel
                    </button>
                    <button
                        @click="saveHostToList"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                    >
                        {{ editingHostIndex !== null ? 'Update' : 'Add' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
