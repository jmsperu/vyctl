<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    peers: Array,
    profiles: Array,
    peerStatus: Array,
    error: String,
});

const form = useForm({
    peers: props.peers?.length ? props.peers.map(p => ({ ...p })) : [],
    profiles: props.profiles?.length ? props.profiles.map(p => ({ ...p })) : [],
});

function addPeer() {
    form.peers.push({
        address: '',
        source_address: '',
        source_interface: '',
        rx_interval: '',
        tx_interval: '',
        multiplier: '',
        multihop: false,
        minimum_ttl: '',
        echo_mode: false,
        passive: false,
        shutdown: false,
        profile: '',
    });
}

function removePeer(index) {
    form.peers.splice(index, 1);
}

function addProfile() {
    form.profiles.push({
        name: '',
        rx_interval: '',
        tx_interval: '',
        multiplier: '',
        echo_mode: false,
        passive: false,
        minimum_ttl: '',
    });
}

function removeProfile(index) {
    form.profiles.splice(index, 1);
}

function submit() {
    form.post(route('routing.bfd.store'), {
        preserveScroll: true,
    });
}

const profileNames = ref(props.profiles?.map(p => p.name) || []);
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">BFD</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Bidirectional Forwarding Detection &mdash; {{ node?.name }} &mdash; {{ node?.host }}</p>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- BFD Peers Status (read-only) -->
        <div v-if="peerStatus.length" class="mb-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">BFD Peers Status</h2>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Peer</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Local</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Status</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Uptime</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">RX Interval</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">TX Interval</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="s in peerStatus" :key="s.peer" class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-mono text-gray-900">{{ s.peer }}</td>
                        <td class="px-5 py-3 font-mono text-gray-600">{{ s.local }}</td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                :class="s.status === 'up' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'">
                                {{ s.status }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-gray-600 font-mono text-xs">{{ s.uptime }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ s.rx_interval }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ s.tx_interval }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- Peers Config -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Peers</h2>
                    <button type="button" @click="addPeer" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Peer</button>
                </div>

                <div v-for="(peer, pi) in form.peers" :key="pi" class="mb-4 p-4 rounded-lg border border-gray-100 bg-gray-50">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-gray-700">Peer {{ pi + 1 }}</span>
                        <button type="button" @click="removePeer(pi)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Peer Address *</label>
                            <input v-model="peer.address" type="text" placeholder="10.0.0.1"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Source Address</label>
                            <input v-model="peer.source_address" type="text" placeholder="10.0.0.2"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Source Interface</label>
                            <input v-model="peer.source_interface" type="text" placeholder="eth0"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">RX Interval (ms)</label>
                            <input v-model="peer.rx_interval" type="number" placeholder="300"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">TX Interval (ms)</label>
                            <input v-model="peer.tx_interval" type="number" placeholder="300"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Multiplier</label>
                            <input v-model="peer.multiplier" type="number" placeholder="3"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Minimum TTL</label>
                            <input v-model="peer.minimum_ttl" type="number" placeholder=""
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Profile</label>
                            <input v-model="peer.profile" type="text" placeholder="Profile name"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-6">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="peer.multihop" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Multihop
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="peer.echo_mode" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Echo Mode
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="peer.passive" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Passive
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="peer.shutdown" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Shutdown
                        </label>
                    </div>
                </div>

                <p v-if="!form.peers.length" class="text-sm text-gray-400">No BFD peers configured.</p>
            </div>

            <!-- Profiles -->
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-semibold text-gray-900 dark:text-gray-100">Profiles</h2>
                    <button type="button" @click="addProfile" class="text-xs text-primary-600 hover:text-primary-800 font-medium">+ Add Profile</button>
                </div>

                <div v-for="(profile, pi) in form.profiles" :key="pi" class="mb-4 p-4 rounded-lg border border-gray-100 bg-gray-50">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-gray-700">Profile {{ pi + 1 }}</span>
                        <button type="button" @click="removeProfile(pi)" class="text-xs text-red-600 hover:text-red-800">Remove</button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Name *</label>
                            <input v-model="profile.name" type="text" placeholder="my-profile"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">RX Interval (ms)</label>
                            <input v-model="profile.rx_interval" type="number" placeholder="300"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">TX Interval (ms)</label>
                            <input v-model="profile.tx_interval" type="number" placeholder="300"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Multiplier</label>
                            <input v-model="profile.multiplier" type="number" placeholder="3"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-500 mb-1">Minimum TTL</label>
                            <input v-model="profile.minimum_ttl" type="number" placeholder=""
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500" />
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-6">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="profile.echo_mode" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Echo Mode
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input v-model="profile.passive" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                            Passive
                        </label>
                    </div>
                </div>

                <p v-if="!form.profiles.length" class="text-sm text-gray-400">No BFD profiles configured.</p>
            </div>

            <!-- Submit -->
            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-6 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
                >
                    Save BFD Configuration
                </button>
            </div>
        </form>
    </div>
</template>
