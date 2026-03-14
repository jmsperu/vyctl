<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AuditLog;
use App\Models\Node;
use App\Services\Vyos\VyosClient;

trait InteractsWithVyos
{
    protected function getActiveNode(): ?Node
    {
        $nodeId = session('active_node_id');
        return $nodeId ? Node::find($nodeId) : Node::getDefault();
    }

    protected function makeClient(?Node $node = null): VyosClient
    {
        $node = $node ?? $this->getActiveNode();

        return new VyosClient(
            $node->host,
            $node->port,
            $node->api_key,
            $node->verify_ssl
        );
    }

    protected function applyConfig(array $operations, int $confirmMinutes = 3): array
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $results = [];

        foreach ($operations as $op) {
            if ($op['action'] === 'set') {
                $results[] = $client->set($op['path'], $op['value'] ?? null);
            } elseif ($op['action'] === 'delete') {
                $results[] = $client->delete($op['path']);
            }

            $this->audit($node, $op['action'], $op['path'], $op['value'] ?? null);
        }

        $commitResult = $client->commit($confirmMinutes);
        $this->audit($node, 'commit', [], null, 'success');

        return [
            'results' => $results,
            'commit' => $commitResult,
            'confirm_required' => $confirmMinutes > 0,
        ];
    }

    protected function confirmCommit(): array
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $result = $client->confirm();
        $this->audit($node, 'confirm', [], null, 'success');
        return $result;
    }

    protected function saveConfig(): array
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $result = $client->save();
        $this->audit($node, 'save', [], null, 'success');
        return $result;
    }

    protected function audit(Node $node, string $action, array $path = [], ?string $value = null, string $status = 'success', ?string $error = null): void
    {
        AuditLog::create([
            'user_id' => auth()->id(),
            'node_id' => $node->id,
            'action' => $action,
            'path' => $path,
            'value' => $value,
            'status' => $status,
            'error_message' => $error,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
