<?php

namespace App\Services\Vyos;

use App\Services\DemoDataService;

/**
 * Drop-in replacement for VyosClient that returns realistic mock data.
 * Used for demo nodes so the app works without a real VyOS router.
 */
class DemoVyosClient extends VyosClient
{
    private array $sessionConfig;

    public function __construct()
    {
        // Don't call parent — we never make real HTTP calls
        $this->sessionConfig = session('demo_config', DemoDataService::config());
    }

    public function showConfig(?array $path = null): array
    {
        $config = $this->sessionConfig;

        if ($path && count($path) > 0) {
            foreach ($path as $segment) {
                if (is_array($config) && array_key_exists($segment, $config)) {
                    $config = $config[$segment];
                } else {
                    return ['success' => true, 'data' => null, 'error' => null];
                }
            }
        }

        return ['success' => true, 'data' => $config, 'error' => null];
    }

    public function showConfigSafe(?array $path = null): array
    {
        return $this->showConfig($path);
    }

    public function show(array $path): array
    {
        $key = implode(' ', $path);

        $data = match (true) {
            $key === 'version' => DemoDataService::version(),
            str_contains($key, 'uptime') => DemoDataService::uptime(),
            str_contains($key, 'memory') => DemoDataService::memory(),
            str_contains($key, 'cpu') => DemoDataService::cpu(),
            str_contains($key, 'storage') => DemoDataService::storage(),
            $key === 'interfaces' => DemoDataService::interfaces(),
            str_contains($key, 'route') => DemoDataService::routes(),
            str_contains($key, 'conntrack') => DemoDataService::conntrack(),
            str_contains($key, 'wireguard') => DemoDataService::wireguard(),
            str_contains($key, 'bgp') => DemoDataService::bgpSummary(),
            str_contains($key, 'ipsec') => DemoDataService::ipsecSa(),
            str_contains($key, 'dhcp') && str_contains($key, 'lease') => DemoDataService::dhcpLeases(),
            str_contains($key, 'log') => DemoDataService::log(),
            default => '',
        };

        return ['success' => true, 'data' => $data, 'error' => null];
    }

    public function set(array $path, ?string $value = null): array
    {
        // Walk into the config tree and set the value
        $config = &$this->sessionConfig;
        $lastKey = array_pop($path);

        foreach ($path as $segment) {
            if (!isset($config[$segment]) || !is_array($config[$segment])) {
                $config[$segment] = [];
            }
            $config = &$config[$segment];
        }

        $config[$lastKey] = $value ?? [];
        session(['demo_config' => $this->sessionConfig]);

        return ['success' => true, 'data' => null, 'error' => null];
    }

    public function delete(array $path): array
    {
        $config = &$this->sessionConfig;
        $lastKey = array_pop($path);

        foreach ($path as $segment) {
            if (!isset($config[$segment]) || !is_array($config[$segment])) {
                return ['success' => true, 'data' => null, 'error' => null];
            }
            $config = &$config[$segment];
        }

        unset($config[$lastKey]);
        session(['demo_config' => $this->sessionConfig]);

        return ['success' => true, 'data' => null, 'error' => null];
    }

    public function commit(?int $confirmMinutes = null): array
    {
        return ['success' => true, 'data' => 'Configuration saved (demo)', 'error' => null];
    }

    public function save(?string $file = null): array
    {
        return ['success' => true, 'data' => 'Saving configuration to /config/config.boot (demo)', 'error' => null];
    }

    public function generate(array $path): array
    {
        $key = implode(' ', $path);

        if (str_contains($key, 'wireguard')) {
            return ['success' => true, 'data' => 'dEm0K3y1nB4s364EnC0d1nGfOrW1r3Gu4rDk3yP41r=', 'error' => null];
        }

        return ['success' => true, 'data' => 'Command executed (demo)', 'error' => null];
    }

    public function returnValues(array $path): array
    {
        $result = $this->showConfig($path);
        $data = $result['data'];
        if (is_array($data)) {
            return ['success' => true, 'data' => array_values($data), 'error' => null];
        }

        return ['success' => true, 'data' => $data ? [$data] : [], 'error' => null];
    }

    public function returnValue(array $path): array
    {
        $result = $this->showConfig($path);
        $data = $result['data'];

        return ['success' => true, 'data' => is_array($data) ? json_encode($data) : (string) $data, 'error' => null];
    }

    public function exists(array $path): array
    {
        $result = $this->showConfig($path);

        return ['success' => true, 'data' => $result['data'] !== null, 'error' => null];
    }

    public function test(): bool
    {
        return true;
    }

    public function reboot(): array
    {
        return ['success' => false, 'data' => null, 'error' => 'Reboot disabled in demo mode'];
    }

    public function poweroff(): array
    {
        return ['success' => false, 'data' => null, 'error' => 'Poweroff disabled in demo mode'];
    }

    public function reset(array $path): array
    {
        return ['success' => true, 'data' => 'Reset executed (demo)', 'error' => null];
    }

    public function info(): array
    {
        return ['software' => ['version' => '1.4.1'], 'hardware' => ['model' => 'QEMU KVM']];
    }
}
