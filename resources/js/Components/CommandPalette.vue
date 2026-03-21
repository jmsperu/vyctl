<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';

const open = ref(false);
const query = ref('');
const selectedIndex = ref(0);
const inputRef = ref(null);

const searchItems = [
    // Overview
    { name: 'Global Config Search', route: 'search', section: 'Overview', keywords: 'search grep config configuration global all nodes find' },
    { name: 'NOC Overview', route: 'noc', section: 'Overview', keywords: 'noc multi-node health status grid all nodes monitoring' },
    { name: 'Wallboard', route: 'wallboard', section: 'Overview', keywords: 'wallboard noc tv fullscreen operations center big screen monitoring' },
    { name: 'Dashboard', route: 'dashboard', section: 'Overview', keywords: 'home overview stats cpu memory' },
    { name: 'Network Map', route: 'network-map', section: 'Overview', keywords: 'topology diagram graph' },
    { name: 'Weathermap', route: 'weathermap', section: 'Overview', keywords: 'weathermap network map bandwidth utilization topology links' },
    { name: 'Nodes', route: 'nodes.index', section: 'Overview', keywords: 'servers devices routers' },
    { name: 'Node Setup', route: 'setup', section: 'Overview', keywords: 'setup bootstrap add node script deploy provision api key configure' },
    { name: 'Bootstrap Script', route: 'setup', section: 'Overview', keywords: 'bootstrap setup deploy script vyos api enable' },
    { name: 'Add Node Script', route: 'setup', section: 'Overview', keywords: 'add new node script auto register provision' },
    { name: 'Deploy Script', route: 'setup', section: 'Overview', keywords: 'deploy script provision node setup bootstrap' },
    // Interfaces
    { name: 'Interfaces', route: 'interfaces.index', section: 'Interfaces', keywords: 'ethernet bond vlan bandwidth' },
    { name: 'Bridges', route: 'interfaces.bridges', section: 'Interfaces', keywords: 'bridge fdb switching layer2' },
    { name: 'Tunnels', route: 'interfaces.tunnels', section: 'Interfaces', keywords: 'gre ipip sit tunnel' },
    { name: 'VXLAN', route: 'interfaces.vxlan', section: 'Interfaces', keywords: 'vxlan overlay network' },
    { name: 'ARP Table', route: 'interfaces.arp', section: 'Interfaces', keywords: 'arp mac address neighbors' },
    { name: 'Traffic Graphs', route: 'interfaces.traffic', section: 'Interfaces', keywords: 'traffic bandwidth throughput graph chart rx tx' },
    // Firewall & NAT
    { name: 'Firewall', route: 'firewall.index', section: 'Firewall & NAT', keywords: 'rules chains filter ipv4 ipv6' },
    { name: 'Firewall Groups', route: 'firewall.groups', section: 'Firewall & NAT', keywords: 'address network port group' },
    { name: 'Source NAT', route: 'nat.source', section: 'Firewall & NAT', keywords: 'snat masquerade outbound' },
    { name: 'Destination NAT', route: 'nat.destination', section: 'Firewall & NAT', keywords: 'dnat port forward inbound' },
    { name: 'Connections', route: 'system.connections', section: 'Firewall & NAT', keywords: 'active sessions tracking' },
    { name: 'Conntrack', route: 'system.conntrack', section: 'Firewall & NAT', keywords: 'connection tracking settings' },
    { name: 'Firewall Log', route: 'firewall.live-log', section: 'Firewall & NAT', keywords: 'firewall log live drop accept reject packet' },
    { name: 'Live Log', route: 'firewall.live-log', section: 'Firewall & NAT', keywords: 'firewall real-time log viewer dropped packets' },
    // Routing & Policy
    { name: 'Route Table', route: 'routing.table', section: 'Routing', keywords: 'routes rib fib kernel' },
    { name: 'Static Routes', route: 'routing.static', section: 'Routing', keywords: 'gateway next-hop' },
    { name: 'BGP', route: 'routing.bgp', section: 'Routing', keywords: 'border gateway protocol asn neighbors' },
    { name: 'BGP Routes', route: 'routing.bgp.routes', section: 'Routing', keywords: 'bgp routing table prefixes advertised received as-path' },
    { name: 'BGP Routing Table', route: 'routing.bgp.routes', section: 'Routing', keywords: 'bgp rib routes prefixes next-hop' },
    { name: 'OSPF', route: 'routing.ospf', section: 'Routing', keywords: 'open shortest path first area' },
    { name: 'BFD', route: 'routing.bfd', section: 'Routing', keywords: 'bidirectional forwarding detection' },
    { name: 'Route Maps', route: 'policy.route-maps', section: 'Routing', keywords: 'policy match set' },
    { name: 'Prefix Lists', route: 'policy.prefix-lists', section: 'Routing', keywords: 'policy filter prefixes' },
    { name: 'AS-Path Lists', route: 'policy.as-path-lists', section: 'Routing', keywords: 'policy as path regex' },
    { name: 'PBR', route: 'policy.pbr', section: 'Routing', keywords: 'policy based routing' },
    // VPN
    { name: 'WireGuard', route: 'vpn.wireguard', section: 'VPN', keywords: 'wireguard tunnel peers keys' },
    { name: 'IPSec', route: 'vpn.ipsec', section: 'VPN', keywords: 'ipsec ike esp tunnel site-to-site' },
    { name: 'OpenVPN', route: 'vpn.openvpn', section: 'VPN', keywords: 'openvpn tun tap client server' },
    // Services
    { name: 'DHCP', route: 'services.dhcp', section: 'Services', keywords: 'dynamic host configuration pool lease' },
    { name: 'DHCP Leases', route: 'services.dhcp-leases', section: 'Services', keywords: 'dhcp leases active clients mac address pool' },
    { name: 'DNS', route: 'services.dns', section: 'Services', keywords: 'domain name forwarding resolver' },
    { name: 'Dynamic DNS', route: 'services.ddns', section: 'Services', keywords: 'ddns dyndns cloudflare' },
    { name: 'SSH', route: 'services.ssh', section: 'Services', keywords: 'secure shell access' },
    { name: 'SNMP', route: 'services.snmp', section: 'Services', keywords: 'monitoring community trap' },
    { name: 'LLDP', route: 'services.lldp', section: 'Services', keywords: 'link layer discovery neighbors' },
    { name: 'Flow Accounting', route: 'services.flow-accounting', section: 'Services', keywords: 'netflow sflow ipfix' },
    { name: 'QoS', route: 'services.qos', section: 'Services', keywords: 'quality service shaper limiter' },
    { name: 'Load Balancing', route: 'services.load-balancing', section: 'Services', keywords: 'wan failover balancing' },
    // System
    { name: 'System Settings', route: 'system.index', section: 'System', keywords: 'hostname ntp dns config' },
    { name: 'Users', route: 'system.users', section: 'System', keywords: 'user accounts radius authentication' },
    { name: 'Logs', route: 'system.logs', section: 'System', keywords: 'log viewer syslog messages' },
    { name: 'Syslog', route: 'system.syslog', section: 'System', keywords: 'remote syslog server' },
    { name: 'Syslog Aggregator', route: 'system.syslog-aggregator', section: 'System', keywords: 'centralized syslog aggregation multi-node logs collector live tail' },
    { name: 'Containers', route: 'system.containers', section: 'System', keywords: 'container docker podman' },
    { name: 'Task Scheduler', route: 'system.scheduler', section: 'System', keywords: 'cron scheduled tasks' },
    { name: 'System Images', route: 'system.images', section: 'System', keywords: 'firmware image boot upgrade install rolling' },
    { name: 'Firmware', route: 'system.images', section: 'System', keywords: 'firmware upgrade system image version rolling nightly' },
    { name: 'PKI', route: 'pki.index', section: 'System', keywords: 'certificates keys ca tls' },
    { name: 'HA / VRRP', route: 'ha.vrrp', section: 'System', keywords: 'high availability failover virtual router' },
    { name: 'Alerting', route: 'alerting', section: 'System', keywords: 'alerting notifications alerts rules channels slack email sms webhook twilio bell' },
    { name: 'Alert Rules', route: 'alerting', section: 'System', keywords: 'alert rules cpu memory bgp threshold warning critical' },
    { name: 'Notification Channels', route: 'alerting', section: 'System', keywords: 'notification channels slack email sms webhook twilio xcobean' },
    // Configuration
    { name: 'Config Editor', route: 'config.editor', section: 'Configuration', keywords: 'text raw edit configuration' },
    { name: 'Config History', route: 'config.history', section: 'Configuration', keywords: 'revisions commits rollback diff' },
    { name: 'Backup & Restore', route: 'config.backup.index', section: 'Configuration', keywords: 'backup restore sftp download upload migrate' },
    { name: 'Scheduled Backups', route: 'config.backup-schedules', section: 'Configuration', keywords: 'backup schedule automated s3 gcs dropbox nfs smb cloud storage destination cron retention' },
    { name: 'Config Templates', route: 'config.templates', section: 'Configuration', keywords: 'template reusable config preset commands batch apply' },
    { name: 'Drift Detection', route: 'config.drift', section: 'Configuration', keywords: 'drift baseline deviation config change detection golden compare diff' },
    { name: 'Git Backup', route: 'config.git-backup', section: 'Configuration', keywords: 'git backup version control repository push commit config github gitlab' },
    // Reports
    { name: 'SLA Uptime Report', route: 'reports.sla', section: 'Reports', keywords: 'sla uptime downtime availability report wan interface incidents compliance' },
    { name: 'Bandwidth Report (95th)', route: 'reports.bandwidth', section: 'Reports', keywords: 'bandwidth 95th percentile billing report traffic throughput usage rx tx' },
    // Tools
    { name: 'Terminal', route: 'terminal', section: 'Tools', keywords: 'ssh console cli shell command' },
    { name: 'Change Requests', route: 'change-requests', section: 'Tools', keywords: 'change request approval workflow approve reject apply config commands review' },
    { name: 'Bulk Operations', route: 'bulk-operations', section: 'Tools', keywords: 'bulk multi-node batch execute commands mass deploy' },
    { name: 'Diagnostics', route: 'tools.diagnostics', section: 'Tools', keywords: 'ping traceroute network diagnostics icmp' },
    { name: 'Ping', route: 'tools.diagnostics', section: 'Tools', keywords: 'ping icmp echo request latency' },
    { name: 'Traceroute', route: 'tools.diagnostics', section: 'Tools', keywords: 'traceroute trace path hops network' },
    { name: 'IP Lookup', route: 'tools.ip-lookup', section: 'Tools', keywords: 'ip asn whois geolocation intelligence' },
    { name: 'IPAM', route: 'ipam', section: 'Tools', keywords: 'ipam ip address management subnet allocation conflict' },
    { name: 'IP Address Management', route: 'ipam', section: 'Tools', keywords: 'ip address management subnet cidr allocation dhcp static vip' },
    { name: 'Audit Log', route: 'audit.index', section: 'Tools', keywords: 'audit trail changes history' },
    // Webhooks
    { name: 'Webhook Endpoints', route: 'webhook-endpoints', section: 'System', keywords: 'webhook inbound receiver endpoint integration api callback hook' },
    { name: 'Create Webhook', route: 'webhook-endpoints', section: 'System', keywords: 'webhook create new endpoint receiver' },
    // Auto-Remediation
    { name: 'Auto-Remediation', route: 'remediation', section: 'System', keywords: 'remediation auto-heal self-healing rules actions fix recover restart service' },
    { name: 'Remediation Rules', route: 'remediation', section: 'System', keywords: 'remediation rules auto-fix action command restart failover' },
    { name: 'Remediation Logs', route: 'remediation', section: 'System', keywords: 'remediation execution log history output status' },
    // Scheduled Reboots
    { name: 'Scheduled Reboots', route: 'alerting', section: 'System', keywords: 'scheduled reboot maintenance restart node timer' },
];

