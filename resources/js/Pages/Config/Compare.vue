<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    diff: String,
    rev1: [Number, String],
    rev2: [Number, String],
    commits: Array,
    error: String,
});

const selectedRev1 = ref(props.rev1 ?? 0);
const selectedRev2 = ref(props.rev2 ?? 1);

const diffLines = computed(() => {
    if (!props.diff) return [];
    return props.diff.split('\n').map(line => {
        let type = 'context';
        if (line.startsWith('+')) type = 'addition';
        else if (line.startsWith('-')) type = 'deletion';
        else if (line.startsWith('>')) type = 'addition';
        else if (line.startsWith('<')) type = 'deletion';
        return { text: line, type };
    });
});

function compare() {
    router.post(route('config.compare'), {
        rev1: selectedRev1.value,
        rev2: selectedRev2.value,
    });
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Compare Configurations</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Revision selector -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-4">
            <div class="flex items-end gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Revision 1</label>
                    <select v-model="selectedRev1" class="border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg px-3 py-2 text-sm min-w-[200px]">
                        <option v-for="c in commits" :key="c.revision" :value="c.revision">
                            Rev {{ c.revision }} - {{ c.date }} ({{ c.user }})
                        </option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Revision 2</label>
                    <select v-model="selectedRev2" class="border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg px-3 py-2 text-sm min-w-[200px]">
                        <option v-for="c in commits" :key="c.revision" :value="c.revision">
                            Rev {{ c.revision }} - {{ c.date }} ({{ c.user }})
                        </option>
                    </select>
                </div>
                <button
                    @click="compare"
                    class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700"
                >
                    Compare
                </button>
            </div>
        </div>

        <!-- Diff output -->
        <div v-if="diff" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">
                    Diff: Revision {{ rev1 }} vs Revision {{ rev2 }}
                </h2>
            </div>
            <div class="overflow-auto max-h-[calc(100vh-350px)]">
                <div
                    v-for="(line, idx) in diffLines"
                    :key="idx"
                    class="px-5 py-0.5 font-mono text-xs leading-5 border-l-4"
                    :class="{
                        'bg-green-50 border-green-400 text-green-800': line.type === 'addition',
                        'bg-red-50 border-red-400 text-red-800': line.type === 'deletion',
                        'border-transparent text-gray-700 dark:text-gray-300': line.type === 'context',
                    }"
                >
                    <span class="select-none text-gray-400 mr-3 inline-block w-6 text-right">{{ idx + 1 }}</span>{{ line.text }}
                </div>
            </div>
        </div>

        <div v-else-if="!error" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
            Select two revisions and click Compare to see the differences.
        </div>
    </div>
</template>
