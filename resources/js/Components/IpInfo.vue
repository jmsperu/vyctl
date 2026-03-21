<script setup>
import { ref, watch, computed } from 'vue';

const props = defineProps({
    ip: {
        type: String,
        required: true,
    },
});

const info = ref(null);
const loading = ref(false);
const showPopover = ref(false);
const fetched = ref(false);

// Simple cache shared across all IpInfo instances
const cache = window.__ipInfoCache = window.__ipInfoCache || {};

const isPrivate = computed(() => {
    if (!props.ip) return true;
    const ip = props.ip;
    if (ip.startsWith('10.')) return true;
    if (ip.startsWith('192.168.')) return true;
    if (ip.startsWith('127.')) return true;
    if (ip.startsWith('169.254.')) return true;
    if (ip.startsWith('0.')) return true;
    // 172.16-31.x.x
    const match = ip.match(/^172\.(\d+)\./);
    if (match) {
        const second = parseInt(match[1]);
        if (second >= 16 && second <= 31) return true;
    }
    return false;
});

// Country flag emoji from country code
function countryFlag(code) {
    if (!code || code.length !== 2) return '';
    const codePoints = [...code.toUpperCase()].map(c => 0x1f1e6 - 65 + c.charCodeAt(0));
    return String.fromCodePoint(...codePoints);
}

async function fetchInfo() {
    if (fetched.value || isPrivate.value || !props.ip) return;

    if (cache[props.ip]) {
        info.value = cache[props.ip];
        fetched.value = true;
        return;
    }

    loading.value = true;
    try {
        const response = await fetch(route('tools.ip-lookup.lookup'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({ ips: [props.ip] }),
        });
        const data = await response.json();
        if (data.results?.length) {
            info.value = data.results[0];
            cache[props.ip] = info.value;
        }
    } catch (e) {
        // Silently fail
    } finally {
        loading.value = false;
        fetched.value = true;
    }
}

// Re-fetch when IP prop changes
watch(() => props.ip, () => {
    fetched.value = false;
    info.value = null;
});

function onHover() {
    showPopover.value = true;
    if (!fetched.value) {
        fetchInfo();
    }
}

const badgeText = computed(() => {
    if (isPrivate.value) return null;
    if (!info.value) return null;
    const flag = info.value.country ? countryFlag(info.value.country) : '';
    const asn = info.value.asn || '';
    if (flag && asn) return `${flag} ${asn}`;
    if (flag) return flag;
    if (asn) return asn;
    return null;
});
</script>

<template>
    <span
        class="relative inline-flex items-center cursor-help"
        @mouseenter="onHover"
        @mouseleave="showPopover = false"
    >
        <!-- Badge: shows flag + ASN inline when data loaded -->
        <span v-if="isPrivate" class="inline-flex items-center gap-1 text-xs text-gray-400 dark:text-gray-500 bg-gray-50 dark:bg-gray-800 px-1.5 py-0.5 rounded italic">Private</span>
        <template v-else>
            <span
                v-if="badgeText"
                class="inline-flex items-center gap-1 text-xs font-medium text-purple-700 bg-purple-50 px-1.5 py-0.5 rounded"
            >{{ badgeText }}</span>
            <span v-else-if="loading" class="inline-flex items-center text-xs text-gray-400 dark:text-gray-500 bg-gray-50 dark:bg-gray-800 px-1.5 py-0.5 rounded">...</span>
            <span v-else class="inline-flex items-center text-xs text-gray-400 dark:text-gray-500 hover:text-purple-600 bg-gray-50 dark:bg-gray-800 px-1.5 py-0.5 rounded cursor-help">lookup</span>

            <!-- Popover on hover -->
            <div
                v-if="showPopover && info"
                class="absolute z-50 bottom-full left-0 mb-2 w-60 bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 shadow-xl p-3 text-left"
            >
                <div class="text-xs font-mono font-medium text-gray-900 dark:text-gray-100 mb-2 pb-2 border-b border-gray-100 dark:border-gray-700">{{ info.ip }}</div>
                <div class="space-y-1.5 text-xs">
                    <div v-if="info.asn" class="flex justify-between">
                        <span class="text-gray-500">ASN</span>
                        <span class="font-mono font-medium text-purple-700">{{ info.asn }}</span>
                    </div>
                    <div v-if="info.org" class="flex justify-between gap-2">
                        <span class="text-gray-500 shrink-0">Org</span>
                        <span class="font-medium text-gray-900 text-right max-w-[160px] truncate">{{ info.org }}</span>
                    </div>
                    <div v-if="info.isp && info.isp !== info.org" class="flex justify-between gap-2">
                        <span class="text-gray-500 shrink-0">ISP</span>
                        <span class="text-gray-700 text-right max-w-[160px] truncate">{{ info.isp }}</span>
                    </div>
                    <div v-if="info.country" class="flex justify-between">
                        <span class="text-gray-500">Location</span>
                        <span class="text-gray-900">{{ countryFlag(info.country) }} {{ info.city ? info.city + ', ' : '' }}{{ info.country }}</span>
                    </div>
                    <div v-if="info.hostname" class="flex justify-between gap-2">
                        <span class="text-gray-500 shrink-0">Host</span>
                        <span class="font-mono text-gray-700 text-right max-w-[160px] truncate">{{ info.hostname }}</span>
                    </div>
                    <div v-if="info.loc" class="flex justify-between">
                        <span class="text-gray-500">Coords</span>
                        <span class="font-mono text-gray-500">{{ info.loc }}</span>
                    </div>
                </div>
                <!-- Arrow -->
                <div class="absolute top-full left-4 w-2 h-2 bg-white border-r border-b border-gray-200 transform rotate-45 -mt-1"></div>
            </div>
        </template>
    </span>
</template>
