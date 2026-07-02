<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\ConfigController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Firewall\FirewallController;
use App\Http\Controllers\Firewall\FirewallLogController;
use App\Http\Controllers\Firewall\RuleController;
use App\Http\Controllers\Interfaces\InterfaceController;
use App\Http\Controllers\Nat\NatController;
use App\Http\Controllers\NodeController;
use App\Http\Controllers\Policy\PolicyController;
use App\Http\Controllers\Policy\PbrController;
use App\Http\Controllers\Interfaces\BridgeController;
use App\Http\Controllers\Interfaces\TunnelController;
use App\Http\Controllers\Interfaces\VxlanController;
use App\Http\Controllers\System\ImageController;
use App\Http\Controllers\System\TaskSchedulerController;
use App\Http\Controllers\Routing\BfdController;
use App\Http\Controllers\Routing\BgpController;
use App\Http\Controllers\Routing\BgpRouteController;
use App\Http\Controllers\Routing\OspfController;
use App\Http\Controllers\Routing\StaticRouteController;
use App\Http\Controllers\System\ConnectionController;
use App\Http\Controllers\System\ConntrackController;
use App\Http\Controllers\System\ContainerController;
use App\Http\Controllers\System\SystemController;
use App\Http\Controllers\System\UserController;
use App\Http\Controllers\System\SyslogController;
use App\Http\Controllers\Services\DhcpController;
use App\Http\Controllers\Services\DhcpLeaseController;
use App\Http\Controllers\Services\DnsController;
use App\Http\Controllers\Services\SnmpController;
use App\Http\Controllers\Services\SshController;
use App\Http\Controllers\Services\LldpController;
use App\Http\Controllers\Services\DdnsController;
use App\Http\Controllers\Services\FlowAccountingController;
use App\Http\Controllers\Services\LoadBalancingController;
use App\Http\Controllers\Services\QosController;
use App\Http\Controllers\Vpn\WireGuardController;
use App\Http\Controllers\Vpn\IpsecController;
use App\Http\Controllers\Vpn\OpenVpnController;
use App\Http\Controllers\Config\ConfigManagerController;
use App\Http\Controllers\Config\BackupController;
use App\Http\Controllers\Config\BackupScheduleController;
use App\Http\Controllers\ConfigDriftController;
use App\Http\Controllers\Pki\PkiController;
use App\Http\Controllers\HighAvailability\VrrpController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\TerminalController;
use App\Http\Controllers\System\LogController;
use App\Http\Controllers\Routing\RouteTableController;
use App\Http\Controllers\Interfaces\ArpController;
use App\Http\Controllers\Interfaces\TrafficController;
use App\Http\Controllers\NetworkMapController;
use App\Http\Controllers\IpLookupController;
use App\Http\Controllers\NocController;
use App\Http\Controllers\SyslogAggregatorController;
use App\Http\Controllers\WeathermapController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\MaintenanceWindowController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\NotificationBellController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\Tools\DiagnosticsController;
use App\Http\Controllers\Tools\SpeedTestController;
use App\Http\Controllers\WanTimelineController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ConfigTemplateController;
use App\Http\Controllers\BulkOperationController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ScheduledRebootController;
use App\Http\Controllers\WebhookReceiverController;
use App\Http\Controllers\WebhookEndpointController;
use App\Http\Controllers\RemediationController;
use App\Http\Controllers\SecurityDashboardController;
use App\Http\Controllers\WallboardController;
use App\Http\Controllers\IpamController;
use App\Http\Controllers\Config\GitBackupController;
use App\Http\Controllers\Reports\SlaReportController;
use App\Http\Controllers\Reports\BandwidthReportController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\OverviewDashboardController;
use App\Http\Controllers\WebFiltering\WebFilteringController;
use App\Http\Controllers\Applications\ApplicationController;
use App\Http\Controllers\Network\BgpController as NetworkBgpController;
use App\Http\Controllers\Network\FirewallController as NetworkFirewallController;
use App\Http\Controllers\Network\NatController as NetworkNatController;
use App\Http\Controllers\Network\VpnController as NetworkVpnController;
use App\Http\Controllers\Directory\DirectoryController;
use App\Http\Controllers\Directory\GroupPolicyController;
use App\Http\Controllers\LogViewerController;
use Illuminate\Support\Facades\Route;

// Landing page — show to unauthenticated visitors at root
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    return \Inertia\Inertia::render('Welcome', [
        'registrationEnabled' => config('app.registration_enabled'),
    ]);
})->name('welcome');

// Auth
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store']);
});

Route::post('logout', [LoginController::class, 'destroy'])->name('logout')->middleware('auth');

// Email verification
Route::get('email/verify', function () {
    return \Inertia\Inertia::render('Auth/VerifyEmail');
})->middleware('auth')->name('verification.notice');

Route::get('email/verify/{id}/{hash}', function (\Illuminate\Foundation\Auth\EmailVerificationRequest $request) {
    $request->fulfill();
    return redirect()->route('dashboard')->with('success', 'Email verified!');
})->middleware(['auth', 'signed'])->name('verification.verify');

Route::post('email/verification-notification', function (\Illuminate\Http\Request $request) {
    $request->user()->sendEmailVerificationNotification();
    return back()->with('success', 'Verification link sent!');
})->middleware(['auth', 'throttle:6,1'])->name('verification.send');

// 2FA verification (session-based, not fully authenticated)
Route::get('2fa/challenge', [TwoFactorController::class, 'challenge'])->name('2fa.challenge');
Route::post('2fa/verify', [TwoFactorController::class, 'verify'])->name('2fa.verify')->middleware('throttle:2fa');
Route::get('2fa/duo-challenge', [TwoFactorController::class, 'duoChallenge'])->name('2fa.duo-challenge');
Route::post('2fa/duo-verify', [TwoFactorController::class, 'duoVerify'])->name('2fa.duo-verify')->middleware('throttle:2fa');

// Public endpoint for VyOS auto-registration
Route::post('setup/register', [SetupController::class, 'register'])->name('setup.register')->middleware('throttle:setup');
Route::get('setup/script', [SetupController::class, 'scriptDownload'])->name('setup.script');

// Public webhook receiver (no auth, rate-limited)
Route::post('webhooks/{slug}', [WebhookReceiverController::class, 'receive'])->name('webhooks.receive')->middleware('throttle:webhooks');

