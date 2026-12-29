<script setup>
import { ref, watch } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    logs: Object,
    actions: Array,
    filters: Object,
});

const search = ref(props.filters?.search || '');
const action = ref(props.filters?.action || '');
const dateFrom = ref(props.filters?.date_from || '');
const dateTo = ref(props.filters?.date_to || '');

let searchTimeout = null;

watch(search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => applyFilters(), 400);
});

function applyFilters() {
    router.get(route('audit.index'), {
        search: search.value || undefined,
        action: action.value || undefined,
        date_from: dateFrom.value || undefined,
        date_to: dateTo.value || undefined,
    }, {
        preserveState: true,
        replace: true,
    });
}

function clearFilters() {
    search.value = '';
    action.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    router.get(route('audit.index'), {}, { preserveState: true, replace: true });
}

function formatPath(path) {
    if (!path) return '';
    if (Array.isArray(path)) return path;
    return [path];
}

function actionColor(act) {
    const colors = {
        set: 'bg-blue-100 text-blue-700',
        delete: 'bg-red-100 text-red-700',
        save: 'bg-green-100 text-green-700',
        commit: 'bg-green-100 text-green-700',
        rollback: 'bg-orange-100 text-orange-700',
    };
    return colors[act] || 'bg-gray-100 text-gray-700';
}

function statusColor(status) {
    return status === 'success'
        ? 'bg-green-100 text-green-700'
        : 'bg-red-100 text-red-700';
}

// Laravel pagination labels contain HTML entities (&laquo; Previous, Next &raquo;).
// Decode the known ones and render them as text, not raw HTML.
function paginationLabel(label) {
    return String(label ?? '')
        .replaceAll('&laquo;', '\u00AB')
        .replaceAll('&raquo;', '\u00BB')
        .replaceAll('&hellip;', '\u2026')
        .replaceAll('&amp;', '&');
}

function formatTime(dateStr) {
    if (!dateStr) return '';
    const d = new Date(dateStr);
    return d.toLocaleString('en-GB', {
        day: '2-digit', month: 'short', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit',
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Audit Log</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Track all configuration changes across nodes</p>
            </div>
            <a :href="route('export.audit-log', { from: dateFrom || undefined, to: dateTo || undefined })" class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                Export CSV
            </a>
        </div>

        <!-- Filter Bar -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 mb-6">
            <div class="flex flex-wrap gap-3 items-end">
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Search</label>
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Search path, value, user, node..."
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>
                <div class="w-40">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Action</label>
                    <select
                        v-model="action"
                        @change="applyFilters"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    >
                        <option value="">All Actions</option>
                        <option v-for="a in actions" :key="a" :value="a">{{ a }}</option>
                    </select>
                </div>
                <div class="w-40">
                    <label class="block text-xs font-medium text-gray-500 mb-1">From</label>
                    <input
                        v-model="dateFrom"
                        type="date"
                        @change="applyFilters"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>
                <div class="w-40">
                    <label class="block text-xs font-medium text-gray-500 mb-1">To</label>
                    <input
                        v-model="dateTo"
                        type="date"
                        @change="applyFilters"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>
                <button
                    @click="clearFilters"
                    class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 border border-gray-300 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700"
                >
                    Clear
                </button>
            </div>
        </div>

        <!-- Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Time</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">User</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Node</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Action</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Path</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Value</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="log in logs.data" :key="log.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 text-gray-600 whitespace-nowrap text-xs">
                            {{ formatTime(log.created_at) }}
                        </td>
                        <td class="px-5 py-3 text-gray-900 font-medium">
                            {{ log.user?.name || 'System' }}
                        </td>
                        <td class="px-5 py-3 text-gray-600">
                            {{ log.node?.name || '---' }}
                        </td>
                        <td class="px-5 py-3">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="actionColor(log.action)"
                            >
                                {{ log.action }}
                            </span>
                        </td>
                        <td class="px-5 py-3 max-w-xs">
                            <div v-if="formatPath(log.path).length" class="flex flex-wrap items-center gap-0.5">
                                <template v-for="(segment, i) in formatPath(log.path)" :key="i">
                                    <span v-if="i > 0" class="text-gray-300 text-xs mx-0.5">&rsaquo;</span>
                                    <span class="inline-block bg-gray-100 text-gray-700 px-1.5 py-0.5 rounded text-xs font-mono">
                                        {{ segment }}
                                    </span>
                                </template>
                            </div>
                            <span v-else class="text-gray-400">---</span>
                        </td>
                        <td class="px-5 py-3 text-gray-600 max-w-[200px] truncate font-mono text-xs" :title="log.value">
                            {{ log.value || '---' }}
                        </td>
                        <td class="px-5 py-3">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="statusColor(log.status)"
                            >
                                {{ log.status }}
                            </span>
                            <p v-if="log.error_message" class="text-xs text-red-500 mt-1 max-w-[200px] truncate" :title="log.error_message">
                                {{ log.error_message }}
                            </p>
                        </td>
                    </tr>
                    <tr v-if="!logs.data?.length">
                        <td colspan="7" class="px-5 py-8 text-center text-gray-400">
                            No audit log entries found.
                        </td>
                    </tr>
                </tbody>
            </table>

            <!-- Pagination -->
            <div v-if="logs.last_page > 1" class="flex items-center justify-between px-5 py-3 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                <p class="text-sm text-gray-500">
                    Showing {{ logs.from }} to {{ logs.to }} of {{ logs.total }} entries
                </p>
                <div class="flex gap-1">
                    <template v-for="link in logs.links" :key="link.label">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg border"
                            :class="link.active
                                ? 'bg-primary-600 text-white border-primary-600'
                                : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                            preserve-state
                        >{{ paginationLabel(link.label) }}</Link>
                        <span
                            v-else
                            class="px-3 py-1.5 text-xs text-gray-400 border border-transparent"
                        >{{ paginationLabel(link.label) }}</span>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
