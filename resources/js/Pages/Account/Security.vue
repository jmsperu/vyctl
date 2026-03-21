<script setup>
import { ref, computed } from 'vue';
import { useForm, usePage, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import PushNotificationToggle from '../../Components/PushNotificationToggle.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    twoFactorType: String,
    twoFactorConfirmed: Boolean,
    duoUsername: String,
    duoEnabled: Boolean,
});

const page = usePage();
const flash = computed(() => page.props.flash || {});

const step = ref('idle'); // idle, totp-setup, totp-confirm, duo-setup, recovery-show
const qrCode = ref('');
const totpSecret = ref('');
const recoveryCodes = ref([]);
const showCopied = ref(false);

// Forms
const totpForm = useForm({});
const confirmForm = useForm({ code: '' });
const duoForm = useForm({ duo_username: props.duoUsername || '' });
const disableForm = useForm({ password: '' });

const isEnabled = computed(() => props.twoFactorType && props.twoFactorConfirmed);
const isTotpEnabled = computed(() => props.twoFactorType === 'totp' && props.twoFactorConfirmed);
const isDuoEnabled = computed(() => props.twoFactorType === 'duo' && props.twoFactorConfirmed);

// Enable TOTP: request QR code
function enableTotp() {
    totpForm.post(route('account.security.totp.enable'), {
        preserveScroll: true,
        onSuccess: (page) => {
            const setup = page.props?.flash?.totpSetup;
            if (setup) {
                qrCode.value = setup.qrCode;
                totpSecret.value = setup.secret;
                step.value = 'totp-confirm';
            }
        },
    });
}

// Confirm TOTP with 6-digit code
function confirmTotp() {
    confirmForm.post(route('account.security.totp.confirm'), {
        preserveScroll: true,
        onSuccess: (page) => {
            const codes = page.props?.flash?.recoveryCodes;
            if (codes) {
                recoveryCodes.value = codes;
                step.value = 'recovery-show';
            }
        },
    });
}

// Enable Duo
function startDuoSetup() {
    step.value = 'duo-setup';
}

function enableDuo() {
    duoForm.post(route('account.security.duo.enable'), {
        preserveScroll: true,
        onSuccess: (page) => {
            const codes = page.props?.flash?.recoveryCodes;
            if (codes) {
                recoveryCodes.value = codes;
                step.value = 'recovery-show';
            }
        },
    });
}

// Disable 2FA
const showDisableConfirm = ref(false);

function disable2FA() {
    disableForm.delete(route('account.security.2fa.disable'), {
        preserveScroll: true,
        onSuccess: () => {
            showDisableConfirm.value = false;
            disableForm.reset();
            step.value = 'idle';
        },
    });
}

// View recovery codes
async function viewRecoveryCodes() {
    try {
        const response = await fetch(route('account.security.recovery-codes'), {
            headers: { 'Accept': 'application/json' },
        });
        const data = await response.json();
        recoveryCodes.value = data.codes || [];
        step.value = 'recovery-show';
    } catch (e) {
        // fail silently
    }
}

// Regenerate recovery codes
async function regenerateCodes() {
    if (!confirm('Are you sure? This will invalidate your existing recovery codes.')) return;
    try {
        const response = await fetch(route('account.security.recovery-codes.regenerate'), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]*)/)?.[1] || ''
                ),
            },
        });
        const data = await response.json();
        recoveryCodes.value = data.codes || [];
    } catch (e) {
        // fail silently
    }
}

function copyAllCodes() {
    const text = recoveryCodes.value.join('\n');
    navigator.clipboard.writeText(text).then(() => {
        showCopied.value = true;
        setTimeout(() => showCopied.value = false, 2000);
    });
}

