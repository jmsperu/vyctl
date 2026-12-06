<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ScopesToTokenOwner;
use App\Http\Controllers\Controller;
use App\Models\AlertHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertApiController extends Controller
{
    use ScopesToTokenOwner;

    private const MAX_LIMIT = 500;

    private function scopedAlerts()
    {
        $query = AlertHistory::with(['node:id,name', 'alertRule:id,name,severity']);

        // Admins also see alerts that are not tied to a node.
        return auth()->user()->isAdmin()
            ? $query
            : $query->whereIn('node_id', $this->accessibleNodes()->select('id'));
    }

    public function index(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->input('limit', 100), 1), self::MAX_LIMIT);

        $alerts = $this->scopedAlerts()
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return response()->json(['data' => $alerts]);
    }

    public function active(): JsonResponse
    {
        $alerts = $this->scopedAlerts()
            ->where('resolved', false)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $alerts]);
    }

    public function acknowledge(Request $request, int $id): JsonResponse
    {
        $alert = $this->scopedAlerts()->findOrFail($id);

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
