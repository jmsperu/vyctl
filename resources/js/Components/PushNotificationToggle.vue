<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';

const isSupported = ref(false);
const isSubscribed = ref(false);
const permission = ref('default');
const loading = ref(false);

onMounted(async () => {
    isSupported.value = 'serviceWorker' in navigator && 'PushManager' in window;
    if (!isSupported.value) return;

    permission.value = Notification.permission;

    try {
        const registration = await navigator.serviceWorker.getRegistration('/service-worker.js');
        if (registration) {
            const subscription = await registration.pushManager.getSubscription();
            isSubscribed.value = !!subscription;
        }
    } catch (e) {
        // Silent fail
    }
});

async function toggle() {
    if (isSubscribed.value) {
        await unsubscribe();
    } else {
        await subscribe();
    }
}

async function subscribe() {
    loading.value = true;
    try {
        // Register service worker
        const registration = await navigator.serviceWorker.register('/service-worker.js');

        // Get VAPID public key
        const { data } = await axios.get(route('push.vapid-key'));
        const vapidPublicKey = data.publicKey;

        if (!vapidPublicKey) {
            console.warn('VAPID public key not configured');
            loading.value = false;
            return;
        }

        // Convert VAPID key to Uint8Array
        const applicationServerKey = urlBase64ToUint8Array(vapidPublicKey);

        // Request permission and subscribe
        const subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey,
        });

        permission.value = Notification.permission;

        if (Notification.permission !== 'granted') {
            loading.value = false;
            return;
        }

        const subJson = subscription.toJSON();

        // Send to server
        await axios.post(route('push.subscribe'), {
            endpoint: subJson.endpoint,
            keys: {
                p256dh: subJson.keys.p256dh,
                auth: subJson.keys.auth,
            },
        });

        isSubscribed.value = true;
    } catch (e) {
        console.error('Push subscription failed:', e);
        permission.value = Notification.permission;
    }
    loading.value = false;
}

async function unsubscribe() {
    loading.value = true;
    try {
        const registration = await navigator.serviceWorker.getRegistration('/service-worker.js');
        if (registration) {
            const subscription = await registration.pushManager.getSubscription();
            if (subscription) {
                const endpoint = subscription.endpoint;
                await subscription.unsubscribe();
                await axios.post(route('push.unsubscribe'), { endpoint });
            }
        }
        isSubscribed.value = false;
    } catch (e) {
        console.error('Push unsubscribe failed:', e);
    }
    loading.value = false;
}

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - base64String.length % 4) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}
</script>

<template>
    <div v-if="isSupported">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-sm font-medium text-gray-900 dark:text-gray-100">Browser Notifications</p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Receive push notifications for alerts in this browser.
                </p>
            </div>
            <button
                @click="toggle"
                :disabled="loading || permission === 'denied'"
                class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 disabled:opacity-50 disabled:cursor-not-allowed"
                :class="isSubscribed ? 'bg-primary-600' : 'bg-gray-200 dark:bg-gray-600'"
                role="switch"
                :aria-checked="isSubscribed"
            >
                <span
                    class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                    :class="isSubscribed ? 'translate-x-5' : 'translate-x-0'"
                />
            </button>
        </div>

        <p v-if="permission === 'denied'" class="mt-2 text-xs text-red-500 dark:text-red-400">
            Notifications blocked. Enable in browser settings.
        </p>

        <p v-else-if="permission === 'granted' && isSubscribed" class="mt-2 text-xs text-green-600 dark:text-green-400">
            Push notifications are active for this browser.
        </p>
    </div>

    <div v-else>
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Push notifications are not supported in this browser.
        </p>
    </div>
</template>
