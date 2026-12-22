# AI log

This project was written with Claude Code. This log lists how the result was checked, and what was wrong along the way.

## Checked against a source

- Request and response formats come from eBay's published [GraphQL schema](https://www.edp.ebay.com/develop/api/spec/listing.graphqls) and [`ReviseInventoryStatus` reference](https://developer.ebay.com/devzone/xml/docs/reference/ebay/ReviseInventoryStatus.html). The three GraphQL operations and their inputs were validated against that schema.
- Where eBay's documentation is silent, the README says so instead of assuming an answer.

## Found and corrected

- **A price ending in a line break was accepted.** The pattern ended in `$`, which in PHP also matches before a final line break. It now ends in `\z`. Found by a unit test.
- **A retried creation could leave old stock on eBay.** If the first answer was lost and stock changed before the retry, eBay returned the listing with its original quantity, but it would have been marked as up to date. A normal update now follows every creation. Found while reviewing the design, and covered by a test.
- **The Trading API does not document which listing in a failed call was rejected.** The client now sends the listings of a failed call again one at a time, instead of guessing from the error text.
