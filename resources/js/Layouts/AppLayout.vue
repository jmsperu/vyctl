<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Toast from '../Components/Toast.vue';
import CommandPalette from '../Components/CommandPalette.vue';
import NodeSwitcher from '../Components/NodeSwitcher.vue';
import TeamSwitcher from '../Components/TeamSwitcher.vue';
import NotificationBell from '../Components/NotificationBell.vue';
import OnboardingTour from '../Components/OnboardingTour.vue';
import { useDarkMode } from '../composables/useDarkMode.js';

const { isDark, toggle, init } = useDarkMode();

const page = usePage();
const sidebarOpen = ref(true);
const mobileSidebarOpen = ref(false);
const showNodeMenu = ref(false);
const commandPaletteRef = ref(null);
const onboardingRef = ref(null);

const auth = computed(() => page.props.auth);
const activeNode = computed(() => page.props.activeNode);
const nodes = computed(() => page.props.nodes);
const flash = computed(() => page.props.flash);
const pendingChangeRequests = computed(() => page.props.pendingChangeRequests || 0);

const userRole = computed(() => auth.value?.user?.role || 'admin');
const isReadonly = computed(() => userRole.value === 'readonly');
const canWrite = computed(() => userRole.value === 'admin' || userRole.value === 'operator');

const roleBadgeMap = {
    admin: { label: 'Admin', class: 'bg-red-500/20 text-red-300' },
    operator: { label: 'Operator', class: 'bg-blue-500/20 text-blue-300' },
    readonly: { label: 'Read-Only', class: 'bg-gray-500/20 text-gray-300' },
};

function restartTour() {
    localStorage.removeItem('vyos_tour_completed');
    onboardingRef.value?.forceStart();
}

onMounted(() => {
    init();
});

