<script setup>
import { ref, onMounted } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    node: Object,
});

const data = ref(null);
const loading = ref(false);
const expandedCategory = ref(null);

const actionColors = {
    allow: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300',
    block: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300',
};

const actionBorderColors = {
    allow: 'border-emerald-200 dark:border-emerald-800',
    block: 'border-red-200 dark:border-red-800',
};

function formatNumber(n) {
    if (!n && n !== 0) return '-';
    return n.toLocaleString();
}

async function fetchCategories() {
    loading.value = true;
    try {
        const resp = await fetch(route('web-filtering.categories.data'));
        data.value = await resp.json();
    } catch (e) {
        console.error('Failed to fetch categories:', e);
    } finally {
        loading.value = false;
    }
}

function toggleCategory(name) {
    expandedCategory.value = expandedCategory.value === name ? null : name;
}

const blockedCategories = () => data.value?.categories?.filter(c => c.action === 'block') || [];
const allowedCategories = () => data.value?.categories?.filter(c => c.action === 'allow') || [];

onMounted(() => {
    fetchCategories();
});
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <!-- Header -->
            <div class="flex items-center justify-between flex-wrap gap-3">
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">URL Categories</h1>
                <button
                    @click="fetchCategories"
                    :disabled="loading"
                    class="px-3 py-1.5 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-50"
                >
                    Refresh
                </button>
            </div>

            <!-- Loading -->
            <div v-if="loading && !data" class="flex items-center justify-center py-12">
                <div class="text-gray-400 dark:text-gray-500">Loading SquidGuard categories...</div>
            </div>

            <template v-if="data">
                <!-- SquidGuard Config Summary -->
                <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                    <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">SquidGuard Configuration</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                        <div>
                            <span class="text-gray-500 dark:text-gray-400">Default Action:</span>
                            <span class="ml-2 px-2 py-0.5 rounded text-xs font-semibold" :class="actionColors[data.squidguard_config?.default_action] || 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300'">
                                {{ data.squidguard_config?.default_action || 'N/A' }}
                            </span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400">Block Redirect:</span>
                            <span class="ml-2 text-gray-800 dark:text-gray-200 font-mono text-xs">{{ data.squidguard_config?.redirect_url || 'None' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400">Auto-update:</span>
                            <span class="ml-2 text-gray-800 dark:text-gray-200">{{ data.squidguard_config?.auto_update || 'Disabled' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Categories Grid -->
                <div class="grid lg:grid-cols-2 gap-4">
                    <!-- Blocked -->
                    <div>
                        <h2 class="text-sm font-semibold text-red-600 dark:text-red-400 mb-2 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-red-500"></span>
                            Blocked Categories ({{ blockedCategories().length }})
                        </h2>
                        <div class="space-y-2">
                            <div
                                v-for="cat in blockedCategories()"
                                :key="cat.name"
                                class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden"
                                :class="actionBorderColors.block"
                            >
                                <div
                                    @click="toggleCategory(cat.name)"
                                    class="flex items-center justify-between px-4 py-3 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50"
                                >
                                    <div class="flex items-center gap-3">
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold" :class="actionColors.block">BLOCK</span>
                                        <div>
                                            <div class="text-sm font-medium text-gray-800 dark:text-gray-200 capitalize">{{ cat.name?.replace('_', ' ') }}</div>
                                            <div class="text-xs text-gray-400 dark:text-gray-500">{{ cat.description }}</div>
                                        </div>
                                    </div>
                                    <div class="text-xs text-gray-400 dark:text-gray-500">
                                        <span v-if="cat.domains_count !== null">{{ formatNumber(cat.domains_count) }} domains</span>
                                    </div>
                                </div>
                                <div v-if="expandedCategory === cat.name && cat.examples?.length" class="px-4 py-2 border-t border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30">
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mb-1">Example domains:</div>
                                    <div class="flex flex-wrap gap-1">
                                        <span
                                            v-for="ex in cat.examples"
                                            :key="ex"
                                            class="px-2 py-0.5 rounded bg-gray-200 dark:bg-gray-700 text-xs text-gray-600 dark:text-gray-400 font-mono"
                                        >{{ ex }}</span>
                                    </div>
                                </div>
                            </div>
                            <div v-if="!blockedCategories().length" class="text-sm text-gray-400 dark:text-gray-500 py-4 text-center">
                                No blocked categories configured.
                            </div>
                        </div>
                    </div>

                    <!-- Allowed -->
                    <div>
                        <h2 class="text-sm font-semibold text-emerald-600 dark:text-emerald-400 mb-2 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            Allowed Categories ({{ allowedCategories().length }})
                        </h2>
                        <div class="space-y-2">
                            <div
                                v-for="cat in allowedCategories()"
                                :key="cat.name"
                                class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden"
                                :class="actionBorderColors.allow"
                            >
                                <div
                                    @click="toggleCategory(cat.name)"
                                    class="flex items-center justify-between px-4 py-3 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/50"
                                >
                                    <div class="flex items-center gap-3">
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold" :class="actionColors.allow">ALLOW</span>
                                        <div>
                                            <div class="text-sm font-medium text-gray-800 dark:text-gray-200 capitalize">{{ cat.name?.replace('_', ' ') }}</div>
                                            <div class="text-xs text-gray-400 dark:text-gray-500">{{ cat.description }}</div>
                                        </div>
                                    </div>
                                    <div class="text-xs text-gray-400 dark:text-gray-500">
                                        <span v-if="cat.domains_count !== null">{{ formatNumber(cat.domains_count) }} domains</span>
                                    </div>
                                </div>
                                <div v-if="expandedCategory === cat.name && cat.examples?.length" class="px-4 py-2 border-t border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30">
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mb-1">Example domains:</div>
                                    <div class="flex flex-wrap gap-1">
                                        <span
                                            v-for="ex in cat.examples"
                                            :key="ex"
                                            class="px-2 py-0.5 rounded bg-gray-200 dark:bg-gray-700 text-xs text-gray-600 dark:text-gray-400 font-mono"
                                        >{{ ex }}</span>
                                    </div>
                                </div>
                            </div>
                            <div v-if="!allowedCategories().length" class="text-sm text-gray-400 dark:text-gray-500 py-4 text-center">
                                No allowed categories configured.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Source Groups / Per-Group Policies -->
                <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700">
                    <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Source Group Policies</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm" v-if="data.groups?.length">
                            <thead class="bg-gray-50 dark:bg-gray-700">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Group</th>
                                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Description</th>
                                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Blocked</th>
                                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">Allowed</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <tr v-for="group in data.groups" :key="group.name" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <td class="px-4 py-2 font-medium text-gray-800 dark:text-gray-200">{{ group.name }}</td>
                                    <td class="px-4 py-2 text-gray-600 dark:text-gray-400">{{ group.description }}</td>
                                    <td class="px-4 py-2">
                                        <div class="flex flex-wrap gap-1">
                                            <span
                                                v-for="cat in group.blocked"
                                                :key="cat"
                                                class="px-2 py-0.5 rounded text-xs bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300 capitalize"
                                            >{{ cat.replace('_', ' ') }}</span>
                                            <span v-if="!group.blocked?.length" class="text-gray-400 dark:text-gray-500 text-xs">None</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="flex flex-wrap gap-1">
                                            <span
                                                v-for="cat in group.allowed"
                                                :key="cat"
                                                class="px-2 py-0.5 rounded text-xs bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 capitalize"
                                            >{{ cat.replace('_', ' ') }}</span>
                                            <span v-if="!group.allowed?.length" class="text-gray-400 dark:text-gray-500 text-xs">None</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div v-else class="px-4 py-8 text-center text-gray-400 dark:text-gray-500 text-sm">
                            No source groups configured.
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
