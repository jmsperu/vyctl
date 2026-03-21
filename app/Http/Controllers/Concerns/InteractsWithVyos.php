<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AuditLog;
use App\Models\Node;
use App\Services\Vyos\DemoVyosClient;
use App\Services\Vyos\VyosClient;

trait InteractsWithVyos
{
    protected function getActiveNode(): ?Node
    {
        $user = auth()->user();
        $nodeId = session('active_node_id');
        $node = $nodeId ? Node::find($nodeId) : null;

        // Verify user has access via team membership
        if ($node && $user && !$user->isAdmin() && !$node->isOwnedBy($user)) {
            $node = null;
        }

        if (!$node && $user) {
            if ($user->isAdmin()) {
                $node = Node::getDefault();
            } else {
                $team = $user->currentTeam();
                $node = $team ? $team->nodes()->first() : null;
            }
        }

        return $node;
    }

    protected function makeClient(?Node $node = null): VyosClient
    {
        $node = $node ?? $this->getActiveNode();

        if ($node->is_demo) {
            return new DemoVyosClient();
        }

        return new VyosClient(
            $node->host,
            $node->port,
            $node->api_key,
            $node->verify_ssl
        );
    }

    /**
     * Fetch config at a path, returning null data if path is empty/unconfigured.
     * Automatically unwraps VyOS 2026 API extra key wrapping.
     */
    protected function getConfig(array $path): mixed
    {
        $data = $this->makeClient()->showConfigSafe($path)['data'] ?? null;
        if ($data === null) {
            return null;
        }
        return $this->unwrapConfig($data, $path);
    }

    /**
     * Apply config operations. Each op auto-commits on this VyOS version.
     * Then saves to disk.
     */
    protected function applyConfig(array $operations, int $confirmMinutes = 0): array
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

        // Save to disk after all operations
        $saveResult = $client->save();
        $this->audit($node, 'save', [], null, 'success');

        return [
            'results' => $results,
            'commit' => $saveResult,
        ];
    }

    protected function confirmCommit(): array
    {
        return ['success' => true, 'data' => 'Auto-committed'];
    }

    protected function saveConfig(): array
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $result = $client->save();
        $this->audit($node, 'save', [], null, 'success');
        return $result;
    }

    /**
     * Unwrap VyOS 2026 API config data that wraps results in an extra key
     * matching the last path element. For example, querying ['nat','source','rule']
     * returns {"rule": {"1": {...}}} instead of {"1": {...}}.
     */
    protected function unwrapConfig(mixed $data, array $path): mixed
    {
        if (!is_array($data) || empty($path)) {
            return $data;
        }
        $lastKey = end($path);
        if (count($data) === 1 && array_key_exists($lastKey, $data)) {
            return $data[$lastKey];
        }
        return $data;
    }

    protected function parseInterfaceList(string $output): array
    {
        if (empty($output)) {
            return [];
        }
        $lines = explode("\n", trim($output));
        $interfaces = [];
        foreach ($lines as $line) {
            if (empty(trim($line)) || str_starts_with(trim($line), '---') || str_starts_with(trim($line), 'Codes:')) {
                continue;
            }
            if (preg_match('/^Interface\s+IP\s+Address/i', trim($line))) {
                continue;
            }
            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)\s+(\S+)\s*(.*)?$/', $line, $m)) {
                $interfaces[] = ['name' => $m[1], 'state' => $m[6]];
            }
        }
        return $interfaces;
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
