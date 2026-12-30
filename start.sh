#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

echo "[1/4] Checking Docker daemon..."
if ! docker info >/dev/null 2>&1; then
  echo "ERROR: Docker is not running. Please start Docker Desktop and re-run ./start.sh"
  exit 1
fi

echo "[2/4] Starting PostgreSQL container (docker compose up -d)..."
docker compose up -d

echo "[3/4] Waiting for PostgreSQL to become ready..."
for i in $(seq 1 30); do
  if docker exec tn_ccms_postgres pg_isready -U postgres -d tn_ccms >/dev/null 2>&1; then
    echo "PostgreSQL is ready."
    break
  fi
  if [ "$i" -eq 30 ]; then
    echo "ERROR: PostgreSQL did not become ready in time."
    exit 1
  fi
  sleep 1
done

echo "[4/4] Running migrations and starting PHP server at http://127.0.0.1:8080 ..."
php database/migrate.php
exec php -S 127.0.0.1:8080 -t public public/index.php
