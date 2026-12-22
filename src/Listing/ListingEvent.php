<?php

declare(strict_types=1);

namespace ListingBridge\Listing;

/** What is worth keeping in a listing's history. */
enum ListingEvent: string
{
    case Created = 'created';
    case DryRunFailed = 'dry_run_failed';
    case Switched = 'switched';
    case SwitchedBack = 'switched_back';
    case Parked = 'parked';
    case RetryRequested = 'retry_requested';
}
