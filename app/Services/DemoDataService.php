<?php

namespace App\Services;

class DemoDataService
{
    public static function version(): string
    {
        return <<<'EOT'
Version:          VyOS 1.4.1
Release train:    sagitta
Built by:         autobuild@vyos.net
Built on:         Mon Jan 13 14:31:07 UTC 2025
Build UUID:       a1b2c3d4-e5f6-7890-abcd-ef1234567890
Build commit ID:  abc123def456

Architecture:     x86_64
Boot via:         installed image
System type:      KVM guest

Hardware vendor:  QEMU
Hardware model:   Standard PC (Q35 + ICH9, 2009)
Hardware S/N:
Hardware UUID:    12345678-abcd-efgh-ijkl-123456789abc

Copyright:        VyOS maintainers and contributors
EOT;
    }

    public static function uptime(): string
    {
        $days = rand(10, 90);
        $hours = rand(0, 23);
        $mins = rand(0, 59);
        $load1 = rand(5, 25);
        $load5 = rand(3, 20);
        $load15 = rand(2, 15);

        return <<<EOT
 Up {$days} days, {$hours} hours, {$mins} minutes
 Load averages:
  1  minute:   {$load1}%
  5  minute:   {$load5}%
  15 minute:   {$load15}%
EOT;
    }

    public static function memory(): string
    {
        $total = 4096;
        $used = rand(1200, 2800);
        $free = $total - $used;
        $buffers = rand(50, 200);
        $cached = rand(300, 800);

        return <<<EOT
Total:   {$total} MB
Used:    {$used} MB
Free:    {$free} MB
Buffers: {$buffers} MB
Cached:  {$cached} MB
EOT;
    }

    public static function cpu(): string
    {
        $user = rand(5, 30);
        $system = rand(2, 15);
        $idle = 100 - $user - $system;

        return <<<EOT
%Cpu(s):  {$user}.0 us,  {$system}.0 sy,  0.0 ni, {$idle}.0 id,  0.0 wa,  0.0 hi,  0.3 si,  0.0 st
CPU(s):   2
EOT;
    }

    public static function interfaces(): string
    {
        return <<<'EOT'
Codes: S - State, L - Link, u - Up, D - Down, A - Admin Down
Interface        IP Address         S/L  Description
---------        ----------         ---  -----------
eth0             203.0.113.1/24     u/u  WAN
eth1             10.0.1.1/24        u/u  LAN
eth2             10.0.2.1/24        u/u  DMZ
eth3             -                  u/D  SPARE
lo               127.0.0.1/8        u/u
wg0              10.10.0.1/24       u/u  WireGuard-HQ
EOT;
    }

    public static function routes(): string
    {
        return <<<'EOT'
Codes: K - kernel route, C - connected, S - static, R - RIP,
       O - OSPF, I - IS-IS, B - BGP, E - EIGRP, N - NHRP,
       T - Table, v - VNC, V - VNC-Direct, A - Babel, F - PBR,
       f - OpenFabric,
       > - selected route, * - FIB route, q - queued, r - rejected, b - backup
       t - trapped, o - offload failure

S>* 0.0.0.0/0 [1/0] via 203.0.113.254, eth0, weight 1, 00:45:12
C>* 10.0.1.0/24 is directly connected, eth1, 30d12h15m
C>* 10.0.2.0/24 is directly connected, eth2, 30d12h15m
C>* 10.10.0.0/24 is directly connected, wg0, 15d03h22m
B>* 172.16.0.0/16 [20/0] via 10.10.0.2, wg0, weight 1, 02:15:33
B>* 192.168.0.0/16 [20/0] via 10.10.0.3, wg0, weight 1, 02:15:33
C>* 203.0.113.0/24 is directly connected, eth0, 30d12h15m
EOT;
    }

