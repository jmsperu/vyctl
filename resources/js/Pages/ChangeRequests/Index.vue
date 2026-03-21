<script setup>
import { ref, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    pending: Array,
    recent: Array,
    nodes: Array,
});

const page = usePage();
const auth = computed(() => page.props.auth);
const isAdmin = computed(() => auth.value?.user?.role === 'admin');
const canWrite = computed(() => ['admin', 'operator'].includes(auth.value?.user?.role));

// Tabs
const activeTab = ref('pending');

// Expanded cards
const expandedId = ref(null);

function toggleExpand(id) {
    expandedId.value = expandedId.value === id ? null : id;
}

// Review actions
const reviewComment = ref({});

function approve(id) {
    router.post(route('change-requests.approve', id), {
        comment: reviewComment.value[id] || null,
    }, {
        preserveScroll: true,
        onSuccess: () => { reviewComment.value[id] = ''; },
    });
}

function reject(id) {
    router.post(route('change-requests.reject', id), {
        comment: reviewComment.value[id] || null,
    }, {
        preserveScroll: true,
        onSuccess: () => { reviewComment.value[id] = ''; },
    });
}

function applyRequest(id) {
    if (!confirm('Apply this change request to the router? This cannot be undone.')) return;
    router.post(route('change-requests.apply', id), {}, { preserveScroll: true });
}

function deleteRequest(id) {
    if (!confirm('Delete this change request?')) return;
    router.delete(route('change-requests.destroy', id), { preserveScroll: true });
}

// Create modal
const showCreateModal = ref(false);
const createForm = ref({
    node_id: '',
    title: '',
    description: '',
    commandsText: '',
});
const createErrors = ref({});

function submitCreate() {
    const commands = createForm.value.commandsText
        .split('\n')
        .map(l => l.trim())
        .filter(l => l.length > 0);

    if (commands.length === 0) {
        createErrors.value = { commands: 'At least one command is required.' };
        return;
    }

    router.post(route('change-requests.store'), {
        node_id: createForm.value.node_id,
        title: createForm.value.title,
        description: createForm.value.description || null,
        commands: commands,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            showCreateModal.value = false;
            createForm.value = { node_id: '', title: '', description: '', commandsText: '' };
            createErrors.value = {};
        },
        onError: (errors) => {
            createErrors.value = errors;
        },
    });
}

// Detail modal
const detailItem = ref(null);

function showDetail(item) {
    detailItem.value = item;
}

function closeDetail() {
    detailItem.value = null;
}

// Status styling
const statusBadge = {
    pending: 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300',
    approved: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
    rejected: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300',
    applied: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
    failed: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300',
};

function formatDate(dateStr) {
    if (!dateStr) return '-';
    return new Date(dateStr).toLocaleString();
}

function timeAgo(dateStr) {
    if (!dateStr) return '';
    const diff = Date.now() - new Date(dateStr).getTime();
    const mins = Math.floor(diff / 60000);
    if (mins < 1) return 'just now';
    if (mins < 60) return mins + 'm ago';
    const hours = Math.floor(mins / 60);
    if (hours < 24) return hours + 'h ago';
    const days = Math.floor(hours / 24);
    return days + 'd ago';
}
</script>

