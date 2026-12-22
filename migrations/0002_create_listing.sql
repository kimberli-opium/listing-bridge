CREATE TABLE listing (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id      INT UNSIGNED NOT NULL,
    ebay_listing_id VARCHAR(20)  NULL COMMENT 'NULL until eBay has created the listing',
    managing_api    ENUM ('trading', 'listing') NOT NULL,
    revision        INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Goes up with every change of stock or price',
    synced_revision INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Latest revision accepted by eBay',
    idempotency_key CHAR(32)     NULL COMMENT 'Set once, before the first attempt to create the listing',
    PRIMARY KEY (id),
    UNIQUE KEY uq_listing_product (product_id),
    UNIQUE KEY uq_listing_ebay_id (ebay_listing_id),
    UNIQUE KEY uq_listing_idempotency_key (idempotency_key),
    CONSTRAINT fk_listing_product FOREIGN KEY (product_id) REFERENCES product (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4
