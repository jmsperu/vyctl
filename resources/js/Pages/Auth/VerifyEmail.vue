<script setup>
import { useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';

defineOptions({ layout: GuestLayout });

const form = useForm({});

function resend() {
    form.post(route('verification.send'));
}
</script>

<template>
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 space-y-4">
        <div class="text-center mb-2">
            <div class="w-12 h-12 bg-primary-100 dark:bg-primary-900/30 rounded-full flex items-center justify-center mx-auto mb-3">
                <svg class="w-6 h-6 text-primary-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                </svg>
            </div>
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Verify your email</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-2">
                We've sent a verification link to your email address. Please check your inbox and click the link to activate your account.
            </p>
        </div>

        <div v-if="$page.props.flash?.success" class="text-sm text-green-600 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg p-3 text-center">
            {{ $page.props.flash.success }}
        </div>

        <button
            @click="resend"
            :disabled="form.processing"
            class="w-full rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
        >
            <span v-if="form.processing">Sending...</span>
            <span v-else>Resend Verification Email</span>
        </button>

        <p class="text-center text-xs text-gray-400">
            Check your spam folder if you don't see the email.
        </p>
    </div>
</template>
