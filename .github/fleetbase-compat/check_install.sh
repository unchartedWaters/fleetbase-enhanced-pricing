#!/usr/bin/env bash
# Checks that Fleetbase installed the extension: the package is in the API, every migration in
# server/migrations ran, every route in server/src/routes.php is registered, and
# fleetbase:create-permissions made the permissions and policies SETUP.md lists.
# Usage: check_install.sh <fleetbase checkout> <extension checkout> (with the compose stack up).
set -euo pipefail
fleetbase="$1"
extension="$2"
compose=(docker compose --project-directory "$fleetbase" -f "$fleetbase/docker-compose.yml" -f "$(dirname "$0")/compose.yml")
artisan() { "${compose[@]}" exec -T application php artisan "$@"; }
fail() { echo "FAIL: $*"; exit 1; }

"${compose[@]}" exec -T application composer show --no-ansi --format=json unchartedwaters/extended-service-rates-api >/dev/null \
    || fail "the API does not have unchartedwaters/extended-service-rates-api"
echo "ok   the API has unchartedwaters/extended-service-rates-api"

status="$(artisan migrate:status --no-ansi)"
for file in "$extension"/server/migrations/*.php; do
    name="$(basename "$file" .php)"
    grep -E "^\s*${name}\b.*\bRan\b" <<<"$status" >/dev/null || fail "migration $name did not run"
done
if grep -qi pending <<<"$status"; then
    grep -i pending <<<"$status"
    fail "Fleetbase has pending migrations"
fi
echo "ok   every extension migration ran and none are pending"

routes="$(artisan route:list --no-ansi --path=extended-service-rates)"
expected="$(grep -cE "\\\$router->(get|post|put|patch|delete)\\(" "$extension/server/src/routes.php")"
found="$(grep -c 'extended-service-rates/int/v1/' <<<"$routes" || true)"
[ "$found" = "$expected" ] || { echo "$routes"; fail "expected $expected extended-service-rates routes, found $found"; }
echo "ok   all $expected extended-service-rates routes are registered"

names="$("${compose[@]}" exec -T database mysql -N -uroot fleetbase -e \
    "SELECT name FROM permissions WHERE name LIKE 'extended-service-rates %' UNION ALL SELECT name FROM policies WHERE name LIKE 'ExtendedServiceRates%'")"
for name in 'extended-service-rates see extension' 'extended-service-rates manage rating-profile' \
    'extended-service-rates manage rate-list' 'extended-service-rates manage manual-charge' \
    ExtendedServiceRatesManager ExtendedServiceRatesRateLists; do
    grep -qxF "$name" <<<"$names" || { echo "$names"; fail "missing permission or policy: $name"; }
done
echo "ok   the extension's permissions and policies exist"

# every column the raw queries read (server/src/Orders/RequiredColumns.php) exists in the database
listed="$(artisan tinker --execute='foreach (\Fleetbase\ExtendedServiceRates\Orders\RequiredColumns::TABLES as $t => $cols) { foreach ($cols as $c) { echo "COLUMN $t.$c\n"; } }' | tr -d '\r' | sed -n 's/^COLUMN //p')"
[ -n "$listed" ] || fail "could not read RequiredColumns::TABLES from the API"
present="$("${compose[@]}" exec -T database mysql -N -uroot fleetbase -e \
    "SELECT CONCAT(table_name, '.', column_name) FROM information_schema.columns WHERE table_schema = DATABASE()" | tr -d '\r')"
ledger=1
grep -qxF 'ledger_invoices.uuid' <<<"$present" || { ledger=0; echo "skip the ledger_* columns (Ledger is not installed)"; }
count=0
while IFS= read -r column; do
    if [ "$ledger" = 0 ] && [[ "$column" == ledger_* ]]; then continue; fi
    grep -qxF "$column" <<<"$present" || fail "Fleetbase's database has no column $column (read by the raw queries)"
    count=$((count + 1))
done <<<"$listed"
echo "ok   all $count columns the raw queries read exist"
