<?php

declare(strict_types=1);

namespace ListingBridge\Support;

/** A request that cannot be carried out. The message is safe to show to the user. */
class UserError extends \RuntimeException
{
}
