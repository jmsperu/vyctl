<?php

namespace App\Services;

use App\Models\Node;
use App\Models\WebProxyLog;
use App\Services\Vyos\VyosClient;

class SquidService
{
    /**
     * Fetch and parse Squid access.log from a VyOS node.
     * Uses the VyOS show command to retrieve recent log entries.
     */
    public function fetchLogs(Node $node, int $lines = 500): array
    {
        $client = $node->makeClient();

        try {
            // Try fetching Squid access log via VyOS operational command
            $result = $client->show(['log', 'tail', (string) $lines]);
            $rawOutput = $result['data'] ?? '';

            // Filter for Squid/SquidGuard related lines
            $allLines = explode("\n", trim($rawOutput));
            $squidLines = array_filter($allLines, function ($line) {
                return str_contains($line, 'squid') ||
                       str_contains($line, 'squidGuard') ||
                       preg_match('/^\d+\.\d+\s+\d+\s+/', $line); // native Squid log format
            });

            return $this->parseAccessLog(implode("\n", $squidLines));
        } catch (\Exception $e) {
            // Fallback: try reading Squid access.log directly via generate command
            try {
                $result = $client->generate(['webproxy', 'show-log']);
                return $this->parseAccessLog($result['data'] ?? '');
            } catch (\Exception $e2) {
                return [];
            }
        }
    }

    /**
     * Parse Squid access.log format.
     *
     * Native Squid log format:
     * timestamp elapsed client action/code size method URL ident hierarchy/from content-type
     * Example:
     * 1711234567.123    200 192.168.1.100 TCP_MISS/200 15234 GET http://example.com/page - DIRECT/93.184.216.34 text/html
     *
     * SquidGuard deny format includes DENIED entries.
     */
    public function parseAccessLog(string $output): array
    {
        if (empty(trim($output))) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $entries = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (empty($trimmed)) {
                continue;
            }

            // Try native Squid access.log format
            if (preg_match('/^(\d+\.\d+)\s+(\d+)\s+(\S+)\s+(\S+)\/(\d{3})\s+(\d+)\s+(\S+)\s+(\S+)\s+(\S+)\s+\S+\s*(\S*)/', $trimmed, $m)) {
                $timestamp = (float) $m[1];
                $durationMs = (int) $m[2];
                $clientIp = $m[3];
                $squidAction = $m[4]; // e.g., TCP_MISS, TCP_DENIED
                $httpStatus = (int) $m[5];
                $bytes = (int) $m[6];
                $method = $m[7];
                $url = $m[8];
                $username = $m[9] === '-' ? null : $m[9];
                $contentType = !empty($m[10]) && $m[10] !== '-' ? $m[10] : null;

                // Determine action (allow/block) from Squid action code
                $action = 'allow';
                if (str_contains($squidAction, 'DENIED') || $httpStatus === 403) {
                    $action = 'block';
                }

                // Extract domain from URL
                $domain = $this->extractDomain($url);

                // Detect category from SquidGuard tags if present
                $category = null;
                if (preg_match('/\[([^\]]+)\]/', $trimmed, $catMatch)) {
                    $category = $catMatch[1];
                }

                $entries[] = [
                    'logged_at' => date('Y-m-d H:i:s', (int) $timestamp),
                    'client_ip' => $clientIp,
                    'username' => $username,
                    'domain' => $domain,
                    'url' => $url,
                    'http_method' => $method,
                    'http_status' => $httpStatus,
                    'bytes' => $bytes,
                    'action' => $action,
                    'category' => $category,
                    'content_type' => $contentType,
                    'duration_ms' => $durationMs,
                ];
            }
        }

