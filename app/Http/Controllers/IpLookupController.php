<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;

class IpLookupController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        return Inertia::render('Tools/IpLookup', [
            'node' => $node?->only('id', 'name', 'host'),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $request->validate([
            'ips' => 'required|array|max:20',
            'ips.*' => 'required|ip',
        ]);

        $results = [];

        foreach ($request->input('ips') as $ip) {
            if ($this->isPrivateIp($ip)) {
                $results[] = [
                    'ip' => $ip,
                    'private' => true,
                    'org' => 'Private Network',
                    'asn' => null,
                    'country' => null,
                    'city' => null,
                    'hostname' => null,
                    'isp' => null,
                ];
                continue;
            }

            $cacheKey = 'ip_lookup_' . md5($ip);

            $info = Cache::remember($cacheKey, now()->addHours(24), function () use ($ip) {
                return $this->fetchIpInfo($ip);
            });

            $results[] = $info;
        }

        return response()->json(['results' => $results]);
    }

    public function whois(Request $request): JsonResponse
    {
        $request->validate([
            'ip' => 'required|ip',
        ]);

        $ip = $request->input('ip');

        if ($this->isPrivateIp($ip)) {
            return response()->json([
                'ip' => $ip,
                'private' => true,
                'org' => 'Private Network',
            ]);
        }

        $cacheKey = 'ip_whois_' . md5($ip);

        $info = Cache::remember($cacheKey, now()->addHours(24), function () use ($ip) {
            return $this->fetchIpInfo($ip);
        });

        return response()->json($info);
    }

    /**
     * Scan the active VyOS node config for all public IP addresses
     * found in interfaces, NAT rules, and BGP neighbors.
     */
    public function scanPublicIps(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node selected.'], 422);
        }

        $client = $this->makeClient($node);
        $publicIps = [];

        // 1. Scan interfaces for IP addresses
        try {
            $result = $client->showConfigSafe(['interfaces']);
            $ifaceData = $this->unwrapConfig($result['data'] ?? [], ['interfaces']);
            if (is_array($ifaceData)) {
                $this->extractIpsRecursive($ifaceData, $publicIps, 'interface');
            }
        } catch (\Exception $e) {
            // Skip if interfaces config unavailable
        }

        // 2. Scan NAT source rules
        try {
            $result = $client->showConfigSafe(['nat', 'source', 'rule']);
            $natData = $this->unwrapConfig($result['data'] ?? [], ['nat', 'source', 'rule']);
            if (is_array($natData)) {
                $this->extractIpsRecursive($natData, $publicIps, 'nat-source');
            }
        } catch (\Exception $e) {
            // Skip
        }

        // 3. Scan NAT destination rules
        try {
            $result = $client->showConfigSafe(['nat', 'destination', 'rule']);
            $natData = $this->unwrapConfig($result['data'] ?? [], ['nat', 'destination', 'rule']);
            if (is_array($natData)) {
                $this->extractIpsRecursive($natData, $publicIps, 'nat-destination');
            }
        } catch (\Exception $e) {
            // Skip
        }

        // 4. Scan BGP neighbors
        try {
            $result = $client->showConfigSafe(['protocols', 'bgp', 'neighbor']);
            $bgpNeighbors = $this->unwrapConfig($result['data'] ?? [], ['protocols', 'bgp', 'neighbor']);
            if (is_array($bgpNeighbors)) {
                foreach (array_keys($bgpNeighbors) as $neighborIp) {
                    if (filter_var($neighborIp, FILTER_VALIDATE_IP)) {
                        if (!$this->isPrivateIp($neighborIp)) {
                            $publicIps[$neighborIp] = 'bgp-neighbor';
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            // Skip
        }

        // 5. Scan static routes for next-hop IPs
        try {
            $result = $client->showConfigSafe(['protocols', 'static', 'route']);
            $staticData = $this->unwrapConfig($result['data'] ?? [], ['protocols', 'static', 'route']);
            if (is_array($staticData)) {
                $this->extractIpsRecursive($staticData, $publicIps, 'static-route');
            }
        } catch (\Exception $e) {
            // Skip
        }

        // Now look up all collected public IPs
        $results = [];
        foreach ($publicIps as $ip => $source) {
            $cacheKey = 'ip_lookup_' . md5($ip);
            $info = Cache::remember($cacheKey, now()->addHours(24), function () use ($ip) {
                return $this->fetchIpInfo($ip);
            });
            $info['source'] = $source;
            $results[] = $info;
        }

        return response()->json([
            'results' => $results,
            'total_found' => count($publicIps),
        ]);
    }

    /**
     * Recursively extract IP addresses from a VyOS config array.
     */
    private function extractIpsRecursive(array $data, array &$publicIps, string $source): void
    {
        foreach ($data as $key => $value) {
            // Check if the key itself is an IP address
            if (is_string($key) && filter_var($key, FILTER_VALIDATE_IP)) {
                if (!$this->isPrivateIp($key)) {
                    $publicIps[$key] = $source;
                }
            }

            // Check string values for IP addresses (with optional CIDR)
            if (is_string($value)) {
                // Match IPs, possibly with /prefix
                if (preg_match_all('/(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})(?:\/\d{1,2})?/', $value, $matches)) {
                    foreach ($matches[1] as $ip) {
                        if (filter_var($ip, FILTER_VALIDATE_IP) && !$this->isPrivateIp($ip)) {
                            $publicIps[$ip] = $source;
                        }
                    }
                }
            }

            // Recurse into nested arrays
            if (is_array($value)) {
                $this->extractIpsRecursive($value, $publicIps, $source);
            }
        }
    }

    private function fetchIpInfo(string $ip): array
    {
        // Try ipinfo.io first
        try {
            $response = Http::timeout(5)->get("https://ipinfo.io/{$ip}/json");

            if ($response->successful()) {
                $data = $response->json();

                // Parse ASN from org field (e.g., "AS64512 Example Networks")
                $asn = null;
                $org = $data['org'] ?? null;
                if ($org && preg_match('/^(AS\d+)\s+(.+)$/', $org, $m)) {
                    $asn = $m[1];
                    $org = $m[2];
                }

                return [
                    'ip' => $ip,
                    'private' => false,
                    'hostname' => $data['hostname'] ?? null,
                    'org' => $org,
                    'asn' => $asn,
                    'country' => $data['country'] ?? null,
                    'city' => $data['city'] ?? null,
                    'region' => $data['region'] ?? null,
                    'isp' => $org,
                    'loc' => $data['loc'] ?? null,
                ];
            }
        } catch (\Exception $e) {
            // Fall through to fallback
        }

        // Fallback: ip-api.com
        try {
            $response = Http::timeout(5)->get("http://ip-api.com/json/{$ip}?fields=status,message,country,countryCode,region,regionName,city,lat,lon,isp,org,as,asname,query,reverse");

            if ($response->successful()) {
                $data = $response->json();

                $asn = null;
                if (!empty($data['as']) && preg_match('/^(AS\d+)/', $data['as'], $m)) {
                    $asn = $m[1];
                }

                return [
                    'ip' => $ip,
                    'private' => false,
                    'hostname' => $data['reverse'] ?? null,
                    'org' => $data['org'] ?? null,
                    'asn' => $asn,
                    'country' => $data['countryCode'] ?? null,
                    'countryName' => $data['country'] ?? null,
                    'city' => $data['city'] ?? null,
                    'region' => $data['regionName'] ?? null,
                    'isp' => $data['isp'] ?? null,
                    'loc' => isset($data['lat'], $data['lon']) ? "{$data['lat']},{$data['lon']}" : null,
                    'lat' => $data['lat'] ?? null,
                    'lon' => $data['lon'] ?? null,
                ];
            }
        } catch (\Exception $e) {
            // Both failed
        }

        return [
            'ip' => $ip,
            'private' => false,
            'hostname' => null,
            'org' => null,
            'asn' => null,
            'country' => null,
            'city' => null,
            'region' => null,
            'isp' => null,
            'loc' => null,
            'error' => 'Lookup failed',
        ];
    }

    private function isPrivateIp(string $ip): bool
    {
        // Check for private/reserved ranges
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }
        return false;
    }
}
