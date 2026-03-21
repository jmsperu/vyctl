<script setup>
import { ref, onMounted, onUnmounted, nextTick, watch } from 'vue';
import axios from 'axios';
import AppLayout from '../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    wsPort: { type: Number, default: 8090 },
});

const username = ref('vyos');
const password = ref('');
const connected = ref(false);
const connecting = ref(false);
const fullscreen = ref(false);
const terminalEl = ref(null);
const passwordInput = ref(null);
const connectionError = ref('');

let term = null;
let fitAddon = null;
let ws = null;

async function connectSSH() {
    if (!username.value || !password.value) return;
    connecting.value = true;
    connectionError.value = '';

    try {
        // Get auth token from Laravel (credentials are embedded in the JWT)
        const { data } = await axios.post(route('terminal.token'), {
            username: username.value,
            password: password.value,
        });

        if (!data.token) {
            connectionError.value = 'Failed to get connection token.';
            connecting.value = false;
            return;
        }

        connected.value = true;
        await nextTick();

        try {
            await initTerminal();
        } catch (initErr) {
            connectionError.value = 'Terminal init failed: ' + initErr.message;
            connected.value = false;
            connecting.value = false;
            return;
        }

        // Open WebSocket to the terminal server
        const wsProto = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
        const wsUrl = `${wsProto}//${window.location.host}/ws`;
        ws = new WebSocket(wsUrl);
        ws.binaryType = 'arraybuffer';

        ws.onopen = () => {
            // Send only the JWT token and display parameters (credentials are in the JWT)
            ws.send(JSON.stringify({
                token: data.token,
                cols: term.cols,
                rows: term.rows,
            }));
            connecting.value = false;
        };

        ws.onmessage = (event) => {
            if (typeof event.data === 'string') {
                // Could be an error JSON
                try {
                    const msg = JSON.parse(event.data);
                    if (msg.error) {
                        // Store error so it persists after terminal hides
                        connectionError.value = msg.error;
                        if (term) {
                            term.writeln(`\r\n\x1b[31m${msg.error}\x1b[0m`);
                        }
                        return;
                    }
                } catch (e) {
                    // Not JSON, just text data
                }
                term.write(event.data);
            } else {
                // Binary data from SSH
                term.write(new Uint8Array(event.data));
            }
        };

        ws.onclose = (event) => {
            if (connected.value && !connectionError.value) {
                // Only show generic close if no specific error was set
                if (event.code === 4005) {
                    connectionError.value = 'SSH connection failed. Check your credentials.';
                } else if (event.code !== 1000) {
                    connectionError.value = `Connection closed (code ${event.code})`;
                }
            }
            connected.value = false;
            connecting.value = false;
        };

        ws.onerror = () => {
            connectionError.value = 'WebSocket connection failed. Is the terminal server running?';
            connected.value = false;
            connecting.value = false;
        };

    } catch (e) {
        const msg = e.response?.data?.error || e.response?.data?.message || e.message;
        connectionError.value = 'Connection failed: ' + msg;
        console.error('Terminal connection error:', e);
        connected.value = false;
        connecting.value = false;
    }
}

function disconnect() {
    if (ws) {
        ws.close();
        ws = null;
    }
    connected.value = false;
    connectionError.value = '';
    if (term) {
        term.dispose();
        term = null;
    }
}

async function initTerminal() {
    const { Terminal } = await import('@xterm/xterm');
    const { FitAddon } = await import('@xterm/addon-fit');
    const { WebLinksAddon } = await import('@xterm/addon-web-links');

    await import('@xterm/xterm/css/xterm.css');

    term = new Terminal({
        theme: {
            background: '#1a1b26',
            foreground: '#a9b1d6',
            cursor: '#c0caf5',
            cursorAccent: '#1a1b26',
            selectionBackground: '#33467c',
            black: '#15161e',
            red: '#f7768e',
            green: '#9ece6a',
            yellow: '#e0af68',
            blue: '#7aa2f7',
            magenta: '#bb9af7',
            cyan: '#7dcfff',
            white: '#a9b1d6',
            brightBlack: '#414868',
            brightRed: '#f7768e',
            brightGreen: '#9ece6a',
            brightYellow: '#e0af68',
            brightBlue: '#7aa2f7',
            brightMagenta: '#bb9af7',
            brightCyan: '#7dcfff',
            brightWhite: '#c0caf5',
        },
        fontFamily: '"JetBrains Mono", "Fira Code", "Cascadia Code", Menlo, Monaco, "Courier New", monospace',
        fontSize: 14,
        lineHeight: 1.2,
        cursorBlink: true,
        cursorStyle: 'block',
        scrollback: 5000,
        allowProposedApi: true,
    });

    fitAddon = new FitAddon();
    term.loadAddon(fitAddon);
    term.loadAddon(new WebLinksAddon());

    term.open(terminalEl.value);

    setTimeout(() => {
        fitAddon.fit();
        term.focus();
    }, 100);

    // Keystrokes → WebSocket
    term.onData((data) => {
        if (ws && ws.readyState === WebSocket.OPEN) {
            ws.send(data);
        }
    });

    // Handle clipboard
    term.attachCustomKeyEventHandler((e) => {
        // Cmd/Ctrl+C with selection → copy
        if ((e.ctrlKey || e.metaKey) && e.key === 'c' && term.hasSelection()) {
            navigator.clipboard.writeText(term.getSelection());
            return false;
        }
        // Cmd/Ctrl+V → paste
        if ((e.ctrlKey || e.metaKey) && e.key === 'v') {
            navigator.clipboard.readText().then(text => {
                if (text && ws && ws.readyState === WebSocket.OPEN) {
                    ws.send(text);
                }
            });
            return false;
        }
        return true;
    });

    // Resize → WebSocket
    term.onResize(({ cols, rows }) => {
        if (ws && ws.readyState === WebSocket.OPEN) {
            ws.send(JSON.stringify({ type: 'resize', cols, rows }));
        }
    });

    // Window resize → fit terminal
    window.addEventListener('resize', handleResize);
}