const filtered = computed(() => {
    if (!query.value.trim()) return searchItems;
    const q = query.value.toLowerCase();
    return searchItems.filter(item =>
        item.name.toLowerCase().includes(q) ||
        item.section.toLowerCase().includes(q) ||
        item.keywords.toLowerCase().includes(q)
    );
});

const grouped = computed(() => {
    const groups = {};
    filtered.value.forEach(item => {
        if (!groups[item.section]) groups[item.section] = [];
        groups[item.section].push(item);
    });
    return groups;
});

const flatResults = computed(() => filtered.value);

watch(query, () => {
    selectedIndex.value = 0;
});

watch(open, async (val) => {
    if (val) {
        query.value = '';
        selectedIndex.value = 0;
        await nextTick();
        inputRef.value?.focus();
    }
});

function toggle() {
    open.value = !open.value;
}

function navigate(item) {
    open.value = false;
    router.visit(route(item.route));
}

function onKeydown(e) {
    if ((e.metaKey || e.ctrlKey) && e.key === 'k') {
        e.preventDefault();
        toggle();
        return;
    }
    if (!open.value) return;
    if (e.key === 'Escape') {
        e.preventDefault();
        open.value = false;
    }
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        selectedIndex.value = Math.min(selectedIndex.value + 1, flatResults.value.length - 1);
    }
    if (e.key === 'ArrowUp') {
        e.preventDefault();
        selectedIndex.value = Math.max(selectedIndex.value - 1, 0);
    }
    if (e.key === 'Enter') {
        e.preventDefault();
        const item = flatResults.value[selectedIndex.value];
        if (item) navigate(item);
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
});

