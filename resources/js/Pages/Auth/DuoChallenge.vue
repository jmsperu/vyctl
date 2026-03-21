<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';

defineOptions({ layout: GuestLayout });

const props = defineProps({
    duoUsername: String,
});

const status = ref('waiting');
const errorMessage = ref('');
const useRecovery = ref(false);
const recoveryCode = ref('');
const recoveryError = ref('');
let pollInterval = null;

function startPolling() {
    status.value = 'waiting';
    errorMessage.value = '';

    pollInterval = setInterval(async () => {
        try {
            const response = await fetch(route('2fa.duo-verify'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(
                        document.cookie.match(/XSRF-TOKEN=([^;]*)/)?.[1] || ''
                    ),
                    'Accept': 'application/json',
                },
                body: JSON.stringify({}),
            });

            const data = await response.json();

            if (data.status === 'success') {
                clearInterval(pollInterval);
                status.value = 'success';
                window.location.href = data.redirect;
            } else if (data.status === 'denied') {
                clearInterval(pollInterval);
                status.value = 'denied';
                errorMessage.value = data.message || 'Authentication denied.';
            }
            // 'waiting' — keep polling
        } catch (e) {
            // Network error, keep polling
        }
    }, 3000);
}

function retry() {
    startPolling();
}

async function submitRecovery() {
    recoveryError.value = '';
    try {
        const response = await fetch(route('2fa.duo-verify'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]*)/)?.[1] || ''
                ),
                'Accept': 'application/json',
            },
            body: JSON.stringify({ recovery_code: recoveryCode.value }),
        });

        const data = await response.json();

        if (data.status === 'success') {
            window.location.href = data.redirect;
        } else {
            recoveryError.value = data.message || 'Invalid recovery code.';
        }
    } catch (e) {
        recoveryError.value = 'Network error. Please try again.';
    }
}

onMounted(() => {
    startPolling();
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
});
</script>

<template>
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 space-y-5">
        <div class="text-center">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Duo Security Verification</h2>
        </div>

        <!-- Duo Push Waiting -->
        <template v-if="!useRecovery">
            <div v-if="status === 'waiting'" class="text-center space-y-4">
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    A push notification has been sent to your device.
                </p>
                <!-- Animated spinner -->
                <div class="flex justify-center">
                    <div class="w-12 h-12 border-4 border-primary-200 border-t-primary-600 rounded-full animate-spin"></div>
                </div>
                <p class="text-xs text-gray-400 dark:text-gray-500">Waiting for approval...</p>
            </div>

            <div v-if="status === 'success'" class="text-center space-y-3">
                <div class="flex justify-center">
                    <div class="w-12 h-12 rounded-full bg-green-100 dark:bg-green-900 flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600 dark:text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                </div>
                <p class="text-sm text-green-600 dark:text-green-400 font-medium">Approved! Redirecting...</p>
            </div>

            <div v-if="status === 'denied'" class="text-center space-y-4">
                <div class="flex justify-center">
                    <div class="w-12 h-12 rounded-full bg-red-100 dark:bg-red-900 flex items-center justify-center">
                        <svg class="w-6 h-6 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </div>
                </div>
                <p class="text-sm text-red-600 dark:text-red-400">{{ errorMessage }}</p>
                <button
                    @click="retry"
                    class="w-full rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700 transition-colors"
                >
                    Retry
                </button>
            </div>
        </template>

        <!-- Recovery Code -->
        <template v-else>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Recovery Code</label>
                <input
                    v-model="recoveryCode"
                    type="text"
                    autofocus
                    autocomplete="off"
                    placeholder="XXXXXXXX-XXXXXXXX"
                    class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-3 text-center text-lg font-mono tracking-wider bg-white dark:bg-gray-700 dark:text-gray-200 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                />
                <p v-if="recoveryError" class="mt-1 text-sm text-red-600">{{ recoveryError }}</p>
            </div>
            <button
                @click="submitRecovery"
                class="w-full rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700 transition-colors"
            >
                Verify Recovery Code
            </button>
        </template>

        <div class="flex items-center justify-between text-sm">
            <button
                type="button"
                @click="useRecovery = !useRecovery; if (!useRecovery) startPolling();"
                class="text-primary-600 dark:text-primary-400 hover:underline"
            >
                {{ useRecovery ? 'Back to Duo push' : 'Use recovery code instead' }}
            </button>
            <a :href="route('login')" class="text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300">
                Back to login
            </a>
        </div>
    </div>
</template>
