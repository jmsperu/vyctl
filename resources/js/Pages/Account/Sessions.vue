<script setup>
import { ref, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    sessions: Array,
});

const page = usePage();
const flash = computed(() => page.props.flash);
const revokingAll = ref(false);

function revokeSession(id) {
    if (!confirm('Are you sure you want to revoke this session?')) return;
    router.delete(route('account.sessions.destroy', id), {
        preserveScroll: true,
    });
}

function revokeAllOtherSessions() {
    if (!confirm('Revoke all other sessions? You will remain logged in on this device only.')) return;
    revokingAll.value = true;
    router.delete(route('account.sessions.destroy-all'), {
        preserveScroll: true,
        onFinish: () => { revokingAll.value = false; },
    });
}

function deviceIcon(device) {
    const icons = {
        iPhone: 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z',
        iPad: 'M12 18h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z',
        Android: 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z',
        Mac: 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
        Windows: 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
        Linux: 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
    };
    return icons[device] || icons.Linux;
}

const otherSessionCount = computed(() => props.sessions.filter(s => !s.is_current).length);
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Active Sessions</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Manage your active browser sessions across devices</p>
            </div>
            <button
                v-if="otherSessionCount > 0"
                @click="revokeAllOtherSessions"
                :disabled="revokingAll"
                class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 disabled:opacity-50 transition-colors"
            >
                {{ revokingAll ? 'Revoking...' : 'Revoke All Other Sessions' }}
            </button>
        </div>

        <!-- Info banner -->
        <div class="mb-6 rounded-xl border border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-900/30 p-4">
            <p class="text-sm text-blue-700 dark:text-blue-300">
                Session management requires the database session driver. If sessions are not appearing,
                ensure <code class="px-1 py-0.5 bg-blue-100 dark:bg-blue-800 rounded text-xs font-mono">SESSION_DRIVER=database</code> is set in your <code class="px-1 py-0.5 bg-blue-100 dark:bg-blue-800 rounded text-xs font-mono">.env</code> file.
            </p>
        </div>

        <!-- Sessions list -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div v-if="sessions.length === 0" class="p-8 text-center text-gray-400">
                No active sessions found. This may indicate the session driver is not set to database.
            </div>
            <div v-else class="divide-y divide-gray-100 dark:divide-gray-700">
                <div
                    v-for="session in sessions"
                    :key="session.id"
                    class="px-5 py-4 flex items-center gap-4 hover:bg-gray-50 dark:hover:bg-gray-700/50"
                >
                    <!-- Device icon -->
                    <div class="flex-shrink-0 w-10 h-10 rounded-full flex items-center justify-center"
                        :class="session.is_current ? 'bg-green-100 dark:bg-green-900/50 text-green-600 dark:text-green-400' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400'"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="deviceIcon(session.device)" />
                        </svg>
                    </div>

                    <!-- Session info -->
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-medium text-gray-900 dark:text-gray-100 text-sm">
                                {{ session.browser }} on {{ session.device }}
                            </span>
                            <span
                                v-if="session.is_current"
                                class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300"
                            >
                                Current
                            </span>
                        </div>
                        <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            <span class="font-mono">{{ session.ip_address || 'Unknown IP' }}</span>
                            <span class="mx-1">&middot;</span>
                            <span>{{ session.last_active_ago }}</span>
                        </div>
                    </div>

                    <!-- Revoke button -->
                    <div class="flex-shrink-0">
                        <button
                            v-if="!session.is_current"
                            @click="revokeSession(session.id)"
                            class="px-3 py-1.5 text-sm font-medium text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300 hover:bg-red-50 dark:hover:bg-red-900/30 rounded-lg transition-colors"
                        >
                            Revoke
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
