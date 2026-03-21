<?php

namespace App\Http\Controllers;

use App\Models\ScheduledReboot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduledRebootController extends Controller
{
    public function index(): JsonResponse
    {
        $reboots = ScheduledReboot::with(['node:id,name', 'creator:id,name'])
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
            'node_id' => 'required|exists:nodes,id',
            'scheduled_at' => 'required|date|after:now',
            'reason' => 'nullable|string|max:1000',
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
        $reboot = ScheduledReboot::findOrFail($id);

        if ($reboot->status !== 'pending') {
            return response()->json(['message' => 'Only pending reboots can be cancelled.'], 422);
        }

        $reboot->update(['status' => 'cancelled']);

        return response()->json(['message' => 'Reboot cancelled.']);
    }
}
