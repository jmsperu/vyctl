<?php

namespace App\Services\Vyos;

use App\Services\Vyos\Exceptions\VyosConnectionException;
use App\Services\Vyos\Exceptions\VyosConfigException;
use Illuminate\Support\Facades\Http;

class VyosClient
{
    private string $baseUrl;
    private string $apiKey;
    private bool $verifySsl;
    private int $timeout;

    public function __construct(string $host, int $port, string $apiKey, bool $verifySsl = false, int $timeout = 30)
    {
        $this->baseUrl = "https://{$host}:{$port}";
        $this->apiKey = $apiKey;
        $this->verifySsl = $verifySsl;
        $this->timeout = $timeout;
    }

    // --- Retrieve / Show ---

    public function showConfig(?array $path = null): array
    {
        $data = ['op' => 'showConfig'];
        // VyOS 2026 always requires the path field
        $data['path'] = ($path !== null && $path !== ['']) ? $path : [];
        return $this->post('/retrieve', $data);
    }

    /**
     * Like showConfig but returns empty data instead of throwing on empty paths.
     */
    public function showConfigSafe(?array $path = null): array
    {
        try {
            return $this->showConfig($path);
        } catch (VyosConfigException $e) {
            if (str_contains($e->getMessage(), 'empty') || str_contains($e->getMessage(), 'not valid')) {
                return ['success' => true, 'data' => null, 'error' => null];
            }
            throw $e;
        }
    }

    public function returnValues(array $path): array
    {
        return $this->post('/retrieve', [
            'op' => 'returnValues',
            'path' => $path,
        ]);
    }

    public function returnValue(array $path): array
    {
        return $this->post('/retrieve', [
            'op' => 'returnValue',
            'path' => $path,
        ]);
    }

    public function exists(array $path): array
    {
        return $this->post('/retrieve', [
            'op' => 'exists',
            'path' => $path,
        ]);
    }

    // --- Show (operational) ---

    public function show(array $path): array
    {
        return $this->post('/show', ['op' => 'show', 'path' => $path]);
    }

    // --- Configure (auto-commits on this VyOS version) ---

    public function set(array $path, ?string $value = null): array
    {
        $data = ['op' => 'set', 'path' => $path];
        if ($value !== null) {
            $data['value'] = $value;
        }
        return $this->post('/configure', $data);
    }

    public function delete(array $path): array
    {
        return $this->post('/configure', ['op' => 'delete', 'path' => $path]);
    }

    public function comment(array $path, string $comment): array
    {
        return $this->post('/configure', [
            'op' => 'comment',
            'path' => $path,
            'value' => $comment,
        ]);
    }

    /**
     * On newer VyOS (2026 rolling), /configure auto-commits.
     * commit() just saves to disk via /config-file.
     */
    public function commit(?int $confirmMinutes = null): array
    {
        return $this->save();
    }

    public function confirm(): array
    {
        return ['success' => true, 'data' => 'Auto-committed', 'error' => null];
    }

    public function discard(): array
    {
        return ['success' => true, 'data' => 'No pending changes (auto-commit)', 'error' => null];
    }

    // --- Config file ---

    public function save(?string $file = null): array
    {
        $data = ['op' => 'save'];
        if ($file) {
            $data['file'] = $file;
        }
        return $this->post('/config-file', $data);
    }

    public function load(string $file): array
    {
        return $this->post('/config-file', ['op' => 'load', 'file' => $file]);
    }

    // --- Generate ---

    public function generate(array $path): array
    {
        return $this->post('/generate', ['op' => 'generate', 'path' => $path]);
    }

    public function traceroute(string $host): array
    {
        return $this->post('/traceroute', ['op' => 'traceroute', 'host' => $host]);
    }

    // --- Reset ---

    public function reset(array $path): array
    {
        return $this->post('/reset', ['op' => 'reset', 'path' => $path]);
    }

    // --- System ---

    public function reboot(): array
    {
        return $this->post('/reboot', ['op' => 'reboot']);
    }

    public function poweroff(): array
    {
        return $this->post('/poweroff', ['op' => 'poweroff']);
    }

    // --- Image ---

    public function imageAdd(string $url): array
    {
        return $this->post('/image', ['op' => 'add', 'url' => $url]);
    }

    public function imageDelete(string $name): array
    {
        return $this->post('/image', ['op' => 'delete', 'name' => $name]);
    }

    // --- Info (no auth) ---

    public function info(): array
    {
        try {
            $response = Http::withoutVerifying()
                ->timeout($this->timeout)
                ->get("{$this->baseUrl}/info");

            return $response->json() ?? [];
        } catch (\Exception $e) {
            throw new VyosConnectionException("Failed to connect: {$e->getMessage()}");
        }
    }

    // --- Internal ---

    private function post(string $endpoint, array $data, bool $isBatch = false): array
    {
        try {
            $http = Http::timeout($this->timeout)
                ->asMultipart();

            if (!$this->verifySsl) {
                $http = $http->withoutVerifying();
            }

            $parts = [
                ['name' => 'key', 'contents' => $this->apiKey],
                ['name' => 'data', 'contents' => json_encode($data)],
            ];

            $response = $http->post("{$this->baseUrl}{$endpoint}", $parts);

            $result = $response->json();

            // Handle HTTP errors with JSON body
            if (!$response->successful()) {
                $errorMsg = $result['error'] ?? $response->body();
                throw new VyosConfigException(trim($errorMsg));
            }

            if (!$result) {
                return ['success' => true, 'data' => $response->body()];
            }

            if (isset($result['success']) && !$result['success']) {
                throw new VyosConfigException(
                    trim($result['error'] ?? 'Unknown VyOS error')
                );
            }

            return $result;
        } catch (VyosConfigException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new VyosConnectionException("Failed to connect to VyOS: {$e->getMessage()}");
        }
    }

    public function test(): bool
    {
        try {
            $this->showConfig(['system', 'host-name']);
            return true;
        } catch (\Exception) {
            return false;
        }
    }
}
