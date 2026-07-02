<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

const page = usePage();
const open = ref(false);
const dropdownRef = ref(null);

const nodes = computed(() => page.props.nodes || []);
const activeNode = computed(() => page.props.activeNode);

function switchNode(nodeId) {
    router.get(route('nodes.switch.get', nodeId), {}, {
        preserveScroll: true,
        onSuccess: () => { open.value = false; },
    });
}

function onClickOutside(e) {
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        open.value = false;
    }
}

onMounted(() => document.addEventListener('click', onClickOutside));
onUnmounted(() => document.removeEventListener('click', onClickOutside));
</script>

<template>
    <div ref="dropdownRef" class="relative">
        <button
            @click="open = !open"
            class="flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors border border-gray-200 dark:border-gray-600"
        >
            <span class="relative flex h-2 w-2">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
            </span>
            <span class="font-medium text-gray-700 dark:text-gray-300 max-w-[140px] truncate">
                {{ activeNode?.name || 'No node' }}
            </span>
            <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        <Transition
            enter-active-class="transition ease-out duration-100"
            enter-from-class="transform opacity-0 scale-95"
            enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95"
        >
            <div v-if="open" class="absolute right-0 mt-1 w-56 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 py-1 z-50">
                <div class="px-3 py-1.5 text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 border-b border-gray-100 dark:border-gray-700">
                    Switch Node
                </div>
                <button
                    v-for="node in nodes"
                    :key="node.id"
                    @click="switchNode(node.id)"
                    class="w-full flex items-center gap-3 px-3 py-2 text-sm text-left hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                    :class="{ 'bg-primary-50 dark:bg-primary-900/30': node.id === activeNode?.id }"
                >
                    <span
                        class="w-2 h-2 rounded-full flex-shrink-0"
                        :class="node.id === activeNode?.id ? 'bg-green-500' : 'bg-gray-300'"
                    ></span>
                    <div class="flex-1 min-w-0">
                        <div class="font-medium truncate" :class="node.id === activeNode?.id ? 'text-primary-700 dark:text-primary-300' : 'text-gray-700 dark:text-gray-300'">
                            {{ node.name }}
                        </div>
                        <div class="text-[11px] text-gray-400 truncate">{{ node.host }}</div>
                    </div>
                    <svg v-if="node.id === activeNode?.id" class="w-4 h-4 text-primary-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                </button>
                <div v-if="!nodes.length" class="px-3 py-4 text-sm text-gray-400 dark:text-gray-500 text-center">
                    No nodes configured
                </div>
            </div>
        </Transition>
    </div>
</template>
