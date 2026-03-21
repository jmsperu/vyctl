#!/bin/bash
# =============================================================================
# Deploy VyOS UI to a VyOS router via podman
# Usage: ./deploy.sh <vyos-host> [domain]
# Example: ./deploy.sh 192.0.2.155 vyctl.example.com
# =============================================================================
set -e

VYOS_HOST="${1:?Usage: ./deploy.sh <vyos-host> [domain]}"
VYOS_DOMAIN="${2:-}"
VYOS_USER="${VYOS_USER:-vyos}"
VYOS_PORT="${VYOS_PORT:-22}"
IMAGE_NAME="vyos-ui"
IMAGE_TAR="/tmp/vyos-ui.tar"
CONTAINER_NAME="vyos-ui"

echo "=========================================="
echo "  VyOS UI Deployment"
echo "=========================================="
echo "  Host:   $VYOS_USER@$VYOS_HOST"
echo "  Domain: ${VYOS_DOMAIN:-none (self-signed)}"
echo "=========================================="
echo ""

# Step 1: Build Docker image locally
echo "==> [1/5] Building Docker image..."
docker build -t "$IMAGE_NAME" .

# Step 2: Export image as tar
echo "==> [2/5] Exporting image..."
docker save "$IMAGE_NAME" -o "$IMAGE_TAR"
echo "    Image size: $(du -h "$IMAGE_TAR" | cut -f1)"

# Step 3: Transfer to VyOS
echo "==> [3/5] Transferring to VyOS host..."
scp -P "$VYOS_PORT" "$IMAGE_TAR" "$VYOS_USER@$VYOS_HOST:/tmp/vyos-ui.tar"

# Step 4: Load and run on VyOS via podman
echo "==> [4/5] Loading image and starting container on VyOS..."
ssh -p "$VYOS_PORT" "$VYOS_USER@$VYOS_HOST" bash -s <<REMOTE
set -e

echo "    Loading image into podman..."
sudo podman load -i /tmp/vyos-ui.tar

echo "    Stopping existing container (if any)..."
sudo podman stop $CONTAINER_NAME 2>/dev/null || true
sudo podman rm $CONTAINER_NAME 2>/dev/null || true

echo "    Creating persistent data volume..."
sudo podman volume create vyos-ui-data 2>/dev/null || true

echo "    Starting container..."
sudo podman run -d \
    --name $CONTAINER_NAME \
    --restart always \
    -p 80:80 \
    -p 443:443 \
    -v vyos-ui-data:/data \
    -e SSL_DOMAIN="${VYOS_DOMAIN}" \
    -e SSL_EMAIL="admin@${VYOS_DOMAIN:-localhost}" \
    -e APP_NAME="VyOS-UI" \
    -e APP_ENV="production" \
    -e APP_DEBUG="false" \
    -e APP_URL="https://${VYOS_DOMAIN:-\$HOSTNAME}" \
    -e TERMINAL_WS_PORT="8090" \
    localhost/$IMAGE_NAME:latest

echo "    Waiting for container to start..."
sleep 5

echo "    Container status:"
sudo podman ps --filter name=$CONTAINER_NAME --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"

echo "    Container logs (last 20 lines):"
sudo podman logs --tail 20 $CONTAINER_NAME
REMOTE

# Step 5: Cleanup local tar
echo "==> [5/5] Cleaning up..."
rm -f "$IMAGE_TAR"
ssh -p "$VYOS_PORT" "$VYOS_USER@$VYOS_HOST" "rm -f /tmp/vyos-ui.tar"

echo ""
echo "=========================================="
echo "  Deployment Complete!"
echo "=========================================="
if [ -n "$VYOS_DOMAIN" ]; then
    echo "  URL: https://$VYOS_DOMAIN"
else
    echo "  URL: https://$VYOS_HOST"
fi
echo ""
echo "  Useful commands (on VyOS):"
echo "    sudo podman logs -f vyos-ui       # View logs"
echo "    sudo podman exec -it vyos-ui sh   # Shell into container"
echo "    sudo podman restart vyos-ui       # Restart"
echo "    sudo podman stop vyos-ui          # Stop"
echo "=========================================="
