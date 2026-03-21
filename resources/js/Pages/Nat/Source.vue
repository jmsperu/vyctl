<script setup>
import { ref, computed } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    rules: Object,
    error: String,
});

const showAddForm = ref(false);
const editingRule = ref(null);

const form = ref(defaultForm());

function defaultForm() {
    return {
        rule_number: '',
        description: '',
        outbound_interface: '',
        source_address: '',
        source_port: '',
        translation_address: '',
        translation_port: '',
        masquerade: false,
        exclude: false,
        log: false,
    };
}

const showStats = ref(false);
const statsData = ref(null);
const statsLoading = ref(false);

async function fetchStats() {
    statsLoading.value = true;
    try {
        const res = await fetch(route('nat.source.stats'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json();
        statsData.value = data.stats;
    } catch (e) {
        statsData.value = null;
    } finally {
        statsLoading.value = false;
    }
}

function toggleStats() {
    showStats.value = !showStats.value;
    if (showStats.value && !statsData.value) fetchStats();
}

const sortedRules = computed(() => {
    if (!props.rules || typeof props.rules !== 'object') return [];
    return Object.entries(props.rules)
        .map(([num, rule]) => ({ number: parseInt(num), ...rule }))
        .sort((a, b) => a.number - b.number);
});

function resetForm() {
    form.value = defaultForm();
    editingRule.value = null;
}

function editRule(rule) {
    editingRule.value = rule.number;
    form.value = {
        rule_number: rule.number,
        description: rule.description || '',
        outbound_interface: rule['outbound-interface']?.name || '',
        source_address: rule.source?.address || '',
        source_port: rule.source?.port || '',
        translation_address: rule.translation?.address === 'masquerade' ? '' : (rule.translation?.address || ''),
        translation_port: rule.translation?.port || '',
        masquerade: rule.translation?.address === 'masquerade',
        exclude: rule.exclude !== undefined,
        log: rule.log !== undefined,
    };
    showAddForm.value = true;
}

function submitRule() {
    if (editingRule.value) {
        router.put(route('nat.source.update', editingRule.value), form.value, {
            onSuccess: () => {
                showAddForm.value = false;
                resetForm();
            },
        });
    } else {
        router.post(route('nat.source.store'), form.value, {
            onSuccess: () => {
                showAddForm.value = false;
                resetForm();
            },
        });
    }
}

function deleteRule(ruleNum) {
    if (!confirm(`Delete source NAT rule ${ruleNum}?`)) return;
    router.delete(route('nat.source.destroy', ruleNum));
}

function formatTranslation(rule) {
    if (rule.translation?.address === 'masquerade') return 'masquerade';
    const parts = [];
    if (rule.translation?.address) parts.push(rule.translation.address);
    if (rule.translation?.port) parts.push(':' + rule.translation.port);
    return parts.join('') || '-';
}

function formatSource(rule) {
    const parts = [];
    if (rule.source?.address) parts.push(rule.source.address);
    if (rule.source?.port) parts.push(':' + rule.source.port);
    return parts.join('') || 'any';
}
</script>

<template>
    <div>
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Source NAT</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <div class="flex gap-2">
                <Link :href="route('nat.destination')"
                    class="px-4 py-2 text-sm font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200">
                    Destination NAT
                </Link>
                <button
                    @click="showAddForm = !showAddForm; if(!showAddForm) resetForm();"
                    class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600"
                >
                    {{ showAddForm ? 'Cancel' : 'Add Rule' }}
                </button>
            </div>
        </div>

        <!-- Statistics -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <button @click="toggleStats" class="w-full px-5 py-3 flex items-center justify-between text-left hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Source NAT Statistics</h3>
                <div class="flex items-center gap-2">
                    <button v-if="showStats" @click.stop="fetchStats" class="text-xs text-primary-500 hover:text-primary-700">Refresh</button>
                    <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': showStats }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </div>
            </button>
            <div v-if="showStats" class="px-5 pb-5">
                <div v-if="statsLoading" class="text-sm text-gray-500">Loading statistics...</div>
                <pre v-else-if="statsData" class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 dark:bg-gray-900 rounded-lg p-4">{{ typeof statsData === 'string' ? statsData : JSON.stringify(statsData, null, 2) }}</pre>
                <div v-else class="text-sm text-gray-400">No statistics available.</div>
            </div>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-4">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showAddForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">{{ editingRule ? `Edit Rule ${editingRule}` : 'Add Source NAT Rule' }}</h3>
            <form @submit.prevent="submitRule" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Rule Number</label>
                        <input v-model="form.rule_number" type="number" min="1" :disabled="!!editingRule" required
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 disabled:bg-gray-100" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Outbound Interface</label>
                        <input v-model="form.outbound_interface" type="text" placeholder="e.g. eth0"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                        <input v-model="form.description" type="text" placeholder="Rule description"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Source -->
                    <div class="space-y-3">
                        <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Source</h4>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Address</label>
                            <input v-model="form.source_address" type="text" placeholder="e.g. 10.0.0.0/24"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Port</label>
                            <input v-model="form.source_port" type="text" placeholder="e.g. 80,443"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                        </div>
                    </div>
                    <!-- Translation -->
                    <div class="space-y-3">
                        <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Translation</h4>
                        <div>
                            <label class="flex items-center gap-2 text-sm text-gray-700 mb-2">
                                <input type="checkbox" v-model="form.masquerade" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500" />
                                Masquerade
                            </label>
                        </div>
                        <div v-if="!form.masquerade">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Address</label>
                            <input v-model="form.translation_address" type="text" placeholder="e.g. 203.0.113.1"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Port</label>
                            <input v-model="form.translation_port" type="text" placeholder="e.g. 8080"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                        </div>
                    </div>
                </div>

                <!-- Options -->
                <div class="flex gap-6">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" v-model="form.exclude" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500" />
                        Exclude
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" v-model="form.log" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500" />
                        Log
                    </label>
                </div>

                <div class="flex justify-end">
                    <button type="submit"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600">
                        {{ editingRule ? 'Update Rule' : 'Create Rule' }}
                    </button>
                </div>
            </form>
        </div>

        <!-- Rules Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Source NAT Rules</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Rule#</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Description</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Outbound IF</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Source</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Translation</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Log</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wide">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="rule in sortedRules" :key="rule.number" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-4 py-3 font-mono font-medium text-gray-900">{{ rule.number }}</td>
                            <td class="px-4 py-3 text-gray-700 text-xs max-w-[200px] truncate">{{ rule.description || '' }}</td>
                            <td class="px-4 py-3 font-mono text-gray-700 text-xs">{{ rule['outbound-interface']?.name || '-' }}</td>
                            <td class="px-4 py-3 font-mono text-gray-700 text-xs">{{ formatSource(rule) }}</td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <span :class="formatTranslation(rule) === 'masquerade' ? 'text-blue-600 font-medium' : 'text-gray-700'">
                                    {{ formatTranslation(rule) }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <span v-if="rule.log !== undefined" class="text-green-600 text-xs font-medium">Yes</span>
                                <span v-else class="text-gray-400 text-xs">No</span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <button @click="editRule(rule)" class="text-primary-500 hover:text-primary-700 text-xs font-medium">
                                    Edit
                                </button>
                                <button @click="deleteRule(rule.number)" class="text-red-500 hover:text-red-700 text-xs font-medium">
                                    Delete
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="sortedRules.length === 0" class="px-5 py-8 text-center text-sm text-gray-500">
                    No source NAT rules configured.
                </div>
            </div>
        </div>
    </div>
</template>