const navSections = [
    {
        title: 'Overview',
        items: [
            { name: 'Dashboard', route: 'dashboard', icon: 'grid', tourId: 'dashboard' },
            { name: 'Overview', route: 'overview', icon: 'grid' },
            { name: 'NOC Overview', route: 'noc', icon: 'grid', tourId: 'noc' },
            { name: 'Wallboard', route: 'wallboard', icon: 'grid' },
            { name: 'Network Map', route: 'network-map', icon: 'network' },
            { name: 'Weathermap', route: 'weathermap', icon: 'activity' },
            { name: 'Nodes', route: 'nodes.index', icon: 'server', tourId: 'nodes' },
            { name: 'Teams', route: 'teams.index', icon: 'users' },
        ],
    },
    {
        title: 'Interfaces',
        items: [
            { name: 'Interfaces', route: 'interfaces.index', icon: 'network' },
            { name: 'Bridges', route: 'interfaces.bridges', icon: 'network' },
            { name: 'Tunnels', route: 'interfaces.tunnels', icon: 'network' },
            { name: 'VXLAN', route: 'interfaces.vxlan', icon: 'network' },
            { name: 'ARP Table', route: 'interfaces.arp', icon: 'network' },
            { name: 'Traffic Graphs', route: 'interfaces.traffic', icon: 'activity' },
        ],
    },
    {
        title: 'Network Mgmt',
        items: [
            { name: 'BGP', route: 'network.bgp', icon: 'route' },
            { name: 'Firewall', route: 'network.firewall', icon: 'shield' },
            { name: 'NAT', route: 'network.nat', icon: 'arrow-right-left' },
            { name: 'VPN', route: 'network.vpn', icon: 'lock' },
        ],
    },
    {
        title: 'Firewall & NAT',
        items: [
            { name: 'Firewall', route: 'firewall.index', icon: 'shield' },
            { name: 'NAT', route: 'nat.source', icon: 'arrow-right-left' },
            { name: 'Live Log', route: 'firewall.live-log', icon: 'scroll-text' },
        ],
    },
    {
        title: 'Web Filtering',
        items: [
            { name: 'Proxy Dashboard', route: 'web-filtering.dashboard', icon: 'shield' },
            { name: 'URL Categories', route: 'web-filtering.categories', icon: 'filter' },
            { name: 'Filtering Logs', route: 'web-filtering.logs', icon: 'scroll-text' },
        ],
    },
    {
        title: 'Routing & Policy',
        items: [
            { name: 'Route Table', route: 'routing.table', icon: 'route' },
            { name: 'Static Routes', route: 'routing.static', icon: 'route' },
            { name: 'BGP', route: 'routing.bgp', icon: 'route' },
            { name: 'BGP Routes', route: 'routing.bgp.routes', icon: 'route' },
            { name: 'OSPF', route: 'routing.ospf', icon: 'route' },
            { name: 'BFD', route: 'routing.bfd', icon: 'route' },
            { name: 'Route Maps', route: 'policy.route-maps', icon: 'filter' },
            { name: 'Prefix Lists', route: 'policy.prefix-lists', icon: 'filter' },
            { name: 'AS-Path Lists', route: 'policy.as-path-lists', icon: 'filter' },
            { name: 'PBR', route: 'policy.pbr', icon: 'filter' },
        ],
    },
    {
        title: 'VPN',
        items: [
            { name: 'WireGuard', route: 'vpn.wireguard', icon: 'lock' },
            { name: 'IPSec', route: 'vpn.ipsec', icon: 'lock' },
            { name: 'OpenVPN', route: 'vpn.openvpn', icon: 'lock' },
        ],
    },
    {
        title: 'Services',
        items: [
            { name: 'DHCP', route: 'services.dhcp', icon: 'cable' },
            { name: 'DHCP Leases', route: 'services.dhcp-leases', icon: 'list' },
            { name: 'DNS', route: 'services.dns', icon: 'globe' },
            { name: 'Dynamic DNS', route: 'services.ddns', icon: 'globe' },
            { name: 'SSH', route: 'services.ssh', icon: 'terminal' },
            { name: 'SNMP', route: 'services.snmp', icon: 'activity' },
            { name: 'LLDP', route: 'services.lldp', icon: 'network' },
            { name: 'Flow Accounting', route: 'services.flow-accounting', icon: 'activity' },
            { name: 'QoS', route: 'services.qos', icon: 'activity' },
            { name: 'Load Balancing', route: 'services.load-balancing', icon: 'arrow-right-left' },
        ],
    },
    {
        title: 'Application Control',
        items: [
            { name: 'App Dashboard', route: 'applications.dashboard', icon: 'activity' },
            { name: 'App Policies', route: 'applications.policies', icon: 'shield' },
        ],
    },
    {
        title: 'Directory',
        items: [
            { name: 'Directory Dashboard', route: 'directory.index', icon: 'users' },
            { name: 'AD/LDAP Users', route: 'directory.users', icon: 'users' },
            { name: 'AD/LDAP Groups', route: 'directory.groups', icon: 'users' },
            { name: 'Group Policies', route: 'directory.policies', icon: 'shield' },
        ],
    },
    {
        title: 'Monitoring',
        items: [
            { name: 'Security', route: 'security', icon: 'shield' },
            { name: 'Alerting', route: 'alerting', icon: 'bell', tourId: 'alerting' },
            { name: 'WAN Timeline', route: 'wan-timeline', icon: 'activity' },
            { name: 'Unified Logs', route: 'logs.index', icon: 'scroll-text' },
            { name: 'Syslog', route: 'system.syslog', icon: 'scroll-text' },
            { name: 'Syslog Aggregator', route: 'system.syslog-aggregator', icon: 'scroll-text' },
            { name: 'Logs', route: 'system.logs', icon: 'scroll-text' },
            { name: 'Webhooks', route: 'webhook-endpoints', icon: 'webhook' },
            { name: 'Auto-Remediation', route: 'remediation', icon: 'shield-check' },
        ],
    },
    {
        title: 'System',
        items: [
            { name: 'System', route: 'system.index', icon: 'settings' },
            { name: 'Users', route: 'system.users', icon: 'users' },
            { name: 'Containers', route: 'system.containers', icon: 'server' },
            { name: 'Task Scheduler', route: 'system.scheduler', icon: 'settings' },
            { name: 'System Images', route: 'system.images', icon: 'cpu' },
            { name: 'PKI', route: 'pki.index', icon: 'key' },
            { name: 'HA / VRRP', route: 'ha.vrrp', icon: 'heart-pulse' },
            { name: 'Node Setup', route: 'setup', icon: 'settings' },
        ],
    },
    {
        title: 'Configuration',
        items: [
            { name: 'Config Editor', route: 'config.editor', icon: 'file-code' },
            { name: 'Config History', route: 'config.history', icon: 'file-code' },
            { name: 'Backup & Restore', route: 'config.backup.index', icon: 'hard-drive' },
            { name: 'Scheduled Backups', route: 'config.backup-schedules', icon: 'hard-drive' },
            { name: 'Config Templates', route: 'config.templates', icon: 'file-code' },
            { name: 'Git Backup', route: 'config.git-backup', icon: 'hard-drive' },
            { name: 'Drift Detection', route: 'config.drift', icon: 'git-compare' },
        ],
    },
    {
        title: 'Reports',
        items: [
            { name: 'SLA Uptime', route: 'reports.sla', icon: 'activity' },
            { name: 'Bandwidth (95th)', route: 'reports.bandwidth', icon: 'activity' },
        ],
    },
    {
        title: 'Tools',
        items: [
            { name: 'Terminal', route: 'terminal', icon: 'terminal', tourId: 'terminal' },
            { name: 'Diagnostics', route: 'tools.diagnostics', icon: 'activity' },
            { name: 'Speed Test', route: 'tools.speed-test', icon: 'activity' },
            { name: 'Connections', route: 'system.connections', icon: 'activity' },
            { name: 'Conntrack', route: 'system.conntrack', icon: 'activity' },
            { name: 'IP Lookup', route: 'tools.ip-lookup', icon: 'globe' },
            { name: 'IPAM', route: 'ipam', icon: 'network' },
            { name: 'Change Requests', route: 'change-requests', icon: 'git-pull-request', badge: true },
            { name: 'Bulk Operations', route: 'bulk-operations', icon: 'server' },
            { name: 'Audit Log', route: 'audit.index', icon: 'scroll-text' },
        ],
    },
];

