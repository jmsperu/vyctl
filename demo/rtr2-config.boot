/* VyCTL Demo Router 2 (Branch) — vyctl-demo-rtr2
 * Management: 10.10.10.2/24 (isolated demo network in CloudStack)
 * LAN: 10.0.3.0/24
 * WireGuard to rtr1: 10.10.0.2 <-> 10.10.0.1
 * BGP AS 65002, eBGP peer with rtr1 over WireGuard
 */

interfaces {
    ethernet eth0 {
        address 10.10.10.2/24
        description "MGMT"
    }
    ethernet eth1 {
        address 10.0.3.1/24
        description "Branch-LAN"
    }
    loopback lo {
    }
    wireguard wg0 {
        address 10.10.0.2/24
        description "WG-Tunnel-to-RTR1"
        peer rtr1 {
            allowed-ips 10.10.0.1/32
            allowed-ips 10.0.1.0/24
            allowed-ips 10.0.2.0/24
            endpoint 10.10.10.1:51820
            persistent-keepalive 25
            /* Replace after deployment: show wireguard keypairs pubkey default on rtr1 */
            public-key REPLACE_WITH_RTR1_PUBKEY
        }
        port 51820
    }
}

system {
    host-name vyos-demo-branch
    domain-name vyctl.com
    name-server 1.1.1.1
    name-server 8.8.8.8
    login {
        user vyos {
            authentication {
                plaintext-password vyos
            }
        }
    }
    ntp {
        server 0.pool.ntp.org {
        }
        server 1.pool.ntp.org {
        }
    }
    syslog {
        global {
            facility all {
                level info
            }
        }
    }
}

service {
    https {
        api {
            keys {
                id vyctl {
                    key VYCTL-DEMO-API-KEY-BR-2026
                }
            }
            cors {
                allow-origin https://vyctl.com
            }
        }
        listen-address 10.10.10.2
    }
    ssh {
        port 22
        listen-address 10.10.10.2
    }
    dhcp-server {
        shared-network-name BRANCH-LAN {
            subnet 10.0.3.0/24 {
                range 0 {
                    start 10.0.3.100
                    stop 10.0.3.200
                }
                default-router 10.0.3.1
                name-server 1.1.1.1
                name-server 8.8.8.8
                lease 86400
                static-mapping branch-printer {
                    ip-address 10.0.3.10
                    mac 00:1a:2b:3c:4d:10
                }
                static-mapping branch-ap {
                    ip-address 10.0.3.11
                    mac 00:1a:2b:3c:4d:11
                }
            }
        }
    }
    dns {
        forwarding {
            allow-from 10.0.3.0/24
            listen-address 10.0.3.1
            name-server 1.1.1.1
            name-server 8.8.8.8
        }
    }
    lldp {
        interface eth1 {
        }
    }
}

firewall {
    group {
        network-group HQ-NETS {
            network 10.0.1.0/24
            network 10.0.2.0/24
        }
    }
    ipv4 {
        name WAN-IN {
            default-action drop
            description "Inbound from WAN"
            rule 10 {
                action accept
                state established
                state related
                description "Allow established"
            }
            rule 20 {
                action accept
                protocol icmp
                description "Allow ICMP"
            }
        }
        name LAN-OUT {
            default-action accept
            description "Branch LAN outbound"
        }
    }
}

nat {
    source {
        rule 100 {
            outbound-interface name eth0
            source {
                address 10.0.3.0/24
            }
            translation {
                address masquerade
            }
            description "Branch LAN masquerade"
        }
    }
}

protocols {
    bgp {
        system-as 65002
        neighbor 10.10.0.1 {
            remote-as 65001
            description "RTR1-HQ"
            update-source 10.10.0.2
            address-family {
                ipv4-unicast {
                    soft-reconfiguration {
                        inbound
                    }
                }
            }
        }
        address-family {
            ipv4-unicast {
                network 10.0.3.0/24 {
                }
            }
        }
        parameters {
            router-id 10.10.0.2
        }
    }
    static {
        route 0.0.0.0/0 {
            next-hop 10.10.10.254 {
            }
        }
    }
}

policy {
    prefix-list ADVERTISE-TO-HQ {
        rule 10 {
            action permit
            prefix 10.0.3.0/24
        }
    }
    route-map TO-HQ {
        rule 10 {
            action permit
            match {
                ip {
                    address {
                        prefix-list ADVERTISE-TO-HQ
                    }
                }
            }
        }
    }
}
