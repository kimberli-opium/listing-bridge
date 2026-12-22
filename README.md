# Listing Bridge

Keeps eBay listings in step with local stock, and moves them one at a time from eBay's old Trading API to its new Listing API.

eBay [switches off the Trading API's listing calls on 30 June 2027](https://ebayerpro.codebase.ebay.com/develop/get-started/api-deprecation-status). A shop that relies on them has to move every listing while it keeps selling. This project shows one careful way to do that, in plain PHP 8.4 with mysqli, MariaDB, Apache and cron, without a framework or runtime libraries.

It is a code sample. It runs against a fake eBay included in the repository and **has not been tested against the real one**.

## Try it

You need Docker.

```sh
docker compose up --build --wait
```

Open <http://127.0.0.1:8080> (user `demo`, password `demo`). Within a minute, cron sends the demo stock to the fake eBay. One listing is parked, because it has ended on eBay.

```sh
alias console='docker compose exec web bin/console'

console stock:set NW-SW-24P 7       # change stock; also possible on the page
console sync                        # send it now instead of waiting for cron
console switch NW-SW-24P            # move this listing to the new API, after a dry run
console switch BX-PSU-2             # eBay rejects the dry run, so nothing changes
console switch-back NW-SW-24P       # and back again
console listing:create NW-SFP-10G   # put a new product on eBay with the next sync
```

Make the fake eBay misbehave, then watch the page. The faults are `outage`, `lost-answer`, `rate-limit` and `expired-token`.

```sh
docker compose exec web curl "http://ebay:8080/_fail?fault=lost-answer"   # break the next call
docker compose exec web curl "http://ebay:8080/_state"                    # see what eBay has
```

`docker compose down -v` removes everything.

## How it works

```
stock change ──> product + listing revision + job     one transaction
cron, every minute ──> claim up to 4 jobs             short transaction
                       call eBay                      no database locks held
                       save the result per listing    only if the claim is still ours
```

- **One job per listing, always for the latest state.** Ten quick changes become one update. ([why](docs/adr/0001-one-job-per-listing.md))
- **Quantities are totals, never differences,** so sending one twice is harmless.
- **Listings switch one at a time,** and only after eBay has accepted a dry run. ([why](docs/adr/0002-switch-per-listing.md))
- **Three kinds of failure.** Temporary ones are retried after 1, 5, 15 and 60 minutes, then parked for a person. Rejected listings are parked at once. A bad token stops the run without using up attempts.
- **A lost answer never creates a second listing.** The idempotency key is stored before the first call, and a normal update follows every creation.

The terms are defined in the [glossary](GLOSSARY.md).

### Where to start reading

| File | What it shows |
|---|---|
| [`src/Sync/SyncListings.php`](src/Sync/SyncListings.php) | The cron job from start to finish |
| [`src/Sync/SyncQueue.php`](src/Sync/SyncQueue.php) | Claims, locking and retries in MariaDB |
| [`src/Ebay/InventoryUpdater.php`](src/Ebay/InventoryUpdater.php) | The interface shared by the old and the new API |
| [`tests/Unit/InventoryUpdaterContract.php`](tests/Unit/InventoryUpdaterContract.php) | One set of tests that both eBay clients must pass |

There are interfaces only where there is more than one implementation. Objects are connected by hand in [`src/Container.php`](src/Container.php).

## Checks

```sh
docker compose run --build --rm test   # code style, PHPStan at its highest level, all tests
tests/smoke.sh                         # the walkthrough above, against the running containers
```

Integration tests use a real MariaDB. GitHub Actions runs both commands on every push.

## Before using it with the real eBay

eBay's documentation leaves these open, so test them with a real account first:

- Whether a Trading `ItemID` is the same value as the Listing API's `listingId`.
- Whether a listing updated through the Listing API can still be updated through the Trading API. **`switch-back` depends on it.**
- Whether prices can be sent as text (`"149.90"`), as done here.
- How long eBay remembers an idempotency key.
- Whether there is a sandbox address for the GraphQL API.

Also good to know:

- The dry run validates `updateListing`. The regular call, `bulkUpdateInventory`, has no documented way to validate.
- Listings made with eBay's Inventory API cannot be moved. The Listing API refuses them.
- A request that timed out could still reach eBay after a newer one. A regular comparison of eBay's stock with ours would catch that; it is not built.
- Creating real listings will probably also need images and shipping, payment and return policies, which are not sent.
- OAuth token renewal is not included. `EBAY_TOKEN` must be a valid token.

Left out on purpose: other marketplaces, carriers, orders, and products with variations.

## Built with AI

I built this with Claude Code. [docs/ai-log.md](docs/ai-log.md) lists what was checked and what had to be corrected.