function switchNode(nodeId) {
    router.get(route('nodes.switch.get', nodeId), {}, {
        preserveScroll: true,
        onSuccess: () => { showNodeMenu.value = false; },
    });
}

function logout() {
    router.post(route('logout'));
}

function isActive(routeName) {
    try {
        if (route().current(routeName)) return true;
        // Match sub-routes (e.g. firewall.index matches firewall.*)
        const prefix = routeName.replace(/\.index$/, '').replace(/\.source$/, '');
        return route().current(prefix + '.*');
    } catch {
        return false;
    }
}
</script>

<template>
    <div class="flex h-screen overflow-hidden bg-gray-50 dark:bg-gray-900">
        <!-- Mobile sidebar backdrop -->
        <div
            v-if="mobileSidebarOpen"
            class="fixed inset-0 z-40 bg-black/50 lg:hidden"
            @click="mobileSidebarOpen = false"
        ></div>

        <!-- Sidebar -->
        <aside
            :class="[
                sidebarOpen ? 'w-64' : 'w-16',
                mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
            ]"
            class="fixed lg:static inset-y-0 left-0 z-50 flex flex-col bg-sidebar text-white transition-all duration-200 ease-in-out"
        >
            <!-- Logo -->
            <div class="flex h-14 items-center justify-between px-4 border-b border-white/10">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-primary-500 flex items-center justify-center font-bold text-sm">
                        V
                    </div>
                    <span v-if="sidebarOpen" class="font-semibold text-lg">VyOS UI</span>
                </div>
                <!-- Mobile close button -->
                <button
                    @click="mobileSidebarOpen = false"
                    class="lg:hidden text-white/60 hover:text-white"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Node Selector -->
            <div v-if="sidebarOpen && activeNode" class="px-3 py-2 border-b border-white/10">
                <div class="relative">
                    <button
                        @click="showNodeMenu = !showNodeMenu"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-lg bg-white/5 hover:bg-white/10 text-sm"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-2 h-2 rounded-full bg-green-400 flex-shrink-0"></span>
                            <span class="truncate">{{ activeNode.name }}</span>
                        </div>
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                    <div v-if="showNodeMenu" class="absolute top-full left-0 right-0 mt-1 bg-gray-800 rounded-lg shadow-xl z-50 py-1">
                        <button
                            v-for="node in nodes"
                            :key="node.id"
                            @click="switchNode(node.id)"
                            class="w-full text-left px-3 py-2 text-sm hover:bg-white/10 flex items-center gap-2"
                            :class="{ 'text-primary-300': node.id === activeNode?.id }"
                        >
                            <span
                                class="w-2 h-2 rounded-full flex-shrink-0"
                                :class="node.id === activeNode?.id ? 'bg-green-400' : 'bg-gray-500'"
                            ></span>
                            {{ node.name }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Nav -->
            <nav class="flex-1 overflow-y-auto py-2">
                <div v-for="section in navSections" :key="section.title" class="mb-2">
                    <div v-if="sidebarOpen" class="px-4 py-1 text-[10px] font-semibold uppercase tracking-wider text-white/40">
                        {{ section.title }}
                    </div>
                    <template v-for="item in section.items" :key="item.name">
                        <Link
                            v-if="!item.disabled"
                            :href="route(item.route)"
                            class="flex items-center gap-3 px-4 py-2 text-sm transition-colors"
                            :class="isActive(item.route) ? 'bg-sidebar-active text-white' : 'text-white/70 hover:bg-sidebar-hover hover:text-white'"
                            :data-tour="item.tourId || undefined"
                            @click="mobileSidebarOpen = false"
                        >
                            <span v-if="sidebarOpen" class="flex-1">{{ item.name }}</span>
                            <span
                                v-if="sidebarOpen && item.badge && pendingChangeRequests > 0"
                                class="ml-auto px-1.5 py-0.5 text-[10px] font-bold bg-amber-500 text-white rounded-full leading-none"
                            >
                                {{ pendingChangeRequests }}
                            </span>
                        </Link>
                        <div
                            v-else
                            class="flex items-center gap-3 px-4 py-2 text-sm text-white/30 cursor-not-allowed"
                        >
                            <span v-if="sidebarOpen">{{ item.name }}</span>
                            <span v-if="sidebarOpen" class="ml-auto text-[10px] bg-white/10 px-1.5 py-0.5 rounded">Soon</span>
                        </div>
                    </template>
                </div>
            </nav>

            <!-- User -->
            <div class="border-t border-white/10 p-3">
                <div v-if="sidebarOpen && auth" class="space-y-2">
                    <div class="flex items-center justify-between">
                        <div class="text-sm truncate">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-white/90">{{ auth.user.name }}</span>
                                <span
                                    class="px-1.5 py-0.5 text-[10px] font-medium rounded"
                                    :class="roleBadgeMap[userRole]?.class || roleBadgeMap.readonly.class"
                                >
                                    {{ roleBadgeMap[userRole]?.label || userRole }}
                                </span>
                            </div>
                        </div>
                        <button @click="logout" class="text-white/50 hover:text-white" title="Logout">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                            </svg>
                        </button>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <Link
                            :href="route('account.security')"
                            class="text-[11px] text-white/50 hover:text-white transition-colors"
                        >
                            Security
                        </Link>
                        <span class="text-white/20">|</span>
                        <Link
                            :href="route('account.api-tokens')"
                            class="text-[11px] text-white/50 hover:text-white transition-colors"
                        >
                            API Tokens
                        </Link>
                        <span class="text-white/20">|</span>
                        <button
                            @click="restartTour"
                            class="text-[11px] text-white/50 hover:text-white transition-colors"
                        >
                            Restart Tour
                        </button>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Main -->
        <main class="flex-1 flex flex-col overflow-hidden">
            <!-- Top bar -->
            <header class="sticky top-0 z-30 flex items-center justify-between h-14 px-4 sm:px-6 bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-3 sm:gap-4">
                    <!-- Mobile hamburger -->
                    <button @click="mobileSidebarOpen = true" class="lg:hidden text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <!-- Desktop sidebar toggle -->
                    <button @click="sidebarOpen = !sidebarOpen" class="hidden lg:block text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    <!-- Search hint (command palette) -->
                    <button
                        @click="commandPaletteRef?.toggle()"
                        data-tour="search"
                        class="hidden sm:flex items-center gap-2 px-3 py-1.5 text-sm text-gray-400 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-600 hover:text-gray-500 dark:hover:text-gray-300 transition-colors"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <span>Search...</span>
                        <kbd class="ml-2 px-1.5 py-0.5 text-[10px] font-medium bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded">
                            Ctrl+K
                        </kbd>
                    </button>

                    <!-- Global Config Search -->
                    <Link
                        :href="route('search')"
                        class="hidden sm:flex items-center gap-1.5 px-2.5 py-1.5 text-sm text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors"
                        title="Global Config Search"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m5.231 13.481L15 17.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v16.5c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Zm3.75 11.625a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                        </svg>
                        <span class="text-xs">Config Search</span>
                    </Link>
                </div>
                <div class="flex items-center gap-3">
                    <!-- Dark Mode Toggle -->
                    <button @click="toggle" class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors" title="Toggle dark mode">
                        <!-- Sun icon when dark (click to go light) -->
                        <svg v-if="isDark" class="w-5 h-5 text-yellow-400" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 2a1 1 0 011 1v1a1 1 0 11-2 0V3a1 1 0 011-1zm4 8a4 4 0 11-8 0 4 4 0 018 0zm-.464 4.95l.707.707a1 1 0 001.414-1.414l-.707-.707a1 1 0 00-1.414 1.414zm2.12-10.607a1 1 0 010 1.414l-.706.707a1 1 0 11-1.414-1.414l.707-.707a1 1 0 011.414 0zM17 11a1 1 0 100-2h-1a1 1 0 100 2h1zm-7 4a1 1 0 011 1v1a1 1 0 11-2 0v-1a1 1 0 011-1zM5.05 6.464A1 1 0 106.465 5.05l-.708-.707a1 1 0 00-1.414 1.414l.707.707zm1.414 8.486l-.707.707a1 1 0 01-1.414-1.414l.707-.707a1 1 0 011.414 1.414zM4 11a1 1 0 100-2H3a1 1 0 000 2h1z" clip-rule="evenodd"/>
                        </svg>
                        <!-- Moon icon when light (click to go dark) -->
                        <svg v-else class="w-5 h-5 text-gray-500" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z"/>
                        </svg>
                    </button>

                    <!-- Notification Bell -->
                    <NotificationBell />

                    <!-- Team Switcher -->
                    <TeamSwitcher />

                    <!-- Node Switcher -->
                    <NodeSwitcher />

                    <!-- Commit / Save buttons (hidden for readonly) -->
                    <template v-if="canWrite">
                        <button
                            @click="router.post(route('config.save'))"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600"
                        >
                            Save
                        </button>
                        <button
                            @click="router.post(route('config.confirm'))"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-300 hover:bg-green-200 dark:hover:bg-green-800"
                        >
                            Confirm
                        </button>
                    </template>
                </div>
            </header>

            <!-- Content -->
            <div class="flex-1 overflow-y-auto p-6">
                <slot />
            </div>
        </main>
        <!-- Toast Notifications -->
        <Toast />

        <!-- Command Palette -->
        <CommandPalette ref="commandPaletteRef" />

        <!-- Onboarding Tour -->
        <OnboardingTour ref="onboardingRef" />
    </div>
</template>
