<?php

namespace App\Http\Controllers;

use App\Models\BackupDestination;
use App\Models\InAppNotification;
use App\Models\Node;
use App\Models\WebhookEndpoint;
use App\Models\WebhookLog;
use App\Services\BackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookReceiverController extends Controller
{
    public function receive(Request $request, string $slug): JsonResponse
    {
        $endpoint = WebhookEndpoint::where('slug', $slug)->first();

        if (!$endpoint || !$endpoint->enabled) {
            return response()->json(['error' => 'Not found'], 404);
        }

        // Verify HMAC signature if secret is set
        if ($endpoint->secret) {
            $signature = $request->header('X-Signature');
            $expected = hash_hmac('sha256', $request->getContent(), $endpoint->secret);

            if (!$signature || !hash_equals($expected, $signature)) {
                WebhookLog::create([
                    'endpoint_id' => $endpoint->id,
                    'payload' => $request->all(),
                    'headers' => $this->safeHeaders($request),
                    'source_ip' => $request->ip(),
                    'status' => 'rejected',
                    'response' => 'Invalid HMAC signature',
                    'created_at' => now(),
                ]);

                return response()->json(['error' => 'Invalid signature'], 401);
            }
        }

        $status = 'success';
        $response = null;

        try {
            $response = $this->executeAction($endpoint, $request->all());
        } catch (\Exception $e) {
            $status = 'failed';
            $response = $e->getMessage();
            Log::error('Webhook action failed', [
                'endpoint' => $endpoint->slug,
                'error' => $e->getMessage(),
            ]);
        }

        WebhookLog::create([
            'endpoint_id' => $endpoint->id,
            'payload' => $request->all(),
            'headers' => $this->safeHeaders($request),
            'source_ip' => $request->ip(),
            'status' => $status,
            'response' => $response,
            'created_at' => now(),
        ]);

        $endpoint->update([
            'last_triggered_at' => now(),
            'trigger_count' => $endpoint->trigger_count + 1,
        ]);

        return response()->json(['status' => 'ok']);
    }

    private function executeAction(WebhookEndpoint $endpoint, array $payload): ?string
    {
        return match ($endpoint->action_type) {
            'create_alert' => $this->createAlert($payload),
            'run_command' => $this->runCommand($endpoint->action_config, $payload),
            'trigger_backup' => $this->triggerBackup($endpoint->action_config),
            'custom' => 'Logged (custom endpoint)',
            default => 'Unknown action type',
        };
    }

    private function createAlert(array $payload): string
    {
        $title = $payload['title'] ?? $payload['subject'] ?? 'Webhook Alert';
        $message = $payload['message'] ?? $payload['body'] ?? $payload['text'] ?? json_encode($payload);
        $severity = $payload['severity'] ?? $payload['level'] ?? 'info';

        InAppNotification::create([
            'user_id' => null,
            'type' => 'webhook_alert',
            'title' => "[{$severity}] {$title}",
            'body' => $message,
            'link' => '/webhook-endpoints',
            'created_at' => now(),
        ]);

        return "Alert created: {$title}";
    }

    private function runCommand(array $config, array $payload): string
    {
        $nodeId = $config['node_id'] ?? null;
        if (!$nodeId) {
            return 'No node_id in action config';
        }

        $node = Node::find($nodeId);
        if (!$node) {
            return 'Node not found';
        }

        $commands = $config['commands'] ?? [];
        if (empty($commands)) {
            return 'No commands configured';
        }

        $client = $node->makeClient(30);

        $results = [];
        foreach ((array) $commands as $cmd) {
            $path = is_string($cmd) ? explode(' ', $cmd) : $cmd;
            $result = $client->show($path);
            $results[] = $result['data'] ?? 'OK';
        }

        return implode("\n", $results);
    }

    private function triggerBackup(array $config): string
    {
        $nodeId = $config['node_id'] ?? null;
        if (!$nodeId) {
            return 'No node_id in action config';
        }

        $node = Node::find($nodeId);
        if (!$node) {
            return 'Node not found';
        }

        $destination = BackupDestination::first();
        if (!$destination) {
            return 'No backup destination configured';
        }

        $backupService = app(BackupService::class);
        $log = $backupService->executeBackup($node, $destination, null, true);

        return "Backup triggered: {$log->status}";
    }

    private function safeHeaders(Request $request): array
    {
        $headers = [];
        $safe = ['content-type', 'user-agent', 'x-signature', 'x-forwarded-for', 'x-request-id'];
        foreach ($safe as $key) {
            if ($request->hasHeader($key)) {
                $headers[$key] = $request->header($key);
            }
        }
        return $headers;
    }
}
