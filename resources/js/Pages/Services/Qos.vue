<script setup>
import { ref, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    policies: Array,
    error: String,
});

const expanded = ref({});
const showForm = ref(false);

const form = useForm({
    type: 'shaper',
    name: '',
    description: '',
    bandwidth: '',
    default_bandwidth: '',
    default_burst: '',
    default_ceiling: '',
    default_priority: '',
    default_queue_type: '',
    classes: [],
});

const typeLabels = { shaper: 'Shaper', limiter: 'Limiter', 'round-robin': 'Round-Robin' };
const queueTypes = ['fq-codel', 'fair-queue', 'drop-tail'];

const shaperCount = computed(() => props.policies.filter(p => p.type === 'shaper').length);
const limiterCount = computed(() => props.policies.filter(p => p.type === 'limiter').length);
const roundRobinCount = computed(() => props.policies.filter(p => p.type === 'round-robin').length);

const groupedPolicies = computed(() => {
    const groups = {};
    for (const p of props.policies) {
        if (!groups[p.type]) groups[p.type] = [];
        groups[p.type].push(p);
    }
    return groups;
});

function toggleExpand(key) {
    expanded.value[key] = !expanded.value[key];
}

function emptyMatch() {
    return { name: '', description: '', ip_src_address: '', ip_dst_address: '', ip_dst_port: '', ip_protocol: '' };
}

function emptyClass(seq) {
    return {
        number: seq,
        bandwidth: '',
        burst: '',
        ceiling: '',
        priority: '',
        queue_type: '',
        quantum: '',
        matches: [emptyMatch()],
    };
}

function openAdd() {
    form.type = 'shaper';
    form.name = '';
    form.description = '';
    form.bandwidth = '';
    form.default_bandwidth = '';
    form.default_burst = '';
    form.default_ceiling = '';
    form.default_priority = '';
    form.default_queue_type = '';
    form.classes = [];
    showForm.value = true;
}

function openEdit(policy) {
    form.type = policy.type;
    form.name = policy.name;
    form.description = policy.description || '';
    form.bandwidth = policy.bandwidth || '';
    form.default_bandwidth = policy.default?.bandwidth || '';
    form.default_burst = policy.default?.burst || '';
    form.default_ceiling = policy.default?.ceiling || '';
    form.default_priority = policy.default?.priority || '';
    form.default_queue_type = policy.default?.queue_type || '';
    form.classes = (policy.classes || []).map(c => ({
        number: c.number,
        bandwidth: c.bandwidth || '',
        burst: c.burst || '',
        ceiling: c.ceiling || '',
        priority: c.priority || '',
        queue_type: c.queue_type || '',
        quantum: c.quantum || '',
        matches: (c.matches || []).map(m => ({
            name: m.name || '',
            description: m.description || '',
            ip_src_address: m.ip?.source?.address || '',
            ip_dst_address: m.ip?.destination?.address || '',
            ip_dst_port: m.ip?.destination?.port || '',
            ip_protocol: m.ip?.protocol || '',
        })),
    }));
    if (!form.classes.length) {
        form.classes = [];
    }
    showForm.value = true;
}

function addClass() {
    const maxNum = form.classes.reduce((max, c) => Math.max(max, c.number), 0);
    form.classes.push(emptyClass(maxNum + 10));
}

function removeClass(index) {
    form.classes.splice(index, 1);
}

function addMatch(classIndex) {
    form.classes[classIndex].matches.push(emptyMatch());
}

function removeMatch(classIndex, matchIndex) {
    form.classes[classIndex].matches.splice(matchIndex, 1);
}

function submit() {
    form.post(route('services.qos.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showForm.value = false;
            form.reset();
        },
    });
}

function deletePolicy(type, name) {
    if (confirm(`Delete ${typeLabels[type]} policy "${name}"?`)) {
        router.delete(route('services.qos.destroy', { type, name }), {
            preserveScroll: true,
        });
    }
}

function formatMatchSummary(match) {
    const parts = [];
    if (match.ip?.source?.address) parts.push(`src: ${match.ip.source.address}`);
    if (match.ip?.destination?.address) parts.push(`dst: ${match.ip.destination.address}`);
    if (match.ip?.destination?.port) parts.push(`port: ${match.ip.destination.port}`);
    if (match.ip?.protocol) parts.push(`proto: ${match.ip.protocol}`);
    return parts.length ? parts.join(', ') : 'no filters';
}

