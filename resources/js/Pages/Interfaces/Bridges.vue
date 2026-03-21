<script setup>
import { ref, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import MacVendor from '../../Components/MacVendor.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    bridges: Array,
    fdb: Array,
    error: String,
});

const showForm = ref(false);
const editing = ref(false);
const fdbSearch = ref('');

const form = useForm({
    name: '',
    address: '',
    description: '',
    members: [],
    stp: false,
    max_age: '',
    forward_delay: '',
    hello_time: '',
    priority: '',
    aging: '',
    mac: '',
    disabled: false,
});

const newMember = ref({ name: '', cost: '', priority: '' });

function addMember() {
    if (!newMember.value.name) return;
    form.members.push({ ...newMember.value });
    newMember.value = { name: '', cost: '', priority: '' };
}

function removeMember(index) {
    form.members.splice(index, 1);
}

function openAdd() {
    editing.value = false;
    form.reset();
    form.members = [];
    form.stp = false;
    showForm.value = true;
}

function openEdit(br) {
    editing.value = true;
    form.name = br.name;
    form.address = br.address || '';
    form.description = br.description || '';
    form.members = br.members ? br.members.map(m => ({ ...m })) : [];
    form.stp = br.stp || false;
    form.max_age = br.max_age || '';
    form.forward_delay = br.forward_delay || '';
    form.hello_time = br.hello_time || '';
    form.priority = br.priority || '';
    form.aging = br.aging || '';
    form.mac = br.mac || '';
    form.disabled = br.disabled || false;
    showForm.value = true;
}

function submit() {
    if (editing.value) {
        form.put(route('interfaces.bridges.update', form.name), {
            preserveScroll: true,
            onSuccess: () => { showForm.value = false; form.reset(); },
        });
    } else {
        form.post(route('interfaces.bridges.store'), {
            preserveScroll: true,
            onSuccess: () => { showForm.value = false; form.reset(); },
        });
    }
}

function deleteBridge(name) {
    if (confirm(`Delete bridge "${name}"? This will remove all member associations.`)) {
        router.delete(route('interfaces.bridges.destroy', name), { preserveScroll: true });
    }
}

function refreshFdb() {
    router.reload({ only: ['fdb'] });
}

