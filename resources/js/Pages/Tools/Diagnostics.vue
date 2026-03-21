<script setup>
import { ref } from 'vue';
import axios from 'axios';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
});

const activeTab = ref('ping');

// SSH credentials
const username = ref('vyos');
const password = ref('');

// Ping state
const pingTarget = ref('');
const pingCount = ref(4);
const pingOutput = ref('');
const pingLoading = ref(false);
const pingError = ref(null);

// Traceroute state
const traceTarget = ref('');
const traceOutput = ref('');
const traceLoading = ref(false);
const traceError = ref(null);

async function runPing() {
    if (!pingTarget.value.trim() || !password.value) return;

    pingLoading.value = true;
    pingError.value = null;
    pingOutput.value = '';

    try {
        const { data } = await axios.post(route('tools.diagnostics.ping'), {
            target: pingTarget.value.trim(),
            count: pingCount.value,
            username: username.value,
            password: password.value,
        });
        pingOutput.value = data.output || 'No output received.';
    } catch (e) {
        pingError.value = e.response?.data?.error || e.message;
    } finally {
        pingLoading.value = false;
    }
}

async function runTraceroute() {
    if (!traceTarget.value.trim() || !password.value) return;

    traceLoading.value = true;
    traceError.value = null;
    traceOutput.value = '';

    try {
        const { data } = await axios.post(route('tools.diagnostics.traceroute'), {
            target: traceTarget.value.trim(),
            username: username.value,
            password: password.value,
        });
        traceOutput.value = data.output || 'No output received.';
    } catch (e) {
        traceError.value = e.response?.data?.error || e.message;
    } finally {
        traceLoading.value = false;
    }
}

function handlePingKeydown(e) {
    if (e.key === 'Enter') runPing();
}

function handleTraceKeydown(e) {
    if (e.key === 'Enter') runTraceroute();
}
</script>

<template>
    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Network Diagnostics</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                Run ping and traceroute from
                <span v-if="node" class="font-medium text-gray-700">{{ node.name }} ({{ node.host }})</span>
                <span v-else class="text-amber-600">no active node</span>
            </p>
        </div>

        <!-- SSH Credentials -->
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 mb-6">
            <div class="flex items-center gap-3">
                <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">SSH Credentials</span>
                <input
                    v-model="username"
                    type="text"
                    placeholder="Username"
                    class="w-32 px-3 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white"
                />
                <input
                    v-model="password"
                    type="password"
                    placeholder="Password"
                    class="w-40 px-3 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white"
                />
                <span v-if="!password" class="text-xs text-amber-600">Required for diagnostics</span>
                <span v-else class="text-xs text-green-600">Ready</span>
            </div>
        </div>

        <!-- Tab Buttons -->
        <div class="flex gap-1 mb-6">
            <button
                @click="activeTab = 'ping'"
                :class="[
                    'px-4 py-2 text-sm font-medium rounded-lg transition-colors',
                    activeTab === 'ping'
                        ? 'bg-primary-100 text-primary-700'
                        : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50'
                ]"
            >
                Ping
            </button>
            <button
                @click="activeTab = 'traceroute'"
                :class="[
                    'px-4 py-2 text-sm font-medium rounded-lg transition-colors',
                    activeTab === 'traceroute'
                        ? 'bg-primary-100 text-primary-700'
                        : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50'
                ]"
            >
                Traceroute
            </button>
        </div>

        <!-- Ping Tab -->
        <div v-if="activeTab === 'ping'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
            <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Ping</h2>
            <p class="text-xs text-gray-500 mb-4">Send ICMP echo requests from the VyOS router to a target host or IP address.</p>

            <div class="flex flex-wrap gap-3 mb-4">
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Target Host / IP</label>
                    <input
                        v-model="pingTarget"
                        type="text"
                        placeholder="e.g. 8.8.8.8 or google.com"
                        @keydown="handlePingKeydown"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 font-mono"
                    />
                </div>
                <div class="w-24">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Count</label>
                    <input
                        v-model.number="pingCount"
                        type="number"
                        min="1"
                        max="20"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500"
                    />
                </div>
                <div class="flex items-end">
                    <button
                        @click="runPing"
                        :disabled="pingLoading || !pingTarget.trim() || !password || !node"
                        class="px-5 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors inline-flex items-center gap-2"
                    >
                        <svg v-if="pingLoading" class="animate-spin h-4 w-4" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                        {{ pingLoading ? 'Running...' : 'Run Ping' }}
                    </button>
                </div>
            </div>

            <div v-if="pingError" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                {{ pingError }}
            </div>

            <div v-if="pingOutput || pingLoading" class="rounded-lg overflow-hidden">
                <div class="bg-gray-800 px-4 py-2 flex items-center justify-between">
                    <span class="text-xs text-gray-400 font-mono">Output</span>
                    <span v-if="pingLoading" class="text-xs text-amber-400 animate-pulse">Running...</span>
                </div>
                <pre class="bg-gray-900 text-green-400 text-sm font-mono p-4 overflow-x-auto whitespace-pre-wrap max-h-[500px] overflow-y-auto">{{ pingOutput }}</pre>
            </div>
        </div>

        <!-- Traceroute Tab -->
        <div v-if="activeTab === 'traceroute'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5">
            <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Traceroute</h2>
            <p class="text-xs text-gray-500 mb-4">Trace the network path from the VyOS router to a target host or IP address.</p>

            <div class="flex flex-wrap gap-3 mb-4">
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-xs font-medium text-gray-700 mb-1">Target Host / IP</label>
                    <input
                        v-model="traceTarget"
                        type="text"
                        placeholder="e.g. 8.8.8.8 or google.com"
                        @keydown="handleTraceKeydown"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500 font-mono"
                    />
                </div>
                <div class="flex items-end">
                    <button
                        @click="runTraceroute"
                        :disabled="traceLoading || !traceTarget.trim() || !password || !node"
                        class="px-5 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors inline-flex items-center gap-2"
                    >
                        <svg v-if="traceLoading" class="animate-spin h-4 w-4" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                        {{ traceLoading ? 'Running...' : 'Run Traceroute' }}
                    </button>
                </div>
            </div>

            <div v-if="traceError" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                {{ traceError }}
            </div>

            <div v-if="traceOutput || traceLoading" class="rounded-lg overflow-hidden">
                <div class="bg-gray-800 px-4 py-2 flex items-center justify-between">
                    <span class="text-xs text-gray-400 font-mono">Output</span>
                    <span v-if="traceLoading" class="text-xs text-amber-400 animate-pulse">Running... (this may take a while)</span>
                </div>
                <pre class="bg-gray-900 text-green-400 text-sm font-mono p-4 overflow-x-auto whitespace-pre-wrap max-h-[500px] overflow-y-auto">{{ traceOutput }}</pre>
            </div>
        </div>
    </div>
</template>
