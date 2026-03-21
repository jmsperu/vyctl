<script setup>
import { ref, computed } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    family: String,
    chain: String,
    rules: Object,
    groups: Object,
    error: String,
});

const showAddForm = ref(false);

const form = ref({
    rule_number: '',
    action: 'accept',
    protocol: '',
    description: '',
    log: false,
    source_address: '',
    source_port: '',
    source_group: '',
    destination_address: '',
    destination_port: '',
    destination_group: '',
    state_new: false,
    state_established: false,
    state_related: false,
    state_invalid: false,
});

const sortedRules = computed(() => {
    if (!props.rules || typeof props.rules !== 'object') return [];
    return Object.entries(props.rules)
        .map(([num, rule]) => ({ number: parseInt(num), ...rule }))
        .sort((a, b) => a.number - b.number);
});

const addressGroups = computed(() => {
    if (!props.groups?.['address-group']) return [];
    return Object.keys(props.groups['address-group']);
});

function resetForm() {
    form.value = {
        rule_number: '',
        action: 'accept',
        protocol: '',
        description: '',
        log: false,
        source_address: '',
        source_port: '',
        source_group: '',
        destination_address: '',
        destination_port: '',
        destination_group: '',
        state_new: false,
        state_established: false,
        state_related: false,
        state_invalid: false,
    };
}

function submitRule() {
    router.post(route('firewall.rules.store', [props.family, props.chain]), form.value, {
        onSuccess: () => {
            showAddForm.value = false;
            resetForm();
        },
    });
}

function deleteRule(ruleNum) {
    if (!confirm(`Delete rule ${ruleNum}?`)) return;
    router.delete(route('firewall.rules.destroy', [props.family, props.chain, ruleNum]));
}

function actionColor(action) {
    switch (action) {
        case 'accept': return 'bg-green-100 text-green-700';
        case 'drop': return 'bg-red-100 text-red-700';
        case 'reject': return 'bg-orange-100 text-orange-700';
        default: return 'bg-gray-100 text-gray-700';
    }
}

function formatSource(rule) {
    const parts = [];
    if (rule.source?.address) parts.push(rule.source.address);
    if (rule.source?.port) parts.push(':' + rule.source.port);
    if (rule.source?.group?.['address-group']) parts.push('group:' + rule.source.group['address-group']);
    return parts.join(' ') || 'any';
}

function formatDestination(rule) {
    const parts = [];
    if (rule.destination?.address) parts.push(rule.destination.address);
    if (rule.destination?.port) parts.push(':' + rule.destination.port);
    if (rule.destination?.group?.['address-group']) parts.push('group:' + rule.destination.group['address-group']);
    return parts.join(' ') || 'any';
}

function formatState(rule) {
    if (!rule.state) return '';
    const states = [];
    if (rule.state.new !== undefined) states.push('new');
    if (rule.state.established !== undefined) states.push('est');
    if (rule.state.related !== undefined) states.push('rel');
    if (rule.state.invalid !== undefined) states.push('inv');
    return states.join(', ');
}
</script>

