-- Runs once, on first container start.
-- A dedicated database for the MariaDB parity test run so the suite can never
-- touch the dev database (see phpunit.mariadb.xml).
CREATE DATABASE IF NOT EXISTS `photobooth_test`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

-- Keep the dev database's default collation in line with the tables that
-- Laravel creates (DB_COLLATION). The cPanel database should match too.
ALTER DATABASE `photobooth`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

-- Default MARIADB_USER from .env.example; update if you change DB_USERNAME.
GRANT ALL PRIVILEGES ON `photobooth_test`.* TO `photobooth`@`%`;
FLUSH PRIVILEGES;
