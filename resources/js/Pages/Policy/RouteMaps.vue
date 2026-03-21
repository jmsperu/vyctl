<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    routeMaps: Array,
    prefixLists: Array,
    asPathLists: Array,
    error: String,
});

const expanded = ref({});
const showForm = ref(false);

const form = useForm({
    name: '',
    rules: [emptyRule()],
});

function emptyRule() {
    return {
        sequence: 10,
        action: 'permit',
        description: '',
        match_prefix_list: '',
        match_as_path: '',
        match_community: '',
        set_local_pref: '',
        set_metric: '',
        set_as_path_prepend: '',
        set_community: '',
    };
}

function toggleExpand(name) {
    expanded.value[name] = !expanded.value[name];
}

function openAdd() {
    form.name = '';
    form.rules = [emptyRule()];
    showForm.value = true;
}

function openEdit(rm) {
    form.name = rm.name;
    form.rules = rm.rules.map(r => ({
        sequence: r.sequence,
        action: r.action,
        description: r.description || '',
        match_prefix_list: r.match?.ip?.address?.['prefix-list'] || '',
        match_as_path: r.match?.['as-path'] || '',
        match_community: r.match?.community?.['community-list'] || '',
        set_local_pref: r.set?.['local-preference'] || '',
        set_metric: r.set?.metric || '',
        set_as_path_prepend: r.set?.['as-path']?.prepend || '',
        set_community: r.set?.community || '',
    }));
    if (!form.rules.length) {
        form.rules = [emptyRule()];
    }
    showForm.value = true;
}

function addRule() {
    const maxSeq = form.rules.reduce((max, r) => Math.max(max, r.sequence), 0);
    const newRule = emptyRule();
    newRule.sequence = maxSeq + 10;
    form.rules.push(newRule);
}

function removeRule(index) {
    form.rules.splice(index, 1);
}

function submit() {
    form.post(route('policy.route-maps.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showForm.value = false;
            form.reset();
        },
    });
}

function deleteRouteMap(name) {
    if (confirm(`Delete route-map "${name}"?`)) {
        router.delete(route('policy.route-maps.destroy', name), {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Route Maps</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Route Map
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ form.name ? `Edit: ${form.name}` : 'New Route Map' }}</h2>
                <button @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm">Cancel</button>
            </div>
            <form @submit.prevent="submit" class="space-y-4">
                <div class="max-w-sm">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Name</label>
                    <input
                        v-model="form.name"
                        type="text"
                        placeholder="MY-ROUTE-MAP"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                    <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-medium text-gray-700">Rules</h3>
                        <button type="button" @click="addRule" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Rule</button>
                    </div>

                    <div v-for="(rule, i) in form.rules" :key="i" class="p-4 rounded-lg border border-gray-100 bg-gray-50 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium text-gray-500">Rule {{ rule.sequence }}</span>
                            <button v-if="form.rules.length > 1" type="button" @click="removeRule(i)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Sequence</label>
                                <input v-model.number="rule.sequence" type="number" min="1" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Action</label>
                                <select v-model="rule.action" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                                    <option value="permit">Permit</option>
                                    <option value="deny">Deny</option>
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                                <input v-model="rule.description" type="text" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Match Prefix List</label>
                                <select v-model="rule.match_prefix_list" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                                    <option value="">None</option>
                                    <option v-for="pl in prefixLists" :key="pl" :value="pl">{{ pl }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Match AS-Path</label>
                                <select v-model="rule.match_as_path" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                                    <option value="">None</option>
                                    <option v-for="al in asPathLists" :key="al" :value="al">{{ al }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Match Community</label>
                                <input v-model="rule.match_community" type="text" placeholder="" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Set Local Pref</label>
                                <input v-model="rule.set_local_pref" type="number" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Set Metric</label>
                                <input v-model="rule.set_metric" type="number" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Set AS-Path Prepend</label>
                                <input v-model="rule.set_as_path_prepend" type="text" placeholder="65000 65000" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">Set Community</label>
                                <input v-model="rule.set_community" type="text" placeholder="65000:100" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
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
                        Save Route Map
                    </button>
                </div>
            </form>
        </div>

        <!-- Route Maps List -->
        <div class="space-y-3">
            <div v-for="rm in routeMaps" :key="rm.name" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 cursor-pointer hover:bg-gray-50" @click="toggleExpand(rm.name)">
                    <div class="flex items-center gap-3">
                        <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-90': expanded[rm.name] }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                        </svg>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">{{ rm.name }}</span>
                        <span class="text-xs text-gray-400">{{ rm.rules.length }} rule{{ rm.rules.length !== 1 ? 's' : '' }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button @click.stop="openEdit(rm)" class="text-xs text-primary-600 hover:text-primary-800">Edit</button>
                        <button @click.stop="deleteRouteMap(rm.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                    </div>
                </div>
                <div v-if="expanded[rm.name]" class="border-t border-gray-200">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 border-b border-gray-100">
                            <tr>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Seq</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Action</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Match</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Set</th>
                                <th class="text-left px-5 py-2 font-medium text-gray-500 text-xs">Description</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <tr v-for="rule in rm.rules" :key="rule.sequence" class="hover:bg-gray-50">
                                <td class="px-5 py-2 text-gray-900 font-mono">{{ rule.sequence }}</td>
                                <td class="px-5 py-2">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                        :class="rule.action === 'permit' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'">
                                        {{ rule.action }}
                                    </span>
                                </td>
                                <td class="px-5 py-2 text-gray-600 text-xs font-mono">
                                    <template v-if="Object.keys(rule.match || {}).length">{{ JSON.stringify(rule.match) }}</template>
                                    <template v-else>—</template>
                                </td>
                                <td class="px-5 py-2 text-gray-600 text-xs font-mono">
                                    <template v-if="Object.keys(rule.set || {}).length">{{ JSON.stringify(rule.set) }}</template>
                                    <template v-else>—</template>
                                </td>
                                <td class="px-5 py-2 text-gray-600">{{ rule.description || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="!routeMaps.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400">
                No route maps configured.
            </div>
        </div>
    </div>
</template>
