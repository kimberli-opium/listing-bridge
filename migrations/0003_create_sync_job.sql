CREATE TABLE sync_job (
    listing_id      INT UNSIGNED NOT NULL COMMENT 'One job per listing, not one per change',
    status          ENUM ('due', 'done', 'parked') NOT NULL,
    attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Failed attempts since the last success',
    next_attempt_at DATETIME     NOT NULL,
    claim_token     CHAR(32)     NULL,
    claimed_until   DATETIME     NULL,
    last_error      VARCHAR(500) NULL,
    PRIMARY KEY (listing_id),
    KEY ix_sync_job_due (status, next_attempt_at),
    CONSTRAINT fk_sync_job_listing FOREIGN KEY (listing_id) REFERENCES listing (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4
