# Listing Bridge

Keeps eBay listings in step with a local stock record while those listings move, one at a time, from eBay's Trading API to its Listing API.

## Language

**Product**:
Something we sell, identified by its SKU, with one stock level and one price.
_Avoid_: Item (eBay uses it for a listing), article

**Listing**:
A **Product** offered for sale on eBay, identified by the ID eBay gave it.
_Avoid_: Item, offer, ad

**Managing API**:
The one eBay API, Trading or Listing, through which a **Listing** is currently updated.
_Avoid_: Mode, version, provider

**Desired State**:
The quantity and price a **Listing** should show on eBay, taken from its **Product**.
_Avoid_: Delta, change, stock movement

**Revision**:
A number that goes up each time a **Listing**'s **Desired State** changes. A **Listing** is in step when its latest **Revision** has been accepted by eBay.
_Avoid_: Version, sequence

**Sync**:
Sending a **Listing**'s current **Desired State** to eBay through its **Managing API**.
_Avoid_: Push, export, publish

**Parked**:
Said of a **Listing** whose **Sync** has stopped retrying and is waiting for a person.
_Avoid_: Dead, failed, stuck

**Switch**:
Changing a **Listing**'s **Managing API** from Trading to Listing, allowed only after a passing **Dry Run**.
_Avoid_: Migration (reserved for database migrations), cutover

**Switch Back**:
Returning a **Listing**'s **Managing API** from Listing to Trading.
_Avoid_: Rollback (reserved for database transactions)

**Dry Run**:
Asking eBay to validate an update to a **Listing** through the Listing API without changing it.
_Avoid_: Test, preview