<template>
    <AppLayout>
        <div class="max-w-6xl mx-auto space-y-6">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Change Requests</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Propose, review, and apply configuration changes with approval workflow.</p>
                </div>
                <button
                    v-if="canWrite"
                    @click="showCreateModal = true"
                    class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-lg transition-colors"
                >
                    New Change Request
                </button>
            </div>

            <!-- Tabs -->
            <div class="flex gap-1 bg-gray-100 dark:bg-gray-800 rounded-lg p-1 w-fit">
                <button
                    @click="activeTab = 'pending'"
                    class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                    :class="activeTab === 'pending'
                        ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm'
                        : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200'"
                >
                    Pending
                    <span v-if="pending.length" class="ml-1.5 px-1.5 py-0.5 text-[10px] font-bold bg-amber-500 text-white rounded-full">
                        {{ pending.length }}
                    </span>
                </button>
                <button
                    @click="activeTab = 'all'"
                    class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                    :class="activeTab === 'all'
                        ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 shadow-sm'
                        : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200'"
                >
                    All Requests
                </button>
            </div>

            <!-- Pending Tab -->
            <div v-if="activeTab === 'pending'" class="space-y-4">
                <div v-if="pending.length === 0" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                    <p class="text-gray-500 dark:text-gray-400">No pending change requests.</p>
                </div>

                <div
                    v-for="cr in pending"
                    :key="cr.id"
                    class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden"
                >
                    <!-- Card Header -->
                    <div
                        class="flex items-center justify-between px-5 py-4 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-750 transition-colors"
                        @click="toggleExpand(cr.id)"
                    >
                        <div class="flex items-center gap-4 min-w-0">
                            <div class="flex-shrink-0 w-10 h-10 rounded-lg bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center">
                                <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 truncate">{{ cr.title }}</h3>
                                <div class="flex items-center gap-3 mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                    <span>{{ cr.node?.name || 'Unknown' }}</span>
                                    <span class="text-gray-300 dark:text-gray-600">|</span>
                                    <span>{{ cr.requester?.name }}</span>
                                    <span class="text-gray-300 dark:text-gray-600">|</span>
                                    <span>{{ timeAgo(cr.created_at) }}</span>
                                    <span class="text-gray-300 dark:text-gray-600">|</span>
                                    <span>{{ cr.commands.length }} command{{ cr.commands.length !== 1 ? 's' : '' }}</span>
                                </div>
                            </div>
                        </div>
                        <svg
                            class="w-5 h-5 text-gray-400 transition-transform flex-shrink-0"
                            :class="{ 'rotate-180': expandedId === cr.id }"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </div>

                    <!-- Expanded Content -->
                    <div v-if="expandedId === cr.id" class="border-t border-gray-200 dark:border-gray-700 px-5 py-4 space-y-4">
                        <!-- Description -->
                        <div v-if="cr.description">
                            <h4 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Description</h4>
                            <p class="text-sm text-gray-700 dark:text-gray-300">{{ cr.description }}</p>
                        </div>

                        <!-- Commands -->
                        <div>
                            <h4 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Commands</h4>
                            <div class="bg-gray-900 rounded-lg p-3 overflow-x-auto">
                                <pre class="text-xs text-green-400 font-mono whitespace-pre-wrap">{{ cr.commands.join('\n') }}</pre>
                            </div>
                        </div>

                        <!-- Admin Actions -->
                        <div v-if="isAdmin" class="space-y-3 pt-2 border-t border-gray-100 dark:border-gray-700">
                            <textarea
                                v-model="reviewComment[cr.id]"
                                placeholder="Optional review comment..."
                                rows="2"
                                class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 px-3 py-2 placeholder-gray-400 focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                            />
                            <div class="flex items-center gap-3">
                                <button
                                    @click.stop="approve(cr.id)"
                                    class="px-4 py-2 text-sm font-medium text-white bg-green-600 hover:bg-green-700 rounded-lg transition-colors"
                                >
                                    Approve
                                </button>
                                <button
                                    @click.stop="reject(cr.id)"
                                    class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 rounded-lg transition-colors"
                                >
                                    Reject
                                </button>
                                <div class="flex-1"></div>
                                <button
                                    v-if="cr.requested_by === auth?.user?.id"
                                    @click.stop="deleteRequest(cr.id)"
                                    class="px-3 py-2 text-sm text-gray-500 hover:text-red-600 transition-colors"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <!-- Non-admin: delete own -->
                        <div v-else-if="cr.requested_by === auth?.user?.id" class="pt-2 border-t border-gray-100 dark:border-gray-700">
                            <button
                                @click.stop="deleteRequest(cr.id)"
                                class="px-3 py-2 text-sm text-red-600 hover:text-red-700 transition-colors"
                            >
                                Delete Request
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- All Requests Tab -->
            <div v-if="activeTab === 'all'">
                <div v-if="recent.length === 0" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                    <p class="text-gray-500 dark:text-gray-400">No change requests yet.</p>
                </div>

                <div v-else class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 dark:border-gray-700">
                                    <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Title</th>
                                    <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Node</th>
                                    <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Requester</th>
                                    <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Status</th>
                                    <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Reviewer</th>
                                    <th class="text-left px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Created</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <tr
                                    v-for="cr in recent"
                                    :key="cr.id"
                                    class="hover:bg-gray-50 dark:hover:bg-gray-750 cursor-pointer transition-colors"
                                    @click="showDetail(cr)"
                                >
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-gray-100 truncate max-w-xs">{{ cr.title }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ cr.node?.name || '-' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ cr.requester?.name || '-' }}</td>
                                    <td class="px-4 py-3">
                                        <span
                                            class="px-2 py-0.5 text-xs font-medium rounded-full"
                                            :class="statusBadge[cr.status] || 'bg-gray-100 text-gray-800'"
                                        >
                                            {{ cr.status }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ cr.reviewer?.name || '-' }}</td>
                                    <td class="px-4 py-3 text-gray-500 dark:text-gray-400 text-xs">{{ formatDate(cr.created_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create Modal -->
        <Teleport to="body">
            <div v-if="showCreateModal" class="fixed inset-0 z-[60] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="showCreateModal = false"></div>
                <div class="relative w-full max-w-lg bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">New Change Request</h2>
                        <button @click="showCreateModal = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="px-5 py-4 space-y-4 max-h-[70vh] overflow-y-auto">
                        <!-- Node -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Target Node</label>
                            <select
                                v-model="createForm.node_id"
                                class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 px-3 py-2 focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                            >
                                <option value="" disabled>Select a node...</option>
                                <option v-for="node in nodes" :key="node.id" :value="node.id">{{ node.name }}</option>
                            </select>
                            <p v-if="createErrors.node_id" class="text-xs text-red-500 mt-1">{{ createErrors.node_id }}</p>
                        </div>

                        <!-- Title -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Title</label>
                            <input
                                v-model="createForm.title"
                                type="text"
                                placeholder="Brief description of the change..."
                                class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 px-3 py-2 placeholder-gray-400 focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                            />
                            <p v-if="createErrors.title" class="text-xs text-red-500 mt-1">{{ createErrors.title }}</p>
                        </div>

                        <!-- Description -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description <span class="text-gray-400 font-normal">(optional)</span></label>
                            <textarea
                                v-model="createForm.description"
                                rows="3"
                                placeholder="Why this change is needed, impact, rollback plan..."
                                class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 px-3 py-2 placeholder-gray-400 focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                            />
                        </div>

                        <!-- Commands -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Commands</label>
                            <textarea
                                v-model="createForm.commandsText"
                                rows="6"
                                placeholder="set firewall name WAN-IN rule 10 action accept
set firewall name WAN-IN rule 10 protocol tcp
delete firewall name WAN-IN rule 99"
                                class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 px-3 py-2 placeholder-gray-400 focus:ring-2 focus:ring-primary-500 focus:border-transparent font-mono"
                            />
                            <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">One VyOS set/delete command per line. Commands are applied in order.</p>
                            <p v-if="createErrors.commands" class="text-xs text-red-500 mt-1">{{ createErrors.commands }}</p>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-3 px-5 py-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800">
                        <button
                            @click="showCreateModal = false"
                            class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            @click="submitCreate"
                            class="px-4 py-2 text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 rounded-lg transition-colors"
                        >
                            Submit for Approval
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Detail Modal -->
        <Teleport to="body">
            <div v-if="detailItem" class="fixed inset-0 z-[60] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="closeDetail"></div>
                <div class="relative w-full max-w-2xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <div class="flex items-center gap-3">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ detailItem.title }}</h2>
                            <span
                                class="px-2 py-0.5 text-xs font-medium rounded-full"
                                :class="statusBadge[detailItem.status] || 'bg-gray-100 text-gray-800'"
                            >
                                {{ detailItem.status }}
                            </span>
                        </div>
                        <button @click="closeDetail" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="px-5 py-4 space-y-4 max-h-[70vh] overflow-y-auto">
                        <!-- Meta -->
                        <div class="grid grid-cols-2 gap-4 text-sm">
                            <div>
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Node</span>
                                <p class="text-gray-900 dark:text-gray-100">{{ detailItem.node?.name || '-' }}</p>
                            </div>
                            <div>
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Requester</span>
                                <p class="text-gray-900 dark:text-gray-100">{{ detailItem.requester?.name || '-' }}</p>
                            </div>
                            <div>
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Created</span>
                                <p class="text-gray-900 dark:text-gray-100">{{ formatDate(detailItem.created_at) }}</p>
                            </div>
                            <div>
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Reviewer</span>
                                <p class="text-gray-900 dark:text-gray-100">{{ detailItem.reviewer?.name || '-' }}</p>
                            </div>
                            <div v-if="detailItem.reviewed_at">
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Reviewed At</span>
                                <p class="text-gray-900 dark:text-gray-100">{{ formatDate(detailItem.reviewed_at) }}</p>
                            </div>
                            <div v-if="detailItem.applied_at">
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Applied At</span>
                                <p class="text-gray-900 dark:text-gray-100">{{ formatDate(detailItem.applied_at) }}</p>
                            </div>
                        </div>

                        <!-- Description -->
                        <div v-if="detailItem.description">
                            <h4 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Description</h4>
                            <p class="text-sm text-gray-700 dark:text-gray-300">{{ detailItem.description }}</p>
                        </div>

                        <!-- Review Comment -->
                        <div v-if="detailItem.review_comment">
                            <h4 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Review Comment</h4>
                            <p class="text-sm text-gray-700 dark:text-gray-300 italic">{{ detailItem.review_comment }}</p>
                        </div>

                        <!-- Commands -->
                        <div>
                            <h4 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Commands ({{ detailItem.commands.length }})</h4>
                            <div class="bg-gray-900 rounded-lg p-3 overflow-x-auto">
                                <pre class="text-xs text-green-400 font-mono whitespace-pre-wrap">{{ detailItem.commands.join('\n') }}</pre>
                            </div>
                        </div>

                        <!-- Apply Output -->
                        <div v-if="detailItem.apply_output">
                            <h4 class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Apply Output</h4>
                            <div class="bg-gray-900 rounded-lg p-3 overflow-x-auto">
                                <pre class="text-xs font-mono whitespace-pre-wrap" :class="detailItem.status === 'failed' ? 'text-red-400' : 'text-gray-300'">{{ detailItem.apply_output }}</pre>
                            </div>
                        </div>
                    </div>

                    <!-- Actions for approved items -->
                    <div v-if="detailItem.status === 'approved' && isAdmin" class="flex items-center justify-end gap-3 px-5 py-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800">
                        <button
                            @click="applyRequest(detailItem.id); closeDetail();"
                            class="px-4 py-2 text-sm font-medium text-white bg-green-600 hover:bg-green-700 rounded-lg transition-colors"
                        >
                            Apply Now
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