function handleResize() {
    if (fitAddon) {
        fitAddon.fit();
    }
}

function toggleFullscreen() {
    fullscreen.value = !fullscreen.value;
    nextTick(() => {
        if (fitAddon) {
            fitAddon.fit();
        }
    });
}

function handlePasswordKeydown(e) {
    if (e.key === 'Enter') {
        connectSSH();
    }
}

onMounted(() => {
    if (passwordInput.value) {
        passwordInput.value.focus();
    }
});

onUnmounted(() => {
    window.removeEventListener('resize', handleResize);
    if (ws) {
        ws.close();
        ws = null;
    }
    if (term) {
        term.dispose();
    }
});

watch(fullscreen, () => {
    nextTick(() => {
        if (fitAddon) {
            setTimeout(() => fitAddon.fit(), 100);
        }
    });
});
</script>

<template>
    <div :class="fullscreen ? 'fixed inset-0 z-50 bg-[#1a1b26]' : ''">
        <!-- Connection Bar -->
        <div
            class="flex items-center gap-4 px-4 py-3 border-b"
            :class="fullscreen ? 'bg-[#1a1b26] border-[#33467c]' : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700'"
        >
            <!-- Status Indicator -->
            <div class="flex items-center gap-2">
                <span
                    class="w-2.5 h-2.5 rounded-full"
                    :class="connected ? 'bg-green-400' : 'bg-gray-400'"
                ></span>
                <span
                    class="text-sm font-medium"
                    :class="fullscreen ? 'text-gray-300' : 'text-gray-700 dark:text-gray-300'"
                >
                    {{ node?.host || 'No node' }}
                </span>
            </div>

            <template v-if="!connected">
                <!-- Login Form -->
                <div class="flex items-center gap-3 flex-1">
                    <input
                        v-model="username"
                        type="text"
                        placeholder="Username"
                        class="w-32 px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white"
                    />
                    <input
                        ref="passwordInput"
                        v-model="password"
                        type="password"
                        placeholder="Password"
                        class="w-40 px-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white"
                        @keydown="handlePasswordKeydown"
                    />
                    <button
                        @click="connectSSH"
                        :disabled="connecting || !username || !password"
                        class="px-4 py-1.5 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                    >
                        <svg v-if="connecting" class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                        {{ connecting ? 'Connecting...' : 'Connect' }}
                    </button>
                    <span v-if="connectionError" class="text-sm text-red-500">{{ connectionError }}</span>
                </div>
            </template>

            <template v-else>
                <!-- Connected Controls -->
                <div class="flex items-center gap-3 flex-1">
                    <span class="text-sm text-green-600 font-medium">
                        Connected as {{ username }}
                    </span>
                    <div class="flex-1"></div>
                    <button
                        @click="toggleFullscreen"
                        class="p-1.5 rounded-lg hover:bg-gray-100"
                        :class="fullscreen ? 'text-gray-300 hover:bg-white/10' : 'text-gray-500'"
                        :title="fullscreen ? 'Exit Fullscreen' : 'Fullscreen'"
                    >
                        <svg v-if="!fullscreen" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                        </svg>
                        <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9V4.5M9 9H4.5M9 9L3.75 3.75M9 15v4.5M9 15H4.5M9 15l-5.25 5.25M15 9h4.5M15 9V4.5M15 9l5.25-5.25M15 15h4.5M15 15v4.5m0-4.5l5.25 5.25" />
                        </svg>
                    </button>
                    <button
                        @click="disconnect"
                        class="px-3 py-1.5 text-sm font-medium text-red-700 bg-red-100 rounded-lg hover:bg-red-200"
                    >
                        Disconnect
                    </button>
                </div>
            </template>
        </div>

        <!-- Terminal Area -->
        <div
            v-if="connected"
            :class="fullscreen ? 'h-[calc(100%-52px)]' : 'h-[calc(100vh-180px)]'"
            class="bg-[#1a1b26] p-1"
        >
            <div ref="terminalEl" class="h-full w-full"></div>
        </div>

        <!-- Placeholder when not connected -->
        <div
            v-else
            class="flex flex-col items-center justify-center bg-gray-50 dark:bg-gray-900 text-gray-400"
            style="height: calc(100vh - 180px)"
        >
            <svg class="w-16 h-16 mb-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0021 18V6a2.25 2.25 0 00-2.25-2.25H5.25A2.25 2.25 0 003 6v12a2.25 2.25 0 002.25 2.25z" />
            </svg>
            <p class="text-lg font-medium text-gray-500">SSH Terminal</p>
            <p class="text-sm mt-1">Enter your VyOS credentials and click Connect</p>
        </div>
    </div>
</template>
