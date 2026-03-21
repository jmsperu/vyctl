#!/bin/bash
# =============================================================================
# Deploy VyCTL Demo Web App to a Debian 12 VM
# Usage: ./deploy-web.sh <web-host-ip> <domain>
# Example: ./deploy-web.sh 198.51.100.XXX vyctl.com
# =============================================================================
set -e

WEB_HOST="${1:?Usage: ./deploy-web.sh <web-host-ip> <domain>}"
DOMAIN="${2:?Usage: ./deploy-web.sh <web-host-ip> <domain>}"
SSH_USER="${SSH_USER:-debian}"
SSH_PORT="${SSH_PORT:-22}"

# Demo router IPs (isolated CloudStack network)
RTR1_IP="10.10.10.1"
RTR1_API_KEY="VYCTL-DEMO-API-KEY-HQ-2026"
RTR2_IP="10.10.10.2"
RTR2_API_KEY="VYCTL-DEMO-API-KEY-BR-2026"

IMAGE_NAME="vyctl"
CONTAINER_NAME="vyctl"

echo "============================================"
echo "  VyCTL Demo Web App Deployment"
echo "============================================"
echo "  Host:     ${SSH_USER}@${WEB_HOST}"
echo "  Domain:   ${DOMAIN}"
echo "  Router 1: ${RTR1_IP}"
echo "  Router 2: ${RTR2_IP}"
echo "============================================"
echo ""

# Step 1: Build Docker image locally
echo "==> [1/6] Building Docker image..."
cd "$(dirname "$0")/.."
docker build -t "$IMAGE_NAME" .

# Step 2: Export image
echo "==> [2/6] Exporting image..."
docker save "$IMAGE_NAME" -o /tmp/vyctl.tar
echo "    Image size: $(du -h /tmp/vyctl.tar | cut -f1)"

# Step 3: Transfer to VM
echo "==> [3/6] Transferring to ${WEB_HOST}..."
scp -P "$SSH_PORT" /tmp/vyctl.tar "${SSH_USER}@${WEB_HOST}:/tmp/vyctl.tar"

# Step 4: Install Docker if needed, load image, run container
echo "==> [4/6] Setting up container on ${WEB_HOST}..."
ssh -p "$SSH_PORT" "${SSH_USER}@${WEB_HOST}" bash -s <<REMOTE
set -e

# Install Docker if not present
if ! command -v docker &>/dev/null; then
    echo "    Installing Docker..."
    curl -fsSL https://get.docker.com | sh
    sudo usermod -aG docker \$(whoami)
    sudo systemctl enable docker
    sudo systemctl start docker
fi

echo "    Loading image..."
sudo docker load -i /tmp/vyctl.tar

echo "    Stopping existing container..."
sudo docker stop ${CONTAINER_NAME} 2>/dev/null || true
sudo docker rm ${CONTAINER_NAME} 2>/dev/null || true

echo "    Creating data volume..."
sudo docker volume create vyctl-data 2>/dev/null || true

echo "    Starting container..."
sudo docker run -d \
    --name ${CONTAINER_NAME} \
    --restart always \
    -p 80:80 \
    -p 443:443 \
    -v vyctl-data:/data \
    -e SSL_DOMAIN="${DOMAIN}" \
    -e SSL_EMAIL="admin@${DOMAIN}" \
    -e APP_NAME="VyCTL" \
    -e APP_ENV="production" \
    -e APP_DEBUG="false" \
    -e APP_URL="https://${DOMAIN}" \
    -e REGISTRATION_ENABLED="true" \
    -e TERMINAL_WS_PORT="8090" \
    ${IMAGE_NAME}:latest

echo "    Waiting for startup..."
sleep 8

echo "    Container status:"
sudo docker ps --filter name=${CONTAINER_NAME} --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"

echo ""
echo "    Running migrations and seeding demo data..."
sudo docker exec ${CONTAINER_NAME} php artisan db:seed --class=DemoSeeder --force

echo ""
echo "    Container logs:"
sudo docker logs --tail 30 ${CONTAINER_NAME}
REMOTE

# Step 5: Register the demo nodes via the app's API
echo "==> [5/6] Registering demo router nodes..."
ssh -p "$SSH_PORT" "${SSH_USER}@${WEB_HOST}" bash -s <<'REMOTE2'
# Wait for the app to be fully up
sleep 5

# Register nodes via artisan tinker
sudo docker exec vyctl php artisan tinker --execute="
use App\Models\Node;

Node::updateOrCreate(
    ['host' => '10.10.10.1'],
    [
        'name' => 'Demo HQ Router',
        'host' => '10.10.10.1',
        'port' => 443,
        'api_key' => 'VYCTL-DEMO-API-KEY-HQ-2026',
        'verify_ssl' => false,
        'is_default' => true,
        'is_demo' => false,
        'location' => 'Nairobi HQ',
        'latitude' => -1.2921,
        'longitude' => 36.8219,
        'version' => 'VyOS 1.4',
        'hostname_cache' => 'vyos-demo-hq',
        'notes' => 'Demo HQ router with full config — BGP, WireGuard, firewall, DHCP',
    ]
);

Node::updateOrCreate(
    ['host' => '10.10.10.2'],
    [
        'name' => 'Demo Branch Router',
        'host' => '10.10.10.2',
        'port' => 443,
        'api_key' => 'VYCTL-DEMO-API-KEY-BR-2026',
        'verify_ssl' => false,
        'is_default' => false,
        'is_demo' => false,
        'location' => 'Mombasa Branch',
        'latitude' => -4.0435,
        'longitude' => 39.6682,
        'version' => 'VyOS 1.4',
        'hostname_cache' => 'vyos-demo-branch',
        'notes' => 'Demo branch router — BGP peer with HQ over WireGuard',
    ]
);

echo 'Nodes registered successfully.';
"
REMOTE2

# Step 6: Cleanup
echo "==> [6/6] Cleaning up..."
rm -f /tmp/vyctl.tar
ssh -p "$SSH_PORT" "${SSH_USER}@${WEB_HOST}" "rm -f /tmp/vyctl.tar"

echo ""
echo "============================================"
echo "  Deployment Complete!"
echo "============================================"
echo ""
echo "  URL:   https://${DOMAIN}"
echo "  Login: demo@vyctl.com / demo1234"
echo ""
echo "  DNS records needed:"
echo "    A    ${DOMAIN}       -> ${WEB_HOST}"
echo "    A    www.${DOMAIN}   -> ${WEB_HOST}"
echo ""
echo "  The web app needs network access to:"
echo "    ${RTR1_IP}:443  (Demo HQ Router API)"
echo "    ${RTR2_IP}:443  (Demo Branch Router API)"
echo ""
echo "  Make sure the CloudStack isolated network"
echo "  (10.10.10.0/24) is routable from this VM."
echo "============================================"