// Public feedback
Route::get('feedback', [FeedbackController::class, 'index'])->name('feedback');
Route::post('feedback', [FeedbackController::class, 'store'])->name('feedback.store')->middleware('throttle:5,1');

// App
Route::middleware(['auth', 'verified', '2fa.required'])->group(function () {
    // ── GET routes (all roles can view) ──────────────────────────
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('dashboard/stats', [DashboardController::class, 'stats'])->name('dashboard.stats');
    Route::get('dashboard/preferences', [DashboardController::class, 'preferences'])->name('dashboard.preferences');
    Route::put('dashboard/preferences', [DashboardController::class, 'updatePreferences'])->name('dashboard.preferences.update');

    // Overview Dashboard (enhanced)
    Route::get('overview', [OverviewDashboardController::class, 'index'])->name('overview');
    Route::get('overview/system-health', [OverviewDashboardController::class, 'systemHealth'])->name('overview.system-health');
    Route::get('overview/interface-status', [OverviewDashboardController::class, 'interfaceStatus'])->name('overview.interface-status');
    Route::get('overview/bgp-status', [OverviewDashboardController::class, 'bgpStatus'])->name('overview.bgp-status');
    Route::get('overview/active-connections', [OverviewDashboardController::class, 'activeConnections'])->name('overview.active-connections');
    Route::get('overview/uptime-version', [OverviewDashboardController::class, 'uptimeVersion'])->name('overview.uptime-version');

    // Global Search
    Route::get('search', [GlobalSearchController::class, 'index'])->name('search');
    Route::get('search/query', [GlobalSearchController::class, 'search'])->name('search.query');

    // NOC
    Route::get('noc', [NocController::class, 'index'])->name('noc');
    Route::get('noc/status', [NocController::class, 'status'])->name('noc.status');
    Route::get('noc/topology', [NocController::class, 'topology'])->name('noc.topology');

    // Weathermap
    Route::get('weathermap', [WeathermapController::class, 'index'])->name('weathermap');
    Route::get('weathermap/data', [WeathermapController::class, 'data'])->name('weathermap.data');

    // Syslog Aggregator
    Route::get('system/syslog-aggregator', [SyslogAggregatorController::class, 'index'])->name('system.syslog-aggregator');
    Route::get('system/syslog-aggregator/logs', [SyslogAggregatorController::class, 'logs'])->name('system.syslog-aggregator.logs');
    Route::get('system/syslog-aggregator/stats', [SyslogAggregatorController::class, 'stats'])->name('system.syslog-aggregator.stats');

    // Wallboard
    Route::get('wallboard', [WallboardController::class, 'index'])->name('wallboard');
    Route::get('wallboard/data', [WallboardController::class, 'data'])->name('wallboard.data');

    // IPAM
    Route::get('ipam', [IpamController::class, 'index'])->name('ipam');
    Route::get('ipam/search', [IpamController::class, 'search'])->name('ipam.search');
    Route::get('ipam/subnet', [IpamController::class, 'subnetDetail'])->name('ipam.subnet');
    Route::get('ipam/conflicts', [IpamController::class, 'conflicts'])->name('ipam.conflicts');

    // Teams
    Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
    Route::get('teams/create', [TeamController::class, 'create'])->name('teams.create');
    Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
    Route::get('teams/{team}/edit', [TeamController::class, 'edit'])->name('teams.edit');
    Route::put('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
    Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');
    Route::post('teams/{team}/switch', [TeamController::class, 'switchTeam'])->name('teams.switch');
    Route::get('teams/{team}/members', [TeamController::class, 'members'])->name('teams.members');
    Route::post('teams/{team}/members', [TeamController::class, 'addMember'])->name('teams.members.add');
    Route::put('teams/{team}/members/{user}', [TeamController::class, 'updateMember'])->name('teams.members.update');
    Route::delete('teams/{team}/members/{user}', [TeamController::class, 'removeMember'])->name('teams.members.remove');

    // Nodes (GET)
    Route::get('nodes', [NodeController::class, 'index'])->name('nodes.index');
    Route::get('nodes/create', [NodeController::class, 'create'])->name('nodes.create');
    Route::get('nodes/{node}/edit', [NodeController::class, 'edit'])->name('nodes.edit');

    // Node switch (anyone can switch active node view)
    Route::post('nodes/{node}/switch', [NodeController::class, 'switchNode'])->name('nodes.switch');
    Route::get('nodes/{node}/switch', [NodeController::class, 'switchNode'])->name('nodes.switch.get');

    // Setup / Bootstrap (GET)
    Route::get('setup', [SetupController::class, 'index'])->name('setup');
    Route::get('setup/token', [SetupController::class, 'generateToken'])->name('setup.token');

    // System (GET)
    Route::get('system', [SystemController::class, 'index'])->name('system.index');

    // Users (GET - visible to all, but management restricted below)
    Route::get('system/users', [UserController::class, 'index'])->name('system.users');

    // Syslog (GET)
    Route::get('system/syslog', [SyslogController::class, 'index'])->name('system.syslog');

    // Logs
    Route::get('system/logs', [LogController::class, 'index'])->name('system.logs');
    Route::get('system/logs/refresh', [LogController::class, 'refresh'])->name('system.logs.refresh');

    // Conntrack (GET)
    Route::get('system/conntrack', [ConntrackController::class, 'index'])->name('system.conntrack');

    // Active Connections
    Route::get('system/connections', [ConnectionController::class, 'index'])->name('system.connections');
    Route::get('system/connections/refresh', [ConnectionController::class, 'refresh'])->name('system.connections.refresh');

    // Containers (GET)
    Route::get('system/containers', [ContainerController::class, 'index'])->name('system.containers');

    // Interfaces (GET)
    Route::get('interfaces', [InterfaceController::class, 'index'])->name('interfaces.index');
    Route::get('interfaces/counters', [InterfaceController::class, 'counters'])->name('interfaces.counters');
    Route::get('interfaces/tunnels', [TunnelController::class, 'index'])->name('interfaces.tunnels');
    Route::get('interfaces/vxlan', [VxlanController::class, 'index'])->name('interfaces.vxlan');
    Route::get('interfaces/bridges', [BridgeController::class, 'index'])->name('interfaces.bridges');
    Route::get('interfaces/arp', [ArpController::class, 'index'])->name('interfaces.arp');
    Route::get('interfaces/arp/refresh', [ArpController::class, 'refresh'])->name('interfaces.arp.refresh');
    Route::get('interfaces/traffic', [TrafficController::class, 'index'])->name('interfaces.traffic');
    Route::get('interfaces/{type}/{name}', [InterfaceController::class, 'show'])->name('interfaces.show');

    // Firewall (GET)
    Route::get('firewall', [FirewallController::class, 'index'])->name('firewall.index');
    Route::get('firewall/stats', [FirewallController::class, 'stats'])->name('firewall.stats');
    Route::get('firewall/groups', [FirewallController::class, 'groups'])->name('firewall.groups');
    Route::get('firewall/live-log', [FirewallLogController::class, 'index'])->name('firewall.live-log');
    Route::get('firewall/live-log/refresh', [FirewallLogController::class, 'refresh'])->name('firewall.live-log.refresh');
    Route::get('firewall/{family}/{chain}', [RuleController::class, 'index'])->name('firewall.rules');

    // NAT (GET)
    Route::get('nat/source', [NatController::class, 'source'])->name('nat.source');
    Route::get('nat/source/stats', [NatController::class, 'sourceStats'])->name('nat.source.stats');
    Route::get('nat/destination', [NatController::class, 'destination'])->name('nat.destination');
    Route::get('nat/destination/stats', [NatController::class, 'destinationStats'])->name('nat.destination.stats');

    // Routing (GET)
    Route::get('routing/static', [StaticRouteController::class, 'index'])->name('routing.static');
    Route::get('routing/table', [RouteTableController::class, 'index'])->name('routing.table');
    Route::get('routing/table/refresh', [RouteTableController::class, 'refresh'])->name('routing.table.refresh');
    Route::get('routing/bgp', [BgpController::class, 'index'])->name('routing.bgp');
    Route::get('routing/bgp/neighbors', [BgpController::class, 'neighbors'])->name('routing.bgp.neighbors');
    Route::get('routing/bgp/routes', [BgpRouteController::class, 'index'])->name('routing.bgp.routes');
    Route::get('routing/bgp/routes/data', [BgpRouteController::class, 'routes'])->name('routing.bgp.routes.data');
    Route::get('routing/ospf', [OspfController::class, 'index'])->name('routing.ospf');
    Route::get('routing/bfd', [BfdController::class, 'index'])->name('routing.bfd');

    // Policy (GET)
    Route::get('policy/route-maps', [PolicyController::class, 'routeMaps'])->name('policy.route-maps');
    Route::get('policy/prefix-lists', [PolicyController::class, 'prefixLists'])->name('policy.prefix-lists');
    Route::get('policy/as-path-lists', [PolicyController::class, 'asPathLists'])->name('policy.as-path-lists');
    Route::get('policy/pbr', [PbrController::class, 'index'])->name('policy.pbr');

    // Services (GET)
    Route::get('services/dhcp', [DhcpController::class, 'index'])->name('services.dhcp');
    Route::get('services/dhcp/static-mappings', [DhcpController::class, 'staticMappings'])->name('services.dhcp.static-mappings');
    Route::get('services/dhcp-leases', [DhcpLeaseController::class, 'index'])->name('services.dhcp-leases');
    Route::get('services/dhcp-leases/refresh', [DhcpLeaseController::class, 'refresh'])->name('services.dhcp-leases.refresh');
    Route::get('services/dns', [DnsController::class, 'index'])->name('services.dns');
    Route::get('services/dns/stats', [DnsController::class, 'stats'])->name('services.dns.stats');
    Route::get('services/ddns', [DdnsController::class, 'index'])->name('services.ddns');
    Route::get('services/ssh', [SshController::class, 'index'])->name('services.ssh');
    Route::get('services/snmp', [SnmpController::class, 'index'])->name('services.snmp');
    Route::get('services/lldp', [LldpController::class, 'index'])->name('services.lldp');
    Route::get('services/flow-accounting', [FlowAccountingController::class, 'index'])->name('services.flow-accounting');
    Route::get('services/load-balancing', [LoadBalancingController::class, 'index'])->name('services.load-balancing');
    Route::get('services/qos', [QosController::class, 'index'])->name('services.qos');

    // VPN (GET)
    Route::get('vpn/wireguard', [WireGuardController::class, 'index'])->name('vpn.wireguard');
    Route::get('vpn/wireguard/status', [WireGuardController::class, 'status'])->name('vpn.wireguard.status');
    Route::get('vpn/ipsec', [IpsecController::class, 'index'])->name('vpn.ipsec');
    Route::get('vpn/ipsec/status', [IpsecController::class, 'status'])->name('vpn.ipsec.status');
    Route::get('vpn/openvpn', [OpenVpnController::class, 'index'])->name('vpn.openvpn');

    // Network Management (GET)
    Route::get('network/bgp', [NetworkBgpController::class, 'index'])->name('network.bgp');
    Route::get('network/bgp/looking-glass', [NetworkBgpController::class, 'lookingGlass'])->name('network.bgp.looking-glass');
    Route::get('network/bgp/peer-routes', [NetworkBgpController::class, 'peerRoutes'])->name('network.bgp.peer-routes');
    Route::get('network/firewall', [NetworkFirewallController::class, 'index'])->name('network.firewall');
    Route::get('network/firewall/stats', [NetworkFirewallController::class, 'stats'])->name('network.firewall.stats');
    Route::get('network/firewall/conntrack', [NetworkFirewallController::class, 'conntrack'])->name('network.firewall.conntrack');
    Route::get('network/nat', [NetworkNatController::class, 'index'])->name('network.nat');
    Route::get('network/nat/stats', [NetworkNatController::class, 'stats'])->name('network.nat.stats');
    Route::get('network/vpn', [NetworkVpnController::class, 'index'])->name('network.vpn');
    Route::get('network/vpn/wireguard-status', [NetworkVpnController::class, 'wireguardStatus'])->name('network.vpn.wireguard-status');
    Route::get('network/vpn/ipsec-status', [NetworkVpnController::class, 'ipsecStatus'])->name('network.vpn.ipsec-status');

    // Config Management (GET)
    Route::get('config/history', [ConfigManagerController::class, 'history'])->name('config.history');
    Route::get('config/history/{revision}', [ConfigManagerController::class, 'showRevision'])->name('config.history.show');
    Route::get('config/editor', [ConfigManagerController::class, 'textEditor'])->name('config.editor');
    Route::get('config/backup', [BackupController::class, 'index'])->name('config.backup.index');
    Route::get('config/backup/snapshots/{id}', [BackupController::class, 'showSnapshot'])->name('config.backup.snapshot.show');
    Route::get('config/backup/compare', [BackupController::class, 'compareSnapshot'])->name('config.backup.compare');
    Route::get('config/backup-schedules', [BackupScheduleController::class, 'index'])->name('config.backup-schedules');
    Route::get('config/backup-schedules/logs', [BackupScheduleController::class, 'logs'])->name('config.backup-schedules.logs');

    // Config Templates (GET)
    Route::get('config/templates', [ConfigTemplateController::class, 'index'])->name('config.templates');
    Route::get('config/templates/{id}/preview', [ConfigTemplateController::class, 'preview'])->name('config.templates.preview');

    // Drift Detection (GET)
    Route::get('config/drift', [ConfigDriftController::class, 'index'])->name('config.drift');
    Route::get('config/drift/events', [ConfigDriftController::class, 'events'])->name('config.drift.events');

    // Change Requests (GET - all authenticated users)
    Route::get('change-requests', [ChangeRequestController::class, 'index'])->name('change-requests');
    Route::get('change-requests/{id}', [ChangeRequestController::class, 'show'])->name('change-requests.show');

    // Change Requests (create/delete - operators)
    Route::post('change-requests', [ChangeRequestController::class, 'store'])->name('change-requests.store');
    Route::delete('change-requests/{id}', [ChangeRequestController::class, 'destroy'])->name('change-requests.destroy');

    // Bulk Operations (GET)
    Route::get('bulk-operations', [BulkOperationController::class, 'index'])->name('bulk-operations');

    // PKI (GET)
    Route::get('pki', [PkiController::class, 'index'])->name('pki.index');

    // HA (GET)
    Route::get('ha/vrrp', [VrrpController::class, 'index'])->name('ha.vrrp');

    // Task Scheduler (GET)
    Route::get('system/scheduler', [TaskSchedulerController::class, 'index'])->name('system.scheduler');

    // System Images (GET)
    Route::get('system/images', [ImageController::class, 'index'])->name('system.images');

    // Terminal (GET)
    Route::get('terminal', [TerminalController::class, 'index'])->name('terminal');

    // Audit Log
    Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit.index');

    // CSV Exports
    Route::prefix('export')->group(function () {
        Route::get('audit-log', [ExportController::class, 'auditLog'])->name('export.audit-log');
        Route::get('alert-history', [ExportController::class, 'alertHistory'])->name('export.alert-history');
        Route::get('dhcp-leases', [ExportController::class, 'dhcpLeases'])->name('export.dhcp-leases');
        Route::get('route-table', [ExportController::class, 'routeTable'])->name('export.route-table');
        Route::get('interfaces', [ExportController::class, 'interfaces'])->name('export.interfaces');
        Route::get('node-inventory', [ExportController::class, 'nodeInventory'])->name('export.node-inventory');
    });

    // Network Map
    Route::get('network-map', [NetworkMapController::class, 'index'])->name('network-map');
    Route::get('network-map/data', [NetworkMapController::class, 'data'])->name('network-map.data');

    // IP Lookup (GET)
    Route::get('tools/ip-lookup', [IpLookupController::class, 'index'])->name('tools.ip-lookup');

    // Diagnostics (GET)
    Route::get('tools/diagnostics', [DiagnosticsController::class, 'index'])->name('tools.diagnostics');

    // Speed Test (GET)
    Route::get('tools/speed-test', [SpeedTestController::class, 'index'])->name('tools.speed-test');

    // WAN Timeline
    Route::get('wan-timeline', [WanTimelineController::class, 'index'])->name('wan-timeline');
    Route::get('wan-timeline/events', [WanTimelineController::class, 'events'])->name('wan-timeline.events');

    // Reports (GET)
    Route::get('reports/sla', [SlaReportController::class, 'index'])->name('reports.sla');
    Route::get('reports/sla/generate', [SlaReportController::class, 'generate'])->name('reports.sla.generate');
    Route::get('reports/sla/export', [SlaReportController::class, 'export'])->name('reports.sla.export');
    Route::get('reports/bandwidth', [BandwidthReportController::class, 'index'])->name('reports.bandwidth');
    Route::get('reports/bandwidth/generate', [BandwidthReportController::class, 'generate'])->name('reports.bandwidth.generate');
    Route::get('reports/bandwidth/export', [BandwidthReportController::class, 'export'])->name('reports.bandwidth.export');

    // Web Filtering (GET)
    Route::get('web-filtering/dashboard', [WebFilteringController::class, 'dashboard'])->name('web-filtering.dashboard');
    Route::get('web-filtering/dashboard/stats', [WebFilteringController::class, 'dashboardStats'])->name('web-filtering.dashboard.stats');
    Route::get('web-filtering/categories', [WebFilteringController::class, 'categories'])->name('web-filtering.categories');
    Route::get('web-filtering/categories/data', [WebFilteringController::class, 'categoriesData'])->name('web-filtering.categories.data');
    Route::get('web-filtering/logs', [WebFilteringController::class, 'logs'])->name('web-filtering.logs');
    Route::get('web-filtering/logs/data', [WebFilteringController::class, 'logsData'])->name('web-filtering.logs.data');

    // Application Control (GET)
    Route::get('applications', [ApplicationController::class, 'index'])->name('applications.dashboard');
    Route::get('applications/refresh', [ApplicationController::class, 'refresh'])->name('applications.refresh');
    Route::get('applications/policies', [ApplicationController::class, 'policies'])->name('applications.policies');

    // Git Backup (GET)
    Route::get('config/git-backup', [GitBackupController::class, 'index'])->name('config.git-backup');
    Route::get('config/git-backup/history', [GitBackupController::class, 'history'])->name('config.git-backup.history');

    // Alerting (GET)
    Route::get('alerting', [AlertController::class, 'index'])->name('alerting');
    Route::get('alerting/history', [AlertController::class, 'history'])->name('alerting.history');

    // Security Dashboard
    Route::get('security', [SecurityDashboardController::class, 'index'])->name('security');
    Route::get('security/refresh-suricata', [SecurityDashboardController::class, 'refreshSuricata'])->name('security.refresh-suricata');
    Route::get('security/refresh-crowdsec', [SecurityDashboardController::class, 'refreshCrowdsec'])->name('security.refresh-crowdsec');
    Route::get('security/widget', [SecurityDashboardController::class, 'widget'])->name('security.widget');

    // Scheduled Reboots (GET)
    Route::get('scheduled-reboots', [ScheduledRebootController::class, 'index'])->name('scheduled-reboots.index');

    // Webhook Endpoints (GET)
    Route::get('webhook-endpoints', [WebhookEndpointController::class, 'index'])->name('webhook-endpoints');
    Route::get('webhook-endpoints/{id}/logs', [WebhookEndpointController::class, 'logs'])->name('webhook-endpoints.logs');

    // Auto-Remediation (GET)
    Route::get('remediation', [RemediationController::class, 'index'])->name('remediation');
    Route::get('remediation/logs', [RemediationController::class, 'logs'])->name('remediation.logs');

    // Directory Services (AD/LDAP)
    Route::get('directory', [DirectoryController::class, 'index'])->name('directory.index');
    Route::get('directory/users', [DirectoryController::class, 'users'])->name('directory.users');
    Route::get('directory/users/fetch', [DirectoryController::class, 'fetchUsers'])->name('directory.fetch-users');
    Route::get('directory/groups', [DirectoryController::class, 'groups'])->name('directory.groups');
    Route::get('directory/policies', [GroupPolicyController::class, 'index'])->name('directory.policies');

    // Unified Log Viewer
    Route::get('logs', [LogViewerController::class, 'index'])->name('logs.index');
    Route::get('logs/data', [LogViewerController::class, 'logs'])->name('logs.data');
    Route::get('logs/stats', [LogViewerController::class, 'stats'])->name('logs.stats');
    Route::get('logs/export', [LogViewerController::class, 'export'])->name('logs.export');

    // Maintenance Windows
    Route::get('maintenance-windows', [MaintenanceWindowController::class, 'index'])->name('maintenance-windows.index');
    Route::post('maintenance-windows', [MaintenanceWindowController::class, 'store'])->name('maintenance-windows.store');
    Route::delete('maintenance-windows/{id}', [MaintenanceWindowController::class, 'destroy'])->name('maintenance-windows.destroy');

    // Notifications (bell)
    Route::get('notifications', [NotificationBellController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{id}/read', [NotificationBellController::class, 'markRead'])->name('notifications.read');
    Route::post('notifications/mark-all-read', [NotificationBellController::class, 'markAllRead'])->name('notifications.mark-all-read');

    // API Tokens (own account - all roles)
    Route::get('account/api-tokens', [ApiTokenController::class, 'index'])->name('account.api-tokens');
    Route::post('account/api-tokens', [ApiTokenController::class, 'store'])->name('account.api-tokens.store');
    Route::delete('account/api-tokens/{id}', [ApiTokenController::class, 'destroy'])->name('account.api-tokens.destroy');

    // Metrics (historical)
    Route::get('metrics/interface-history', [MetricsController::class, 'interfaceHistory'])->name('metrics.interface-history');
    Route::get('metrics/system-history', [MetricsController::class, 'systemHistory'])->name('metrics.system-history');

    // Account Security / Two-Factor Authentication (own account - all roles)
    Route::get('account/security', [TwoFactorController::class, 'setup'])->name('account.security');
    Route::post('account/security/totp', [TwoFactorController::class, 'enableTotp'])->name('account.security.totp.enable');
    Route::post('account/security/totp/confirm', [TwoFactorController::class, 'confirmTotp'])->name('account.security.totp.confirm');
    Route::post('account/security/duo', [TwoFactorController::class, 'enableDuo'])->name('account.security.duo.enable');
    Route::delete('account/security/2fa', [TwoFactorController::class, 'disable'])->name('account.security.2fa.disable');
    Route::get('account/security/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('account.security.recovery-codes');
    Route::post('account/security/recovery-codes/regenerate', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('account.security.recovery-codes.regenerate');

    // Push Notifications (Web Push)
    Route::get('push/vapid-key', [PushSubscriptionController::class, 'vapidPublicKey'])->name('push.vapid-key');
    Route::post('push/subscribe', [PushSubscriptionController::class, 'subscribe'])->name('push.subscribe');
    Route::post('push/unsubscribe', [PushSubscriptionController::class, 'unsubscribe'])->name('push.unsubscribe');

    // Session Management (own account - all roles)
    Route::get('account/sessions', [SessionController::class, 'index'])->name('account.sessions');
    Route::delete('account/sessions/{id}', [SessionController::class, 'destroy'])->name('account.sessions.destroy');
    Route::delete('account/sessions', [SessionController::class, 'destroyAll'])->name('account.sessions.destroy-all');

    // ── Node management (all authenticated users — ownership checked in controller) ──
    Route::post('nodes', [NodeController::class, 'store'])->name('nodes.store');
    Route::put('nodes/{node}', [NodeController::class, 'update'])->name('nodes.update');
    Route::delete('nodes/{node}', [NodeController::class, 'destroy'])->name('nodes.destroy');

    // ── Admin-only routes ────────────────────────────────────────
    Route::middleware('role:admin')->group(function () {
        Route::post('nodes/{node}/default', [NodeController::class, 'setDefault'])->name('nodes.default');

        // User management
        Route::post('system/users', [UserController::class, 'store'])->name('system.users.store');
        Route::put('system/users/{username}', [UserController::class, 'update'])->name('system.users.update');
        Route::delete('system/users/{username}', [UserController::class, 'destroy'])->name('system.users.destroy');

        // Setup / Bootstrap (write)
        Route::post('setup/generate', [SetupController::class, 'generateScript'])->name('setup.generate');

        // Change Requests (admin approve/reject/apply)
        Route::post('change-requests/{id}/approve', [ChangeRequestController::class, 'approve'])->name('change-requests.approve');
        Route::post('change-requests/{id}/reject', [ChangeRequestController::class, 'reject'])->name('change-requests.reject');
        Route::post('change-requests/{id}/apply', [ChangeRequestController::class, 'apply'])->name('change-requests.apply');

        // Feedback (admin view)
        Route::get('admin/feedback', [FeedbackController::class, 'list'])->name('admin.feedback');

        // Alerting channels (admin only)
        Route::post('alerting/channels', [AlertController::class, 'storeChannel'])->name('alerting.channels.store');
        Route::post('alerting/channels/{id}/test', [AlertController::class, 'testChannel'])->name('alerting.channels.test');
        Route::delete('alerting/channels/{id}', [AlertController::class, 'destroyChannel'])->name('alerting.channels.destroy');
    });

    // ── Operator routes (admin + operator) ───────────────────────
    Route::middleware('role:admin,operator')->group(function () {
        // IPAM (write)
        Route::post('ipam', [IpamController::class, 'store'])->name('ipam.store');
        Route::put('ipam/{id}', [IpamController::class, 'update'])->name('ipam.update');
        Route::delete('ipam/{id}', [IpamController::class, 'destroy'])->name('ipam.destroy');

        // System
        Route::put('system', [SystemController::class, 'update'])->name('system.update');
        Route::put('system/retention', [SystemController::class, 'updateRetention'])->name('system.retention.update');

        // Syslog
        Route::put('system/syslog', [SyslogController::class, 'update'])->name('system.syslog.update');

        // Conntrack
        Route::put('system/conntrack', [ConntrackController::class, 'update'])->name('system.conntrack.update');

        // Containers
        Route::post('system/containers', [ContainerController::class, 'store'])->name('system.containers.store');
        Route::delete('system/containers/{name}', [ContainerController::class, 'destroy'])->name('system.containers.destroy');

        // Interfaces (write)
        Route::post('interfaces/tunnels', [TunnelController::class, 'store'])->name('interfaces.tunnels.store');
        Route::put('interfaces/tunnels/{name}', [TunnelController::class, 'update'])->name('interfaces.tunnels.update');
        Route::delete('interfaces/tunnels/{name}', [TunnelController::class, 'destroy'])->name('interfaces.tunnels.destroy');
        Route::post('interfaces/vxlan', [VxlanController::class, 'store'])->name('interfaces.vxlan.store');
        Route::put('interfaces/vxlan/{name}', [VxlanController::class, 'update'])->name('interfaces.vxlan.update');
        Route::delete('interfaces/vxlan/{name}', [VxlanController::class, 'destroy'])->name('interfaces.vxlan.destroy');
        Route::post('interfaces/bridges', [BridgeController::class, 'store'])->name('interfaces.bridges.store');
        Route::put('interfaces/bridges/{name}', [BridgeController::class, 'update'])->name('interfaces.bridges.update');
        Route::delete('interfaces/bridges/{name}', [BridgeController::class, 'destroy'])->name('interfaces.bridges.destroy');
        Route::put('interfaces/{type}/{name}', [InterfaceController::class, 'update'])->name('interfaces.update');

        // Firewall (write)
        Route::post('firewall/groups', [FirewallController::class, 'storeGroup'])->name('firewall.groups.store');
        Route::delete('firewall/groups/{type}/{name}', [FirewallController::class, 'deleteGroup'])->name('firewall.groups.destroy');
        Route::post('firewall/{family}/{chain}', [RuleController::class, 'store'])->name('firewall.rules.store');
        Route::put('firewall/{family}/{chain}/{rule}', [RuleController::class, 'update'])->name('firewall.rules.update');
        Route::delete('firewall/{family}/{chain}/{rule}', [RuleController::class, 'destroy'])->name('firewall.rules.destroy');

        // NAT (write)
        Route::post('nat/source', [NatController::class, 'storeSource'])->name('nat.source.store');
        Route::post('nat/destination', [NatController::class, 'storeDestination'])->name('nat.destination.store');
        Route::put('nat/source/{rule}', [NatController::class, 'updateSource'])->name('nat.source.update');
        Route::put('nat/destination/{rule}', [NatController::class, 'updateDestination'])->name('nat.destination.update');
        Route::delete('nat/source/{rule}', [NatController::class, 'destroySource'])->name('nat.source.destroy');
        Route::delete('nat/destination/{rule}', [NatController::class, 'destroyDestination'])->name('nat.destination.destroy');

        // Routing (write)
        Route::post('routing/static', [StaticRouteController::class, 'store'])->name('routing.static.store');
        Route::delete('routing/static/{prefix}', [StaticRouteController::class, 'destroy'])->name('routing.static.destroy')->where('prefix', '.*');
        Route::put('routing/bgp', [BgpController::class, 'updateGeneral'])->name('routing.bgp.update');
        Route::post('routing/bgp/neighbors', [BgpController::class, 'storeNeighbor'])->name('routing.bgp.neighbors.store');
        Route::put('routing/bgp/neighbors/{neighbor}', [BgpController::class, 'updateNeighbor'])->name('routing.bgp.neighbors.update');
        Route::delete('routing/bgp/neighbors/{neighbor}', [BgpController::class, 'destroyNeighbor'])->name('routing.bgp.neighbors.destroy');
        Route::put('routing/ospf', [OspfController::class, 'update'])->name('routing.ospf.update');
        Route::post('routing/bfd', [BfdController::class, 'store'])->name('routing.bfd.store');
        Route::delete('routing/bfd/{peer}', [BfdController::class, 'destroy'])->name('routing.bfd.destroy');

        // Policy (write)
        Route::post('policy/route-maps', [PolicyController::class, 'storeRouteMap'])->name('policy.route-maps.store');
        Route::delete('policy/route-maps/{name}', [PolicyController::class, 'destroyRouteMap'])->name('policy.route-maps.destroy');
        Route::post('policy/prefix-lists', [PolicyController::class, 'storePrefixList'])->name('policy.prefix-lists.store');
        Route::delete('policy/prefix-lists/{name}', [PolicyController::class, 'destroyPrefixList'])->name('policy.prefix-lists.destroy');
        Route::post('policy/as-path-lists', [PolicyController::class, 'storeAsPathList'])->name('policy.as-path-lists.store');
        Route::delete('policy/as-path-lists/{name}', [PolicyController::class, 'destroyAsPathList'])->name('policy.as-path-lists.destroy');
        Route::post('policy/pbr', [PbrController::class, 'store'])->name('policy.pbr.store');
        Route::delete('policy/pbr/{family}/{name}', [PbrController::class, 'destroy'])->name('policy.pbr.destroy');

        // Config actions
        Route::post('config/commit', [ConfigController::class, 'commit'])->name('config.commit');
        Route::post('config/confirm', [ConfigController::class, 'confirm'])->name('config.confirm');
        Route::post('config/save', [ConfigController::class, 'save'])->name('config.save');
        Route::post('config/discard', [ConfigController::class, 'discard'])->name('config.discard');

        // Services (write)
        Route::put('services/dhcp', [DhcpController::class, 'update'])->name('services.dhcp.update');
        Route::post('services/dhcp/static-mappings', [DhcpController::class, 'storeStaticMapping'])->name('services.dhcp.static-mappings.store');
        Route::delete('services/dhcp/static-mappings', [DhcpController::class, 'destroyStaticMapping'])->name('services.dhcp.static-mappings.destroy');
        Route::put('services/dns', [DnsController::class, 'update'])->name('services.dns.update');
        Route::put('services/ddns', [DdnsController::class, 'update'])->name('services.ddns.update');
        Route::put('services/ssh', [SshController::class, 'update'])->name('services.ssh.update');
        Route::put('services/snmp', [SnmpController::class, 'update'])->name('services.snmp.update');
        Route::put('services/lldp', [LldpController::class, 'update'])->name('services.lldp.update');
        Route::put('services/flow-accounting', [FlowAccountingController::class, 'update'])->name('services.flow-accounting.update');
        Route::put('services/load-balancing', [LoadBalancingController::class, 'update'])->name('services.load-balancing.update');
        Route::post('services/qos', [QosController::class, 'store'])->name('services.qos.store');
        Route::delete('services/qos/{type}/{name}', [QosController::class, 'destroy'])->name('services.qos.destroy');

        // VPN (write)
        Route::post('vpn/wireguard/{interface}/peers', [WireGuardController::class, 'storePeer'])->name('vpn.wireguard.peers.store');
        Route::put('vpn/wireguard/{interface}/peers/{peer}', [WireGuardController::class, 'updatePeer'])->name('vpn.wireguard.peers.update');
        Route::delete('vpn/wireguard/{interface}/peers/{peer}', [WireGuardController::class, 'destroyPeer'])->name('vpn.wireguard.peers.destroy');
        Route::put('vpn/ipsec', [IpsecController::class, 'update'])->name('vpn.ipsec.update');
        Route::post('vpn/openvpn', [OpenVpnController::class, 'store'])->name('vpn.openvpn.store');
        Route::put('vpn/openvpn/{interface}', [OpenVpnController::class, 'update'])->name('vpn.openvpn.update');
        Route::delete('vpn/openvpn/{interface}', [OpenVpnController::class, 'destroy'])->name('vpn.openvpn.destroy');

        // Git Backup (write)
        Route::put('config/git-backup', [GitBackupController::class, 'update'])->name('config.git-backup.update');
        Route::post('config/git-backup/test', [GitBackupController::class, 'testConnection'])->name('config.git-backup.test');
        Route::post('config/git-backup/push', [GitBackupController::class, 'pushNow'])->name('config.git-backup.push');

        // Config Management (write)
        Route::post('config/compare', [ConfigManagerController::class, 'compare'])->name('config.compare');
        Route::post('config/editor', [ConfigManagerController::class, 'updateRaw'])->name('config.editor.update');
        Route::post('config/backup-quick', [ConfigManagerController::class, 'backup'])->name('config.backup-quick');

        // Backup & Restore (write)
        Route::post('config/backup/download', [BackupController::class, 'download'])->name('config.backup.download');
        Route::post('config/backup/upload', [BackupController::class, 'upload'])->name('config.backup.upload');
        Route::post('config/backup/export-remote', [BackupController::class, 'exportToRemote'])->name('config.backup.export-remote');
        Route::post('config/backup/import-remote', [BackupController::class, 'importFromRemote'])->name('config.backup.import-remote');
        Route::post('config/backup/snapshot', [BackupController::class, 'takeSnapshot'])->name('config.backup.snapshot');
        Route::post('config/backup/snapshots/{id}/restore', [BackupController::class, 'restoreSnapshot'])->name('config.backup.snapshot.restore');
        Route::delete('config/backup/snapshots/{id}', [BackupController::class, 'destroySnapshot'])->name('config.backup.snapshot.destroy');

        // Backup Schedules (write)
        Route::post('config/backup-schedules/destinations', [BackupScheduleController::class, 'storeDestination'])->name('config.backup-schedules.destinations.store');
        Route::post('config/backup-schedules/destinations/{id}/test', [BackupScheduleController::class, 'testDestination'])->name('config.backup-schedules.destinations.test');
        Route::delete('config/backup-schedules/destinations/{id}', [BackupScheduleController::class, 'destroyDestination'])->name('config.backup-schedules.destinations.destroy');
        Route::post('config/backup-schedules/schedules', [BackupScheduleController::class, 'storeSchedule'])->name('config.backup-schedules.schedules.store');
        Route::put('config/backup-schedules/schedules/{id}', [BackupScheduleController::class, 'updateSchedule'])->name('config.backup-schedules.schedules.update');
        Route::delete('config/backup-schedules/schedules/{id}', [BackupScheduleController::class, 'destroySchedule'])->name('config.backup-schedules.schedules.destroy');
        Route::post('config/backup-schedules/run-now', [BackupScheduleController::class, 'runNow'])->name('config.backup-schedules.run-now');

        // Drift Detection (write)
        Route::post('config/drift/baseline', [ConfigDriftController::class, 'createBaseline'])->name('config.drift.baseline.store');
        Route::delete('config/drift/baseline/{id}', [ConfigDriftController::class, 'deleteBaseline'])->name('config.drift.baseline.destroy');
        Route::post('config/drift/check', [ConfigDriftController::class, 'checkNow'])->name('config.drift.check');
        Route::post('config/drift/events/{id}/acknowledge', [ConfigDriftController::class, 'acknowledge'])->name('config.drift.acknowledge');

        // Config Templates (write)
        Route::post('config/templates', [ConfigTemplateController::class, 'store'])->name('config.templates.store');
        Route::put('config/templates/{id}', [ConfigTemplateController::class, 'update'])->name('config.templates.update');
        Route::delete('config/templates/{id}', [ConfigTemplateController::class, 'destroy'])->name('config.templates.destroy');
        Route::post('config/templates/{id}/apply', [ConfigTemplateController::class, 'apply'])->name('config.templates.apply');

        // Bulk Operations (write)
        Route::post('bulk-operations/execute', [BulkOperationController::class, 'execute'])->name('bulk-operations.execute');

        // PKI (write)
        Route::post('pki/generate', [PkiController::class, 'generate'])->name('pki.generate');
        Route::delete('pki/{type}/{name}', [PkiController::class, 'destroy'])->name('pki.destroy');

        // HA (write)
        Route::post('ha/vrrp', [VrrpController::class, 'store'])->name('ha.vrrp.store');
        Route::put('ha/vrrp/{group}', [VrrpController::class, 'update'])->name('ha.vrrp.update');
        Route::delete('ha/vrrp/{group}', [VrrpController::class, 'destroy'])->name('ha.vrrp.destroy');

        // Task Scheduler (write)
        Route::post('system/scheduler', [TaskSchedulerController::class, 'store'])->name('system.scheduler.store');
        Route::delete('system/scheduler/{name}', [TaskSchedulerController::class, 'destroy'])->name('system.scheduler.destroy');

        // System Images (write)
        Route::post('system/images/default', [ImageController::class, 'setDefault'])->name('system.images.default');
        Route::post('system/images/add', [ImageController::class, 'addFromUrl'])->name('system.images.add');
        Route::delete('system/images/{image}', [ImageController::class, 'delete'])->name('system.images.delete');

        // Terminal (write)
        Route::post('terminal/token', [TerminalController::class, 'token'])->name('terminal.token');

        // IP Lookup (write)
        Route::post('tools/ip-lookup', [IpLookupController::class, 'lookup'])->name('tools.ip-lookup.lookup');
        Route::post('tools/ip-whois', [IpLookupController::class, 'whois'])->name('tools.ip-lookup.whois');
        Route::post('tools/ip-scan', [IpLookupController::class, 'scanPublicIps'])->name('tools.ip-lookup.scan');

        // Diagnostics (write)
        Route::post('tools/diagnostics/ping', [DiagnosticsController::class, 'ping'])->name('tools.diagnostics.ping');
        Route::post('tools/diagnostics/traceroute', [DiagnosticsController::class, 'traceroute'])->name('tools.diagnostics.traceroute');

        // Speed Test (write)
        Route::post('tools/speed-test/run', [SpeedTestController::class, 'run'])->name('tools.speed-test.run');

        // Alerting (write - rules and actions)
        Route::post('alerting/rules', [AlertController::class, 'storeRule'])->name('alerting.rules.store');
        Route::put('alerting/rules/{id}', [AlertController::class, 'updateRule'])->name('alerting.rules.update');
        Route::delete('alerting/rules/{id}', [AlertController::class, 'destroyRule'])->name('alerting.rules.destroy');
        Route::post('alerting/history/{id}/acknowledge', [AlertController::class, 'acknowledge'])->name('alerting.acknowledge');
        Route::post('alerting/history/{id}/resolve', [AlertController::class, 'resolve'])->name('alerting.resolve');

        // Scheduled Reboots (write)
        Route::post('scheduled-reboots', [ScheduledRebootController::class, 'store'])->name('scheduled-reboots.store');
        Route::post('scheduled-reboots/{id}/cancel', [ScheduledRebootController::class, 'cancel'])->name('scheduled-reboots.cancel');

        // Webhook Endpoints (write)
        Route::post('webhook-endpoints', [WebhookEndpointController::class, 'store'])->name('webhook-endpoints.store');
        Route::put('webhook-endpoints/{id}', [WebhookEndpointController::class, 'update'])->name('webhook-endpoints.update');
        Route::delete('webhook-endpoints/{id}', [WebhookEndpointController::class, 'destroy'])->name('webhook-endpoints.destroy');

        // Auto-Remediation (write)
        Route::post('remediation', [RemediationController::class, 'store'])->name('remediation.store');
        Route::put('remediation/{id}', [RemediationController::class, 'update'])->name('remediation.update');
        Route::delete('remediation/{id}', [RemediationController::class, 'destroy'])->name('remediation.destroy');

        // Application Policies (write)
        Route::post('applications/policies', [ApplicationController::class, 'storePolicy'])->name('applications.policies.store');
        Route::put('applications/policies/{id}', [ApplicationController::class, 'updatePolicy'])->name('applications.policies.update');
        Route::delete('applications/policies/{id}', [ApplicationController::class, 'destroyPolicy'])->name('applications.policies.destroy');
        Route::post('applications/policies/{id}/toggle', [ApplicationController::class, 'togglePolicy'])->name('applications.policies.toggle');

        // Directory Services (write)
        Route::post('directory', [DirectoryController::class, 'store'])->name('directory.store');
        Route::put('directory/{server}', [DirectoryController::class, 'update'])->name('directory.update');
        Route::delete('directory/{server}', [DirectoryController::class, 'destroy'])->name('directory.destroy');
        Route::post('directory/{server}/test', [DirectoryController::class, 'testConnection'])->name('directory.test');
        Route::post('directory/{server}/sync', [DirectoryController::class, 'sync'])->name('directory.sync');

        // Group Policies (write)
        Route::post('directory/policies', [GroupPolicyController::class, 'store'])->name('directory.policies.store');
        Route::put('directory/policies/{policy}', [GroupPolicyController::class, 'update'])->name('directory.policies.update');
        Route::delete('directory/policies/{policy}', [GroupPolicyController::class, 'destroy'])->name('directory.policies.destroy');
        Route::post('directory/policies/{policy}/toggle', [GroupPolicyController::class, 'toggle'])->name('directory.policies.toggle');

        // Unified Log Viewer (write)
        Route::post('logs/collect', [LogViewerController::class, 'collect'])->name('logs.collect');
    });
});
