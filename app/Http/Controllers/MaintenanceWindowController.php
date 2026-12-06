<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceWindow;
use App\Models\Node;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MaintenanceWindowController extends Controller
{
    public function index(): JsonResponse
    {
        $windows = $this->scopedWindows()
            ->with(['node:id,name', 'creator:id,name'])
            ->where('ends_at', '>=', now()->subDays(7))
            ->orderBy('starts_at', 'desc')
            ->get();

        return response()->json($windows);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->canWrite(), 403);

        $isAdmin = $request->user()->isAdmin();

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'node_id' => [$isAdmin ? 'nullable' : 'required', Rule::in($this->accessibleNodes()->pluck('id')->all())],
            'description' => 'nullable|string',
            'suppress_alerts' => 'boolean',
        ], [
            'node_id.required' => 'Choose a node. Only admins can create maintenance windows for all nodes.',
            'node_id.in' => 'Choose one of your own nodes.',
        ]);

        $window = MaintenanceWindow::create([
            ...$validated,
            'created_by' => $request->user()->id,
            'suppress_alerts' => $validated['suppress_alerts'] ?? true,
        ]);

        $window->load(['node:id,name', 'creator:id,name']);

        return response()->json($window, 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()->canWrite(), 403);

        $window = $this->editableWindows()->findOrFail($id);
        $window->delete();

        return response()->json(['message' => 'Maintenance window deleted']);
    }

    private function accessibleNodes(): Builder
    {
        return Node::accessibleBy(auth()->user());
    }

    /**
     * Windows for the user's nodes, plus windows for all nodes, which affect everyone.
     */
    private function scopedWindows(): Builder
    {
        return auth()->user()->isAdmin()
            ? MaintenanceWindow::query()
            : MaintenanceWindow::where(fn ($q) => $q->whereNull('node_id')
                ->orWhereIn('node_id', $this->accessibleNodes()->select('id')));
    }

    /**
     * A window for all nodes silences alerts for every team, so only admins may remove one.
     */
    private function editableWindows(): Builder
    {
        return auth()->user()->isAdmin()
            ? MaintenanceWindow::query()
            : MaintenanceWindow::whereIn('node_id', $this->accessibleNodes()->select('id'));
    }
}
