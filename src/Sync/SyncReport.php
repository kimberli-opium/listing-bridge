<?php

declare(strict_types=1);

namespace ListingBridge\Sync;

/** What one run of the sync job did. */
final class SyncReport
{
    public int $created = 0;
    public int $synced = 0;
    public int $failed = 0;

    public function __toString(): string
    {
        return "created: {$this->created}, synced: {$this->synced}, failed: {$this->failed}";
    }
}