    public static function storage(): string
    {
        return <<<'EOT'
Filesystem      Size  Used Avail Use% Mounted on
/dev/sda1        20G  4.2G   15G  22% /
tmpfs           2.0G     0  2.0G   0% /dev/shm
tmpfs           2.0G  8.6M  2.0G   1% /run
EOT;
    }

    public static function conntrack(): string
    {
        return <<<'EOT'
tcp      6 431999 ESTABLISHED src=10.0.1.100 dst=203.0.113.50 sport=52314 dport=443 src=203.0.113.50 dst=10.0.1.100 sport=443 dport=52314 [ASSURED] mark=0 use=1
tcp      6 299 ESTABLISHED src=10.0.1.101 dst=93.184.216.34 sport=48832 dport=80 src=93.184.216.34 dst=10.0.1.101 sport=80 dport=48832 [ASSURED] mark=0 use=1
udp      17 29 src=10.0.1.102 dst=8.8.8.8 sport=55123 dport=53 src=8.8.8.8 dst=10.0.1.102 sport=53 dport=55123 mark=0 use=1
tcp      6 7440 ESTABLISHED src=10.0.2.10 dst=10.0.1.50 sport=22 dport=39182 src=10.0.1.50 dst=10.0.2.10 sport=39182 dport=22 [ASSURED] mark=0 use=1
udp      17 170 src=10.0.1.103 dst=1.1.1.1 sport=41099 dport=53 src=1.1.1.1 dst=10.0.1.103 sport=53 dport=41099 mark=0 use=1
EOT;
    }

