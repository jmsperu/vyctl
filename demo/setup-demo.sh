#!/bin/bash
# =============================================================================
# VyCTL Demo Infrastructure Setup
# Creates 3 VMs on CloudStack:
#   1. vyctl-web    — Debian 12, public IP, runs VyCTL web app
#   2. vyctl-rtr1   — VyOS 1.4.x, isolated net 10.10.10.1 (HQ, AS 65001)
#   3. vyctl-rtr2   — VyOS 1.4.x, isolated net 10.10.10.2 (Branch, AS 65002)
#
# Network: Create an isolated network in CloudStack (10.10.10.0/24)
# for the demo routers. The web VM needs access to this network
# (either dual-homed or via routing from the public network).
#
# Usage: ./setup-demo.sh
# =============================================================================
set -e

# ── IPs ─────────────────────────────────────────────────────────────────
WEB_PUBLIC_IP="198.51.100.XXX"  # <-- CHANGE: pick a free public IP
RTR1_IP="10.10.10.1"
RTR2_IP="10.10.10.2"
DOMAIN="vyctl.com"

echo "============================================"
echo "  VyCTL Demo Infrastructure"
echo "============================================"
echo "  Web App:       ${WEB_PUBLIC_IP} (${DOMAIN})"
echo "  Demo Router 1: ${RTR1_IP} (HQ, AS 65001)"
echo "  Demo Router 2: ${RTR2_IP} (Branch, AS 65002)"
echo "  Isolated Net:  10.10.10.0/24"
echo "============================================"
echo ""
echo "  CloudStack Steps:"
echo ""
echo "  1. Create an isolated network '10.10.10.0/24' in CloudStack"
echo "     - Name: vyctl-demo-net"
echo "     - Gateway: 10.10.10.254"
echo "     - Netmask: 255.255.255.0"
echo ""
echo "  2. Create VM: vyctl-web"
echo "     - Template: Debian 12"
echo "     - Offering: 2 vCPU, 2GB RAM, 20GB disk"
echo "     - Networks: public (${WEB_PUBLIC_IP}) + vyctl-demo-net (10.10.10.254 or DHCP)"
echo "     - Needs access to 10.10.10.1 and 10.10.10.2 on port 443"
echo ""
echo "  3. Create VM: vyctl-rtr1"
echo "     - Template: VyOS 1.4.x (or install from ISO)"
echo "     - Offering: 1 vCPU, 512MB RAM, 4GB disk"
echo "     - Network: vyctl-demo-net (10.10.10.1)"
echo "     - Add 2 extra NICs for LAN (10.0.1.0/24) and DMZ (10.0.2.0/24)"
echo "       or just use the single NIC — the subnets are virtual"
echo ""
echo "  4. Create VM: vyctl-rtr2"
echo "     - Template: VyOS 1.4.x"
echo "     - Offering: 1 vCPU, 512MB RAM, 4GB disk"
echo "     - Network: vyctl-demo-net (10.10.10.2)"
echo ""
echo "============================================"
echo "  After VMs are up:"
echo "============================================"
echo ""
echo "  1. Configure Router 1 (HQ):"
echo "     ssh vyos@${RTR1_IP}"
echo "     # Generate WireGuard keys:"
echo "     generate wireguard default-keypair"
echo "     show wireguard keypairs pubkey default"
echo "     # Note the public key, then load config from rtr1-config.boot"
echo ""
echo "  2. Configure Router 2 (Branch):"
echo "     ssh vyos@${RTR2_IP}"
echo "     generate wireguard default-keypair"
echo "     show wireguard keypairs pubkey default"
echo "     # Exchange public keys between routers"
echo ""
echo "  3. On each router, replace REPLACE_WITH_RTRx_PUBKEY with the"
echo "     other router's WireGuard public key, then commit & save"
echo ""
echo "  4. Verify BGP peering:"
echo "     show bgp summary"
echo "     # Should show Established state between 10.10.0.1 and 10.10.0.2"
echo ""
echo "  5. Deploy the web app:"
echo "     ./deploy-web.sh ${WEB_PUBLIC_IP} ${DOMAIN}"
echo ""
echo "  6. Add DNS records at your registrar:"
echo "     A    vyctl.com        -> ${WEB_PUBLIC_IP}"
echo "     A    www.vyctl.com    -> ${WEB_PUBLIC_IP}"
echo ""
echo "  7. Test:"
echo "     Open https://${DOMAIN}"
echo "     Login: demo@vyctl.com / demo1234"
echo "     Or register a new account"
echo "============================================"
