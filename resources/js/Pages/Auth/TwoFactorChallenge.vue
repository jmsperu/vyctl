<script setup>
import { ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';

defineOptions({ layout: GuestLayout });

const useRecovery = ref(false);

const form = useForm({
    code: '',
    recovery_code: '',
});

function submit() {
    form.post(route('2fa.verify'), {
        onFinish: () => {
            form.reset('code', 'recovery_code');
        },
    });
}

function toggleRecovery() {
    useRecovery.value = !useRecovery.value;
    form.clearErrors();
    form.reset();
}
</script>

<template>
    <form @submit.prevent="submit" class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 space-y-5">
        <div class="text-center">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Two-Factor Authentication</h2>
            <p v-if="!useRecovery" class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Enter the 6-digit code from your authenticator app.
            </p>
            <p v-else class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Enter one of your emergency recovery codes.
            </p>
        </div>

        <!-- TOTP Code Input -->
        <div v-if="!useRecovery">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Verification Code</label>
            <input
                v-model="form.code"
                type="text"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="6"
                autofocus
                autocomplete="one-time-code"
                placeholder="000000"
                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-3 text-center text-2xl font-mono tracking-widest bg-white dark:bg-gray-700 dark:text-gray-200 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
            />
            <p v-if="form.errors.code" class="mt-1 text-sm text-red-600">{{ form.errors.code }}</p>
        </div>

        <!-- Recovery Code Input -->
        <div v-else>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Recovery Code</label>
            <input
                v-model="form.recovery_code"
                type="text"
                autofocus
                autocomplete="off"
                placeholder="XXXXXXXX-XXXXXXXX"
                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-3 text-center text-lg font-mono tracking-wider bg-white dark:bg-gray-700 dark:text-gray-200 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
            />
            <p v-if="form.errors.recovery_code" class="mt-1 text-sm text-red-600">{{ form.errors.recovery_code }}</p>
        </div>

        <button
            type="submit"
            :disabled="form.processing"
            class="w-full rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
        >
            <span v-if="form.processing">Verifying...</span>
            <span v-else>Verify</span>
        </button>

        <div class="flex items-center justify-between text-sm">
            <button
                type="button"
                @click="toggleRecovery"
                class="text-primary-600 dark:text-primary-400 hover:underline"
            >
                {{ useRecovery ? 'Use authenticator code' : 'Use recovery code' }}
            </button>
            <a :href="route('login')" class="text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300">
                Back to login
            </a>
        </div>
    </form>
</template>
