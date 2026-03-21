<script setup>
import { ref, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    firewallConfig: Object,
    error: String,
});

const showStats = ref(false);
const statsData = ref(null);
const statsError = ref(null);
const statsLoading = ref(false);

async function fetchStats() {
    statsLoading.value = true;
    statsError.value = null;
    try {
        const res = await fetch(route('firewall.stats'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json();
        statsData.value = data.stats;
        if (data.error) statsError.value = data.error;
    } catch (e) {
        statsError.value = e.message;
    } finally {
        statsLoading.value = false;
    }
}

function toggleStats() {
    showStats.value = !showStats.value;
    if (showStats.value && !statsData.value) fetchStats();
}

function getChains(familyConfig) {
    if (!familyConfig?.name) return {};
    return familyConfig.name;
}

function getRuleCount(chain) {
    if (!chain?.rule) return 0;
    return Object.keys(chain.rule).length;
}

function getDefaultAction(chain) {
    return chain?.['default-action'] || 'accept';
}

const families = ['ipv4', 'ipv6'];
const hookTypes = ['forward', 'input', 'output'];
</script>

<template>
    <div>
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Firewall</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <Link
                :href="route('firewall.groups')"
                class="px-4 py-2 text-sm font-medium rounded-lg bg-primary-500 text-white hover:bg-primary-600"
            >
                Manage Groups
            </Link>
        </div>

        <!-- Statistics -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
            <button @click="toggleStats" class="w-full px-5 py-3 flex items-center justify-between text-left hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-sm">Firewall Statistics</h3>
                <div class="flex items-center gap-2">
                    <button v-if="showStats" @click.stop="fetchStats" class="text-xs text-primary-500 hover:text-primary-700">Refresh</button>
                    <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': showStats }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </div>
            </button>
            <div v-if="showStats" class="px-5 pb-5">
                <div v-if="statsLoading" class="text-sm text-gray-500">Loading statistics...</div>
                <div v-else-if="statsError" class="text-sm text-red-600">{{ statsError }}</div>
                <pre v-else-if="statsData" class="text-xs text-gray-700 font-mono whitespace-pre-wrap overflow-x-auto bg-gray-50 rounded-lg p-4">{{ typeof statsData === 'string' ? statsData : JSON.stringify(statsData, null, 2) }}</pre>
                <div v-else class="text-sm text-gray-400">No statistics available.</div>
            </div>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <template v-else>
            <!-- Named Chains per Family -->
            <div v-for="family in families" :key="family" class="mb-8">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4 uppercase">{{ family }} Firewall Chains</h2>

                <!-- Named chains -->
                <div v-if="firewallConfig?.[family]?.name" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100">Named Chains</h3>
                    </div>
                    <div class="divide-y divide-gray-100 dark:divide-gray-700">
                        <Link
                            v-for="(chain, chainName) in firewallConfig[family].name"
                            :key="chainName"
                            :href="route('firewall.rules', [family, chainName])"
                            class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                        >
                            <div class="flex items-center gap-3">
                                <span class="font-mono text-sm font-medium text-gray-900">{{ chainName }}</span>
                                <span
                                    class="px-2 py-0.5 text-xs rounded-full font-medium"
                                    :class="{
                                        'bg-green-100 text-green-700': getDefaultAction(chain) === 'accept',
                                        'bg-red-100 text-red-700': getDefaultAction(chain) === 'drop',
                                        'bg-orange-100 text-orange-700': getDefaultAction(chain) === 'reject',
                                    }"
                                >
                                    default: {{ getDefaultAction(chain) }}
                                </span>
                                <span v-if="chain.description" class="text-xs text-gray-500 dark:text-gray-400">{{ chain.description }}</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ getRuleCount(chain) }} rules</span>
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </div>
                        </Link>
                    </div>
                    <div v-if="!firewallConfig[family]?.name || Object.keys(firewallConfig[family].name).length === 0" class="px-5 py-8 text-center text-sm text-gray-500">
                        No named chains configured.
                    </div>
                </div>
                <div v-else class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                    <div class="px-5 py-8 text-center text-sm text-gray-500">
                        No {{ family }} firewall chains configured.
                    </div>
                </div>

                <!-- Hook chains (forward, input, output) -->
                <div v-for="hook in hookTypes" :key="hook">
                    <div v-if="firewallConfig?.[family]?.[hook]" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 mb-4">
                        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                            <h3 class="font-semibold text-gray-900 dark:text-gray-100 capitalize">{{ hook }} Hook</h3>
                            <span
                                v-if="firewallConfig[family][hook]?.['default-action']"
                                class="px-2 py-0.5 text-xs rounded-full font-medium"
                                :class="{
                                    'bg-green-100 text-green-700': firewallConfig[family][hook]['default-action'] === 'accept',
                                    'bg-red-100 text-red-700': firewallConfig[family][hook]['default-action'] === 'drop',
                                    'bg-orange-100 text-orange-700': firewallConfig[family][hook]['default-action'] === 'reject',
                                }"
                            >
                                default: {{ firewallConfig[family][hook]['default-action'] }}
                            </span>
                        </div>
                        <div class="p-5">
                            <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap">{{ JSON.stringify(firewallConfig[family][hook], null, 2) }}</pre>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Groups Summary -->
            <div v-if="firewallConfig?.group" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100">Firewall Groups</h3>
                    <Link
                        :href="route('firewall.groups')"
                        class="text-sm text-primary-500 hover:text-primary-600"
                    >
                        Manage
                    </Link>
                </div>
                <div class="p-5">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div v-for="(groups, type) in firewallConfig.group" :key="type">
                            <h4 class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">{{ type }}</h4>
                            <div v-for="(group, name) in groups" :key="name" class="text-sm text-gray-700 dark:text-gray-300 mb-1">
                                <span class="font-mono">{{ name }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Global Options -->
            <div v-if="firewallConfig?.['global-options']" class="mt-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100">Global Options</h3>
                </div>
                <div class="p-5">
                    <pre class="text-xs text-gray-700 font-mono whitespace-pre-wrap">{{ JSON.stringify(firewallConfig['global-options'], null, 2) }}</pre>
                </div>
            </div>
        </template>
    </div>
</template>