defineExpose({ toggle });
</script>

<template>
    <Teleport to="body">
        <Transition name="palette">
            <div v-if="open" class="fixed inset-0 z-[100] flex items-start justify-center pt-[15vh]" @click.self="open = false">
                <!-- Backdrop -->
                <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" @click="open = false"></div>

                <!-- Palette -->
                <div class="relative w-full max-w-lg bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <!-- Search Input -->
                    <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <svg class="w-5 h-5 text-gray-400 dark:text-gray-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input
                            ref="inputRef"
                            v-model="query"
                            type="text"
                            placeholder="Search pages..."
                            class="flex-1 text-sm bg-transparent border-none outline-none placeholder-gray-400 dark:placeholder-gray-500 dark:text-gray-200"
                        />
                        <kbd class="hidden sm:inline-flex items-center px-1.5 py-0.5 text-[10px] font-medium text-gray-400 bg-gray-100 dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600">
                            ESC
                        </kbd>
                    </div>

                    <!-- Results -->
                    <div class="max-h-80 overflow-y-auto py-2">
                        <template v-if="flatResults.length">
                            <div v-for="(items, section) in grouped" :key="section" class="mb-1">
                                <div class="px-4 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                                    {{ section }}
                                </div>
                                <button
                                    v-for="item in items"
                                    :key="item.route"
                                    @click="navigate(item)"
                                    @mouseenter="selectedIndex = flatResults.indexOf(item)"
                                    class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-left transition-colors"
                                    :class="flatResults.indexOf(item) === selectedIndex
                                        ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300'
                                        : 'text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700'"
                                >
                                    <span class="flex-1">{{ item.name }}</span>
                                    <svg v-if="flatResults.indexOf(item) === selectedIndex" class="w-4 h-4 text-primary-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                    </svg>
                                </button>
                            </div>
                        </template>
                        <div v-else class="px-4 py-8 text-center text-sm text-gray-400 dark:text-gray-500">
                            No results for "{{ query }}"
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="flex items-center gap-4 px-4 py-2 border-t border-gray-100 dark:border-gray-700 text-[11px] text-gray-400 dark:text-gray-500">
                        <span class="flex items-center gap-1">
                            <kbd class="px-1 py-0.5 bg-gray-100 dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600 text-[10px]">&uarr;</kbd>
                            <kbd class="px-1 py-0.5 bg-gray-100 dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600 text-[10px]">&darr;</kbd>
                            navigate
                        </span>
                        <span class="flex items-center gap-1">
                            <kbd class="px-1 py-0.5 bg-gray-100 dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600 text-[10px]">&crarr;</kbd>
                            open
                        </span>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.palette-enter-active,
.palette-leave-active {
    transition: opacity 0.15s ease;
}
.palette-enter-from,
.palette-leave-to {
    opacity: 0;
}
</style>
