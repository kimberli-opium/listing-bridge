<?php

declare(strict_types=1);

namespace ListingBridge\Listing;

/** The one eBay API through which a listing is currently updated. */
enum ManagingApi: string
{
    case Trading = 'trading';
    case Listing = 'listing';
}
