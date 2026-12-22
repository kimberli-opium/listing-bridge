# Switch APIs per listing instead of all at once

Each listing records which eBay API manages it. A listing moves only after eBay has accepted a dry run for it, and it can be moved back. A problem therefore affects one listing instead of the whole shop, and some listings, such as those made with eBay's Inventory API, cannot move at all.

The price is that both eBay clients must be kept working until the last listing has moved. After that, `TradingApiClient`, `ManagingApi` and the switch commands can be deleted.
