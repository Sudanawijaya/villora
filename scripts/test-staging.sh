#!/usr/bin/env bash
# Runs only on a disposable GitHub runner. Uses a local TLS certificate.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${GITHUB_ACTIONS:-}" == true && ! -e .env.staging ]] || exit 1
password=$(openssl rand -hex 20)
printf '%s\n' "$password" | bash scripts/staging.sh init localhost
bash scripts/staging.sh up
trap 'bash scripts/staging.sh stop' EXIT
base=https://localhost
curl -kfsS --retry 10 --retry-connrefused "$base/" | grep 'Satu vila'
for path in /photos/stay.webp /screens/{stay,checkout,tour,insights}{,-mobile}.jpg; do
  curl -kfsS -o /dev/null "$base$path"
done
for path in /demo /app /api/v1/quotes /login /.env; do
  [[ $(curl -ksS -o /dev/null -w '%{http_code}' "$base$path") == 401 ]]
done
headers=$(mktemp)
curl -kfSs -u "reviewer:$password" -D "$headers" -o /dev/null "$base/demo"
grep -Eiq '^set-cookie: __Host-villora_stage=.*; secure' "$headers"
rm -f "$headers"
echo 'PASS: public gallery, protected demo and secure session cookie'
