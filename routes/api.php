<?php

use App\Http\Controllers\Api\V1\NodeApiController;
use App\Http\Controllers\Api\V1\InterfaceApiController;
use App\Http\Controllers\Api\V1\FirewallApiController;
use App\Http\Controllers\Api\V1\SystemApiController;
use App\Http\Controllers\Api\V1\AlertApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['api.token', 'throttle:api'])->group(function () {
    // Nodes
    Route::get('nodes', [NodeApiController::class, 'index'])->middleware('api.token:nodes:read');
    Route::get('nodes/{node}', [NodeApiController::class, 'show'])->middleware('api.token:nodes:read');
    Route::get('nodes/{node}/status', [NodeApiController::class, 'status'])->middleware('api.token:nodes:read');

    // Interfaces
    Route::get('nodes/{node}/interfaces', [InterfaceApiController::class, 'index'])->middleware('api.token:interfaces:read');

    // System
    Route::get('nodes/{node}/system', [SystemApiController::class, 'info'])->middleware('api.token:system:read');
    Route::get('nodes/{node}/routes', [SystemApiController::class, 'routes'])->middleware('api.token:system:read');
    Route::get('nodes/{node}/connections', [SystemApiController::class, 'connections'])->middleware('api.token:system:read');

    // Firewall
    Route::get('nodes/{node}/firewall', [FirewallApiController::class, 'index'])->middleware('api.token:firewall:read');

    // Alerts
    Route::get('alerts', [AlertApiController::class, 'index'])->middleware('api.token:alerts:read');
    Route::get('alerts/active', [AlertApiController::class, 'active'])->middleware('api.token:alerts:read');
    Route::post('alerts/{id}/acknowledge', [AlertApiController::class, 'acknowledge'])->middleware('api.token:alerts:write');
});
