<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    registrationEnabled: Boolean,
});
</script>

<template>
    <div class="min-h-screen bg-gray-950 text-white">
        <!-- Nav -->
        <nav class="border-b border-gray-800/50 backdrop-blur-sm bg-gray-950/80 sticky top-0 z-50">
            <div class="max-w-6xl mx-auto px-6 py-4 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-primary-600 flex items-center justify-center font-bold text-sm">V</div>
                    <span class="text-lg font-bold">VyCTL</span>
                </div>
                <div class="flex items-center gap-3">
                    <a href="#features" class="text-sm text-gray-400 hover:text-white transition hidden sm:block">Features</a>
                    <a href="#demo" class="text-sm text-gray-400 hover:text-white transition hidden sm:block">Demo</a>
                    <a href="/feedback" class="text-sm text-gray-400 hover:text-white transition hidden sm:block">Feedback</a>
                    <Link :href="route('login')" class="text-sm text-gray-300 hover:text-white px-3 py-1.5 transition">Sign in</Link>
                    <Link v-if="registrationEnabled" :href="route('register')" class="text-sm bg-primary-600 hover:bg-primary-700 px-4 py-1.5 rounded-lg font-medium transition">Start Free Trial</Link>
                </div>
            </div>
        </nav>

        <!-- Hero -->
        <section class="max-w-6xl mx-auto px-6 pt-20 pb-16 text-center">
            <div class="inline-flex items-center gap-2 bg-primary-600/10 border border-primary-600/20 rounded-full px-4 py-1.5 mb-6">
                <span class="w-2 h-2 bg-green-400 rounded-full animate-pulse"></span>
                <span class="text-sm text-primary-400">Open source network management</span>
            </div>
            <h1 class="text-4xl sm:text-5xl lg:text-6xl font-bold leading-tight mb-6">
                Manage your <span class="text-primary-400">VyOS routers</span><br class="hidden sm:block">
                from a modern web UI
            </h1>
            <p class="text-lg text-gray-400 max-w-2xl mx-auto mb-10">
                VyCTL gives you full visibility and control over your VyOS network infrastructure.
                Configure firewall rules, BGP peers, VPN tunnels, and more — all from your browser.
            </p>
            <div class="flex items-center justify-center gap-4">
                <Link v-if="registrationEnabled" :href="route('register')" class="bg-primary-600 hover:bg-primary-700 px-6 py-3 rounded-lg font-medium transition text-sm">
                    Start 14-Day Free Trial
                </Link>
                <Link :href="route('login')" class="bg-gray-800 hover:bg-gray-700 border border-gray-700 px-6 py-3 rounded-lg font-medium transition text-sm">
                    Sign In
                </Link>
            </div>
        </section>

        <!-- Screenshot/Preview -->
        <section class="max-w-5xl mx-auto px-6 pb-20">
            <div class="rounded-xl border border-gray-800 bg-gray-900/50 p-1 shadow-2xl shadow-primary-600/5">
                <div class="rounded-lg bg-gray-900 p-4 sm:p-6">
                    <div class="flex items-center gap-2 mb-4">
                        <div class="w-3 h-3 rounded-full bg-red-500/60"></div>
                        <div class="w-3 h-3 rounded-full bg-yellow-500/60"></div>
                        <div class="w-3 h-3 rounded-full bg-green-500/60"></div>
                        <span class="text-xs text-gray-500 ml-2">vyctl.com/dashboard</span>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
                        <div class="bg-gray-800/50 rounded-lg p-3 border border-gray-700/50">
                            <div class="text-xs text-gray-500 mb-1">CPU Load</div>
                            <div class="text-xl font-bold text-green-400">12%</div>
                        </div>
                        <div class="bg-gray-800/50 rounded-lg p-3 border border-gray-700/50">
                            <div class="text-xs text-gray-500 mb-1">Memory</div>
                            <div class="text-xl font-bold text-blue-400">1.8 GB</div>
                        </div>
                        <div class="bg-gray-800/50 rounded-lg p-3 border border-gray-700/50">
                            <div class="text-xs text-gray-500 mb-1">Interfaces</div>
                            <div class="text-xl font-bold text-primary-400">5/6 up</div>
                        </div>
                        <div class="bg-gray-800/50 rounded-lg p-3 border border-gray-700/50">
                            <div class="text-xs text-gray-500 mb-1">BGP Peers</div>
                            <div class="text-xl font-bold text-emerald-400">2</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="bg-gray-800/50 rounded-lg p-3 border border-gray-700/50">
                            <div class="text-xs text-gray-500 mb-2">Firewall Rules (WAN-IN)</div>
                            <div class="space-y-1 text-xs font-mono">
                                <div class="flex justify-between"><span class="text-green-400">10 accept</span><span class="text-gray-600">established/related</span></div>
                                <div class="flex justify-between"><span class="text-green-400">20 accept</span><span class="text-gray-600">ICMP</span></div>
                                <div class="flex justify-between"><span class="text-green-400">30 accept</span><span class="text-gray-600">HTTPS :443</span></div>
                                <div class="flex justify-between"><span class="text-red-400">default drop</span><span class="text-gray-600"></span></div>
                            </div>
                        </div>
                        <div class="bg-gray-800/50 rounded-lg p-3 border border-gray-700/50">
                            <div class="text-xs text-gray-500 mb-2">WireGuard Tunnel</div>
                            <div class="space-y-1 text-xs font-mono">
                                <div class="flex justify-between"><span class="text-gray-300">wg0</span><span class="text-green-400">active</span></div>
                                <div class="flex justify-between"><span class="text-gray-500">peer: branch-1</span><span class="text-gray-500">1.24 GiB rx</span></div>
                                <div class="flex justify-between"><span class="text-gray-500">peer: branch-2</span><span class="text-gray-500">456 MiB rx</span></div>
                                <div class="flex justify-between"><span class="text-gray-500">endpoint</span><span class="text-gray-500">:51820</span></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Features -->
        <section id="features" class="border-t border-gray-800/50 bg-gray-900/30">
            <div class="max-w-6xl mx-auto px-6 py-20">
                <div class="text-center mb-14">
                    <h2 class="text-3xl font-bold mb-3">Everything you need to manage VyOS</h2>
                    <p class="text-gray-400">One interface for your entire network infrastructure</p>
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    <div v-for="feature in features" :key="feature.title" class="bg-gray-800/30 border border-gray-800/50 rounded-xl p-5 hover:border-gray-700/50 transition">
                        <div class="w-10 h-10 rounded-lg bg-primary-600/10 flex items-center justify-center mb-3 text-primary-400 text-sm font-bold">{{ feature.icon }}</div>
                        <h3 class="font-semibold mb-1.5">{{ feature.title }}</h3>
                        <p class="text-sm text-gray-400 leading-relaxed">{{ feature.desc }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Multi-node -->
        <section class="border-t border-gray-800/50">
            <div class="max-w-6xl mx-auto px-6 py-20">
                <div class="grid lg:grid-cols-2 gap-12 items-center">
                    <div>
                        <h2 class="text-3xl font-bold mb-4">Multi-node management</h2>
                        <p class="text-gray-400 mb-6">Manage all your VyOS routers from a single pane of glass. Switch between nodes, compare configurations, and monitor your entire fleet.</p>
                        <ul class="space-y-3">
                            <li v-for="item in multiNode" :key="item" class="flex items-start gap-3">
                                <span class="text-green-400 mt-0.5">&#10003;</span>
                                <span class="text-sm text-gray-300">{{ item }}</span>
                            </li>
                        </ul>
                    </div>
                    <div class="bg-gray-900 border border-gray-800 rounded-xl p-5">
                        <div class="text-xs text-gray-500 mb-3 uppercase tracking-wider">Wallboard</div>
                        <div class="space-y-3">
                            <div class="flex items-center justify-between bg-gray-800/50 rounded-lg px-4 py-3 border border-gray-700/30">
                                <div>
                                    <div class="font-medium text-sm">HQ Router</div>
                                    <div class="text-xs text-gray-500">Nairobi</div>
                                </div>
                                <div class="flex items-center gap-4 text-xs">
                                    <span class="text-green-400">Online</span>
                                    <span class="text-gray-500">CPU 12%</span>
                                    <span class="text-gray-500">5/6 ifaces</span>
                                </div>
                            </div>
                            <div class="flex items-center justify-between bg-gray-800/50 rounded-lg px-4 py-3 border border-gray-700/30">
                                <div>
                                    <div class="font-medium text-sm">Branch Router</div>
                                    <div class="text-xs text-gray-500">Mombasa</div>
                                </div>
                                <div class="flex items-center gap-4 text-xs">
                                    <span class="text-green-400">Online</span>
                                    <span class="text-gray-500">CPU 8%</span>
                                    <span class="text-gray-500">2/2 ifaces</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Demo Credentials -->
        <section id="demo" class="border-t border-gray-800/50 bg-gray-900/30">
            <div class="max-w-4xl mx-auto px-6 py-20">
                <div class="text-center mb-10">
                    <h2 class="text-3xl font-bold mb-3">Try VyCTL now</h2>
                    <p class="text-gray-400">Log in with the demo credentials below and explore the full feature set with live VyOS routers.</p>
                </div>

                <div class="grid sm:grid-cols-2 gap-6 max-w-2xl mx-auto mb-10">
                    <!-- Demo Login Card -->
                    <div class="bg-gray-800/50 border border-gray-700/50 rounded-xl p-6">
                        <div class="flex items-center gap-2 mb-4">
                            <div class="w-8 h-8 rounded-lg bg-green-600/20 flex items-center justify-center">
                                <svg class="w-4 h-4 text-green-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z" />
                                </svg>
                            </div>
                            <h3 class="font-semibold text-green-400">Demo Login</h3>
                        </div>
                        <div class="space-y-3 font-mono text-sm">
                            <div>
                                <div class="text-xs text-gray-500 mb-1">URL</div>
                                <div class="text-gray-200 bg-gray-900/50 rounded px-3 py-1.5 select-all">https://vyctl.com</div>
                            </div>
                            <div>
                                <div class="text-xs text-gray-500 mb-1">Email</div>
                                <div class="text-gray-200 bg-gray-900/50 rounded px-3 py-1.5 select-all">demo@vyctl.com</div>
                            </div>
                            <div>
                                <div class="text-xs text-gray-500 mb-1">Password</div>
                                <div class="text-gray-200 bg-gray-900/50 rounded px-3 py-1.5 select-all">VyCtlDemo2026</div>
                            </div>
                        </div>
                    </div>

                    <!-- What You Get Card -->
                    <div class="bg-gray-800/50 border border-gray-700/50 rounded-xl p-6">
                        <div class="flex items-center gap-2 mb-4">
                            <div class="w-8 h-8 rounded-lg bg-primary-600/20 flex items-center justify-center">
                                <svg class="w-4 h-4 text-primary-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25a2.25 2.25 0 0 1-2.25-2.25v-2.25Z" />
                                </svg>
                            </div>
                            <h3 class="font-semibold text-primary-400">What's included</h3>
                        </div>
                        <ul class="space-y-2.5 text-sm text-gray-300">
                            <li class="flex items-start gap-2"><span class="text-green-400 mt-0.5">&#10003;</span> Live VyOS routers with BGP + WireGuard</li>
                            <li class="flex items-start gap-2"><span class="text-green-400 mt-0.5">&#10003;</span> Real-time dashboard with CPU, memory, NTP</li>
                            <li class="flex items-start gap-2"><span class="text-green-400 mt-0.5">&#10003;</span> NOC with multi-node monitoring</li>
                            <li class="flex items-start gap-2"><span class="text-green-400 mt-0.5">&#10003;</span> Firewall, NAT, routing, config management</li>
                            <li class="flex items-start gap-2"><span class="text-green-400 mt-0.5">&#10003;</span> Web terminal, speed test, diagnostics</li>
                            <li class="flex items-start gap-2"><span class="text-green-400 mt-0.5">&#10003;</span> 87 pages, 15 widget types</li>
                        </ul>
                    </div>
                </div>

                <div class="flex items-center justify-center gap-4">
                    <Link :href="route('login')" class="bg-primary-600 hover:bg-primary-700 px-6 py-3 rounded-lg font-medium transition text-sm">
                        Sign In to Demo
                    </Link>
                    <a href="/feedback" class="bg-gray-800 hover:bg-gray-700 border border-gray-700 px-6 py-3 rounded-lg font-medium transition text-sm">
                        Give Feedback
                    </a>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="border-t border-gray-800/50 bg-gray-950">
            <div class="max-w-6xl mx-auto px-6 py-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 rounded bg-primary-600 flex items-center justify-center font-bold text-xs">V</div>
                    <span class="text-sm font-medium">VyCTL</span>
                </div>
                <div class="flex items-center gap-4">
                    <a href="https://github.com/jmsperu/vyctl" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 text-xs text-gray-400 hover:text-white transition">
                        <svg viewBox="0 0 16 16" width="14" height="14" fill="currentColor" aria-hidden="true">
                            <path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27s1.36.09 2 .27c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8z"/>
                        </svg>
                        Open source, Apache-2.0
                    </a>
                    <a href="/feedback" class="text-xs text-gray-500 hover:text-gray-300 transition">Feedback</a>
                    <p class="text-xs text-gray-600">Network router management for VyOS</p>
                </div>
            </div>
            <div class="max-w-6xl mx-auto px-6 pb-6">
                <p class="text-[11px] text-gray-700">VyOS is a registered trademark of VyOS Inc. VyCTL is an independent project, not affiliated with or endorsed by VyOS Inc.</p>
            </div>
        </footer>
    </div>
</template>

<script>
export default {
    data() {
        return {
            features: [
                { icon: 'FW', title: 'Firewall Management', desc: 'View and edit IPv4/IPv6 firewall chains, rules, and network groups with a visual editor.' },
                { icon: 'BGP', title: 'BGP & OSPF Routing', desc: 'Monitor BGP neighbors, view route tables, manage prefix lists and route maps.' },
                { icon: 'VPN', title: 'VPN Tunnels', desc: 'Manage WireGuard peers, IPsec SAs, and OpenVPN interfaces from one dashboard.' },
                { icon: 'NAT', title: 'NAT & DHCP', desc: 'Configure source/destination NAT rules, DHCP pools, static mappings, and DNS forwarding.' },
                { icon: '>_', title: 'Web Terminal', desc: 'SSH into your routers directly from the browser with a full xterm.js terminal.' },
                { icon: '//', title: 'Real-time Monitoring', desc: 'Live interface traffic, CPU/memory graphs, syslog aggregation, and alerting.' },
                { icon: 'CFG', title: 'Config Management', desc: 'Version history, diff viewer, backup/restore, scheduled backups, and drift detection.' },
                { icon: '!', title: 'Alerting & NOC', desc: 'Threshold-based alerts, notification channels (email, Slack, webhook), and NOC wallboard.' },
                { icon: 'MAP', title: 'Network Map & IPAM', desc: 'Auto-discovered topology map, IP address management, and subnet tracking.' },
                { icon: 'CR', title: 'Change Requests', desc: 'Approval workflow for config changes with operator/admin roles and audit trail.' },
                { icon: '2FA', title: 'Two-Factor Auth', desc: 'TOTP and Duo 2FA, role-based access control, API tokens, and session management.' },
                { icon: 'API', title: 'REST API', desc: 'Full API with token auth for automation, plus webhook endpoints and auto-remediation.' },
            ],
            multiNode: [
                'Wallboard with real-time status of all routers',
                'NOC view with topology and alerting',
                'Bulk operations across multiple nodes',
                'Config templates for consistent deployments',
                'Weathermap with live traffic visualization',
                'SLA and bandwidth reporting per node',
            ],
        };
    },
};
</script>
