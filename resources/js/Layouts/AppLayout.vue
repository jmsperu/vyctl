<script setup>
import { ref, computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

const page = usePage();
const sidebarOpen = ref(true);
const showNodeMenu = ref(false);

const auth = computed(() => page.props.auth);
const activeNode = computed(() => page.props.activeNode);
const nodes = computed(() => page.props.nodes);
const flash = computed(() => page.props.flash);

const navSections = [
    {
        title: 'Overview',
        items: [
            { name: 'Dashboard', route: 'dashboard', icon: 'grid' },
            { name: 'Nodes', route: 'nodes.index', icon: 'server' },
        ],
    },
    {
        title: 'Network',
        items: [
            { name: 'Interfaces', route: 'interfaces.index', icon: 'network' },
            { name: 'Firewall', route: 'firewall.index', icon: 'shield' },
            { name: 'NAT', route: 'nat.source', icon: 'arrow-right-left' },
            { name: 'Static Routes', route: 'routing.static', icon: 'route' },
            { name: 'BGP', route: 'routing.bgp', icon: 'route' },
            { name: 'OSPF', route: 'routing.ospf', icon: 'route' },
            { name: 'Route Maps', route: 'policy.route-maps', icon: 'filter' },
            { name: 'Prefix Lists', route: 'policy.prefix-lists', icon: 'filter' },
            { name: 'AS-Path Lists', route: 'policy.as-path-lists', icon: 'filter' },
        ],
    },
    {
        title: 'Services',
        items: [
            { name: 'DHCP', route: 'services.dhcp', icon: 'cable' },
            { name: 'DNS', route: 'services.dns', icon: 'globe' },
            { name: 'WireGuard', route: 'vpn.wireguard', icon: 'lock' },
            { name: 'IPSec', route: 'vpn.ipsec', icon: 'lock' },
            { name: 'SSH', route: 'services.ssh', icon: 'terminal' },
        ],
    },
    {
        title: 'System',
        items: [
            { name: 'System', route: 'system.index', icon: 'settings' },
            { name: 'PKI', route: 'pki.index', icon: 'key' },
            { name: 'Config History', route: 'config.history', icon: 'file-code' },
            { name: 'Config Editor', route: 'config.editor', icon: 'file-code' },
            { name: 'HA / VRRP', route: 'ha.vrrp', icon: 'heart-pulse' },
        ],
    },
];

function switchNode(nodeId) {
    router.post(route('nodes.switch', nodeId), {}, {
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
    <div class="flex h-screen overflow-hidden bg-gray-50">
        <!-- Sidebar -->
        <aside
            :class="sidebarOpen ? 'w-64' : 'w-16'"
            class="flex flex-col bg-sidebar text-white transition-all duration-200 ease-in-out"
        >
            <!-- Logo -->
            <div class="flex h-14 items-center px-4 border-b border-white/10">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-primary-500 flex items-center justify-center font-bold text-sm">
                        V
                    </div>
                    <span v-if="sidebarOpen" class="font-semibold text-lg">VyOS UI</span>
                </div>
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
                        >
                            <span v-if="sidebarOpen">{{ item.name }}</span>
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
                <div v-if="sidebarOpen && auth" class="flex items-center justify-between">
                    <div class="text-sm truncate">
                        <div class="font-medium text-white/90">{{ auth.user.name }}</div>
                    </div>
                    <button @click="logout" class="text-white/50 hover:text-white" title="Logout">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                    </button>
                </div>
            </div>
        </aside>

        <!-- Main -->
        <main class="flex-1 flex flex-col overflow-hidden">
            <!-- Top bar -->
            <header class="flex items-center justify-between h-14 px-6 bg-white border-b border-gray-200">
                <button @click="sidebarOpen = !sidebarOpen" class="text-gray-500 hover:text-gray-700">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <div class="flex items-center gap-3">
                    <!-- Commit / Save buttons -->
                    <button
                        @click="router.post(route('config.save'))"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200"
                    >
                        Save
                    </button>
                    <button
                        @click="router.post(route('config.confirm'))"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-green-100 text-green-700 hover:bg-green-200"
                    >
                        Confirm
                    </button>
                </div>
            </header>

            <!-- Flash messages -->
            <div v-if="flash?.success" class="mx-6 mt-4 px-4 py-3 rounded-lg bg-green-50 border border-green-200 text-green-800 text-sm">
                {{ flash.success }}
            </div>
            <div v-if="flash?.error" class="mx-6 mt-4 px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
                {{ flash.error }}
            </div>

            <!-- Content -->
            <div class="flex-1 overflow-y-auto p-6">
                <slot />
            </div>
        </main>
    </div>
</template>
