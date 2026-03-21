<script setup>
import { ref, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import axios from 'axios';

defineOptions({ layout: AppLayout });

const page = usePage();
const dashboardUrl = page.props.dashboardUrl;

// Form state
const nodeName = ref('');
const apiPort = ref(443);
const listenAddress = ref('0.0.0.0');
const apiKey = ref('');

// Output state
const generatedScript = ref('');
const generatedOneLiner = ref('');
const generatedApiKey = ref('');
const generatedToken = ref('');
const generating = ref(false);

// Token state
const regToken = ref('');
const regTokenExpiry = ref('');
const generatingToken = ref(false);

// Copy feedback
const copied = ref({});

function generateApiKey() {
    const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    let result = '';
    for (let i = 0; i < 48; i++) {
        result += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    apiKey.value = result;
}

async function generateScript() {
    generating.value = true;
    try {
        const { data } = await axios.post(route('setup.generate'), {
            api_port: apiPort.value,
            api_key: apiKey.value || null,
            listen_address: listenAddress.value,
            node_name: nodeName.value || null,
            callback_url: dashboardUrl,
        });
        generatedScript.value = data.script;
        generatedOneLiner.value = data.one_liner;
        generatedApiKey.value = data.api_key;
        generatedToken.value = data.token;

        // Update API key field if it was auto-generated
        if (!apiKey.value) {
            apiKey.value = data.api_key;
        }
    } catch (e) {
        console.error('Failed to generate script', e);
    } finally {
        generating.value = false;
    }
}

async function generateNewToken() {
    generatingToken.value = true;
    try {
        const { data } = await axios.get(route('setup.token'));
        regToken.value = data.token;
        regTokenExpiry.value = data.expires_at;
    } catch (e) {
        console.error('Failed to generate token', e);
    } finally {
        generatingToken.value = false;
    }
}

function copyToClipboard(text, key) {
    navigator.clipboard.writeText(text).then(() => {
        copied.value[key] = true;
        setTimeout(() => { copied.value[key] = false; }, 2000);
    });
}

function getSshOneLiner() {
    return 'ssh vyos@ROUTER_IP "$(' + generatedOneLiner.value + ')"';
}

function getRegCurlCommand() {
    return "curl -sk -X POST '" + dashboardUrl + "/setup/register' -H 'Content-Type: application/json' -d '{\"host\":\"ROUTER_IP\",\"port\":443,\"api_key\":\"YOUR_KEY\",\"name\":\"my-router\",\"secret\":\"" + regToken.value + "\"}'";
}

function getConfigCommands() {
    const key = apiKey.value || 'YOUR_API_KEY';
    const port = apiPort.value || 443;
    const addr = listenAddress.value || '0.0.0.0';
    return `configure
set service https api keys id vyos-ui key '${key}'
set service https api
set service https listen-address ${addr}
set service https port ${port}
set service https api cors allow-origin '*'
commit
save`;
}

onMounted(() => {
    generateApiKey();
});
</script>

<template>
    <div class="max-w-4xl mx-auto space-y-8">
        <!-- Page Header -->
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Node Setup</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Generate a bootstrap script to configure VyOS HTTPS API and auto-register nodes with this dashboard.
            </p>
        </div>

        <!-- Section 1: Quick Setup Script -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-3">
                    <div class="flex items-center justify-center w-8 h-8 rounded-full bg-primary-100 dark:bg-primary-900/40 text-primary-600 dark:text-primary-400 font-bold text-sm">
                        1
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Quick Setup Script</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Generate a script to run on your VyOS router</p>
                    </div>
                </div>
            </div>
            <div class="px-6 py-5 space-y-5">
                <!-- Form -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Node Name</label>
                        <input
                            v-model="nodeName"
                            type="text"
                            placeholder="e.g. edge-router-01"
                            class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                        <p class="mt-1 text-xs text-gray-400">Optional label for this node</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">API Port</label>
                        <input
                            v-model.number="apiPort"
                            type="number"
                            min="1"
                            max="65535"
                            class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Listen Address</label>
                        <input
                            v-model="listenAddress"
                            type="text"
                            placeholder="0.0.0.0"
                            class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">API Key</label>
                        <div class="flex gap-2">
                            <input
                                v-model="apiKey"
                                type="text"
                                placeholder="Auto-generated"
                                class="flex-1 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm font-mono focus:ring-primary-500 focus:border-primary-500"
                            />
                            <button
                                @click="generateApiKey"
                                class="px-3 py-2 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 border border-gray-300 dark:border-gray-600 whitespace-nowrap"
                            >
                                Generate
                            </button>
                            <button
                                @click="copyToClipboard(apiKey, 'apikey')"
                                class="px-3 py-2 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700 whitespace-nowrap"
                                :class="copied['apikey'] ? 'text-green-600 dark:text-green-400' : 'text-gray-600 dark:text-gray-400'"
                            >
                                {{ copied['apikey'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Generate Button -->
                <div>
                    <button
                        @click="generateScript"
                        :disabled="generating"
                        class="px-5 py-2.5 text-sm font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                    >
                        <span v-if="generating">Generating...</span>
                        <span v-else>Generate Script</span>
                    </button>
                </div>

                <!-- Output -->
                <div v-if="generatedScript" class="space-y-4">
                    <!-- VyOS Script -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">VyOS Setup Script</span>
                            <button
                                @click="copyToClipboard(generatedScript, 'script')"
                                class="flex items-center gap-1 px-2.5 py-1 text-xs rounded-md border border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                :class="copied['script'] ? 'text-green-600 dark:text-green-400 border-green-300 dark:border-green-600' : 'text-gray-600 dark:text-gray-400'"
                            >
                                <svg v-if="!copied['script']" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                {{ copied['script'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                        <pre class="bg-gray-900 text-green-400 rounded-lg p-4 text-xs font-mono overflow-x-auto max-h-96 leading-relaxed">{{ generatedScript }}</pre>
                    </div>

                    <!-- One-liner -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">One-liner (curl + vbash)</span>
                            <button
                                @click="copyToClipboard(generatedOneLiner, 'oneliner')"
                                class="flex items-center gap-1 px-2.5 py-1 text-xs rounded-md border border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                :class="copied['oneliner'] ? 'text-green-600 dark:text-green-400 border-green-300 dark:border-green-600' : 'text-gray-600 dark:text-gray-400'"
                            >
                                <svg v-if="!copied['oneliner']" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                {{ copied['oneliner'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                        <pre class="bg-gray-900 text-green-400 rounded-lg p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ generatedOneLiner }}</pre>
                    </div>

                    <!-- SSH one-liner -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">SSH one-liner (run from your workstation)</span>
                            <button
                                @click="copyToClipboard(getSshOneLiner(), 'ssh')"
                                class="flex items-center gap-1 px-2.5 py-1 text-xs rounded-md border border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                :class="copied['ssh'] ? 'text-green-600 dark:text-green-400 border-green-300 dark:border-green-600' : 'text-gray-600 dark:text-gray-400'"
                            >
                                <svg v-if="!copied['ssh']" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                {{ copied['ssh'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                        <pre class="bg-gray-900 text-amber-400 rounded-lg p-4 text-xs font-mono overflow-x-auto leading-relaxed">ssh vyos@ROUTER_IP "$({{ generatedOneLiner }})"</pre>
                        <p class="mt-1 text-xs text-gray-400">Replace ROUTER_IP with your VyOS router's IP address</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 2: Manual Setup -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-3">
                    <div class="flex items-center justify-center w-8 h-8 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400 font-bold text-sm">
                        2
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Manual Setup</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Step-by-step instructions to configure the VyOS API manually</p>
                    </div>
                </div>
            </div>
            <div class="px-6 py-5 space-y-6">
                <!-- Step 1 -->
                <div class="flex gap-4">
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-primary-100 dark:bg-primary-900/40 text-primary-600 dark:text-primary-400 flex items-center justify-center text-xs font-bold">1</div>
                    <div class="flex-1">
                        <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">SSH into your VyOS router</h3>
                        <div class="relative">
                            <pre class="bg-gray-900 text-green-400 rounded-lg p-3 text-xs font-mono">ssh vyos@YOUR_ROUTER_IP</pre>
                            <button
                                @click="copyToClipboard('ssh vyos@YOUR_ROUTER_IP', 'step1')"
                                class="absolute top-2 right-2 px-2 py-1 text-[10px] rounded bg-gray-700 text-gray-300 hover:bg-gray-600 transition-colors"
                            >
                                {{ copied['step1'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Step 2 -->
                <div class="flex gap-4">
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-primary-100 dark:bg-primary-900/40 text-primary-600 dark:text-primary-400 flex items-center justify-center text-xs font-bold">2</div>
                    <div class="flex-1">
                        <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">Enter configure mode</h3>
                        <div class="relative">
                            <pre class="bg-gray-900 text-green-400 rounded-lg p-3 text-xs font-mono">configure</pre>
                            <button
                                @click="copyToClipboard('configure', 'step2')"
                                class="absolute top-2 right-2 px-2 py-1 text-[10px] rounded bg-gray-700 text-gray-300 hover:bg-gray-600 transition-colors"
                            >
                                {{ copied['step2'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Step 3 -->
                <div class="flex gap-4">
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-primary-100 dark:bg-primary-900/40 text-primary-600 dark:text-primary-400 flex items-center justify-center text-xs font-bold">3</div>
                    <div class="flex-1">
                        <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">Enable the HTTPS API</h3>
                        <div class="relative">
                            <pre class="bg-gray-900 text-green-400 rounded-lg p-3 text-xs font-mono leading-relaxed">{{ getConfigCommands() }}</pre>
                            <button
                                @click="copyToClipboard(getConfigCommands(), 'step3')"
                                class="absolute top-2 right-2 px-2 py-1 text-[10px] rounded bg-gray-700 text-gray-300 hover:bg-gray-600 transition-colors"
                            >
                                {{ copied['step3'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Step 4 -->
                <div class="flex gap-4">
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-primary-100 dark:bg-primary-900/40 text-primary-600 dark:text-primary-400 flex items-center justify-center text-xs font-bold">4</div>
                    <div class="flex-1">
                        <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">Commit and save</h3>
                        <div class="relative">
                            <pre class="bg-gray-900 text-green-400 rounded-lg p-3 text-xs font-mono leading-relaxed">commit
save</pre>
                            <button
                                @click="copyToClipboard('commit\nsave', 'step4')"
                                class="absolute top-2 right-2 px-2 py-1 text-[10px] rounded bg-gray-700 text-gray-300 hover:bg-gray-600 transition-colors"
                            >
                                {{ copied['step4'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Step 5 -->
                <div class="flex gap-4">
                    <div class="flex-shrink-0 w-6 h-6 rounded-full bg-primary-100 dark:bg-primary-900/40 text-primary-600 dark:text-primary-400 flex items-center justify-center text-xs font-bold">5</div>
                    <div class="flex-1">
                        <h3 class="text-sm font-medium text-gray-900 dark:text-white mb-2">Add the node to this dashboard</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            Go to
                            <a :href="route('nodes.create')" class="text-primary-600 dark:text-primary-400 hover:underline font-medium">Nodes &rarr; Add Node</a>
                            and enter the router's IP address, port, and the API key you configured above.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 3: Auto-Registration Token -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-3">
                    <div class="flex items-center justify-center w-8 h-8 rounded-full bg-green-100 dark:bg-green-900/40 text-green-600 dark:text-green-400 font-bold text-sm">
                        3
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Auto-Registration</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Generate a one-time token so the setup script can automatically register the node</p>
                    </div>
                </div>
            </div>
            <div class="px-6 py-5 space-y-4">
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    When you use the Quick Setup Script (Section 1), a registration token is automatically included. The script will configure the VyOS API and then call back to this dashboard to register the node automatically.
                </p>
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    You can also generate a standalone token if needed. Tokens are valid for 10 minutes and can only be used once.
                </p>

                <div class="flex items-center gap-3">
                    <button
                        @click="generateNewToken"
                        :disabled="generatingToken"
                        class="px-4 py-2 text-sm font-medium rounded-lg bg-green-600 text-white hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                    >
                        <span v-if="generatingToken">Generating...</span>
                        <span v-else>Generate New Token</span>
                    </button>
                </div>

                <div v-if="regToken" class="space-y-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Registration Token</span>
                            <button
                                @click="copyToClipboard(regToken, 'regtoken')"
                                class="flex items-center gap-1 px-2.5 py-1 text-xs rounded-md border border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                :class="copied['regtoken'] ? 'text-green-600 dark:text-green-400' : 'text-gray-600 dark:text-gray-400'"
                            >
                                {{ copied['regtoken'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                        <pre class="bg-gray-900 text-green-400 rounded-lg p-3 text-xs font-mono break-all whitespace-pre-wrap">{{ regToken }}</pre>
                    </div>
                    <div class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Expires at {{ new Date(regTokenExpiry).toLocaleString() }} (10 minutes)</span>
                    </div>

                    <!-- Registration URL -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Registration Endpoint</span>
                            <button
                                @click="copyToClipboard(getRegCurlCommand(), 'regcurl')"
                                class="flex items-center gap-1 px-2.5 py-1 text-xs rounded-md border border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                :class="copied['regcurl'] ? 'text-green-600 dark:text-green-400' : 'text-gray-600 dark:text-gray-400'"
                            >
                                {{ copied['regcurl'] ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                        <pre class="bg-gray-900 text-amber-400 rounded-lg p-3 text-xs font-mono overflow-x-auto leading-relaxed">curl -sk -X POST '{{ dashboardUrl }}/setup/register' \
  -H 'Content-Type: application/json' \
  -d '{"host":"ROUTER_IP","port":443,"api_key":"YOUR_KEY","name":"my-router","secret":"{{ regToken }}"}'</pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
