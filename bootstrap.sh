#!/usr/bin/env bash
# One-shot bootstrap for the CoD4x Promod stack on a fresh Linux VM.
# Run from inside the linux-stack directory:
#   chmod +x bootstrap.sh && sudo ./bootstrap.sh

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

echo "==> Working in: $SCRIPT_DIR"

# --- 1. Install Docker if missing ---
if ! command -v docker >/dev/null 2>&1; then
  echo "==> Docker not found. Installing via get.docker.com..."
  curl -fsSL https://get.docker.com | sh
  usermod -aG docker "${SUDO_USER:-$USER}" || true
fi

# --- 2. Compose plugin check ---
if ! docker compose version >/dev/null 2>&1; then
  echo "==> docker compose plugin missing. Installing compose-plugin..."
  apt-get update -y && apt-get install -y docker-compose-plugin
fi

# --- 3. Validate required game files ---
if ! ls gamefiles/main/iw_00.iwd >/dev/null 2>&1; then
  echo "!! ERROR: gamefiles/main/iw_00.iwd missing. Copy your CoD4 game files first." >&2
  exit 1
fi
if ! ls gamefiles/zone/english/common_mp.ff >/dev/null 2>&1; then
  echo "!! ERROR: gamefiles/zone/english/common_mp.ff missing. Copy your CoD4 zone files first." >&2
  exit 1
fi

# --- 4. Fix ownership (container runs as UID 1000) ---
echo "==> Setting ownership to 1000:1000 on game data..."
chown -R 1000:1000 gamefiles mods usermaps plugins 2>/dev/null || true
chmod -R a+rX gamefiles mods usermaps plugins server-config 2>/dev/null || true

# --- 5. Pull + build + start ---
echo "==> docker compose up -d --build"
docker compose pull cod4x
docker compose up -d --build

# --- 6. Show status ---
sleep 3
docker compose ps
echo ""
echo "==> Tail logs with:  docker compose logs -f cod4x"
echo "==> Game connect:    /connect $(hostname -I | awk '{print $1}'):28960"
echo "==> Admin panel:     http://$(hostname -I | awk '{print $1}'):8080"
