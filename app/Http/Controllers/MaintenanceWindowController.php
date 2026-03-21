<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaintenanceWindowController extends Controller
{
    public function index(): JsonResponse
    {
        $windows = MaintenanceWindow::with(['node:id,name', 'creator:id,name'])
            ->where('ends_at', '>=', now()->subDays(7))
            ->orderBy('starts_at', 'desc')
            ->get();

        return response()->json($windows);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'node_id' => 'nullable|exists:nodes,id',
            'description' => 'nullable|string',
            'suppress_alerts' => 'boolean',
        ]);

        $window = MaintenanceWindow::create([
            ...$validated,
            'created_by' => $request->user()->id,
            'suppress_alerts' => $validated['suppress_alerts'] ?? true,
        ]);

        $window->load(['node:id,name', 'creator:id,name']);

        return response()->json($window, 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $window = MaintenanceWindow::findOrFail($id);
        $window->delete();

        return response()->json(['message' => 'Maintenance window deleted']);
    }
}
