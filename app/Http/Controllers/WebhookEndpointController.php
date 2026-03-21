<?php

namespace App\Http\Controllers;

use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WebhookEndpointController extends Controller
{
    public function index(): Response
    {
        $endpoints = WebhookEndpoint::with('creator:id,name')
            ->orderByDesc('created_at')
            ->get();

        return Inertia::render('Webhooks/Index', [
            'endpoints' => $endpoints,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $rules = [
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|alpha_dash|unique:webhook_endpoints,slug',
            'secret' => 'nullable|string|max:255',
            'action_type' => 'required|in:create_alert,run_command,trigger_backup,custom',
            'action_config' => 'required|array',
            'enabled' => 'boolean',
        ];

        // Require HMAC secret for sensitive action types
        if (in_array($request->input('action_type'), ['run_command', 'trigger_backup'])) {
            $rules['secret'] = 'required|string|min:1|max:255';
        }

        $validated = $request->validate($rules);

        $endpoint = WebhookEndpoint::create([
            ...$validated,
            'created_by' => $request->user()->id,
        ]);

        $endpoint->load('creator:id,name');

        return response()->json($endpoint, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $endpoint = WebhookEndpoint::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'slug' => "sometimes|string|max:255|alpha_dash|unique:webhook_endpoints,slug,{$id}",
            'secret' => 'nullable|string|max:255',
            'action_type' => 'sometimes|in:create_alert,run_command,trigger_backup,custom',
            'action_config' => 'sometimes|array',
            'enabled' => 'sometimes|boolean',
        ]);

        $endpoint->update($validated);

        return response()->json($endpoint);
    }

    public function destroy(int $id): JsonResponse
    {
        $endpoint = WebhookEndpoint::findOrFail($id);
        $endpoint->delete();

        return response()->json(['message' => 'Endpoint deleted.']);
    }

    public function logs(int $id): JsonResponse
    {
        $endpoint = WebhookEndpoint::findOrFail($id);

        $logs = $endpoint->logs()
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return response()->json($logs);
    }
}
