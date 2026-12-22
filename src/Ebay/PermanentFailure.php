<?php

declare(strict_types=1);

namespace ListingBridge\Ebay;

/** eBay refused this listing. Trying again without changing something will not help. */
final class PermanentFailure extends EbayFailure
{
}
