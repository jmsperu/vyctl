/* VyCTL Demo Router 1 (HQ) — vyctl-demo-rtr1
 * Management: 10.10.10.1/24 (isolated demo network in CloudStack)
 * LAN: 10.0.1.0/24, DMZ: 10.0.2.0/24
 * WireGuard to rtr2: 10.10.0.1 <-> 10.10.0.2
 * BGP AS 65001, eBGP peer with rtr2 over WireGuard
 */

interfaces {
    ethernet eth0 {
        address 10.10.10.1/24
        description "MGMT"
    }
    ethernet eth1 {
        address 10.0.1.1/24
        description "LAN"
    }
    ethernet eth2 {
        address 10.0.2.1/24
        description "DMZ"
    }
    loopback lo {
    }
    wireguard wg0 {
        address 10.10.0.1/24
        description "WG-Tunnel-to-RTR2"
        peer rtr2 {
            allowed-ips 10.10.0.2/32
            allowed-ips 10.0.3.0/24
            endpoint 10.10.10.2:51820
            persistent-keepalive 25
            /* Replace after deployment: show wireguard keypairs pubkey default on rtr2 */
            public-key REPLACE_WITH_RTR2_PUBKEY
        }
        port 51820
    }
}

system {
    host-name vyos-demo-hq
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
                    key VYCTL-DEMO-API-KEY-HQ-2026
                }
            }
            cors {
                allow-origin https://vyctl.com
            }
        }
        listen-address 10.10.10.1
    }
    ssh {
        port 22
        listen-address 10.10.10.1
    }
    dhcp-server {
        shared-network-name LAN {
            subnet 10.0.1.0/24 {
                range 0 {
                    start 10.0.1.100
                    stop 10.0.1.200
                }
                default-router 10.0.1.1
                name-server 1.1.1.1
                name-server 8.8.8.8
                lease 86400
                static-mapping printer-hp {
                    ip-address 10.0.1.10
                    mac 00:1a:2b:3c:4d:01
                }
                static-mapping ap-office {
                    ip-address 10.0.1.11
                    mac 00:1a:2b:3c:4d:02
                }
                static-mapping camera-lobby {
                    ip-address 10.0.1.12
                    mac 00:1a:2b:3c:4d:03
                }
            }
        }
        shared-network-name DMZ {
            subnet 10.0.2.0/24 {
                range 0 {
                    start 10.0.2.100
                    stop 10.0.2.150
                }
                default-router 10.0.2.1
                name-server 1.1.1.1
                lease 3600
            }
        }
    }
    dns {
        forwarding {
            allow-from 10.0.0.0/8
            listen-address 10.0.1.1
            listen-address 10.0.2.1
            name-server 1.1.1.1
            name-server 8.8.8.8
        }
    }
    lldp {
        interface eth1 {
        }
        interface eth2 {
        }
    }
    snmp {
        community public {
            authorization ro
        }
        listen-address 10.10.10.1 {
        }
    }
}

firewall {
    group {
        network-group RFC1918 {
            network 10.0.0.0/8
            network 172.16.0.0/12
            network 192.168.0.0/16
        }
        network-group DNS-SERVERS {
            network 1.1.1.1/32
            network 8.8.8.8/32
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
                description "Allow established/related"
            }
            rule 20 {
                action accept
                protocol icmp
                description "Allow ICMP"
            }
            rule 30 {
                action accept
                destination {
                    port 443
                }
                protocol tcp
                description "Allow HTTPS"
            }
            rule 40 {
                action accept
                destination {
                    port 80
                }
                protocol tcp
                description "Allow HTTP"
            }
            rule 50 {
                action accept
                destination {
                    port 22
                }
                protocol tcp
                description "Allow SSH"
            }
        }
        name LAN-OUT {
            default-action accept
            description "LAN to outside"
            rule 10 {
                action accept
                state established
                state related
            }
        }
        name DMZ-TO-LAN {
            default-action drop
            description "DMZ to LAN isolation"
            rule 10 {
                action accept
                state established
                state related
                description "Allow established"
            }
            rule 20 {
                action drop
                destination {
                    group {
                        network-group RFC1918
                    }
                }
                description "Block RFC1918 from DMZ"
            }
        }
    }
}

nat {
    source {
        rule 100 {
            outbound-interface name eth0
            source {
                address 10.0.1.0/24
            }
            translation {
                address masquerade
            }
            description "LAN masquerade"
        }
        rule 200 {
            outbound-interface name eth0
            source {
                address 10.0.2.0/24
            }
            translation {
                address masquerade
            }
            description "DMZ masquerade"
        }
    }
}

protocols {
    bgp {
        system-as 65001
        neighbor 10.10.0.2 {
            remote-as 65002
            description "RTR2-Branch"
            update-source 10.10.0.1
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
                network 10.0.1.0/24 {
                }
                network 10.0.2.0/24 {
                }
            }
        }
        parameters {
            router-id 10.10.0.1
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
    prefix-list ADVERTISE-TO-RTR2 {
        rule 10 {
            action permit
            prefix 10.0.1.0/24
        }
        rule 20 {
            action permit
            prefix 10.0.2.0/24
        }
    }
    route-map TO-RTR2 {
        rule 10 {
            action permit
            match {
                ip {
                    address {
                        prefix-list ADVERTISE-TO-RTR2
                    }
                }
            }
        }
    }
}
