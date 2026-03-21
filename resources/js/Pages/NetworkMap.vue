<script setup>
import { ref, onMounted, onUnmounted, nextTick, shallowRef } from 'vue';
import AppLayout from '../Layouts/AppLayout.vue';
import MacVendor from '../Components/MacVendor.vue';
import IpInfo from '../Components/IpInfo.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
});

const networkContainer = ref(null);
const loading = ref(false);
const errors = ref([]);
const selectedNode = ref(null);
const physicsEnabled = ref(true);
const nodeCount = ref(0);
const edgeCount = ref(0);
const showArp = ref(true);

// Use shallowRef for vis-network instances (non-reactive internals)
let network = null;
let nodesDataset = null;
let edgesDataset = null;
let Network = null;
let DataSet = null;

const groupOptions = {
    router: {
        shape: 'hexagon',
        color: { background: '#3b82f6', border: '#2563eb', highlight: { background: '#60a5fa', border: '#2563eb' } },
        font: { color: '#ffffff', size: 14, bold: { color: '#ffffff' } },
        size: 40,
    },
    interface: {
        shape: 'dot',
        color: { background: '#22c55e', border: '#16a34a', highlight: { background: '#4ade80', border: '#16a34a' } },
        font: { color: '#1f2937', size: 11, multi: true },
        size: 18,
    },
    network: {
        shape: 'square',
        color: { background: '#d1d5db', border: '#9ca3af', highlight: { background: '#e5e7eb', border: '#6b7280' } },
        font: { color: '#374151', size: 11, multi: true },
        size: 16,
    },
    neighbor: {
        shape: 'box',
        color: { background: '#f97316', border: '#ea580c', highlight: { background: '#fb923c', border: '#ea580c' } },
        font: { color: '#ffffff', size: 12, multi: true },
        size: 25,
    },
    'neighbor-router': {
        shape: 'hexagon',
        color: { background: '#0ea5e9', border: '#0284c7', highlight: { background: '#38bdf8', border: '#0284c7' } },
        font: { color: '#ffffff', size: 12, multi: true },
        size: 30,
    },
    'neighbor-switch': {
        shape: 'box',
        color: { background: '#14b8a6', border: '#0d9488', highlight: { background: '#2dd4bf', border: '#0d9488' } },
        font: { color: '#ffffff', size: 12, multi: true },
        size: 25,
    },
    'bgp-peer': {
        shape: 'diamond',
        color: { background: '#a855f7', border: '#9333ea', highlight: { background: '#c084fc', border: '#9333ea' } },
        font: { color: '#ffffff', size: 12, multi: true },
        size: 25,
    },
    nexthop: {
        shape: 'triangle',
        color: { background: '#64748b', border: '#475569', highlight: { background: '#94a3b8', border: '#475569' } },
        font: { color: '#1f2937', size: 11, multi: true },
        size: 20,
    },
    'arp-host': {
        shape: 'dot',
        color: { background: '#cbd5e1', border: '#94a3b8', highlight: { background: '#e2e8f0', border: '#64748b' } },
        font: { color: '#475569', size: 9 },
        size: 8,
    },
    'arp-group': {
        shape: 'ellipse',
        color: { background: '#e2e8f0', border: '#94a3b8', highlight: { background: '#f1f5f9', border: '#64748b' } },
        font: { color: '#475569', size: 11, multi: true },
        size: 20,
    },
};

const networkOptions = {
    groups: groupOptions,
    autoResize: true,
    physics: {
        enabled: true,
        solver: 'barnesHut',
        barnesHut: {
            gravitationalConstant: -2000,
            centralGravity: 0.8,
            springLength: 100,
            springConstant: 0.1,
            damping: 0.6,
            avoidOverlap: 0.2,
        },
        stabilization: {
            enabled: true,
            iterations: 300,
            updateInterval: 10,
            fit: true,
        },
        maxVelocity: 15,
        minVelocity: 0.75,
    },
    interaction: {
        hover: true,
        tooltipDelay: 9999999,
        navigationButtons: false,
        keyboard: true,
        zoomView: true,
    },
    edges: {
        smooth: {
            type: 'continuous',
        },
        font: {
            size: 9,
            color: '#6b7280',
            strokeWidth: 3,
            strokeColor: '#ffffff',
            align: 'top',
        },
    },
};

async function loadVisNetwork() {
    if (Network && DataSet) return;
    const [visNetwork, visData] = await Promise.all([
        import('vis-network/peer/esm/vis-network'),
        import('vis-data/peer/esm/vis-data'),
    ]);
    Network = visNetwork.Network;
    DataSet = visData.DataSet;
}

function initNetwork() {
    if (!networkContainer.value || !Network || !DataSet) return;

    nodesDataset = new DataSet([]);
    edgesDataset = new DataSet([]);

    network = new Network(
        networkContainer.value,
        { nodes: nodesDataset, edges: edgesDataset },
        networkOptions
    );

    network.on('click', (params) => {
        if (params.nodes.length > 0) {
            const nodeId = params.nodes[0];
            const nodeData = nodesDataset.get(nodeId);
            selectedNode.value = nodeData;
        } else {
            selectedNode.value = null;
        }
    });

    // Stop physics after stabilization to prevent infinite growth
    network.on('stabilizationIterationsDone', () => {
        network.setOptions({ physics: { enabled: false } });
        physicsEnabled.value = false;
        network.fit({ animation: { duration: 500, easingFunction: 'easeInOutQuad' } });
    });
}

