<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';

const open = ref(false);
const unreadCount = ref(0);
const notifications = ref([]);
let pollInterval = null;

async function fetchNotifications() {
    try {
        const res = await axios.get(route('notifications.index'));
        unreadCount.value = res.data.unread_count;
        notifications.value = res.data.notifications;
    } catch {}
}

async function markRead(notification) {
    if (!notification.read_at) {
        try {
            await axios.post(route('notifications.read', notification.id));
            notification.read_at = new Date().toISOString();
            unreadCount.value = Math.max(0, unreadCount.value - 1);
        } catch {}
    }
    if (notification.link) {
        open.value = false;
        router.visit(notification.link);
    }
}

async function markAllRead() {
    try {
        await axios.post(route('notifications.mark-all-read'));
        notifications.value.forEach(n => {
            if (!n.read_at) n.read_at = new Date().toISOString();
        });
        unreadCount.value = 0;
    } catch {}
}

function relativeTime(ts) {
    if (!ts) return '';
    const diff = (Date.now() - new Date(ts).getTime()) / 1000;
    if (diff < 60) return 'just now';
    if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
    if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
    return `${Math.floor(diff / 86400)}d ago`;
}

function typeIcon(type) {
    const map = {
        alert: 'M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z',
        maintenance: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.573-1.066z',
        system: 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        info: 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    };
    return map[type] || map.info;
}

function typeColor(type) {
    const map = {
        alert: 'text-red-500',
        maintenance: 'text-yellow-500',
        system: 'text-blue-500',
        info: 'text-gray-500',
    };
    return map[type] || map.info;
}

onMounted(() => {
    fetchNotifications();
    pollInterval = setInterval(fetchNotifications, 30000);
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
});
</script>

<template>
    <div class="relative">
        <!-- Bell Button -->
        <button
            @click="open = !open"
            class="relative p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
            title="Notifications"
        >
            <svg class="w-5 h-5 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>
            <!-- Unread badge -->
            <span
                v-if="unreadCount > 0"
                class="absolute -top-0.5 -right-0.5 flex items-center justify-center min-w-[18px] h-[18px] px-1 text-[10px] font-bold text-white bg-red-500 rounded-full"
            >
                {{ unreadCount > 99 ? '99+' : unreadCount }}
            </span>
        </button>

        <!-- Dropdown -->
        <Transition
            enter-active-class="transition ease-out duration-100"
            enter-from-class="transform opacity-0 scale-95"
            enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95"
        >
            <div
                v-if="open"
                class="absolute right-0 mt-2 w-96 max-h-[28rem] bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 z-[60] flex flex-col"
            >
                <!-- Header -->
                <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Notifications</h3>
                    <button
                        v-if="unreadCount > 0"
                        @click="markAllRead"
                        class="text-xs font-medium text-primary-600 dark:text-primary-400 hover:text-primary-700 dark:hover:text-primary-300"
                    >
                        Mark all read
                    </button>
                </div>

                <!-- Notification list -->
                <div class="flex-1 overflow-y-auto">
                    <div v-if="!notifications.length" class="px-4 py-8 text-center text-sm text-gray-400 dark:text-gray-500">
                        No notifications yet.
                    </div>
                    <button
                        v-for="n in notifications"
                        :key="n.id"
                        @click="markRead(n)"
                        class="w-full text-left px-4 py-3 flex items-start gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors border-b border-gray-50 dark:border-gray-700/50 last:border-0"
                        :class="{ 'bg-primary-50/50 dark:bg-primary-900/10': !n.read_at }"
                    >
                        <!-- Type icon -->
                        <div class="flex-shrink-0 mt-0.5">
                            <svg class="w-5 h-5" :class="typeColor(n.type)" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="typeIcon(n.type)" />
                            </svg>
                        </div>
                        <!-- Content -->
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2">
                                <span
                                    class="text-sm font-medium truncate"
                                    :class="n.read_at ? 'text-gray-600 dark:text-gray-400' : 'text-gray-900 dark:text-gray-100'"
                                >
                                    {{ n.title }}
                                </span>
                                <span v-if="!n.read_at" class="w-2 h-2 rounded-full bg-primary-500 flex-shrink-0"></span>
                            </div>
                            <p class="text-xs text-gray-500 dark:text-gray-400 truncate mt-0.5">{{ n.body }}</p>
                            <span class="text-[10px] text-gray-400 dark:text-gray-500 mt-1">{{ relativeTime(n.created_at) }}</span>
                        </div>
                    </button>
                </div>
            </div>
        </Transition>

        <!-- Overlay to close -->
        <div v-if="open" class="fixed inset-0 z-[59]" @click="open = false"></div>
    </div>
</template>