    public static function config(): array
    {
        return [
            'interfaces' => [
                'ethernet' => [
                    'eth0' => [
                        'address' => ['203.0.113.1/24'],
                        'description' => 'WAN',
                        'hw-id' => '00:50:56:00:01:01',
                    ],
                    'eth1' => [
                        'address' => ['10.0.1.1/24'],
                        'description' => 'LAN',
                        'hw-id' => '00:50:56:00:01:02',
                    ],
                    'eth2' => [
                        'address' => ['10.0.2.1/24'],
                        'description' => 'DMZ',
                        'hw-id' => '00:50:56:00:01:03',
                    ],
                    'eth3' => [
                        'description' => 'SPARE',
                        'hw-id' => '00:50:56:00:01:04',
                    ],
                ],
                'wireguard' => [
                    'wg0' => [
                        'address' => ['10.10.0.1/24'],
                        'description' => 'WireGuard-HQ',
                        'port' => 51820,
                        'private-key' => '(hidden)',
                        'peer' => [
                            'branch-1' => [
                                'allowed-ips' => ['10.10.0.2/32', '172.16.0.0/16'],
                                'endpoint' => '198.51.100.10:51820',
                                'public-key' => 'aB1cD2eF3gH4iJ5kL6mN7oP8qR9sT0uV1wX2yZ3=',
                            ],
                            'branch-2' => [
                                'allowed-ips' => ['10.10.0.3/32', '192.168.0.0/16'],
                                'endpoint' => '198.51.100.20:51820',
                                'public-key' => 'Zz9Yy8Xx7Ww6Vv5Uu4Tt3Ss2Rr1Qq0Pp9Oo8Nn7=',
                            ],
                        ],
                    ],
                ],
                'loopback' => [
                    'lo' => [],
                ],
            ],
            'firewall' => [
                'ipv4' => [
                    'name' => [
                        'WAN-IN' => [
                            'default-action' => 'drop',
                            'rule' => [
                                10 => ['action' => 'accept', 'state' => 'established,related', 'description' => 'Allow established'],
                                20 => ['action' => 'accept', 'protocol' => 'icmp', 'description' => 'Allow ICMP'],
                                30 => ['action' => 'accept', 'destination' => ['port' => '443'], 'protocol' => 'tcp', 'description' => 'Allow HTTPS'],
                                40 => ['action' => 'accept', 'destination' => ['port' => '80'], 'protocol' => 'tcp', 'description' => 'Allow HTTP'],
                            ],
                        ],
                        'LAN-OUT' => [
                            'default-action' => 'accept',
                            'rule' => [
                                10 => ['action' => 'drop', 'destination' => ['group' => ['network-group' => 'BOGONS']], 'description' => 'Block bogons'],
                            ],
                        ],
                    ],
                ],
            ],
            'nat' => [
                'source' => [
                    'rule' => [
                        100 => [
                            'outbound-interface' => ['name' => 'eth0'],
                            'source' => ['address' => '10.0.1.0/24'],
                            'translation' => ['address' => 'masquerade'],
                            'description' => 'LAN masquerade',
                        ],
                        200 => [
                            'outbound-interface' => ['name' => 'eth0'],
                            'source' => ['address' => '10.0.2.0/24'],
                            'translation' => ['address' => 'masquerade'],
                            'description' => 'DMZ masquerade',
                        ],
                    ],
                ],
            ],
            'protocols' => [
                'bgp' => [
                    'system-as' => 65001,
                    'neighbor' => [
                        '10.10.0.2' => ['remote-as' => 65002, 'description' => 'Branch-1'],
                        '10.10.0.3' => ['remote-as' => 65003, 'description' => 'Branch-2'],
                    ],
                    'address-family' => [
                        'ipv4-unicast' => [
                            'network' => ['10.0.1.0/24' => [], '10.0.2.0/24' => []],
                        ],
                    ],
                ],
                'static' => [
                    'route' => [
                        '0.0.0.0/0' => ['next-hop' => ['203.0.113.254' => []]],
                    ],
                ],
            ],
            'service' => [
                'dhcp-server' => [
                    'shared-network-name' => [
                        'LAN' => [
                            'subnet' => [
                                '10.0.1.0/24' => [
                                    'range' => ['0' => ['start' => '10.0.1.100', 'stop' => '10.0.1.200']],
                                    'default-router' => '10.0.1.1',
                                    'name-server' => ['1.1.1.1', '8.8.8.8'],
                                    'lease' => 86400,
                                ],
                            ],
                        ],
                    ],
                ],
                'dns' => [
                    'forwarding' => [
                        'allow-from' => ['10.0.0.0/8'],
                        'listen-address' => ['10.0.1.1', '10.0.2.1'],
                        'name-server' => ['1.1.1.1', '8.8.8.8'],
                    ],
                ],
                'ssh' => [
                    'port' => 22,
                    'listen-address' => ['0.0.0.0'],
                ],
            ],
            'system' => [
                'host-name' => 'vyos-demo',
                'domain-name' => 'vyctl.com',
                'name-server' => ['1.1.1.1', '8.8.8.8'],
                'ntp' => ['server' => ['0.pool.ntp.org' => [], '1.pool.ntp.org' => []]],
                'syslog' => ['global' => ['facility' => ['all' => ['level' => 'info']]]],
            ],
        ];
    }

    public static function dhcpLeases(): string
    {
        return <<<'EOT'
IP Address      MAC Address        State    Pool   Hostname        Remaining
----------      -----------        -----    ----   --------        ---------
10.0.1.100      00:1a:2b:3c:4d:01  active   LAN    desktop-pc      23h 45m
10.0.1.101      00:1a:2b:3c:4d:02  active   LAN    laptop-01       18h 12m
10.0.1.102      00:1a:2b:3c:4d:03  active   LAN    ip-phone-01     22h 30m
10.0.1.103      00:1a:2b:3c:4d:04  active   LAN    printer-hp      20h 05m
10.0.1.110      00:1a:2b:3c:4d:05  active   LAN    ap-office       12h 48m
10.0.1.115      00:1a:2b:3c:4d:06  active   LAN    camera-lobby    06h 22m
10.0.1.120      00:1a:2b:3c:4d:07  active   LAN    switch-mgmt     23h 59m
EOT;
    }

