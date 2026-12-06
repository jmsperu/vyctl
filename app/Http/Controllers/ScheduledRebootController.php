<?php

namespace App\Http\Controllers;

use App\Models\Node;
use App\Models\ScheduledReboot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScheduledRebootController extends Controller
{
    public function index(): JsonResponse
    {
        $reboots = $this->scopedReboots()->with(['node:id,name', 'creator:id,name'])
            ->where(function ($q) {
                $q->where('status', 'pending')
                    ->orWhere('created_at', '>=', now()->subDays(7));
            })
            ->orderByDesc('scheduled_at')
            ->limit(100)
            ->get();

        return response()->json($reboots);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'node_id' => ['required', Rule::in($this->accessibleNodes()->pluck('id')->all())],
            'scheduled_at' => 'required|date|after:now',
            'reason' => 'nullable|string|max:1000',
        ], [
            'node_id.in' => 'Choose one of your own nodes.',
        ]);

        $reboot = ScheduledReboot::create([
            ...$validated,
            'created_by' => $request->user()->id,
            'status' => 'pending',
        ]);

        $reboot->load(['node:id,name', 'creator:id,name']);

        return response()->json($reboot, 201);
    }

    public function cancel(int $id): JsonResponse
    {
        $reboot = $this->scopedReboots()->findOrFail($id);

        if ($reboot->status !== 'pending') {
            return response()->json(['message' => 'Only pending reboots can be cancelled.'], 422);
        }

        $reboot->update(['status' => 'cancelled']);

        return response()->json(['message' => 'Reboot cancelled.']);
    }

    private function accessibleNodes(): Builder
    {
        return Node::accessibleBy(auth()->user());
    }

    private function scopedReboots(): Builder
    {
        return auth()->user()->isAdmin()
            ? ScheduledReboot::query()
            : ScheduledReboot::whereIn('node_id', $this->accessibleNodes()->select('id'));
    }
}
