<?php

declare(strict_types=1);

/**
 * @var callable(int|string|null): string $escape
 * @var string $csrfToken
 * @var list<array{
 *     id: int, sku: string, title: string, quantity: int, price: string, currency: string,
 *     ebayListingId: ?string, managingApi: string, status: string, attempts: int,
 *     nextAttemptAt: ?string, lastError: ?string
 * }> $listings
 */

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= $escape($csrfToken) ?>">
    <title>Listing Bridge</title>
    <link rel="stylesheet" href="/app.css">
    <script src="/app.js" defer></script>
</head>
<body>
<main>
    <h1>Listing Bridge</h1>
    <p>Stock and price of each listing, and whether eBay has the latest.</p>
    <p id="message" role="status"></p>

    <div class="table">
        <table>
            <thead>
            <tr>
                <th scope="col">Product</th>
                <th scope="col">Stock</th>
                <th scope="col">Price</th>
                <th scope="col">eBay listing</th>
                <th scope="col">Managed by</th>
                <th scope="col">Sync</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($listings as $listing): ?>
                <tr data-id="<?= $listing['id'] ?>" data-sku="<?= $escape($listing['sku']) ?>">
                    <th scope="row"><?= $escape($listing['title']) ?><small><?= $escape($listing['sku']) ?></small></th>
                    <td>
                        <form class="stock">
                            <input name="quantity" type="number" min="0" max="100000" required
                                   value="<?= $listing['quantity'] ?>"
                                   aria-label="Stock of <?= $escape($listing['sku']) ?>">
                            <button>Save</button>
                        </form>
                    </td>
                    <td class="nowrap"><?= $escape($listing['currency']) ?> <span data-field="price"><?= $escape($listing['price']) ?></span></td>
                    <td data-field="ebayListingId"><?= $escape($listing['ebayListingId'] ?? 'Not created yet') ?></td>
                    <td class="nowrap"><span data-field="managingApi"><?= $escape($listing['managingApi']) ?></span> API</td>
                    <td>
                        <span class="status" data-field="status" data-status="<?= $escape($listing['status']) ?>"><?= $escape($listing['status']) ?></span>
                        <small data-field="nextAttemptAt"><?= $listing['nextAttemptAt'] === null ? '' : $escape("next try {$listing['nextAttemptAt']} UTC") ?></small>
                        <small data-field="lastError"><?= $escape($listing['lastError']) ?></small>
                        <button class="retry" <?= $listing['status'] === 'parked' ? '' : 'hidden' ?>>Try again</button>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
