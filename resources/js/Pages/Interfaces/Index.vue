<script setup>
import { Link } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted, computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    interfaces: Array,
    error: String,
});

function stateInfo(state) {
    if (!state) return { label: 'Unknown', color: 'bg-gray-100 text-gray-600', dot: 'bg-gray-400' };
    const [admin, link] = state.split('/');
    if (admin === 'u' && link === 'u') return { label: 'Up', color: 'bg-green-50 text-green-700 ring-1 ring-green-600/20', dot: 'bg-green-500' };
    if (admin === 'A') return { label: 'Admin Down', color: 'bg-orange-50 text-orange-700 ring-1 ring-orange-600/20', dot: 'bg-orange-500' };
    if (link === 'D') return { label: 'Link Down', color: 'bg-red-50 text-red-700 ring-1 ring-red-600/20', dot: 'bg-red-500' };
    return { label: state, color: 'bg-yellow-50 text-yellow-700 ring-1 ring-yellow-600/20', dot: 'bg-yellow-500' };
}

const upCount = props.interfaces.filter(i => i.state === 'u/u').length;
const downCount = props.interfaces.filter(i => i.state?.includes('D')).length;

// --- Bandwidth monitoring ---
const POLL_INTERVAL = 3000;
let pollTimer = null;

const counters = ref({});       // { ifName: { rx_bytes, tx_bytes, rx_packets, tx_packets } }
const prevCounters = ref({});   // previous snapshot
const prevTimestamp = ref(null);
const rates = ref({});          // { ifName: { rx_rate, tx_rate } } in bytes/sec
const isLive = ref(false);
const pollError = ref(false);

// Keep a small history for sparkline bars (last 20 samples)
const HISTORY_LEN = 20;
const rateHistory = ref({});    // { ifName: { rx: number[], tx: number[] } }

