<script setup>
import { ref, watch, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const toasts = ref([]);
let nextId = 0;

function addToast(message, type = 'info') {
    const id = nextId++;
    toasts.value.push({ id, message, type, visible: false });

    // Trigger slide-in on next tick
    setTimeout(() => {
        const toast = toasts.value.find(t => t.id === id);
        if (toast) toast.visible = true;
    }, 10);

    // Auto-dismiss after 5 seconds
    setTimeout(() => dismiss(id), 5000);
}

function dismiss(id) {
    const toast = toasts.value.find(t => t.id === id);
    if (toast) {
        toast.visible = false;
        setTimeout(() => {
            toasts.value = toasts.value.filter(t => t.id !== id);
        }, 300);
    }
}

function processFlash() {
    const flash = page.props.flash;
    if (flash?.success) addToast(flash.success, 'success');
    if (flash?.error) addToast(flash.error, 'error');
}

onMounted(processFlash);

watch(() => [page.props.flash?.success, page.props.flash?.error], ([s, e], [oldS, oldE]) => {
    if (s && s !== oldS) addToast(s, 'success');
    if (e && e !== oldE) addToast(e, 'error');
});

function toastClasses(type) {
    const map = {
        success: 'bg-green-600',
        error: 'bg-red-600',
        info: 'bg-blue-600',
    };
    return map[type] || map.info;
}

function toastIcon(type) {
    if (type === 'success') return 'M5 13l4 4L19 7';
    if (type === 'error') return 'M6 18L18 6M6 6l12 12';
    return 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z';
}
</script>

<template>
    <div class="fixed top-4 right-4 z-[9999] flex flex-col gap-2 pointer-events-none" style="max-width: 400px;">
        <transition-group name="toast">
            <div
                v-for="toast in toasts"
                :key="toast.id"
                class="pointer-events-auto flex items-center gap-3 px-4 py-3 rounded-lg shadow-lg text-white text-sm transition-all duration-300"
                :class="[
                    toastClasses(toast.type),
                    toast.visible ? 'translate-x-0 opacity-100' : 'translate-x-full opacity-0'
                ]"
            >
                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="toastIcon(toast.type)" />
                </svg>
                <span class="flex-1">{{ toast.message }}</span>
                <button
                    @click="dismiss(toast.id)"
                    class="flex-shrink-0 ml-2 text-white/70 hover:text-white"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </transition-group>
    </div>
</template>
