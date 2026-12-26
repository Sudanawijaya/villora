#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
file=.env.staging
compose() {
    docker compose -p villora-staging --env-file "$file" -f compose.demo.yaml -f compose.staging.yaml "$@"
}
# Prevent exported developer settings from overriding staging credentials.
unset TOUR_KEY TOUR_PASSWORD TOUR_ADMIN TOUR_TOKEN SITE_HOST REVIEW_HASH GEMINI_API_KEY CONCIERGE_PROVIDER
case "${1:-}" in
  init)
    [[ ! -e "$file" ]] || { echo "Sudah ada .env.staging. Gunakan up." >&2; exit 1; }
    host=${2:-}
    [[ "$host" =~ ^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$ || "$host" == localhost ]] || { echo "Gunakan nama domain tanpa https:// atau path."; exit 1; }
    if docker volume inspect villora-staging_pg >/dev/null 2>&1; then
      echo "Volume lama terdeteksi. Pulihkan .env.staging dari cadangan."; exit 1
    fi
    read -r -s -p "Password baru untuk reviewer (minimal 16 karakter): " password
    echo
    [[ ${#password} -ge 16 && ${#password} -le 72 && "$password" =~ ^[[:graph:]]+$ ]] || { echo "Masukkan 16-72 karakter tanpa spasi."; exit 1; }
    hash=$(printf '%s' "$password" | docker run --rm -i caddy:2-alpine caddy hash-password)
    unset password
    [[ "$hash" == '$2'* ]] || exit 1
    tmp=$(mktemp .env.staging.XXXXXX)
    trap 'rm -f "$tmp"' EXIT
    {
      printf "SITE_HOST=%s\nREVIEW_HASH='%s'\n" "$host" "$hash"
      printf 'TOUR_KEY=base64:%s\n' "$(openssl rand -base64 32)"
      for key in TOUR_ADMIN TOUR_PASSWORD TOUR_TOKEN; do
        value=$(openssl rand -hex 32)
        printf '%s=%s\n' "$key" "$value"
      done
    } > "$tmp"
    ln "$tmp" "$file"
    echo "Konfigurasi dibuat. Simpan cadangan .env.staging di tempat aman."
    ;;
  up)
    compose config --quiet
    compose run --rm --no-deps edge caddy validate --config /etc/caddy/Caddyfile
    compose up -d --build --wait --wait-timeout 180
    compose restart edge
    compose ps
    ;;
  status) compose ps ;;
  logs) compose logs --tail 60 edge web concierge scheduler ;;
  stop) compose stop ;;
  *) echo "Gunakan bash scripts/staging.sh init domain | up | status | logs | stop"; exit 2 ;;
esac
