<?php

declare(strict_types=1);

namespace ListingBridge\Ebay;

/** Updates stock and price. Both eBay APIs can do this, and both must behave the same. */
interface InventoryUpdater
{
    /** Both eBay APIs accept at most four listings per call. */
    public const int MAX_BATCH_SIZE = 4;

    /**
     * @param non-empty-list<InventoryUpdate> $updates
     * @return UpdateResults a listing missing from the results has an unknown outcome
     * @throws TemporaryFailure|ConfigurationFailure when the call as a whole failed
     */
    public function update(array $updates): UpdateResults;
}