        return $entries;
    }

    /**
     * Persist parsed log entries into the database.
     */
    public function storeLogs(Node $node, array $entries): int
    {
        $stored = 0;

        foreach ($entries as $entry) {
            // Avoid duplicates based on timestamp + client_ip + url
            $exists = WebProxyLog::where('node_id', $node->id)
                ->where('logged_at', $entry['logged_at'])
                ->where('client_ip', $entry['client_ip'])
                ->where('url', $entry['url'])
                ->exists();

            if (!$exists) {
                WebProxyLog::create(array_merge($entry, ['node_id' => $node->id]));
                $stored++;
            }
        }

        return $stored;
    }

    /**
     * Get the web proxy configuration from a VyOS node.
     */
    public function getProxyConfig(Node $node): ?array
    {
        $client = $node->makeClient();

        try {
            $result = $client->showConfigSafe(['service', 'webproxy']);
            return $result['data'] ?? null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get SquidGuard URL filtering categories and policies.
     */
    public function getUrlFilterConfig(Node $node): ?array
    {
        $client = $node->makeClient();

        try {
            $result = $client->showConfigSafe(['service', 'webproxy', 'url-filtering', 'squidguard']);
            return $result['data'] ?? null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Extract domain from a URL string.
     */
    protected function extractDomain(string $url): string
    {
        // Handle CONNECT method URLs (just host:port)
        if (preg_match('/^([^:\/]+)(:\d+)?$/', $url, $m)) {
            return $m[1];
        }

        $parsed = parse_url($url);
        return $parsed['host'] ?? $url;
    }

    /**
     * Generate demo web proxy log data for demo nodes.
     */
    public static function demoLogs(): array
    {
        $domains = [
            'google.com', 'youtube.com', 'facebook.com', 'twitter.com', 'reddit.com',
            'github.com', 'stackoverflow.com', 'amazon.com', 'netflix.com', 'linkedin.com',
            'instagram.com', 'tiktok.com', 'wikipedia.org', 'microsoft.com', 'apple.com',
            'cloudflare.com', 'zoom.us', 'slack.com', 'dropbox.com', 'spotify.com',
        ];

        $blockedDomains = [
            'malware-site.com', 'phishing-example.net', 'adult-content.xxx',
            'gambling-site.bet', 'torrent-downloads.io',
        ];

        $categories = [
            'social_media' => ['facebook.com', 'twitter.com', 'instagram.com', 'tiktok.com', 'linkedin.com'],
            'streaming' => ['youtube.com', 'netflix.com', 'spotify.com'],
            'productivity' => ['github.com', 'stackoverflow.com', 'slack.com', 'zoom.us'],
            'shopping' => ['amazon.com'],
            'search' => ['google.com'],
            'reference' => ['wikipedia.org'],
            'technology' => ['microsoft.com', 'apple.com', 'cloudflare.com', 'dropbox.com'],
            'malware' => ['malware-site.com'],
            'phishing' => ['phishing-example.net'],
            'adult' => ['adult-content.xxx'],
            'gambling' => ['gambling-site.bet'],
            'p2p' => ['torrent-downloads.io'],
        ];

        $clientIps = [
            '192.168.1.101', '192.168.1.102', '192.168.1.103', '192.168.1.104',
            '192.168.1.105', '192.168.1.110', '192.168.1.115', '192.168.1.120',
            '10.0.1.50', '10.0.1.51', '10.0.1.52',
        ];

        $usernames = [null, null, null, 'jsmith', 'ajones', 'bwilliams', 'mgarcia', 'dlee'];

        $methods = ['GET', 'GET', 'GET', 'GET', 'POST', 'HEAD', 'CONNECT'];

        $logs = [];

        for ($i = 0; $i < 200; $i++) {
            $isBlocked = rand(1, 20) === 1;
            $domain = $isBlocked
                ? $blockedDomains[array_rand($blockedDomains)]
                : $domains[array_rand($domains)];

            $category = null;
            foreach ($categories as $cat => $catDomains) {
                if (in_array($domain, $catDomains)) {
                    $category = $cat;
                    break;
                }
            }

            $action = $isBlocked ? 'block' : 'allow';
            $httpStatus = $isBlocked ? 403 : (rand(1, 10) === 1 ? 304 : 200);
            $bytes = $isBlocked ? 0 : rand(500, 500000);
            $method = $methods[array_rand($methods)];

            $logs[] = [
                'logged_at' => now()->subMinutes(rand(0, 1440))->format('Y-m-d H:i:s'),
                'client_ip' => $clientIps[array_rand($clientIps)],
                'username' => $usernames[array_rand($usernames)],
                'domain' => $domain,
                'url' => "https://{$domain}/" . ($method === 'CONNECT' ? '' : 'page/' . rand(1, 999)),
                'http_method' => $method,
                'http_status' => $httpStatus,
                'bytes' => $bytes,
                'action' => $action,
                'category' => $category,
                'content_type' => $isBlocked ? null : 'text/html',
                'duration_ms' => rand(5, 3000),
            ];
        }

        // Sort by logged_at descending
        usort($logs, fn ($a, $b) => strcmp($b['logged_at'], $a['logged_at']));

        return $logs;
    }

    /**
     * Generate demo SquidGuard category configuration.
     */
    public static function demoCategories(): array
    {
        return [
            [
                'name' => 'social_media',
                'description' => 'Social Media Sites',
                'domains_count' => 245,
                'action' => 'allow',
                'examples' => ['facebook.com', 'twitter.com', 'instagram.com', 'tiktok.com', 'linkedin.com'],
            ],
            [
                'name' => 'adult',
                'description' => 'Adult Content',
                'domains_count' => 18432,
                'action' => 'block',
                'examples' => ['adult-content.xxx'],
            ],
            [
                'name' => 'malware',
                'description' => 'Known Malware Sites',
                'domains_count' => 52891,
                'action' => 'block',
                'examples' => ['malware-site.com'],
            ],
            [
                'name' => 'phishing',
                'description' => 'Phishing & Fraud',
                'domains_count' => 31204,
                'action' => 'block',
                'examples' => ['phishing-example.net'],
            ],
            [
                'name' => 'gambling',
                'description' => 'Gambling Sites',
                'domains_count' => 8721,
                'action' => 'block',
                'examples' => ['gambling-site.bet'],
            ],
            [
                'name' => 'p2p',
                'description' => 'Peer-to-Peer / Torrents',
                'domains_count' => 3412,
                'action' => 'block',
                'examples' => ['torrent-downloads.io'],
            ],
            [
                'name' => 'streaming',
                'description' => 'Video & Music Streaming',
                'domains_count' => 892,
                'action' => 'allow',
                'examples' => ['youtube.com', 'netflix.com', 'spotify.com'],
            ],
            [
                'name' => 'productivity',
                'description' => 'Productivity & Development',
                'domains_count' => 1543,
                'action' => 'allow',
                'examples' => ['github.com', 'stackoverflow.com', 'slack.com'],
            ],
            [
                'name' => 'shopping',
                'description' => 'Online Shopping',
                'domains_count' => 4210,
                'action' => 'allow',
                'examples' => ['amazon.com', 'ebay.com'],
            ],
            [
                'name' => 'search',
                'description' => 'Search Engines',
                'domains_count' => 156,
                'action' => 'allow',
                'examples' => ['google.com', 'bing.com', 'duckduckgo.com'],
            ],
        ];
    }

    /**
     * Generate demo proxy dashboard stats.
     */
    public static function demoDashboardStats(): array
    {
        return [
            'total_requests' => rand(45000, 65000),
            'blocked_requests' => rand(1200, 3500),
            'total_bandwidth' => rand(5000000000, 15000000000), // bytes
            'unique_clients' => rand(25, 60),
            'top_domains' => [
                ['domain' => 'google.com', 'requests' => rand(5000, 8000), 'bytes' => rand(200000000, 500000000)],
                ['domain' => 'youtube.com', 'requests' => rand(3000, 6000), 'bytes' => rand(2000000000, 5000000000)],
                ['domain' => 'github.com', 'requests' => rand(2000, 4000), 'bytes' => rand(100000000, 300000000)],
                ['domain' => 'facebook.com', 'requests' => rand(1500, 3000), 'bytes' => rand(150000000, 400000000)],
                ['domain' => 'stackoverflow.com', 'requests' => rand(1000, 2500), 'bytes' => rand(50000000, 150000000)],
                ['domain' => 'amazon.com', 'requests' => rand(800, 2000), 'bytes' => rand(100000000, 250000000)],
                ['domain' => 'reddit.com', 'requests' => rand(800, 1800), 'bytes' => rand(80000000, 200000000)],
                ['domain' => 'twitter.com', 'requests' => rand(600, 1500), 'bytes' => rand(60000000, 150000000)],
                ['domain' => 'microsoft.com', 'requests' => rand(500, 1200), 'bytes' => rand(50000000, 120000000)],
                ['domain' => 'cloudflare.com', 'requests' => rand(400, 1000), 'bytes' => rand(30000000, 80000000)],
            ],
            'top_clients' => [
                ['client_ip' => '192.168.1.101', 'username' => 'jsmith', 'requests' => rand(3000, 5000), 'bytes' => rand(500000000, 1500000000)],
                ['client_ip' => '192.168.1.102', 'username' => 'ajones', 'requests' => rand(2500, 4500), 'bytes' => rand(400000000, 1200000000)],
                ['client_ip' => '192.168.1.103', 'username' => null, 'requests' => rand(2000, 4000), 'bytes' => rand(300000000, 1000000000)],
                ['client_ip' => '10.0.1.50', 'username' => 'bwilliams', 'requests' => rand(1800, 3500), 'bytes' => rand(250000000, 800000000)],
                ['client_ip' => '192.168.1.104', 'username' => 'mgarcia', 'requests' => rand(1500, 3000), 'bytes' => rand(200000000, 700000000)],
                ['client_ip' => '192.168.1.110', 'username' => null, 'requests' => rand(1000, 2500), 'bytes' => rand(150000000, 500000000)],
                ['client_ip' => '10.0.1.51', 'username' => 'dlee', 'requests' => rand(800, 2000), 'bytes' => rand(100000000, 400000000)],
                ['client_ip' => '192.168.1.115', 'username' => null, 'requests' => rand(600, 1500), 'bytes' => rand(80000000, 300000000)],
            ],
            'blocked_categories' => [
                ['category' => 'malware', 'count' => rand(500, 1200)],
                ['category' => 'phishing', 'count' => rand(300, 800)],
                ['category' => 'adult', 'count' => rand(200, 600)],
                ['category' => 'gambling', 'count' => rand(100, 400)],
                ['category' => 'p2p', 'count' => rand(50, 200)],
            ],
            'timeline' => self::demoTimeline(),
        ];
    }

    /**
     * Generate demo timeline data (hourly request counts for last 24h).
     */
    public static function demoTimeline(): array
    {
        $timeline = [];
        for ($i = 23; $i >= 0; $i--) {
            $hour = now()->subHours($i);
            $isWorkHours = $hour->hour >= 8 && $hour->hour <= 18;
            $baseRequests = $isWorkHours ? rand(2000, 4000) : rand(200, 800);

            $timeline[] = [
                'hour' => $hour->format('Y-m-d H:00'),
                'allowed' => $baseRequests,
                'blocked' => (int) ($baseRequests * rand(2, 8) / 100),
            ];
        }

        return $timeline;
    }
}