function downloadCodes() {
    const text = recoveryCodes.value.join('\n');
    const blob = new Blob([text], { type: 'text/plain' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'vyctl-recovery-codes.txt';
    a.click();
    URL.revokeObjectURL(url);
}
</script>

<template>
    <div class="max-w-2xl mx-auto space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Security Settings</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Manage two-factor authentication for your account.</p>
        </div>

        <!-- 2FA Status Card -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Two-Factor Authentication</h2>
                <!-- Status Badge -->
                <span
                    v-if="isTotpEnabled"
                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300"
                >
                    TOTP Enabled
                </span>
                <span
                    v-else-if="isDuoEnabled"
                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300"
                >
                    Duo Security Enabled
                </span>
                <span
                    v-else
                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400"
                >
                    Not Enabled
                </span>
            </div>

            <!-- Not Enabled State -->
            <template v-if="!isEnabled && step === 'idle'">
                <div class="rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 p-3 mb-4">
                    <p class="text-sm text-amber-800 dark:text-amber-300 font-medium">
                        Two-factor authentication is required to manage your routers. Set up 2FA below to continue.
                    </p>
                </div>
                <div class="flex flex-col sm:flex-row gap-3">
                    <button
                        @click="enableTotp"
                        :disabled="totpForm.processing"
                        class="flex-1 rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                    >
                        Set up TOTP
                    </button>
                    <button
                        v-if="duoEnabled"
                        @click="startDuoSetup"
                        class="flex-1 rounded-lg bg-purple-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-purple-700 transition-colors"
                    >
                        Set up Duo Security
                    </button>
                </div>
            </template>

            <!-- TOTP Enabled State -->
            <template v-if="isTotpEnabled && step === 'idle'">
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                    Your account is protected with a TOTP authenticator app (Google Authenticator, Authy, etc.).
                </p>
                <div class="flex gap-3">
                    <button
                        @click="viewRecoveryCodes"
                        class="rounded-lg bg-gray-100 dark:bg-gray-700 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                    >
                        View Recovery Codes
                    </button>
                    <button
                        @click="showDisableConfirm = true"
                        class="rounded-lg bg-red-50 dark:bg-red-900/30 px-4 py-2 text-sm font-medium text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-900/50 transition-colors"
                    >
                        Disable 2FA
                    </button>
                </div>
            </template>

            <!-- Duo Enabled State -->
            <template v-if="isDuoEnabled && step === 'idle'">
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">
                    Your account is protected with Duo Security push notifications.
                </p>
                <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">
                    <span class="font-medium">Duo username:</span> {{ duoUsername }}
                </p>
                <div class="flex gap-3">
                    <button
                        @click="viewRecoveryCodes"
                        class="rounded-lg bg-gray-100 dark:bg-gray-700 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                    >
                        View Recovery Codes
                    </button>
                    <button
                        @click="showDisableConfirm = true"
                        class="rounded-lg bg-red-50 dark:bg-red-900/30 px-4 py-2 text-sm font-medium text-red-600 dark:text-red-400 hover:bg-red-100 dark:hover:bg-red-900/50 transition-colors"
                    >
                        Disable 2FA
                    </button>
                </div>
            </template>

            <!-- TOTP Confirm Step (QR code shown) -->
            <template v-if="step === 'totp-confirm'">
                <div class="space-y-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Scan the QR code below with your authenticator app, then enter the 6-digit code to confirm.
                    </p>

                    <div class="flex flex-col items-center gap-4">
                        <!-- QR Code -->
                        <div class="p-4 bg-white rounded-xl border border-gray-200">
                            <img :src="qrCode" alt="QR Code" class="w-48 h-48" />
                        </div>

                        <!-- Secret Key (manual entry) -->
                        <div class="text-center">
                            <p class="text-xs text-gray-400 dark:text-gray-500 mb-1">Or enter this key manually:</p>
                            <code class="text-sm font-mono bg-gray-100 dark:bg-gray-700 px-3 py-1.5 rounded-lg text-gray-800 dark:text-gray-200 select-all">
                                {{ totpSecret }}
                            </code>
                        </div>
                    </div>

                    <!-- Verification Code Input -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Verification Code</label>
                        <input
                            v-model="confirmForm.code"
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            maxlength="6"
                            autofocus
                            placeholder="000000"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-3 text-center text-2xl font-mono tracking-widest bg-white dark:bg-gray-700 dark:text-gray-200 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                            @keyup.enter="confirmTotp"
                        />
                        <p v-if="confirmForm.errors.code" class="mt-1 text-sm text-red-600">{{ confirmForm.errors.code }}</p>
                    </div>

                    <div class="flex gap-3">
                        <button
                            @click="step = 'idle'; confirmForm.reset();"
                            class="flex-1 rounded-lg bg-gray-100 dark:bg-gray-700 px-4 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            @click="confirmTotp"
                            :disabled="confirmForm.processing || confirmForm.code.length !== 6"
                            class="flex-1 rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                        >
                            Confirm & Enable
                        </button>
                    </div>
                </div>
            </template>

            <!-- Duo Setup Step -->
            <template v-if="step === 'duo-setup'">
                <div class="space-y-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Enter your Duo Security username. This is the username registered with your organization's Duo account.
                    </p>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Duo Username</label>
                        <input
                            v-model="duoForm.duo_username"
                            type="text"
                            autofocus
                            placeholder="your.duo.username"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm bg-white dark:bg-gray-700 dark:text-gray-200 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        />
                        <p v-if="duoForm.errors.duo_username" class="mt-1 text-sm text-red-600">{{ duoForm.errors.duo_username }}</p>
                    </div>

                    <div class="flex gap-3">
                        <button
                            @click="step = 'idle'; duoForm.reset();"
                            class="flex-1 rounded-lg bg-gray-100 dark:bg-gray-700 px-4 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            @click="enableDuo"
                            :disabled="duoForm.processing || !duoForm.duo_username"
                            class="flex-1 rounded-lg bg-purple-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-purple-700 disabled:opacity-50 transition-colors"
                        >
                            Enable Duo
                        </button>
                    </div>
                </div>
            </template>

            <!-- Recovery Codes Display -->
            <template v-if="step === 'recovery-show'">
                <div class="space-y-4">
                    <div class="rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 p-3">
                        <p class="text-sm text-amber-800 dark:text-amber-300 font-medium">
                            Store these recovery codes in a safe place. They can be used to access your account if you lose your authenticator device.
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <code
                            v-for="code in recoveryCodes"
                            :key="code"
                            class="text-sm font-mono bg-gray-100 dark:bg-gray-700 px-3 py-2 rounded-lg text-gray-800 dark:text-gray-200 text-center select-all"
                        >
                            {{ code }}
                        </code>
                    </div>

                    <div class="flex gap-3">
                        <button
                            @click="downloadCodes"
                            class="flex-1 rounded-lg bg-gray-100 dark:bg-gray-700 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                        >
                            Download
                        </button>
                        <button
                            @click="copyAllCodes"
                            class="flex-1 rounded-lg bg-gray-100 dark:bg-gray-700 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                        >
                            {{ showCopied ? 'Copied!' : 'Copy All' }}
                        </button>
                    </div>

                    <button
                        v-if="isEnabled"
                        @click="regenerateCodes"
                        class="w-full rounded-lg bg-amber-50 dark:bg-amber-900/20 px-4 py-2 text-sm font-medium text-amber-700 dark:text-amber-400 hover:bg-amber-100 dark:hover:bg-amber-900/40 transition-colors"
                    >
                        Regenerate Codes
                    </button>

                    <button
                        @click="router.visit(route('dashboard'))"
                        class="w-full rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700 transition-colors"
                    >
                        Done — Go to Dashboard
                    </button>
                </div>
            </template>
        </div>

        <!-- Notifications -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 p-6">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">Notifications</h2>
            <PushNotificationToggle />
        </div>

        <!-- Disable 2FA Modal -->
        <div v-if="showDisableConfirm" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl border border-gray-200 dark:border-gray-700 p-6 w-full max-w-md mx-4">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2">Disable Two-Factor Authentication</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                    Enter your password to confirm disabling two-factor authentication. This will make your account less secure.
                </p>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Password</label>
                    <input
                        v-model="disableForm.password"
                        type="password"
                        autofocus
                        class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm bg-white dark:bg-gray-700 dark:text-gray-200 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
                        @keyup.enter="disable2FA"
                    />
                    <p v-if="disableForm.errors.password" class="mt-1 text-sm text-red-600">{{ disableForm.errors.password }}</p>
                </div>

                <div class="flex gap-3">
                    <button
                        @click="showDisableConfirm = false; disableForm.reset();"
                        class="flex-1 rounded-lg bg-gray-100 dark:bg-gray-700 px-4 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors"
                    >
                        Cancel
                    </button>
                    <button
                        @click="disable2FA"
                        :disabled="disableForm.processing || !disableForm.password"
                        class="flex-1 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50 transition-colors"
                    >
                        Disable 2FA
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
