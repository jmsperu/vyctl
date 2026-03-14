<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ConfigController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Firewall\FirewallController;
use App\Http\Controllers\Firewall\RuleController;
use App\Http\Controllers\Interfaces\InterfaceController;
use App\Http\Controllers\Nat\NatController;
use App\Http\Controllers\NodeController;
use App\Http\Controllers\Policy\PolicyController;
use App\Http\Controllers\Routing\BgpController;
use App\Http\Controllers\Routing\OspfController;
use App\Http\Controllers\Routing\StaticRouteController;
use App\Http\Controllers\System\SystemController;
use App\Http\Controllers\Services\DhcpController;
use App\Http\Controllers\Services\DnsController;
use App\Http\Controllers\Services\SshController;
use App\Http\Controllers\Vpn\WireGuardController;
use App\Http\Controllers\Vpn\IpsecController;
use App\Http\Controllers\Config\ConfigManagerController;
use App\Http\Controllers\Pki\PkiController;
use App\Http\Controllers\HighAvailability\VrrpController;
use Illuminate\Support\Facades\Route;

// Auth
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

Route::post('logout', [LoginController::class, 'destroy'])->name('logout')->middleware('auth');

// App
Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    // Nodes
    Route::resource('nodes', NodeController::class)->except('show');
    Route::post('nodes/{node}/switch', [NodeController::class, 'switchNode'])->name('nodes.switch');
    Route::post('nodes/{node}/default', [NodeController::class, 'setDefault'])->name('nodes.default');

    // System
    Route::get('system', [SystemController::class, 'index'])->name('system.index');
    Route::put('system', [SystemController::class, 'update'])->name('system.update');

    // Interfaces
    Route::get('interfaces', [InterfaceController::class, 'index'])->name('interfaces.index');
    Route::get('interfaces/{type}/{name}', [InterfaceController::class, 'show'])->name('interfaces.show');
    Route::put('interfaces/{type}/{name}', [InterfaceController::class, 'update'])->name('interfaces.update');

    // Firewall
    Route::get('firewall', [FirewallController::class, 'index'])->name('firewall.index');
    Route::get('firewall/groups', [FirewallController::class, 'groups'])->name('firewall.groups');
    Route::post('firewall/groups', [FirewallController::class, 'storeGroup'])->name('firewall.groups.store');
    Route::delete('firewall/groups/{type}/{name}', [FirewallController::class, 'deleteGroup'])->name('firewall.groups.destroy');
    Route::get('firewall/{family}/{chain}', [RuleController::class, 'index'])->name('firewall.rules');
    Route::post('firewall/{family}/{chain}', [RuleController::class, 'store'])->name('firewall.rules.store');
    Route::put('firewall/{family}/{chain}/{rule}', [RuleController::class, 'update'])->name('firewall.rules.update');
    Route::delete('firewall/{family}/{chain}/{rule}', [RuleController::class, 'destroy'])->name('firewall.rules.destroy');

    // NAT
    Route::get('nat/source', [NatController::class, 'source'])->name('nat.source');
    Route::get('nat/destination', [NatController::class, 'destination'])->name('nat.destination');
    Route::post('nat/source', [NatController::class, 'storeSource'])->name('nat.source.store');
    Route::post('nat/destination', [NatController::class, 'storeDestination'])->name('nat.destination.store');
    Route::put('nat/source/{rule}', [NatController::class, 'updateSource'])->name('nat.source.update');
    Route::put('nat/destination/{rule}', [NatController::class, 'updateDestination'])->name('nat.destination.update');
    Route::delete('nat/source/{rule}', [NatController::class, 'destroySource'])->name('nat.source.destroy');
    Route::delete('nat/destination/{rule}', [NatController::class, 'destroyDestination'])->name('nat.destination.destroy');

    // Routing
    Route::get('routing/static', [StaticRouteController::class, 'index'])->name('routing.static');
    Route::post('routing/static', [StaticRouteController::class, 'store'])->name('routing.static.store');
    Route::delete('routing/static/{prefix}', [StaticRouteController::class, 'destroy'])->name('routing.static.destroy')->where('prefix', '.*');

    Route::get('routing/bgp', [BgpController::class, 'index'])->name('routing.bgp');
    Route::get('routing/bgp/neighbors', [BgpController::class, 'neighbors'])->name('routing.bgp.neighbors');
    Route::put('routing/bgp', [BgpController::class, 'updateGeneral'])->name('routing.bgp.update');
    Route::post('routing/bgp/neighbors', [BgpController::class, 'storeNeighbor'])->name('routing.bgp.neighbors.store');
    Route::put('routing/bgp/neighbors/{neighbor}', [BgpController::class, 'updateNeighbor'])->name('routing.bgp.neighbors.update');
    Route::delete('routing/bgp/neighbors/{neighbor}', [BgpController::class, 'destroyNeighbor'])->name('routing.bgp.neighbors.destroy');

    Route::get('routing/ospf', [OspfController::class, 'index'])->name('routing.ospf');
    Route::put('routing/ospf', [OspfController::class, 'update'])->name('routing.ospf.update');

    // Policy
    Route::get('policy/route-maps', [PolicyController::class, 'routeMaps'])->name('policy.route-maps');
    Route::post('policy/route-maps', [PolicyController::class, 'storeRouteMap'])->name('policy.route-maps.store');
    Route::delete('policy/route-maps/{name}', [PolicyController::class, 'destroyRouteMap'])->name('policy.route-maps.destroy');
    Route::get('policy/prefix-lists', [PolicyController::class, 'prefixLists'])->name('policy.prefix-lists');
    Route::post('policy/prefix-lists', [PolicyController::class, 'storePrefixList'])->name('policy.prefix-lists.store');
    Route::delete('policy/prefix-lists/{name}', [PolicyController::class, 'destroyPrefixList'])->name('policy.prefix-lists.destroy');
    Route::get('policy/as-path-lists', [PolicyController::class, 'asPathLists'])->name('policy.as-path-lists');
    Route::post('policy/as-path-lists', [PolicyController::class, 'storeAsPathList'])->name('policy.as-path-lists.store');
    Route::delete('policy/as-path-lists/{name}', [PolicyController::class, 'destroyAsPathList'])->name('policy.as-path-lists.destroy');

    // Config actions
    Route::post('config/commit', [ConfigController::class, 'commit'])->name('config.commit');
    Route::post('config/confirm', [ConfigController::class, 'confirm'])->name('config.confirm');
    Route::post('config/save', [ConfigController::class, 'save'])->name('config.save');
    Route::post('config/discard', [ConfigController::class, 'discard'])->name('config.discard');

    // Services
    Route::get('services/dhcp', [DhcpController::class, 'index'])->name('services.dhcp');
    Route::put('services/dhcp', [DhcpController::class, 'update'])->name('services.dhcp.update');
    Route::get('services/dns', [DnsController::class, 'index'])->name('services.dns');
    Route::put('services/dns', [DnsController::class, 'update'])->name('services.dns.update');
    Route::get('services/ssh', [SshController::class, 'index'])->name('services.ssh');
    Route::put('services/ssh', [SshController::class, 'update'])->name('services.ssh.update');

    // VPN
    Route::get('vpn/wireguard', [WireGuardController::class, 'index'])->name('vpn.wireguard');
    Route::post('vpn/wireguard/{interface}/peers', [WireGuardController::class, 'storePeer'])->name('vpn.wireguard.peers.store');
    Route::put('vpn/wireguard/{interface}/peers/{peer}', [WireGuardController::class, 'updatePeer'])->name('vpn.wireguard.peers.update');
    Route::delete('vpn/wireguard/{interface}/peers/{peer}', [WireGuardController::class, 'destroyPeer'])->name('vpn.wireguard.peers.destroy');
    Route::get('vpn/ipsec', [IpsecController::class, 'index'])->name('vpn.ipsec');
    Route::put('vpn/ipsec', [IpsecController::class, 'update'])->name('vpn.ipsec.update');

    // Config Management
    Route::get('config/history', [ConfigManagerController::class, 'history'])->name('config.history');
    Route::post('config/compare', [ConfigManagerController::class, 'compare'])->name('config.compare');
    Route::get('config/editor', [ConfigManagerController::class, 'textEditor'])->name('config.editor');
    Route::post('config/editor', [ConfigManagerController::class, 'updateRaw'])->name('config.editor.update');
    Route::post('config/backup', [ConfigManagerController::class, 'backup'])->name('config.backup');

    // PKI
    Route::get('pki', [PkiController::class, 'index'])->name('pki.index');
    Route::post('pki/generate', [PkiController::class, 'generate'])->name('pki.generate');
    Route::delete('pki/{type}/{name}', [PkiController::class, 'destroy'])->name('pki.destroy');

    // HA
    Route::get('ha/vrrp', [VrrpController::class, 'index'])->name('ha.vrrp');
    Route::post('ha/vrrp', [VrrpController::class, 'store'])->name('ha.vrrp.store');
    Route::put('ha/vrrp/{group}', [VrrpController::class, 'update'])->name('ha.vrrp.update');
    Route::delete('ha/vrrp/{group}', [VrrpController::class, 'destroy'])->name('ha.vrrp.destroy');
});
