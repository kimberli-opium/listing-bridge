#!/bin/sh
# Walks through the README against the running containers, over real HTTP.
set -eu

console() { docker compose exec -T web bin/console "$@"; }
ebay() { docker compose exec -T web curl -sf "http://ebay:8080$1"; }
page() { curl -s -o /dev/null -w '%{http_code}' "$@" http://127.0.0.1:8080/; }

expect() {
    case "$2" in
        *"$1"*) echo "ok: $3" ;;
        *) printf 'FAILED: %s\nexpected: %s\nactual: %s\n' "$3" "$1" "$2" >&2; exit 1 ;;
    esac
}

docker compose stop cron > /dev/null 2>&1 # Started again below, to test it on its own.

expect 401 "$(page)" 'the page asks for a password'
expect 200 "$(page --user demo:demo)" 'the page opens with the password'

console sync > /dev/null
console stock:set NW-SW-24P 7 > /dev/null
expect 'failed: 0' "$(console sync)" 'a stock change is synced'
expect '"quantity": 7' "$(ebay /_state)" 'eBay has the new stock'

console switch NW-SW-24P > /dev/null
console stock:set NW-SW-24P 6 > /dev/null
console sync > /dev/null
expect '"UpdateInventory": 1' "$(ebay /_state)" 'the switched listing uses the Listing API'
expect 'NOT_EDITABLE' "$(console switch BX-PSU-2 2>&1 || true)" 'a failed dry run stops the switch'

console listing:create NW-SFP-10G > /dev/null
ebay '/_fail?fault=lost-answer'
expect 'failed: 1' "$(console sync)" 'a lost answer is noticed'
expect '220000000001' "$(ebay /_state)" 'the listing does exist on eBay'

console stock:set NW-SW-48P 4 > /dev/null
docker compose start cron > /dev/null 2>&1
seconds=0
until ebay /_state | grep -q '"quantity": 4,' || [ "$seconds" -ge 70 ]; do sleep 2; seconds=$((seconds + 2)); done
expect '"quantity": 4,' "$(ebay /_state)" 'cron syncs without help'
