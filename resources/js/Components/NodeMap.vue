<script setup>
import { ref, onMounted, onUnmounted, watch, nextTick } from 'vue';
import L from 'leaflet';

const props = defineProps({
    nodes: { type: Array, default: () => [] },
    links: { type: Array, default: () => [] },
});

const emit = defineEmits(['node-click']);

const mapContainer = ref(null);
let map = null;
let markersLayer = null;
let linesLayer = null;

function statusColor(node) {
    if (!node.online) return '#ef4444';
    if (node.degraded) return '#f59e0b';
    return '#22c55e';
}

function statusPulse(node) {
    if (!node.online) return 'red';
    if (node.degraded) return 'orange';
    return 'green';
}

function createNodeIcon(node) {
    const color = statusColor(node);
    const svg = `
        <svg width="36" height="44" viewBox="0 0 36 44" xmlns="http://www.w3.org/2000/svg">
            <path d="M18 0C8.06 0 0 8.06 0 18c0 13.5 18 26 18 26s18-12.5 18-26C36 8.06 27.94 0 18 0z" fill="${color}" stroke="white" stroke-width="2"/>
            <circle cx="18" cy="16" r="7" fill="white" opacity="0.9"/>
            <circle cx="18" cy="16" r="4" fill="${color}"/>
        </svg>`;
    return L.divIcon({
        html: `<div style="position:relative">${svg}<div style="position:absolute;top:46px;left:50%;transform:translateX(-50%);white-space:nowrap;font-size:11px;font-weight:600;color:#1f2937;background:rgba(255,255,255,0.9);padding:1px 6px;border-radius:4px;border:1px solid #e5e7eb;text-align:center">${node.name}</div></div>`,
        className: 'node-map-marker',
        iconSize: [36, 44],
        iconAnchor: [18, 44],
        popupAnchor: [0, -44],
    });
}

function linkColor(link) {
    if (link.status === 'down') return '#ef4444';
    if (link.status === 'degraded') return '#f59e0b';
    return '#22c55e';
}

function buildMap() {
    if (!mapContainer.value) return;
    if (map) {
        map.remove();
        map = null;
    }

    map = L.map(mapContainer.value, {
        zoomControl: true,
        attributionControl: true,
    }).setView([-1.286, 36.817], 6); // Default: Kenya

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);

    markersLayer = L.layerGroup().addTo(map);
    linesLayer = L.layerGroup().addTo(map);

    updateMarkers();
}

function updateMarkers() {
    if (!map || !markersLayer || !linesLayer) return;

    markersLayer.clearLayers();
    linesLayer.clearLayers();

    const nodesWithCoords = props.nodes.filter(n => n.lat && n.lng);
    if (!nodesWithCoords.length) return;

    // Draw links first (under markers)
    const nodeMap = {};
    nodesWithCoords.forEach(n => { nodeMap[n.id] = n; });

    props.links.forEach(link => {
        const from = nodeMap[link.from];
        const to = nodeMap[link.to];
        if (from && to) {
            const line = L.polyline(
                [[from.lat, from.lng], [to.lat, to.lng]],
                {
                    color: linkColor(link),
                    weight: 3,
                    opacity: 0.7,
                    dashArray: link.status === 'down' ? '8 4' : null,
                }
            );
            line.bindPopup(`
                <div style="font-size:12px">
                    <strong>${from.name}</strong> &harr; <strong>${to.name}</strong><br/>
                    Type: ${link.type || 'VPN'}<br/>
                    Status: <span style="color:${linkColor(link)};font-weight:600">${link.status || 'unknown'}</span>
                </div>
            `);
            linesLayer.addLayer(line);
        }
    });

    // Draw markers
    nodesWithCoords.forEach(node => {
        const marker = L.marker([node.lat, node.lng], {
            icon: createNodeIcon(node),
        });

        const contact = node.contact_name
            ? `<br/><span style="color:#6b7280">Contact:</span> ${node.contact_name}${node.contact_phone ? ' (' + node.contact_phone + ')' : ''}`
            : '';

        marker.bindPopup(`
            <div style="font-size:12px;min-width:180px">
                <strong style="font-size:14px">${node.name}</strong><br/>
                <span style="color:#6b7280">Host:</span> <code>${node.host}</code><br/>
                <span style="color:#6b7280">Location:</span> ${node.location || 'N/A'}<br/>
                <span style="color:#6b7280">Status:</span> <span style="color:${statusColor(node)};font-weight:600">${node.online ? (node.degraded ? 'Degraded' : 'Online') : 'Offline'}</span>
                ${node.version ? '<br/><span style="color:#6b7280">Version:</span> ' + node.version : ''}
                ${contact}
                ${node.notes ? '<br/><span style="color:#6b7280">Notes:</span> ' + node.notes : ''}
            </div>
        `);

        marker.on('click', () => emit('node-click', node));
        markersLayer.addLayer(marker);
    });

    // Fit bounds
    if (nodesWithCoords.length > 1) {
        const bounds = L.latLngBounds(nodesWithCoords.map(n => [n.lat, n.lng]));
        map.fitBounds(bounds, { padding: [50, 50], maxZoom: 12 });
    } else {
        map.setView([nodesWithCoords[0].lat, nodesWithCoords[0].lng], 10);
    }
}

watch(() => [props.nodes, props.links], () => {
    nextTick(updateMarkers);
}, { deep: true });

onMounted(() => {
    nextTick(buildMap);
});

onUnmounted(() => {
    if (map) {
        map.remove();
        map = null;
    }
});
</script>

<template>
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <div>
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Network Map</h2>
                <p class="text-xs text-gray-500 mt-0.5">Node locations and VPN links. Add lat/lng in Node settings to place on map.</p>
            </div>
        </div>
        <div ref="mapContainer" class="w-full" style="height: 400px; z-index: 1;"></div>
    </div>
</template>

<style>
@import 'leaflet/dist/leaflet.css';

.node-map-marker {
    background: transparent !important;
    border: none !important;
}
</style>
