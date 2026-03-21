<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    config: Object,
    areas: Array,
    passiveInterfaces: Array,
    redistribute: Array,
    neighborStatus: Array,
    error: String,
});

const form = useForm({
    router_id: props.config?.router_id || '',
    areas: props.areas?.length ? props.areas.map(a => ({
        id: a.id,
        networks: [...a.networks],
    })) : [{ id: '0', networks: [''] }],
    passive_interfaces: props.passiveInterfaces?.length ? [...props.passiveInterfaces] : [],
    redistribute: props.redistribute?.length ? [...props.redistribute] : [],
});

function addArea() {
    form.areas.push({ id: '', networks: [''] });
}

function removeArea(index) {
    form.areas.splice(index, 1);
}

function addNetwork(areaIndex) {
    form.areas[areaIndex].networks.push('');
}

function removeNetwork(areaIndex, netIndex) {
    form.areas[areaIndex].networks.splice(netIndex, 1);
}

function addPassiveInterface() {
    form.passive_interfaces.push('');
}

function removePassiveInterface(index) {
    form.passive_interfaces.splice(index, 1);
}

function addRedistribute() {
    form.redistribute.push({ type: 'connected', metric: '', metric_type: '', route_map: '' });
}

function removeRedistribute(index) {
    form.redistribute.splice(index, 1);
}

function submit() {
    form.put(route('routing.ospf.update'), {
        preserveScroll: true,
    });
}

const redistributeTypes = ['connected', 'static', 'bgp', 'kernel', 'rip'];
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">OSPF</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- General -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">General Settings</h2>
                <div class="max-w-sm">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Router ID</label>
                    <input
                        v-model="form.router_id"
                        type="text"
                        placeholder="10.0.0.1"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                    <p v-if="form.errors.router_id" class="text-xs text-red-600 mt-1">{{ form.errors.router_id }}</p>
                </div>
            </div>

            <!-- Areas -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Areas</h2>
                    <button type="button" @click="addArea" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Area</button>
                </div>
                <div v-for="(area, ai) in form.areas" :key="ai" class="mb-4 p-4 rounded-lg border border-gray-100 bg-gray-50">
                    <div class="flex items-center justify-between mb-3">
                        <div class="w-32">
                            <label class="block text-xs font-medium text-gray-500 mb-1">Area ID</label>
                            <input
                                v-model="area.id"
                                type="text"
                                placeholder="0"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                            />
                        </div>
                        <button type="button" @click="removeArea(ai)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                    </div>
                    <div class="space-y-2">
                        <label class="block text-xs font-medium text-gray-500">Networks</label>
                        <div v-for="(net, ni) in area.networks" :key="ni" class="flex gap-2">
                            <input
                                v-model="area.networks[ni]"
                                type="text"
                                placeholder="10.0.0.0/24"
                                class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                            />
                            <button type="button" @click="removeNetwork(ai, ni)" class="text-xs text-red-600 hover:text-red-800 px-2">Remove</button>
                        </div>
                        <button type="button" @click="addNetwork(ai)" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Network</button>
                    </div>
                </div>
            </div>

            <!-- Passive Interfaces -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Passive Interfaces</h2>
                    <button type="button" @click="addPassiveInterface" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add</button>
                </div>
                <div class="space-y-2">
                    <div v-for="(iface, i) in form.passive_interfaces" :key="i" class="flex gap-2">
                        <input
                            v-model="form.passive_interfaces[i]"
                            type="text"
                            placeholder="eth0"
                            class="w-64 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                        <button type="button" @click="removePassiveInterface(i)" class="text-xs text-red-600 hover:text-red-800 px-2">Remove</button>
                    </div>
                    <p v-if="!form.passive_interfaces.length" class="text-sm text-gray-400">No passive interfaces configured.</p>
                </div>
            </div>

            <!-- Redistribution -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Redistribution</h2>
                    <button type="button" @click="addRedistribute" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add</button>
                </div>
                <div class="space-y-3">
                    <div v-for="(r, i) in form.redistribute" :key="i" class="grid grid-cols-1 md:grid-cols-5 gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Type</label>
                            <select
                                v-model="r.type"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                            >
                                <option v-for="t in redistributeTypes" :key="t" :value="t">{{ t }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Metric</label>
                            <input v-model="r.metric" type="number" placeholder="" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Metric Type</label>
                            <select v-model="r.metric_type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                                <option value="">Default</option>
                                <option value="1">Type 1</option>
                                <option value="2">Type 2</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Route Map</label>
                            <input v-model="r.route_map" type="text" placeholder="" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div class="flex items-end">
                            <button type="button" @click="removeRedistribute(i)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                        </div>
                    </div>
                    <p v-if="!form.redistribute.length" class="text-sm text-gray-400">No redistribution configured.</p>
                </div>
            </div>

            <!-- Submit -->
            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-6 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                >
                    Save OSPF Configuration
                </button>
            </div>
        </form>

        <!-- Neighbor Status -->
        <div v-if="neighborStatus.length" class="mt-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">OSPF Neighbors</h2>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Neighbor ID</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Priority</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">State</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Dead Time</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Address</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Interface</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="n in neighborStatus" :key="n.neighbor_id" class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-mono text-gray-900">{{ n.neighbor_id }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ n.priority }}</td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="n.state?.includes('Full') ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'">
                                {{ n.state }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ n.dead_time }}</td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ n.address }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ n.interface }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