    public static function wireguard(): string
    {
        $lastBranch1 = rand(1, 120);
        $lastBranch2 = rand(1, 300);

        return <<<EOT
interface: wg0
  public key: qR5tY8uI0oP2aS4dF6gH8jK0lZ1xC3vB5nM7qW9=
  private key: (hidden)
  listening port: 51820

  peer: aB1cD2eF3gH4iJ5kL6mN7oP8qR9sT0uV1wX2yZ3=
    endpoint: 198.51.100.10:51820
    allowed ips: 10.10.0.2/32, 172.16.0.0/16
    latest handshake: {$lastBranch1} seconds ago
    transfer: 1.24 GiB received, 856.32 MiB sent

  peer: Zz9Yy8Xx7Ww6Vv5Uu4Tt3Ss2Rr1Qq0Pp9Oo8Nn7=
    endpoint: 198.51.100.20:51820
    allowed ips: 10.10.0.3/32, 192.168.0.0/16
    latest handshake: {$lastBranch2} seconds ago
    transfer: 456.78 MiB received, 234.56 MiB sent
EOT;
    }

    public static function bgpSummary(): string
    {
        return <<<'EOT'
IPv4 Unicast Summary:
BGP router identifier 203.0.113.1, local AS number 65001 vrf-id 0
BGP table version 12
RIB entries 9, using 1728 bytes of memory
Peers 2, using 1433600 bytes of memory

Neighbor        V         AS   MsgRcvd   MsgSent   TblVer  InQ OutQ  Up/Down State/PfxRcd
10.10.0.2       4      65002      8432      8401        0    0    0 15d03h22m            3
10.10.0.3       4      65003      6218      6190        0    0    0 08d12h41m            2
EOT;
    }

    public static function ipsecSa(): string
    {
        return '';
    }

    public static function log(): string
    {
        $lines = [];
        $facilities = ['kernel', 'sshd', 'bgpd', 'dhcpd', 'systemd'];
        $messages = [
            'kernel' => ['NET: Registered PF_INET6', 'eth0: link up', 'conntrack: table full, dropping packet'],
            'sshd' => ['Accepted publickey for vyos', 'Connection closed by 10.0.1.100', 'Failed password for invalid user admin'],
            'bgpd' => ['Neighbor 10.10.0.2 Up', 'rcvd UPDATE w/ attr: nexthop 10.10.0.2', '%NOTIFICATION: sent to neighbor 10.10.0.3'],
            'dhcpd' => ['DHCPACK on 10.0.1.100 to 00:1a:2b:3c:4d:01', 'DHCPDISCOVER from 00:1a:2b:3c:4d:08', 'DHCPOFFER on 10.0.1.125 to 00:1a:2b:3c:4d:08'],
            'systemd' => ['Started VyOS Router', 'Started SNMP daemon', 'ntp: synchronized to 0.pool.ntp.org'],
        ];

        for ($i = 0; $i < 50; $i++) {
            $facility = $facilities[array_rand($facilities)];
            $msg = $messages[$facility][array_rand($messages[$facility])];
            $time = now()->subMinutes(rand(0, 1440))->format('M d H:i:s');
            $lines[] = "{$time} vyos-demo {$facility}: {$msg}";
        }

        sort($lines);

        return implode("\n", array_reverse($lines));
    }

    public static function configHistory(): array
    {
        return [
            ['revision' => 0, 'date' => now()->subHours(2)->format('Y-m-d H:i:s'), 'user' => 'vyos', 'comment' => 'Add WireGuard peer branch-2'],
            ['revision' => 1, 'date' => now()->subDays(1)->format('Y-m-d H:i:s'), 'user' => 'vyos', 'comment' => 'Update firewall rules WAN-IN'],
            ['revision' => 2, 'date' => now()->subDays(3)->format('Y-m-d H:i:s'), 'user' => 'vyos', 'comment' => 'Add DHCP static mapping for printer'],
            ['revision' => 3, 'date' => now()->subDays(7)->format('Y-m-d H:i:s'), 'user' => 'vyos', 'comment' => 'Initial configuration'],
        ];
    }
}