const filteredFdb = computed(() => {
    if (!fdbSearch.value) return props.fdb;
    const q = fdbSearch.value.toLowerCase();
    return props.fdb.filter(entry =>
        entry.port.toLowerCase().includes(q) ||
        entry.mac.toLowerCase().includes(q) ||
        entry.vlan.toString().toLowerCase().includes(q)
    );
});
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Bridge Interfaces</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="openAdd"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors"
            >
                Add Bridge
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Add/Edit Form -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ editing ? `Edit: ${form.name}` : 'New Bridge' }}</h2>
                <button @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm">Cancel</button>
            </div>
            <form @submit.prevent="submit" class="space-y-4">
                <!-- Basic settings -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="br0"
                            :disabled="editing"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 disabled:bg-gray-100"
                        />
                        <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Address (CIDR)</label>
                        <input v-model="form.address" type="text" placeholder="192.168.1.1/24" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        <p v-if="form.errors.address" class="text-xs text-red-600 mt-1">{{ form.errors.address }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">MAC Address</label>
                        <input v-model="form.mac" type="text" placeholder="00:11:22:33:44:55" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        <p v-if="form.errors.mac" class="text-xs text-red-600 mt-1">{{ form.errors.mac }}</p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
                    <input v-model="form.description" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                </div>

                <!-- Member Interfaces -->
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-2">Member Interfaces</label>
                    <div v-if="form.members.length" class="space-y-2 mb-3">
                        <div v-for="(member, idx) in form.members" :key="idx" class="flex items-center gap-3 bg-gray-50 rounded-lg px-3 py-2">
                            <span class="font-mono text-sm text-gray-900 min-w-[80px]">{{ member.name }}</span>
                            <span class="text-xs text-gray-500">Cost: {{ member.cost || '---' }}</span>
                            <span class="text-xs text-gray-500">Priority: {{ member.priority || '---' }}</span>
                            <button type="button" @click="removeMember(idx)" class="ml-auto text-red-500 hover:text-red-700 text-xs">Remove</button>
                        </div>
                    </div>
                    <div class="flex items-end gap-3">
                        <div>
                            <label class="block text-[10px] text-gray-400 mb-0.5">Interface</label>
                            <input v-model="newMember.name" type="text" placeholder="eth0" class="w-28 px-2 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-[10px] text-gray-400 mb-0.5">Cost</label>
                            <input v-model="newMember.cost" type="number" min="1" max="65535" placeholder="100" class="w-20 px-2 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-[10px] text-gray-400 mb-0.5">Priority</label>
                            <input v-model="newMember.priority" type="number" min="0" max="63" placeholder="32" class="w-20 px-2 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <button type="button" @click="addMember" class="px-3 py-1.5 text-sm bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition-colors">
                            Add
                        </button>
                    </div>
                </div>

                <!-- STP Settings -->
                <div class="border-t border-gray-100 dark:border-gray-700 pt-4">
                    <label class="flex items-center gap-2 text-sm text-gray-700 mb-3">
                        <input v-model="form.stp" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                        Enable Spanning Tree Protocol (STP)
                    </label>

                    <div v-if="form.stp" class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Max Age (s)</label>
                            <input v-model="form.max_age" type="number" min="6" max="40" placeholder="20" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Forward Delay (s)</label>
                            <input v-model="form.forward_delay" type="number" min="2" max="30" placeholder="15" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Hello Time (s)</label>
                            <input v-model="form.hello_time" type="number" min="1" max="10" placeholder="2" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Bridge Priority</label>
                            <input v-model="form.priority" type="number" min="0" max="65535" placeholder="32768" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                    </div>
                </div>

                <!-- Aging & Disable -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Aging (seconds)</label>
                        <input v-model="form.aging" type="number" min="0" max="1000000" placeholder="300" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div class="flex items-end">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="form.disabled" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Disable interface
                        </label>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                    >
                        {{ editing ? 'Update Bridge' : 'Create Bridge' }}
                    </button>
                </div>
            </form>
        </div>

        <!-- Bridge Cards -->
        <div v-if="bridges.length" class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-8">
            <div v-for="br in bridges" :key="br.name" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-start justify-between mb-3">
                    <div>
                        <h3 class="font-mono font-semibold text-gray-900 dark:text-gray-100 text-lg">{{ br.name }}</h3>
                        <p v-if="br.description" class="text-xs text-gray-500 mt-0.5">{{ br.description }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                            :class="br.disabled ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800'"
                        >
                            {{ br.disabled ? 'Disabled' : 'Enabled' }}
                        </span>
                        <span v-if="br.stp" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                            STP
                        </span>
                    </div>
                </div>

                <div class="space-y-2 text-sm">
                    <div v-if="br.address" class="flex justify-between">
                        <span class="text-gray-500">Address</span>
                        <span class="font-mono text-gray-900">{{ br.address }}</span>
                    </div>
                    <div v-if="br.mac" class="flex justify-between">
                        <span class="text-gray-500">MAC</span>
                        <span class="font-mono text-gray-900">{{ br.mac }}</span>
                    </div>
                    <div v-if="br.aging" class="flex justify-between">
                        <span class="text-gray-500">Aging</span>
                        <span class="text-gray-900">{{ br.aging }}s</span>
                    </div>
                    <div v-if="br.stp && br.priority" class="flex justify-between">
                        <span class="text-gray-500">Priority</span>
                        <span class="text-gray-900">{{ br.priority }}</span>
                    </div>
                </div>

                <!-- Members -->
                <div v-if="br.members.length" class="mt-3 pt-3 border-t border-gray-100 dark:border-gray-700">
                    <span class="text-xs font-medium text-gray-500">Members</span>
                    <div class="flex flex-wrap gap-1.5 mt-1.5">
                        <span v-for="m in br.members" :key="m.name" class="inline-flex items-center px-2 py-1 rounded-md bg-gray-100 text-xs font-mono text-gray-700">
                            {{ m.name }}
                            <span v-if="m.cost" class="ml-1 text-gray-400">(cost:{{ m.cost }})</span>
                            <span v-if="m.priority" class="ml-1 text-gray-400">(pri:{{ m.priority }})</span>
                        </span>
                    </div>
                </div>

                <div class="flex justify-end gap-2 mt-4 pt-3 border-t border-gray-100 dark:border-gray-700">
                    <button @click="openEdit(br)" class="text-xs text-primary-600 hover:text-primary-800">Edit</button>
                    <button @click="deleteBridge(br.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                </div>
            </div>
        </div>

        <div v-if="!bridges.length && !showForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 text-center text-gray-400 mb-8">
            No bridge interfaces configured.
        </div>

        <!-- FDB Table -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Forwarding Database (FDB)</h2>
                <div class="flex items-center gap-3">
                    <input
                        v-model="fdbSearch"
                        type="text"
                        placeholder="Filter by MAC, port, or VLAN..."
                        class="w-64 px-3 py-1.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                    <button
                        @click="refreshFdb"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                    >
                        Refresh
                    </button>
                </div>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Port</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">MAC Address</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">VLAN</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500 text-xs">Aging Timer</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <tr v-for="(entry, idx) in filteredFdb" :key="idx" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-5 py-3 font-mono text-gray-900">{{ entry.port }}</td>
                        <td class="px-5 py-3 font-mono text-gray-600">
                            {{ entry.mac }}
                            <MacVendor :mac="entry.mac" />
                        </td>
                        <td class="px-5 py-3 text-gray-600">{{ entry.vlan || '---' }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ entry.aging || '---' }}</td>
                    </tr>
                </tbody>
            </table>
            <div v-if="!filteredFdb.length" class="p-8 text-center text-gray-400">
                {{ fdbSearch ? 'No matching FDB entries.' : 'No FDB entries available.' }}
            </div>
        </div>
    </div>
</template>