<template>
    <div>
        <div class="mb-6 flex items-center justify-between">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <Link :href="route('firewall.index')" class="text-sm text-primary-500 hover:text-primary-600">
                        Firewall
                    </Link>
                    <span class="text-sm text-gray-400">/</span>
                    <span class="text-sm text-gray-500">{{ family }}</span>
                    <span class="text-sm text-gray-400">/</span>
                    <span class="text-sm text-gray-500">{{ chain }}</span>
                </div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ chain }} Rules</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ family }} chain</p>
            </div>
            <button
                @click="showAddForm = !showAddForm"
                class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600"
            >
                {{ showAddForm ? 'Cancel' : 'Add Rule' }}
            </button>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-4">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add Rule Form -->
        <div v-if="showAddForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Add Firewall Rule</h3>
            <form @submit.prevent="submitRule" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <!-- Rule Number -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Rule Number</label>
                        <input v-model="form.rule_number" type="number" min="1" required
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                    </div>
                    <!-- Action -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Action</label>
                        <select v-model="form.action"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            <option value="accept">Accept</option>
                            <option value="drop">Drop</option>
                            <option value="reject">Reject</option>
                            <option value="jump">Jump</option>
                        </select>
                    </div>
                    <!-- Protocol -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Protocol</label>
                        <select v-model="form.protocol"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            <option value="">Any</option>
                            <option value="tcp">TCP</option>
                            <option value="udp">UDP</option>
                            <option value="icmp">ICMP</option>
                            <option value="tcp_udp">TCP/UDP</option>
                            <option value="gre">GRE</option>
                            <option value="esp">ESP</option>
                            <option value="ah">AH</option>
                        </select>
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
                            <input v-model="form.source_port" type="text" placeholder="e.g. 80,443 or 1024-65535"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Address Group</label>
                            <select v-model="form.source_group"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                                <option value="">None</option>
                                <option v-for="g in addressGroups" :key="g" :value="g">{{ g }}</option>
                            </select>
                        </div>
                    </div>
                    <!-- Destination -->
                    <div class="space-y-3">
                        <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Destination</h4>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Address</label>
                            <input v-model="form.destination_address" type="text" placeholder="e.g. 192.168.1.0/24"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Port</label>
                            <input v-model="form.destination_port" type="text" placeholder="e.g. 80,443"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Address Group</label>
                            <select v-model="form.destination_group"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                                <option value="">None</option>
                                <option v-for="g in addressGroups" :key="g" :value="g">{{ g }}</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- State -->
                <div>
                    <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Connection State</h4>
                    <div class="flex gap-4">
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" v-model="form.state_new" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500" />
                            New
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" v-model="form.state_established" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500" />
                            Established
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" v-model="form.state_related" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500" />
                            Related
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" v-model="form.state_invalid" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500" />
                            Invalid
                        </label>
                    </div>
                </div>

                <!-- Description & Log -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                        <input v-model="form.description" type="text" placeholder="Rule description"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500" />
                    </div>
                    <div class="flex items-end">
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" v-model="form.log" class="rounded border-gray-300 text-primary-500 focus:ring-primary-500" />
                            Enable logging
                        </label>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600">
                        Create Rule
                    </button>
                </div>
            </form>
        </div>

        <!-- Rules Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Rules</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Rule#</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Action</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Protocol</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Source</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Destination</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">State</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Log</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Description</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wide">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="rule in sortedRules" :key="rule.number" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-4 py-3 font-mono font-medium text-gray-900 dark:text-gray-100">{{ rule.number }}</td>
                            <td class="px-4 py-3">
                                <span :class="actionColor(rule.action)" class="px-2 py-0.5 rounded-full text-xs font-medium">
                                    {{ rule.action }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300 font-mono">{{ rule.protocol || 'all' }}</td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300 font-mono text-xs">{{ formatSource(rule) }}</td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300 font-mono text-xs">{{ formatDestination(rule) }}</td>
                            <td class="px-4 py-3 text-gray-500 text-xs">{{ formatState(rule) }}</td>
                            <td class="px-4 py-3">
                                <span v-if="rule.log !== undefined" class="text-green-600 text-xs font-medium">Yes</span>
                                <span v-else class="text-gray-400 text-xs">No</span>
                            </td>
                            <td class="px-4 py-3 text-gray-500 text-xs max-w-[200px] truncate">{{ rule.description || '' }}</td>
                            <td class="px-4 py-3 text-right">
                                <button
                                    @click="deleteRule(rule.number)"
                                    class="text-red-500 hover:text-red-700 text-xs font-medium"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="sortedRules.length === 0" class="px-5 py-8 text-center text-sm text-gray-500">
                    No rules configured in this chain.
                </div>
            </div>
        </div>
    </div>
</template>
