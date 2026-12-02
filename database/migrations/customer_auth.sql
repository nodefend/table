-- =========================================================
-- TABLEFLOW - CUSTOMER AUTHENTICATION
-- Compatible with MySQL and MariaDB
-- =========================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';


-- =========================================================
-- 01. Customer accounts
-- =========================================================

CREATE TABLE IF NOT EXISTS customers (

    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    full_name VARCHAR(120) NOT NULL,

    email VARCHAR(254) NOT NULL,

    phone VARCHAR(20) NOT NULL,

    password_hash VARCHAR(255) NOT NULL,

    is_active TINYINT(1) NOT NULL DEFAULT 1,

    created_at DATETIME(6) NOT NULL
        DEFAULT CURRENT_TIMESTAMP(6),

    updated_at DATETIME(6) NOT NULL
        DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),

    PRIMARY KEY (id),

    UNIQUE KEY uq_customers_email (email),

    CONSTRAINT chk_customers_active
        CHECK (is_active IN (0, 1))

) ENGINE = InnoDB

DEFAULT CHARSET = utf8mb4

COLLATE = utf8mb4_unicode_ci;


-- =========================================================
-- 02. Customer reservation ownership
-- =========================================================

CREATE TABLE IF NOT EXISTS customer_reservations (

    customer_id BIGINT UNSIGNED NOT NULL,

    reservation_id BIGINT UNSIGNED NOT NULL,

    created_at DATETIME(6) NOT NULL
        DEFAULT CURRENT_TIMESTAMP(6),

    PRIMARY KEY (customer_id, reservation_id),

    UNIQUE KEY uq_customer_reservation
        (reservation_id),

    CONSTRAINT fk_cr_customer

        FOREIGN KEY (customer_id)

        REFERENCES customers (id)

        ON DELETE RESTRICT

        ON UPDATE RESTRICT,

    CONSTRAINT fk_cr_reservation

        FOREIGN KEY (reservation_id)

        REFERENCES reservations (id)

        ON DELETE CASCADE

        ON UPDATE RESTRICT

) ENGINE = InnoDB

DEFAULT CHARSET = utf8mb4

COLLATE = utf8mb4_unicode_ci;