function formatBytes(bytes) {
    if (bytes === 0 || bytes == null) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(Math.abs(bytes)) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

function formatRate(bytesPerSec) {
    const bps = (bytesPerSec || 0) * 8;
    if (bps === 0) return '0 bps';
    const k = 1000;
    const sizes = ['bps', 'Kbps', 'Mbps', 'Gbps'];
    const i = Math.floor(Math.log(Math.abs(bps)) / Math.log(k));
    return parseFloat((bps / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

const totalRx = computed(() => {
    let sum = 0;
    for (const iface of props.interfaces) {
        if (iface.state === 'u/u') {
            sum += (rates.value[iface.name]?.rx_rate || 0);
        }
    }
    return sum;
});

const totalTx = computed(() => {
    let sum = 0;
    for (const iface of props.interfaces) {
        if (iface.state === 'u/u') {
            sum += (rates.value[iface.name]?.tx_rate || 0);
        }
    }
    return sum;
});

async function fetchCounters() {
    try {
        const res = await fetch(route('interfaces.counters'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        if (data.error) throw new Error(data.error);

        const now = Date.now();
        const newCounters = {};
        for (const item of data) {
            newCounters[item.name] = item;
        }

        // Calculate rates if we have a previous snapshot
        if (prevTimestamp.value !== null) {
            const dt = (now - prevTimestamp.value) / 1000; // seconds
            if (dt > 0) {
                const newRates = {};
                for (const name in newCounters) {
                    const prev = prevCounters.value[name];
                    const cur = newCounters[name];
                    if (prev) {
                        const rxRate = Math.max(0, (cur.rx_bytes - prev.rx_bytes) / dt);
                        const txRate = Math.max(0, (cur.tx_bytes - prev.tx_bytes) / dt);
                        newRates[name] = { rx_rate: rxRate, tx_rate: txRate };

                        // Update history
                        if (!rateHistory.value[name]) {
                            rateHistory.value[name] = { rx: [], tx: [] };
                        }
                        const h = rateHistory.value[name];
                        h.rx.push(rxRate);
                        h.tx.push(txRate);
                        if (h.rx.length > HISTORY_LEN) h.rx.shift();
                        if (h.tx.length > HISTORY_LEN) h.tx.shift();
                    } else {
                        newRates[name] = { rx_rate: 0, tx_rate: 0 };
                    }
                }
                rates.value = newRates;
            }
        }

        prevCounters.value = newCounters;
        counters.value = newCounters;
        prevTimestamp.value = now;
        isLive.value = true;
        pollError.value = false;
    } catch (e) {
        pollError.value = true;
    }
}

function sparkBars(ifName, direction) {
    const h = rateHistory.value[ifName];
    if (!h) return [];
    const arr = direction === 'rx' ? h.rx : h.tx;
    if (!arr.length) return [];
    const max = Math.max(...arr, 1);
    return arr.map(v => Math.max(2, Math.round((v / max) * 100)));
}

onMounted(() => {
    if (!props.error) {
        fetchCounters();
        pollTimer = setInterval(fetchCounters, POLL_INTERVAL);
    }
});

onUnmounted(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
});
</script>

<template>
    <div>
        <div class="mb-6 flex items-center gap-3">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Interfaces</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <a :href="route('export.interfaces')" class="ml-auto px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                Export CSV
            </a>
            <span
                v-if="isLive && !error"
                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-green-50 text-green-700 ring-1 ring-green-600/20 ml-2"
            >
                <span class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
                </span>
                Live
            </span>
            <span
                v-if="pollError && !error"
                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-50 text-red-700 ring-1 ring-red-600/20 ml-2"
            >
                Poll Error
            </span>
        </div>

        <!-- Summary cards -->
        <div class="grid grid-cols-4 gap-4 mb-6" v-if="!error">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                <div class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Total</div>
                <div class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ interfaces.length }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                <div class="text-xs font-medium text-green-600 uppercase">Up</div>
                <div class="text-2xl font-bold text-green-700 mt-1">{{ upCount }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                <div class="text-xs font-medium text-red-600 uppercase">Down</div>
                <div class="text-2xl font-bold text-red-700 mt-1">{{ downCount }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                <div class="text-xs font-medium text-indigo-600 uppercase">Total Throughput</div>
                <div class="mt-1 flex items-baseline gap-2">
                    <span class="text-green-600 font-bold text-sm" title="RX">&#8595; {{ formatRate(totalRx) }}</span>
                    <span class="text-blue-600 font-bold text-sm" title="TX">&#8593; {{ formatRate(totalTx) }}</span>
                </div>
            </div>
        </div>

        <!-- Error state -->
        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6">
            <h3 class="font-medium text-red-800">Connection Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Interfaces Table -->
        <div v-else class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-left">
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Interface</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Status</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">IP Address</th>
                            <th class="px-5 py-3 text-xs font-medium text-green-600 uppercase tracking-wide">RX</th>
                            <th class="px-5 py-3 text-xs font-medium text-blue-600 uppercase tracking-wide">TX</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">MAC</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">MTU</th>
                            <th class="px-5 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Description</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr
                            v-for="iface in interfaces"
                            :key="iface.name"
                            class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                        >
                            <td class="px-5 py-3">
                                <div class="font-medium text-gray-900 dark:text-gray-100 font-mono">{{ iface.name }}</div>
                                <div class="text-[11px] text-gray-400">{{ iface.type }}</div>
                            </td>
                            <td class="px-5 py-3">
                                <span
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium"
                                    :class="stateInfo(iface.state).color"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full" :class="stateInfo(iface.state).dot"></span>
                                    {{ stateInfo(iface.state).label }}
                                </span>
                            </td>
                            <td class="px-5 py-3">
                                <div v-if="iface.ip" class="font-mono text-gray-700">
                                    <div v-for="ip in iface.ip.split(', ')" :key="ip">{{ ip }}</div>
                                </div>
                                <span v-else class="text-gray-300">&mdash;</span>
                            </td>
                            <!-- RX column -->
                            <td class="px-5 py-3 min-w-[140px]">
                                <div class="flex flex-col gap-1">
                                    <div class="flex items-center gap-1">
                                        <span class="text-green-600 font-semibold text-xs">&#8595;</span>
                                        <span class="text-green-700 font-semibold text-xs">
                                            {{ formatRate(rates[iface.name]?.rx_rate) }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-gray-400">
                                        {{ formatBytes(counters[iface.name]?.rx_bytes) }} total
                                    </div>
                                    <!-- Sparkline bars -->
                                    <div class="flex items-end gap-px h-3 mt-0.5" v-if="sparkBars(iface.name, 'rx').length > 1">
                                        <div
                                            v-for="(pct, idx) in sparkBars(iface.name, 'rx')"
                                            :key="idx"
                                            class="w-1 bg-green-400/60 rounded-sm transition-all duration-300"
                                            :style="{ height: pct + '%' }"
                                        ></div>
                                    </div>
                                </div>
                            </td>
                            <!-- TX column -->
                            <td class="px-5 py-3 min-w-[140px]">
                                <div class="flex flex-col gap-1">
                                    <div class="flex items-center gap-1">
                                        <span class="text-blue-600 font-semibold text-xs">&#8593;</span>
                                        <span class="text-blue-700 font-semibold text-xs">
                                            {{ formatRate(rates[iface.name]?.tx_rate) }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-gray-400">
                                        {{ formatBytes(counters[iface.name]?.tx_bytes) }} total
                                    </div>
                                    <!-- Sparkline bars -->
                                    <div class="flex items-end gap-px h-3 mt-0.5" v-if="sparkBars(iface.name, 'tx').length > 1">
                                        <div
                                            v-for="(pct, idx) in sparkBars(iface.name, 'tx')"
                                            :key="idx"
                                            class="w-1 bg-blue-400/60 rounded-sm transition-all duration-300"
                                            :style="{ height: pct + '%' }"
                                        ></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 font-mono text-xs text-gray-500">
                                {{ iface.mac || '\u2014' }}
                            </td>
                            <td class="px-5 py-3 text-gray-600">
                                {{ iface.mtu }}
                            </td>
                            <td class="px-5 py-3 text-gray-500 max-w-xs truncate">
                                {{ iface.description || '\u2014' }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                <Link
                                    :href="route('interfaces.show', { type: iface.type, name: iface.name })"
                                    class="text-primary-600 hover:text-primary-800 text-xs font-medium"
                                >
                                    Configure
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