const showDefaultFields = computed(() => form.type === 'shaper' || form.type === 'limiter');
const showBandwidthField = computed(() => form.type === 'shaper');
const showCeiling = computed(() => form.type === 'shaper');
const showPriority = computed(() => form.type === 'shaper');
const showQuantum = computed(() => form.type === 'round-robin');
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">QoS / Traffic Policy</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Policy
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Overview Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-sm font-medium text-gray-500">Shapers</div>
                <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ shaperCount }}</div>
                <p class="text-xs text-gray-400 mt-1">HTB-based bandwidth shaping</p>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-sm font-medium text-gray-500">Limiters</div>
                <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ limiterCount }}</div>
                <p class="text-xs text-gray-400 mt-1">Ingress policing / rate limiting</p>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="text-sm font-medium text-gray-500">Round-Robin</div>
                <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ roundRobinCount }}</div>
                <p class="text-xs text-gray-400 mt-1">DRR fair queuing</p>
            </div>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ form.name ? `Edit: ${form.name}` : 'New Traffic Policy' }}</h2>
                <button @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm">Cancel</button>
            </div>
            <form @submit.prevent="submit" class="space-y-5">
                <!-- Basic Fields -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Type</label>
                        <select v-model="form.type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                            <option value="shaper">Shaper</option>
                            <option value="limiter">Limiter</option>
                            <option value="round-robin">Round-Robin</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Name</label>
                        <input v-model="form.name" type="text" placeholder="WAN-POLICY" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                        <input v-model="form.description" type="text" placeholder="Optional description" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div v-if="showBandwidthField">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Bandwidth</label>
                        <input v-model="form.bandwidth" type="text" placeholder="100mbit" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        <p v-if="form.errors.bandwidth" class="text-xs text-red-600 mt-1">{{ form.errors.bandwidth }}</p>
                    </div>
                </div>

                <!-- Default Class -->
                <div class="p-4 rounded-lg border border-gray-100 bg-gray-50">
                    <h3 class="text-sm font-medium text-gray-700 mb-3">Default Class</h3>
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                        <div v-if="showDefaultFields">
                            <label class="block text-xs font-medium text-gray-500 mb-1">Bandwidth</label>
                            <input v-model="form.default_bandwidth" type="text" placeholder="10mbit" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div v-if="showDefaultFields">
                            <label class="block text-xs font-medium text-gray-500 mb-1">Burst</label>
                            <input v-model="form.default_burst" type="text" placeholder="15k" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div v-if="showCeiling">
                            <label class="block text-xs font-medium text-gray-500 mb-1">Ceiling</label>
                            <input v-model="form.default_ceiling" type="text" placeholder="100mbit" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div v-if="showPriority">
                            <label class="block text-xs font-medium text-gray-500 mb-1">Priority</label>
                            <input v-model.number="form.default_priority" type="number" min="0" max="7" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Queue Type</label>
                            <select v-model="form.default_queue_type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                                <option value="">-- none --</option>
                                <option v-for="qt in queueTypes" :key="qt" :value="qt">{{ qt }}</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Classes -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-medium text-gray-700">Classes</h3>
                        <button type="button" @click="addClass" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Class</button>
                    </div>

                    <div v-for="(cls, ci) in form.classes" :key="ci" class="p-4 rounded-lg border border-gray-200 bg-white">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-xs font-semibold text-gray-600">Class {{ cls.number }}</span>
                            <button type="button" @click="removeClass(ci)" class="text-xs text-red-600 hover:text-red-800">Remove Class</button>
                        </div>
                        <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Number</label>
                                <input v-model.number="cls.number" type="number" min="1" max="4095" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div v-if="form.type !== 'round-robin'">
                                <label class="block text-xs font-medium text-gray-500 mb-1">Bandwidth</label>
                                <input v-model="cls.bandwidth" type="text" placeholder="20mbit" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div v-if="form.type !== 'round-robin'">
                                <label class="block text-xs font-medium text-gray-500 mb-1">Burst</label>
                                <input v-model="cls.burst" type="text" placeholder="15k" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div v-if="showCeiling">
                                <label class="block text-xs font-medium text-gray-500 mb-1">Ceiling</label>
                                <input v-model="cls.ceiling" type="text" placeholder="50mbit" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div v-if="showPriority">
                                <label class="block text-xs font-medium text-gray-500 mb-1">Priority</label>
                                <input v-model.number="cls.priority" type="number" min="0" max="7" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div v-if="showQuantum">
                                <label class="block text-xs font-medium text-gray-500 mb-1">Quantum</label>
                                <input v-model.number="cls.quantum" type="number" min="1" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Queue Type</label>
                                <select v-model="cls.queue_type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                                    <option value="">-- none --</option>
                                    <option v-for="qt in queueTypes" :key="qt" :value="qt">{{ qt }}</option>
                                </select>
                            </div>
                        </div>

                        <!-- Match Rules -->
                        <div class="mt-3 border-t border-gray-100 pt-3">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-medium text-gray-500">Match Rules</span>
                                <button type="button" @click="addMatch(ci)" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Match</button>
                            </div>
                            <div v-for="(match, mi) in cls.matches" :key="mi" class="p-3 rounded border border-gray-100 bg-gray-50 mb-2">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-xs text-gray-400">Match {{ mi + 1 }}</span>
                                    <button v-if="cls.matches.length > 1" type="button" @click="removeMatch(ci, mi)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                                </div>
                                <div class="grid grid-cols-2 md:grid-cols-6 gap-2">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Name</label>
                                        <input v-model="match.name" type="text" placeholder="match-http" class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-primary-500 focus:border-primary-500" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Src Address</label>
                                        <input v-model="match.ip_src_address" type="text" placeholder="10.0.0.0/24" class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-primary-500 focus:border-primary-500" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Dst Address</label>
                                        <input v-model="match.ip_dst_address" type="text" placeholder="0.0.0.0/0" class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-primary-500 focus:border-primary-500" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Dst Port</label>
                                        <input v-model="match.ip_dst_port" type="text" placeholder="80" class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-primary-500 focus:border-primary-500" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Protocol</label>
                                        <input v-model="match.ip_protocol" type="text" placeholder="tcp" class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-primary-500 focus:border-primary-500" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                                        <input v-model="match.description" type="text" class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:ring-primary-500 focus:border-primary-500" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        Save Policy
                    </button>
                </div>
            </form>
        </div>

        <!-- Policies List grouped by type -->
        <div v-for="(typeKey, typeLabel) in { shaper: 'Shapers', limiter: 'Limiters', 'round-robin': 'Round-Robin' }" :key="typeKey" class="mb-6">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200 mb-3">{{ typeLabel }}</h2>
            <div class="space-y-3">
                <div v-for="policy in (groupedPolicies[typeKey] || [])" :key="policy.name" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="flex items-center justify-between px-5 py-4 cursor-pointer hover:bg-gray-50" @click="toggleExpand(typeKey + ':' + policy.name)">
                        <div class="flex items-center gap-3">
                            <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-90': expanded[typeKey + ':' + policy.name] }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                            <span class="font-semibold text-gray-900 dark:text-gray-100">{{ policy.name }}</span>
                            <span v-if="policy.bandwidth" class="text-xs px-2 py-0.5 rounded-full bg-blue-100 text-blue-800">{{ policy.bandwidth }}</span>
                            <span class="text-xs text-gray-400">{{ policy.classes.length }} class{{ policy.classes.length !== 1 ? 'es' : '' }}</span>
                            <span v-if="policy.description" class="text-xs text-gray-400 italic">{{ policy.description }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button @click.stop="openEdit(policy)" class="text-xs text-primary-600 hover:text-primary-800">Edit</button>
                            <button @click.stop="deletePolicy(typeKey, policy.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                        </div>
                    </div>

                    <div v-if="expanded[typeKey + ':' + policy.name]" class="border-t border-gray-200 dark:border-gray-700">
                        <!-- Default class info -->
                        <div v-if="policy.default && (policy.default.bandwidth || policy.default.queue_type)" class="px-5 py-3 bg-gray-50 border-b border-gray-100">
                            <span class="text-xs font-medium text-gray-500 mr-3">Default:</span>
                            <span v-if="policy.default.bandwidth" class="text-xs text-gray-600 mr-3">bw: {{ policy.default.bandwidth }}</span>
                            <span v-if="policy.default.burst" class="text-xs text-gray-600 mr-3">burst: {{ policy.default.burst }}</span>
                            <span v-if="policy.default.ceiling" class="text-xs text-gray-600 mr-3">ceil: {{ policy.default.ceiling }}</span>
                            <span v-if="policy.default.priority" class="text-xs text-gray-600 mr-3">prio: {{ policy.default.priority }}</span>
                            <span v-if="policy.default.queue_type" class="text-xs text-gray-600">queue: {{ policy.default.queue_type }}</span>
                        </div>

                        <!-- Classes table -->
                        <table v-if="policy.classes.length" class="w-full text-sm">
                            <thead class="bg-gray-50 border-b border-gray-100">
                                <tr>
                                    <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Class</th>
                                    <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Bandwidth</th>
                                    <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Burst</th>
                                    <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Ceiling</th>
                                    <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Priority</th>
                                    <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Queue</th>
                                    <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Matches</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                                <tr v-for="cls in policy.classes" :key="cls.number" class="hover:bg-gray-50">
                                    <td class="px-5 py-2 text-gray-900 font-mono">{{ cls.number }}</td>
                                    <td class="px-5 py-2 text-gray-600">{{ cls.bandwidth || '---' }}</td>
                                    <td class="px-5 py-2 text-gray-600">{{ cls.burst || '---' }}</td>
                                    <td class="px-5 py-2 text-gray-600">{{ cls.ceiling || '---' }}</td>
                                    <td class="px-5 py-2 text-gray-600">{{ cls.priority || '---' }}</td>
                                    <td class="px-5 py-2 text-gray-600">{{ cls.queue_type || '---' }}</td>
                                    <td class="px-5 py-2">
                                        <div v-for="m in cls.matches" :key="m.name" class="text-xs text-gray-500">
                                            <span class="font-medium text-gray-700">{{ m.name }}</span>:
                                            {{ formatMatchSummary(m) }}
                                        </div>
                                        <span v-if="!cls.matches.length" class="text-xs text-gray-400">none</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div v-else class="px-5 py-4 text-sm text-gray-400">No classes configured.</div>
                    </div>
                </div>

                <div v-if="!(groupedPolicies[typeKey] || []).length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 text-center text-gray-400 text-sm">
                    No {{ typeLabel.toLowerCase() }} policies configured.
                </div>
            </div>
        </div>
    </div>
</template>
