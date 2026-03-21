<script setup>
import { ref } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    commits: Array,
    error: String,
    previewRevision: Number,
    previewConfig: String,
});

const compareRev1 = ref(null);
const compareRev2 = ref(null);

function compareRevisions() {
    if (compareRev1.value !== null && compareRev2.value !== null) {
        router.post(route('config.compare'), {
            rev1: compareRev1.value,
            rev2: compareRev2.value,
        });
    }
}

function rollback(revision) {
    if (confirm(`Rollback to revision ${revision}? This will load that configuration.`)) {
        router.post(route('config.compare'), {
            rev1: 0,
            rev2: revision,
        });
    }
}

function toggleCompare(revision) {
    if (compareRev1.value === null) {
        compareRev1.value = revision;
    } else if (compareRev2.value === null) {
        compareRev2.value = revision;
    } else {
        compareRev1.value = revision;
        compareRev2.value = null;
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Commit History</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <div class="flex gap-2">
                <button
                    @click="router.post(route('config.backup'))"
                    class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700"
                >
                    Take Snapshot
                </button>
                <button
                    v-if="compareRev1 !== null && compareRev2 !== null"
                    @click="compareRevisions"
                    class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700"
                >
                    Compare Rev {{ compareRev1 }} vs {{ compareRev2 }}
                </button>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <div v-if="compareRev1 !== null || compareRev2 !== null" class="mb-4 px-4 py-3 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 text-sm">
            Comparing: Rev {{ compareRev1 ?? '?' }} vs Rev {{ compareRev2 ?? '?' }}
            <button @click="compareRev1 = null; compareRev2 = null" class="ml-2 text-blue-600 hover:underline text-xs">Clear</button>
        </div>

        <!-- Preview Panel -->
        <div v-if="previewRevision !== null && previewRevision !== undefined" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-6">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Diff: Current vs Revision {{ previewRevision }}</h2>
                <Link :href="route('config.history')" class="text-xs text-gray-500 hover:text-gray-700">Close</Link>
            </div>
            <div class="p-0 max-h-[50vh] overflow-auto">
                <pre v-if="previewConfig" class="p-5 font-mono text-xs leading-relaxed whitespace-pre-wrap"><template v-for="(line, i) in previewConfig.split('\n')" :key="i"><span :class="line.startsWith('+') ? 'text-green-700 bg-green-50' : line.startsWith('-') ? 'text-red-700 bg-red-50' : 'text-gray-600'">{{ line }}
</span></template></pre>
                <p v-else class="p-5 text-sm text-gray-400">No differences from current configuration (revision 0 = current).</p>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="w-12 text-center px-3 py-3 font-medium text-gray-500">Cmp</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Rev</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Date</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">User</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Via</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Comment</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    <tr v-for="commit in commits" :key="commit.revision" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="text-center px-3 py-3">
                            <input
                                type="checkbox"
                                :checked="compareRev1 === commit.revision || compareRev2 === commit.revision"
                                @change="toggleCompare(commit.revision)"
                                class="rounded border-gray-300 text-primary-600"
                            />
                        </td>
                        <td class="px-5 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ commit.revision }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ commit.date }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ commit.user }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ commit.via }}</td>
                        <td class="px-5 py-3 text-gray-600 dark:text-gray-400">{{ commit.comment || '—' }}</td>
                        <td class="px-5 py-3 text-right space-x-2">
                            <Link
                                :href="route('config.history.show', commit.revision)"
                                class="text-xs text-primary-600 hover:text-primary-800 font-medium"
                            >
                                View
                            </Link>
                            <button
                                v-if="commit.revision > 0"
                                @click="rollback(commit.revision)"
                                class="text-xs text-orange-600 hover:text-orange-800"
                            >
                                Rollback
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!commits?.length">
                        <td colspan="7" class="px-5 py-8 text-center text-gray-400">
                            No commit history available.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
