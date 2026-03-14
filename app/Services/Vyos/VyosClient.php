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
        if ($path) {
            $data['path'] = $path;
        }
        return $this->post('/retrieve', $data);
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

    // --- Configure ---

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

    public function commit(?int $confirmMinutes = null): array
    {
        $data = ['op' => 'commit'];
        if ($confirmMinutes) {
            $data['confirm'] = $confirmMinutes;
        }
        return $this->post('/configure', $data);
    }

    public function confirm(): array
    {
        return $this->post('/configure', ['op' => 'confirm']);
    }

    public function discard(): array
    {
        return $this->post('/configure', ['op' => 'discard']);
    }

    // --- Batch configure (multiple operations in one request) ---

    public function configureBatch(array $operations): array
    {
        return $this->post('/configure', $operations, true);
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
                ['name' => 'data', 'contents' => json_encode($isBatch ? $data : $data)],
            ];

            $response = $http->post("{$this->baseUrl}{$endpoint}", $parts);

            if (!$response->successful()) {
                throw new VyosConfigException(
                    "VyOS API returned HTTP {$response->status()}: {$response->body()}"
                );
            }

            $result = $response->json();

            if (!$result) {
                return ['success' => true, 'data' => $response->body()];
            }

            if (isset($result['success']) && !$result['success']) {
                throw new VyosConfigException(
                    $result['error'] ?? 'Unknown VyOS error'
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
