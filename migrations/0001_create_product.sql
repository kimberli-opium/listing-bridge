CREATE TABLE product (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sku              VARCHAR(50)  NOT NULL,
    title            VARCHAR(80)  NOT NULL,
    description      TEXT         NOT NULL,
    ebay_category_id VARCHAR(20)  NOT NULL,
    condition_id     VARCHAR(20)  NOT NULL,
    quantity         INT UNSIGNED NOT NULL,
    price_cents      INT UNSIGNED NOT NULL,
    currency         CHAR(3)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_sku (sku)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4
