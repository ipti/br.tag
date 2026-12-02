-- Tabelas de autenticacao da API v1 (R3-API-03): clientes M2M, refresh tokens rotativos e rate limit.
-- Idempotente: pode ser executada mais de uma vez no mesmo tenant sem erro.

CREATE TABLE IF NOT EXISTS `api_client` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `client_id` CHAR(36) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `secret_hash` VARCHAR(255) NOT NULL,
    `scopes` TEXT NOT NULL,
    `allowed_schools` TEXT DEFAULT NULL,
    `service_user_fk` INT NOT NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_used_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_api_client_client_id` (`client_id`),
    KEY `idx_api_client_service_user` (`service_user_fk`),
    KEY `idx_api_client_active` (`active`),
    CONSTRAINT `fk_api_client_service_user`
        FOREIGN KEY (`service_user_fk`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_refresh_token` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `token_hash` CHAR(64) NOT NULL,
    `family_id` CHAR(36) NOT NULL,
    `user_fk` INT NOT NULL,
    `sid` CHAR(36) NOT NULL,
    `school_fk` VARCHAR(8) DEFAULT NULL,
    `year` SMALLINT DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    `last_used_at` DATETIME DEFAULT NULL,
    `idle_expires_at` DATETIME NOT NULL,
    `absolute_expires_at` DATETIME NOT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `revoked_at` DATETIME DEFAULT NULL,
    `replaced_by_fk` INT DEFAULT NULL,
    `credential_fingerprint` CHAR(64) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_api_refresh_token_hash` (`token_hash`),
    KEY `idx_api_refresh_token_family` (`family_id`),
    KEY `idx_api_refresh_token_user` (`user_fk`),
    KEY `idx_api_refresh_token_replaced_by` (`replaced_by_fk`),
    CONSTRAINT `fk_api_refresh_token_user`
        FOREIGN KEY (`user_fk`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_auth_attempt` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `bucket` CHAR(64) NOT NULL,
    `window_start` DATETIME NOT NULL,
    `attempts` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_api_auth_attempt_bucket_window` (`bucket`, `window_start`),
    KEY `idx_api_auth_attempt_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
