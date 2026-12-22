<?php

declare(strict_types=1);

namespace ListingBridge\Cli;

use ListingBridge\Container;
use ListingBridge\Ebay\EbayFailure;
use ListingBridge\Support\UserError;

final readonly class Console
{
    private const string USAGE = <<<'TEXT'
        Usage: bin/console <command>

          migrate                          apply new database migrations
          seed                             add demo products to an empty database
          sync                             send due listings to eBay (run by cron)
          stock:set <sku> <qty> [<price>]  set a product's stock, and optionally its price
          listing:create <sku>             put a product on eBay
          switch <sku>                     move a listing to the Listing API after a dry run
          switch-back <sku>                return a listing to the Trading API

        TEXT;

    public function __construct(private Container $container)
    {
    }

    /**
     * @param list<string> $arguments
     * @return int the exit code: 0 for success, 1 for an error, 2 for wrong usage
     */
    public function run(array $arguments): int
    {
        try {
            $message = $this->execute($arguments);
        } catch (UserError|EbayFailure $error) {
            fwrite(STDERR, "Error: {$error->getMessage()}\n");

            return 1;
        }

        if ($message === null) {
            fwrite(STDERR, self::USAGE);

            return 2;
        }

        echo $message, "\n";

        return 0;
    }

    /**
     * @param list<string> $arguments
     * @return string|null the message to print, or null when the command was not understood
     */
    private function execute(array $arguments): ?string
    {
        $sku = $arguments[1] ?? '';

        switch ([$arguments[0] ?? '', count($arguments) - 1]) {
            case ['migrate', 0]:
                $applied = $this->container->migrations()->run();

                return $applied === [] ? 'Nothing to migrate.' : 'Applied: ' . implode(', ', $applied);
            case ['seed', 0]:
                return $this->container->demoData()->seed() ? 'Demo products added.' : 'There is data already.';
            case ['sync', 0]:
                return 'Sync finished. ' . $this->container->syncListings()->run();
            case ['stock:set', 2]:
            case ['stock:set', 3]:
                $quantity = filter_var($arguments[2], FILTER_VALIDATE_INT);
                if ($quantity === false) {
                    throw new UserError('Stock must be a whole number.');
                }
                $this->container->changeStock()->set($sku, $quantity, $arguments[3] ?? null);

                return "$sku saved. The next sync sends it to eBay.";
            case ['listing:create', 1]:
                $this->container->createListing()->forProduct($sku);

                return "$sku will be created on eBay by the next sync.";
            case ['switch', 1]:
                $this->container->switchListing()->toListingApi($sku);

                return "$sku is now managed by the Listing API.";
            case ['switch-back', 1]:
                $this->container->switchListing()->backToTradingApi($sku);

                return "$sku is managed by the Trading API again.";
            default:
                return null;
        }
    }
}
