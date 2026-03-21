<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AlertHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $alerts = AlertHistory::with(['node:id,name', 'alertRule:id,name,severity'])
            ->orderByDesc('created_at')
            ->limit($request->input('limit', 100))
            ->get();

        return response()->json(['data' => $alerts]);
    }

    public function active(): JsonResponse
    {
        $alerts = AlertHistory::with(['node:id,name', 'alertRule:id,name,severity'])
            ->where('resolved', false)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $alerts]);
    }

    public function acknowledge(Request $request, int $id): JsonResponse
    {
        $alert = AlertHistory::findOrFail($id);

        if ($alert->acknowledged) {
            return response()->json(['message' => 'Alert already acknowledged'], 200);
        }

        $alert->update([
            'acknowledged' => true,
            'acknowledged_by' => auth()->id(),
            'acknowledged_at' => now(),
        ]);

        return response()->json([
            'message' => 'Alert acknowledged',
            'data' => $alert->fresh(),
        ]);
    }
}