async function fetchData() {
    loading.value = true;
    errors.value = [];

    try {
        const response = await fetch(route('network-map.data'), {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const data = await response.json();

        if (data.error) {
            errors.value = [data.error];
            return;
        }

        if (data.errors?.length) {
            errors.value = data.errors;
        }

        let filteredNodes = data.nodes || [];
        let filteredEdges = data.edges || [];

        // Filter ARP nodes/edges if toggled off
        if (!showArp.value) {
            const arpNodeIds = new Set(
                filteredNodes
                    .filter(n => n.group === 'arp-host' || n.group === 'arp-group')
                    .map(n => n.id)
            );
            filteredNodes = filteredNodes.filter(n => !arpNodeIds.has(n.id));
            filteredEdges = filteredEdges.filter(e => !arpNodeIds.has(e.from) && !arpNodeIds.has(e.to));
        }

        // Move title to _info so vis-network doesn't render DOM tooltips
        filteredNodes.forEach(n => {
            if (n.title) {
                n._info = n.title;
                delete n.title;
            }
        });

        // Assign initial positions in a circle so nodes start on-screen
        const count = filteredNodes.length;
        const radius = Math.max(150, count * 20);
        filteredNodes.forEach((n, i) => {
            const angle = (2 * Math.PI * i) / count;
            n.x = Math.cos(angle) * radius;
            n.y = Math.sin(angle) * radius;
        });

        nodesDataset.clear();
        edgesDataset.clear();

        nodesDataset.add(filteredNodes);
        edgesDataset.add(filteredEdges);

        nodeCount.value = filteredNodes.length;
        edgeCount.value = filteredEdges.length;

        // Re-enable physics for new data, it will auto-stop after stabilization
        if (network) {
            network.setOptions({ physics: { enabled: true } });
            physicsEnabled.value = true;
            // Immediately fit so nodes are visible during stabilization
            network.fit();
        }
    } catch (e) {
        errors.value = [e.message];
    } finally {
        loading.value = false;
    }
}

function togglePhysics() {
    physicsEnabled.value = !physicsEnabled.value;
    if (network) {
        network.setOptions({ physics: { enabled: physicsEnabled.value } });
    }
}

function toggleArp() {
    showArp.value = !showArp.value;
    fetchData();
}

function fitView() {
    if (network) {
        network.fit({ animation: { duration: 500, easingFunction: 'easeInOutQuad' } });
    }
}

function exportPng() {
    if (!networkContainer.value) return;
    const canvas = networkContainer.value.querySelector('canvas');
    if (!canvas) return;
    const link = document.createElement('a');
    link.download = `network-map-${props.node?.name || 'topology'}.png`;
    link.href = canvas.toDataURL('image/png');
    link.click();
}

onMounted(async () => {
    await loadVisNetwork();
    await nextTick();
    initNetwork();
    fetchData();
});

onUnmounted(() => {
    if (network) {
        network.destroy();
        network = null;
    }
});
</script>

<template>
    <div class="h-full flex flex-col -m-6 -mb-6">
        <!-- Header -->
        <div class="flex items-center justify-between px-6 py-3 bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
            <div>
                <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100">Network Topology Map</h1>
                <p class="text-xs text-gray-500 mt-0.5">
                    {{ node?.name }} - Auto-generated from VyOS data
                    <span v-if="nodeCount" class="ml-2 text-gray-400">{{ nodeCount }} nodes, {{ edgeCount }} edges</span>
                </p>
            </div>
            <div class="flex items-center gap-2">
                <button
                    @click="toggleArp"
                    :class="showArp
                        ? 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                        : 'bg-gray-100 text-gray-400 hover:bg-gray-200'"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg transition-colors"
                >
                    ARP {{ showArp ? 'ON' : 'OFF' }}
                </button>
                <button
                    @click="togglePhysics"
                    :class="physicsEnabled
                        ? 'bg-green-100 text-green-700 hover:bg-green-200'
                        : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg transition-colors"
                >
                    Physics {{ physicsEnabled ? 'ON' : 'OFF' }}
                </button>
                <button
                    @click="fitView"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                >
                    Fit View
                </button>
                <button
                    @click="exportPng"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition-colors"
                >
                    Export PNG
                </button>
                <button
                    @click="fetchData"
                    :disabled="loading"
                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50 transition-colors"
                >
                    {{ loading ? 'Loading...' : 'Refresh' }}
                </button>
            </div>
        </div>

        <!-- Errors -->
        <div v-if="errors.length" class="px-6 py-2 bg-yellow-50 border-b border-yellow-200">
            <div class="flex items-start gap-2">
                <span class="text-yellow-600 text-xs font-medium">Warnings:</span>
                <div class="text-xs text-yellow-700">
                    <div v-for="(err, i) in errors" :key="i">{{ err }}</div>
                </div>
            </div>
        </div>

        <!-- Main content -->
        <div class="flex-1 flex relative">
            <!-- Network canvas -->
            <div ref="networkContainer" class="flex-1 bg-gray-50 overflow-hidden"></div>

            <!-- Legend -->
            <div class="absolute bottom-4 left-4 bg-white/95 backdrop-blur rounded-xl border border-gray-200 dark:border-gray-700 p-3 shadow-sm">
                <div class="text-xs font-semibold text-gray-700 mb-2">Legend</div>
                <div class="space-y-1.5">
                    <div class="flex items-center gap-2">
                        <div class="w-4 h-4 bg-blue-500 rounded" style="clip-path: polygon(50% 0%, 100% 25%, 100% 75%, 50% 100%, 0% 75%, 0% 25%)"></div>
                        <span class="text-xs text-gray-600">This Router</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-3 h-3 bg-green-500 rounded-full"></div>
                        <span class="text-xs text-gray-600">Interface</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-3 h-3 bg-gray-300 rounded-sm"></div>
                        <span class="text-xs text-gray-600">Network/Subnet</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-4 h-4 bg-sky-500 rounded" style="clip-path: polygon(50% 0%, 100% 25%, 100% 75%, 50% 100%, 0% 75%, 0% 25%)"></div>
                        <span class="text-xs text-gray-600">LLDP Router</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-4 h-3 bg-teal-500 rounded-sm"></div>
                        <span class="text-xs text-gray-600">LLDP Switch</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-4 h-3 bg-orange-500 rounded-sm"></div>
                        <span class="text-xs text-gray-600">LLDP Neighbor</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-3 h-3 bg-purple-500 rotate-45"></div>
                        <span class="text-xs text-gray-600">BGP Peer</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-0 h-0 border-l-[6px] border-r-[6px] border-b-[10px] border-transparent border-b-slate-500"></div>
                        <span class="text-xs text-gray-600">Static Next-Hop</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-2.5 h-2.5 bg-slate-300 rounded-full"></div>
                        <span class="text-xs text-gray-600">ARP Host</span>
                    </div>
                </div>
            </div>

            <!-- Detail panel -->
            <div
                v-if="selectedNode"
                class="absolute top-4 right-4 w-72 bg-white/95 backdrop-blur rounded-xl border border-gray-200 dark:border-gray-700 shadow-lg"
            >
                <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">Node Details</h3>
                    <button @click="selectedNode = null" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="p-4 space-y-2">
                    <div>
                        <span class="text-xs font-medium text-gray-500">Type</span>
                        <p class="text-sm text-gray-900 capitalize">{{ selectedNode.group?.replace(/-/g, ' ') }}</p>
                    </div>
                    <div>
                        <span class="text-xs font-medium text-gray-500">Label</span>
                        <p class="text-sm text-gray-900 font-mono whitespace-pre-line">{{ selectedNode.label }}</p>
                    </div>
                    <div v-if="selectedNode._info">
                        <span class="text-xs font-medium text-gray-500">Info</span>
                        <p class="text-xs text-gray-700 font-mono whitespace-pre-line mt-1 bg-gray-50 rounded p-2">{{ selectedNode._info }}</p>
                    </div>
                    <div v-if="selectedNode.state">
                        <span class="text-xs font-medium text-gray-500">State</span>
                        <span
                            class="ml-2 inline-block px-2 py-0.5 text-xs rounded-full font-medium"
                            :class="selectedNode.state === 'u/u' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
                        >
                            {{ selectedNode.state }}
                        </span>
                    </div>
                    <div v-if="selectedNode.established !== undefined">
                        <span class="text-xs font-medium text-gray-500">BGP State</span>
                        <span
                            class="ml-2 inline-block px-2 py-0.5 text-xs rounded-full font-medium"
                            :class="selectedNode.established ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
                        >
                            {{ selectedNode.established ? 'Established' : 'Down' }}
                        </span>
                    </div>
                    <div v-if="selectedNode.mac">
                        <span class="text-xs font-medium text-gray-500">MAC Address</span>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="text-sm font-mono text-gray-700">{{ selectedNode.mac }}</span>
                            <MacVendor :mac="selectedNode.mac" />
                        </div>
                    </div>
                    <div v-if="selectedNode.ip">
                        <span class="text-xs font-medium text-gray-500">IP Address</span>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="text-sm font-mono text-gray-700">{{ selectedNode.ip }}</span>
                            <IpInfo :ip="selectedNode.ip?.split('/')[0]?.split(',')[0]?.trim()" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Loading overlay -->
            <div v-if="loading" class="absolute inset-0 bg-white/60 flex items-center justify-center">
                <div class="text-sm text-gray-500 flex items-center gap-2">
                    <svg class="animate-spin h-5 w-5 text-primary-500" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    Building topology...
                </div>
            </div>
        </div>
    </div>
</template>
