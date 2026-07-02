<?php

namespace App\Services;

use App\Models\ApplicationTraffic;
use App\Models\Node;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NdpiService
{
    private string $baseUrl;
    private ?string $username;
    private ?string $password;
    private int $timeout;

    /**
     * Application category mapping for nDPI protocol IDs.
     */
    public const CATEGORIES = [
        'Streaming' => ['YouTube', 'Netflix', 'Twitch', 'Spotify', 'AppleTV', 'DisneyPlus', 'AmazonVideo', 'Hulu', 'DAZN', 'Vimeo', 'DailyMotion', 'SoundCloud'],
        'Social Media' => ['Facebook', 'Instagram', 'Twitter', 'TikTok', 'Snapchat', 'LinkedIn', 'Pinterest', 'Reddit', 'WhatsApp', 'Telegram', 'Signal', 'Discord', 'WeChat', 'Viber', 'Line'],
        'Business' => ['Microsoft365', 'Teams', 'Zoom', 'Slack', 'Salesforce', 'GoogleWorkspace', 'SAP', 'Oracle', 'Jira', 'Confluence', 'Dropbox', 'Box', 'OneDrive', 'GoogleDrive', 'SharePoint'],
        'Cloud' => ['AWS', 'Azure', 'GoogleCloud', 'Cloudflare', 'Akamai', 'Fastly', 'DigitalOcean'],
        'Web' => ['HTTP', 'HTTPS', 'HTTP_Proxy', 'QUIC', 'DNS', 'DoH', 'DoT'],
        'Email' => ['SMTP', 'IMAP', 'POP3', 'Gmail', 'Outlook', 'YahooMail'],
        'P2P' => ['BitTorrent', 'eDonkey', 'Gnutella', 'DirectConnect', 'Ares', 'Thunder'],
        'Gaming' => ['Steam', 'Xbox', 'PlayStation', 'Nintendo', 'EpicGames', 'Roblox', 'Minecraft', 'Fortnite'],
        'VPN/Tunnel' => ['OpenVPN', 'WireGuard', 'IPSec', 'PPTP', 'L2TP', 'Tor', 'Psiphon'],
        'File Transfer' => ['FTP', 'SFTP', 'SCP', 'SMB', 'NFS', 'WebDAV'],
        'Other' => ['Unknown', 'Unclassified'],
    ];

    public function __construct(
        string $host = '127.0.0.1',
        int $port = 3000,
        ?string $username = 'admin',
        ?string $password = 'admin',
        int $timeout = 15
    ) {
        $this->baseUrl = "http://{$host}:{$port}";
        $this->username = $username;
        $this->password = $password;
        $this->timeout = $timeout;
    }

    /**
     * Create NdpiService from node configuration.
     * Expects ntopng connection details in node metadata or system config.
     */
    public static function forNode(Node $node): self
    {
        $host = config('services.ntopng.host', $node->host);
        $port = (int) config('services.ntopng.port', 3000);
        $username = config('services.ntopng.username', 'admin');
        $password = config('services.ntopng.password', 'admin');

        return new self($host, $port, $username, $password);
    }

    /**
     * Test connectivity to ntopng.
     */
    public function test(): bool
    {
        try {
            $data = $this->get("/lua/rest/v2/get/ntopng/interfaces.lua");
            return !empty($data['rc_str']) && $data['rc_str'] === 'OK';
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get the default interface ID from ntopng.
     */
    public function getDefaultIfid(): int
    {
        $data = $this->get("/lua/rest/v2/get/ntopng/interfaces.lua");
        if (!empty($data['rsp'][0]['ifid'])) {
            return (int) $data['rsp'][0]['ifid'];
        }
        return 0; // fallback — ifid 0 is the system/combined view
    }

    /**
     * Fetch top applications by bandwidth from ntopng REST API.
     */
    public function getTopApplications(int $ifid = 0, int $limit = 20): array
    {
        try {
            // Get bytes data
            $byteResponse = $this->get("/lua/rest/v2/get/interface/l7/stats.lua", [
                'ifid' => $ifid,
                'ndpistats_mode' => 'sinceStartup',
            ]);

            // Get flow count data (shows more protocols)
            $countResponse = $this->get("/lua/rest/v2/get/interface/l7/stats.lua", [
                'ifid' => $ifid,
                'ndpistats_mode' => 'count',
            ]);

            $apps = [];

            // Merge both datasets
            if (!empty($byteResponse['rc_str']) && $byteResponse['rc_str'] === 'OK') {
                $rsp = $byteResponse['rsp'] ?? [];
                if (isset($rsp['labels']) && isset($rsp['series'])) {
                    foreach ($rsp['labels'] as $i => $label) {
                        if ($label === 'Other' || empty($label)) continue;
                        $apps[$label] = [
                            'application' => $label,
                            'category' => self::categorize($label),
                            'protocol' => null,
                            'bytes_sent' => 0,
                            'bytes_rcvd' => (int)($rsp['series'][$i] ?? 0),
                            'packets_sent' => 0,
                            'packets_rcvd' => 0,
                            'flows' => 0,
                        ];
                    }
                }
            }

            // Add flow counts from count mode
            if (!empty($countResponse['rc_str']) && $countResponse['rc_str'] === 'OK') {
                $rsp = $countResponse['rsp'] ?? [];
                if (isset($rsp['labels']) && isset($rsp['series'])) {
                    foreach ($rsp['labels'] as $i => $label) {
                        if ($label === 'Other' || empty($label)) continue;
                        if (isset($apps[$label])) {
                            $apps[$label]['flows'] = (int)($rsp['series'][$i] ?? 0);
                        } else {
                            $apps[$label] = [
                                'application' => $label,
                                'category' => self::categorize($label),
                                'protocol' => null,
                                'bytes_sent' => 0,
                                'bytes_rcvd' => 0,
                                'packets_sent' => 0,
                                'packets_rcvd' => 0,
                                'flows' => (int)($rsp['series'][$i] ?? 0),
                            ];
                        }
                    }
                }
            }

            // Sort by bytes descending
            $result = array_values($apps);
            usort($result, fn($a, $b) => $b['bytes_rcvd'] <=> $a['bytes_rcvd']);

            if (!empty($result)) {
                return $result;
            }

            return [];
        } catch (\Exception $e) {
            Log::warning("NdpiService: Failed to fetch top applications: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Fetch per-host (IP) application usage from ntopng.
     */
    public function getHostApplications(string $host, int $ifid = 0): array
    {
        try {
            $response = $this->get("/lua/rest/v2/get/host/l7/stats.lua", [
                'ifid' => $ifid,
                'host' => $host,
            ]);

            if (!empty($response['rc_str']) && $response['rc_str'] === 'OK') {
                return $this->normalizeApplicationData($response['rsp'] ?? []);
            }

            return [];
        } catch (\Exception $e) {
            Log::warning("NdpiService: Failed to fetch host applications for {$host}: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Fetch active flows with nDPI classification.
     */
    public function getActiveFlows(int $ifid = 0, int $limit = 50): array
    {
        try {
            $response = $this->get("/lua/rest/v2/get/flow/active.lua", [
                'ifid' => $ifid,
                'currentPage' => 1,
                'perPage' => $limit,
            ]);

            if (!empty($response['rc_str']) && $response['rc_str'] === 'OK') {
                return $response['rsp'] ?? [];
            }

            return [];
        } catch (\Exception $e) {
            Log::warning("NdpiService: Failed to fetch active flows: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Fetch interface traffic stats.
     */
    public function getInterfaceStats(int $ifid = 0): array
    {
        try {
            $response = $this->get("/lua/rest/v2/get/interface/data.lua", [
                'ifid' => $ifid,
            ]);

            if (!empty($response['rc_str']) && $response['rc_str'] === 'OK') {
                return $response['rsp'] ?? [];
            }

            return [];
        } catch (\Exception $e) {
            Log::warning("NdpiService: Failed to fetch interface stats: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Collect and store application traffic data for a node.
     */
    public function collectTrafficData(Node $node, int $ifid = 0): int
    {
        $apps = $this->getTopApplications($ifid, 100);
        $topTalkers = $this->getTopTalkers($ifid, 50);
        $now = now();
        $count = 0;

        foreach ($apps as $app) {
            ApplicationTraffic::create([
                'node_id' => $node->id,
                'sampled_at' => $now,
                'application' => $app['application'],
                'category' => $app['category'],
                'protocol' => $app['protocol'] ?? null,
                'bytes_in' => $app['bytes_rcvd'] ?? 0,
                'bytes_out' => $app['bytes_sent'] ?? 0,
                'packets_in' => $app['packets_rcvd'] ?? 0,
                'packets_out' => $app['packets_sent'] ?? 0,
                'flows' => $app['flows'] ?? 0,
                'metadata' => $app['metadata'] ?? null,
            ]);
            $count++;
        }

        // Store per-IP data from top talkers
        foreach ($topTalkers as $talker) {
            $ip = $talker['address'] ?? $talker['ip'] ?? null;
            if (!$ip) continue;

            $hostApps = $this->getHostApplications($ip, $ifid);
            foreach ($hostApps as $app) {
                ApplicationTraffic::create([
                    'node_id' => $node->id,
                    'sampled_at' => $now,
                    'application' => $app['application'],
                    'category' => $app['category'],
                    'src_ip' => $ip,
                    'bytes_in' => $app['bytes_rcvd'] ?? 0,
                    'bytes_out' => $app['bytes_sent'] ?? 0,
                    'packets_in' => $app['packets_rcvd'] ?? 0,
                    'packets_out' => $app['packets_sent'] ?? 0,
                    'flows' => $app['flows'] ?? 0,
                ]);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Get category for an application name.
     */
    public static function categorize(string $app): string
    {
        foreach (self::CATEGORIES as $category => $apps) {
            if (in_array($app, $apps, true)) {
                return $category;
            }
        }
        return 'Other';
    }

    /**
     * Generate demo data for demo nodes.
     */
    public static function demoData(): array
    {
        $apps = [
            ['application' => 'YouTube', 'category' => 'Streaming', 'bytes_sent' => 125829120, 'bytes_rcvd' => 2684354560, 'flows' => 45],
            ['application' => 'Facebook', 'category' => 'Social Media', 'bytes_sent' => 52428800, 'bytes_rcvd' => 314572800, 'flows' => 120],
            ['application' => 'Microsoft365', 'category' => 'Business', 'bytes_sent' => 209715200, 'bytes_rcvd' => 524288000, 'flows' => 85],
            ['application' => 'Netflix', 'category' => 'Streaming', 'bytes_sent' => 10485760, 'bytes_rcvd' => 1073741824, 'flows' => 12],
            ['application' => 'Teams', 'category' => 'Business', 'bytes_sent' => 157286400, 'bytes_rcvd' => 209715200, 'flows' => 65],
            ['application' => 'Instagram', 'category' => 'Social Media', 'bytes_sent' => 41943040, 'bytes_rcvd' => 524288000, 'flows' => 95],
            ['application' => 'Zoom', 'category' => 'Business', 'bytes_sent' => 314572800, 'bytes_rcvd' => 314572800, 'flows' => 22],
            ['application' => 'BitTorrent', 'category' => 'P2P', 'bytes_sent' => 1073741824, 'bytes_rcvd' => 2147483648, 'flows' => 350],
            ['application' => 'Steam', 'category' => 'Gaming', 'bytes_sent' => 5242880, 'bytes_rcvd' => 536870912, 'flows' => 8],
            ['application' => 'Spotify', 'category' => 'Streaming', 'bytes_sent' => 2097152, 'bytes_rcvd' => 104857600, 'flows' => 15],
            ['application' => 'HTTPS', 'category' => 'Web', 'bytes_sent' => 419430400, 'bytes_rcvd' => 838860800, 'flows' => 520],
            ['application' => 'DNS', 'category' => 'Web', 'bytes_sent' => 5242880, 'bytes_rcvd' => 10485760, 'flows' => 2500],
            ['application' => 'WhatsApp', 'category' => 'Social Media', 'bytes_sent' => 31457280, 'bytes_rcvd' => 62914560, 'flows' => 180],
            ['application' => 'AWS', 'category' => 'Cloud', 'bytes_sent' => 104857600, 'bytes_rcvd' => 209715200, 'flows' => 40],
            ['application' => 'TikTok', 'category' => 'Social Media', 'bytes_sent' => 20971520, 'bytes_rcvd' => 419430400, 'flows' => 55],
            ['application' => 'Slack', 'category' => 'Business', 'bytes_sent' => 62914560, 'bytes_rcvd' => 125829120, 'flows' => 75],
            ['application' => 'GoogleDrive', 'category' => 'Business', 'bytes_sent' => 209715200, 'bytes_rcvd' => 104857600, 'flows' => 30],
            ['application' => 'OpenVPN', 'category' => 'VPN/Tunnel', 'bytes_sent' => 524288000, 'bytes_rcvd' => 524288000, 'flows' => 5],
            ['application' => 'SMTP', 'category' => 'Email', 'bytes_sent' => 20971520, 'bytes_rcvd' => 10485760, 'flows' => 45],
            ['application' => 'SSH', 'category' => 'Other', 'bytes_sent' => 10485760, 'bytes_rcvd' => 5242880, 'flows' => 12],
        ];

        // Add some jitter
        foreach ($apps as &$app) {
            $jitter = rand(80, 120) / 100;
            $app['bytes_sent'] = (int) ($app['bytes_sent'] * $jitter);
            $app['bytes_rcvd'] = (int) ($app['bytes_rcvd'] * $jitter);
            $app['flows'] = max(1, (int) ($app['flows'] * $jitter));
        }

        return $apps;
    }

    /**
     * Generate demo top talkers data.
     */
    public static function demoTopTalkers(): array
    {
        return [
            ['ip' => '192.168.1.100', 'name' => 'john-laptop', 'bytes_sent' => 524288000, 'bytes_rcvd' => 2147483648, 'flows' => 450],
            ['ip' => '192.168.1.105', 'name' => 'sarah-desktop', 'bytes_sent' => 314572800, 'bytes_rcvd' => 1073741824, 'flows' => 280],
            ['ip' => '192.168.1.112', 'name' => 'dev-server', 'bytes_sent' => 1073741824, 'bytes_rcvd' => 536870912, 'flows' => 120],
            ['ip' => '192.168.1.50', 'name' => 'conference-room', 'bytes_sent' => 419430400, 'bytes_rcvd' => 419430400, 'flows' => 85],
            ['ip' => '192.168.1.88', 'name' => 'mike-phone', 'bytes_sent' => 52428800, 'bytes_rcvd' => 524288000, 'flows' => 200],
            ['ip' => '192.168.1.15', 'name' => 'nas-01', 'bytes_sent' => 2147483648, 'bytes_rcvd' => 104857600, 'flows' => 35],
            ['ip' => '192.168.1.201', 'name' => 'guest-device', 'bytes_sent' => 209715200, 'bytes_rcvd' => 838860800, 'flows' => 150],
            ['ip' => '192.168.1.77', 'name' => 'printer-lobby', 'bytes_sent' => 5242880, 'bytes_rcvd' => 2097152, 'flows' => 10],
            ['ip' => '192.168.1.140', 'name' => 'camera-dvr', 'bytes_sent' => 1610612736, 'bytes_rcvd' => 10485760, 'flows' => 8],
            ['ip' => '192.168.1.95', 'name' => 'admin-workstation', 'bytes_sent' => 157286400, 'bytes_rcvd' => 628277760, 'flows' => 320],
        ];
    }

    /**
     * Generate demo per-user application usage.
     */
    public static function demoUserApplications(): array
    {
        $users = [
            '192.168.1.100' => ['name' => 'john-laptop', 'apps' => ['YouTube' => 45, 'Teams' => 25, 'Slack' => 15, 'HTTPS' => 10, 'DNS' => 5]],
            '192.168.1.105' => ['name' => 'sarah-desktop', 'apps' => ['Microsoft365' => 40, 'Teams' => 20, 'Facebook' => 15, 'GoogleDrive' => 15, 'SMTP' => 10]],
            '192.168.1.112' => ['name' => 'dev-server', 'apps' => ['AWS' => 35, 'HTTPS' => 30, 'SSH' => 20, 'DNS' => 10, 'SMTP' => 5]],
            '192.168.1.50' => ['name' => 'conference-room', 'apps' => ['Zoom' => 60, 'Teams' => 25, 'HTTPS' => 10, 'DNS' => 5]],
            '192.168.1.88' => ['name' => 'mike-phone', 'apps' => ['TikTok' => 30, 'Instagram' => 25, 'WhatsApp' => 20, 'Spotify' => 15, 'HTTPS' => 10]],
        ];

        return $users;
    }

    /**
     * Generate demo bandwidth timeline data.
     */
    public static function demoBandwidthTimeline(): array
    {
        $timeline = [];
        $now = time();
        $apps = ['YouTube', 'Microsoft365', 'Facebook', 'BitTorrent', 'HTTPS', 'Teams'];
        $baseValues = [2500, 1500, 800, 3000, 1200, 900]; // MB

        for ($i = 23; $i >= 0; $i--) {
            $timestamp = $now - ($i * 3600);
            $hour = (int) date('G', $timestamp);
            // Simulate business hours pattern
            $multiplier = ($hour >= 8 && $hour <= 18) ? rand(80, 120) / 100 : rand(20, 50) / 100;
            // P2P higher at night
            $p2pMultiplier = ($hour >= 22 || $hour <= 6) ? rand(100, 150) / 100 : rand(10, 40) / 100;

            $point = [
                'timestamp' => date('Y-m-d H:i:s', $timestamp),
                'label' => date('H:i', $timestamp),
            ];

            foreach ($apps as $idx => $app) {
                $base = $baseValues[$idx];
                $m = $app === 'BitTorrent' ? $p2pMultiplier : $multiplier;
                $point[$app] = (int) ($base * $m * (rand(85, 115) / 100));
            }

            $timeline[] = $point;
        }

        return $timeline;
    }

    // --- Internal ---

    private $curlHandle = null;
    private bool $authenticated = false;

    private function getCurl(): \CurlHandle
    {
        if (!$this->curlHandle) {
            $this->curlHandle = curl_init();
            $cookieFile = tempnam(sys_get_temp_dir(), 'ntopng_');
            curl_setopt_array($this->curlHandle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_COOKIEJAR => $cookieFile,
                CURLOPT_COOKIEFILE => $cookieFile,
                CURLOPT_TIMEOUT => $this->timeout,
            ]);
        }
        return $this->curlHandle;
    }

    private function authenticate(): void
    {
        if ($this->authenticated) {
            return;
        }

        $ch = $this->getCurl();

        // Get login page (establishes session)
        curl_setopt_array($ch, [
            CURLOPT_URL => "{$this->baseUrl}/lua/login.lua",
            CURLOPT_HTTPGET => true,
            CURLOPT_POST => false,
        ]);
        curl_exec($ch);

        // Post login
        curl_setopt_array($ch, [
            CURLOPT_URL => "{$this->baseUrl}/authorize.html",
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'user' => $this->username ?? 'admin',
                'password' => $this->password ?? 'admin',
                'referer' => '',
            ]),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER => false,
        ]);
        curl_exec($ch);
        $this->authenticated = true;
    }

    private function get(string $endpoint, array $params = []): array
    {
        $this->authenticate();
        $ch = $this->getCurl();

        $query = $params ? '?' . http_build_query($params) : '';
        curl_setopt_array($ch, [
            CURLOPT_URL => "{$this->baseUrl}{$endpoint}{$query}",
            CURLOPT_HTTPGET => true,
            CURLOPT_POST => false,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        // If redirected to login, re-authenticate and retry
        if ($httpCode === 302 || $httpCode === 403) {
            $this->authenticated = false;
            $this->authenticate();
            curl_setopt($ch, CURLOPT_URL, "{$this->baseUrl}{$endpoint}{$query}");
            $response = curl_exec($ch);
        }

        return json_decode($response, true) ?? [];
    }

    public function __destruct()
    {
        if ($this->curlHandle) {
            curl_close($this->curlHandle);
        }
    }

    /**
     * Fetch top talkers (hosts by traffic) from ntopng.
     */
    public function getTopTalkers(int $ifid = 0, int $limit = 10): array
    {
        try {
            $response = $this->get("/lua/rest/v2/get/interface/host/list.lua", [
                'ifid' => $ifid,
                'currentPage' => 1,
                'perPage' => $limit,
                'sortColumn' => 'traffic',
                'sortOrder' => 'desc',
            ]);

            if (!empty($response['rc_str']) && $response['rc_str'] === 'OK') {
                $talkers = [];
                foreach (($response['rsp']['data'] ?? []) as $host) {
                    $talkers[] = [
                        'ip' => $host['ip'] ?? $host['key'] ?? 'unknown',
                        'name' => $host['name'] ?? $host['ip'] ?? '',
                        'bytes_sent' => $host['bytes_sent'] ?? $host['bytesSent'] ?? 0,
                        'bytes_rcvd' => $host['bytes_rcvd'] ?? $host['bytesRcvd'] ?? 0,
                        'flows' => $host['active_flows'] ?? $host['num_flows'] ?? 0,
                    ];
                }
                return $talkers;
            }
            return [];
        } catch (\Exception $e) {
            Log::warning("NdpiService: Failed to fetch top talkers: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Normalize ntopng chart format: {labels: [...], series: [...]}
     */
    private function normalizeChartData(array $data): array
    {
        $apps = [];
        $labels = $data['labels'] ?? [];
        $series = $data['series'] ?? [];

        foreach ($labels as $i => $label) {
            if ($label === 'Other' || empty($label)) continue;
            $bytes = $series[$i] ?? 0;
            $apps[] = [
                'application' => $label,
                'category' => self::categorize($label),
                'protocol' => null,
                'bytes_sent' => 0,
                'bytes_rcvd' => (int) $bytes,
                'packets_sent' => 0,
                'packets_rcvd' => 0,
                'flows' => 0,
            ];
        }

        // Sort by bytes descending
        usort($apps, fn($a, $b) => $b['bytes_rcvd'] <=> $a['bytes_rcvd']);

        return $apps;
    }

    private function normalizeApplicationData(array $data): array
    {
        $apps = [];
        foreach ($data as $item) {
            $appName = $item['label'] ?? $item['name'] ?? $item['l7proto'] ?? 'Unknown';
            $apps[] = [
                'application' => $appName,
                'category' => self::categorize($appName),
                'protocol' => $item['proto'] ?? null,
                'bytes_sent' => $item['bytes_sent'] ?? $item['bytes.sent'] ?? 0,
                'bytes_rcvd' => $item['bytes_rcvd'] ?? $item['bytes.rcvd'] ?? 0,
                'packets_sent' => $item['packets_sent'] ?? $item['packets.sent'] ?? 0,
                'packets_rcvd' => $item['packets_rcvd'] ?? $item['packets.rcvd'] ?? 0,
                'flows' => $item['num_flows'] ?? $item['flows'] ?? 0,
            ];
        }

        return $apps;
    }
}
