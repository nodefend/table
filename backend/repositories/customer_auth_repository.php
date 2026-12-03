<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER AUTHENTICATION REPOSITORY
 * =========================================================
 *
 * Responsibilities:
 * - Create customer accounts.
 * - Find customers by email or ID.
 * - Update customer profiles.
 * - Update customer passwords.
 * - Link reservations to authenticated customers.
 * - Retrieve customer reservation history.
 *
 * This repository does not manage Staff accounts.
 */

require_once __DIR__ . '/../config/database.php';


/* =========================================================
   01. Find customer by email
   ========================================================= */

function customer_auth_find_by_email(
    PDO $pdo,
    string $email
): ?array {

    $sql = "
        SELECT
            id,
            full_name,
            email,
            phone,
            password_hash,
            is_active,
            created_at,
            updated_at
        FROM customers
        WHERE email = :email
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'email' => $email
    ]);

    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

    return $customer === false
        ? null
        : $customer;
}


/* =========================================================
   02. Find customer by ID
   ========================================================= */

function customer_auth_find_by_id(
    PDO $pdo,
    int $customerId
): ?array {

    $sql = "
        SELECT
            id,
            full_name,
            email,
            phone,
            password_hash,
            is_active,
            created_at,
            updated_at
        FROM customers
        WHERE id = :id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'id' => $customerId
    ]);

    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

    return $customer === false
        ? null
        : $customer;
}


/* =========================================================
   03. Create customer account
   ========================================================= */

function customer_auth_create(
    PDO $pdo,
    string $fullName,
    string $email,
    string $phone,
    string $passwordHash
): int {

    $sql = "
        INSERT INTO customers (
            full_name,
            email,
            phone,
            password_hash,
            is_active,
            created_at,
            updated_at
        )
        VALUES (
            :full_name,
            :email,
            :phone,
            :password_hash,
            1,
            UTC_TIMESTAMP(6),
            UTC_TIMESTAMP(6)
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'full_name'     => $fullName,
        'email'         => $email,
        'phone'         => $phone,
        'password_hash' => $passwordHash
    ]);

    return (int) $pdo->lastInsertId();
}


/* =========================================================
   04. Public customer information
   ========================================================= */

/*
 * Password hashes must never be returned
 * in public API responses.
 */

function customer_auth_public_data(
    array $customer
): array {

    return [
        'id' => (int) $customer['id'],

        'full_name' =>
            (string) $customer['full_name'],

        'email' =>
            (string) $customer['email'],

        'phone' =>
            (string) $customer['phone'],

        'is_active' =>
            (bool) $customer['is_active'],

        'created_at' =>
            (string) $customer['created_at'],

        'updated_at' =>
            (string) $customer['updated_at']
    ];
}


/* =========================================================
   05. Update customer profile
   ========================================================= */

function customer_auth_update_profile(
    PDO $pdo,
    int $customerId,
    string $fullName,
    string $phone
): void {

    $sql = "
        UPDATE customers
        SET
            full_name = :full_name,
            phone = :phone,
            updated_at = UTC_TIMESTAMP(6)
        WHERE id = :id
          AND is_active = 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'full_name' => $fullName,
        'phone'     => $phone,
        'id'        => $customerId
    ]);
}


/* =========================================================
   06. Update customer password
   ========================================================= */

/*
 * Compare the existing hash to avoid overwriting
 * a password changed by a concurrent request.
 */

function customer_auth_update_password(
    PDO $pdo,
    int $customerId,
    string $currentPasswordHash,
    string $newPasswordHash
): bool {

    $sql = "
        UPDATE customers
        SET
            password_hash = :new_password_hash,
            updated_at = UTC_TIMESTAMP(6)
        WHERE id = :id
          AND BINARY password_hash = :current_password_hash
          AND is_active = 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'new_password_hash' =>
            $newPasswordHash,

        'current_password_hash' =>
            $currentPasswordHash,

        'id' =>
            $customerId
    ]);

    return $stmt->rowCount() === 1;
}


/* =========================================================
   07. Link reservation to customer
   ========================================================= */

/*
 * This function must be called inside the existing
 * reservation creation transaction.
 */

function customer_auth_link_reservation(
    PDO $pdo,
    int $customerId,
    int $reservationId
): void {

    if (!$pdo->inTransaction()) {

        throw new LogicException(
            'Reservation ownership must be saved '
            . 'inside a transaction.'
        );
    }

    $sql = "
        INSERT INTO customer_reservations (
            customer_id,
            reservation_id,
            created_at
        )
        SELECT
            id,
            :reservation_id,
            UTC_TIMESTAMP(6)
        FROM customers
        WHERE id = :customer_id
          AND is_active = 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'customer_id'    => $customerId,
        'reservation_id' => $reservationId
    ]);

    if ($stmt->rowCount() !== 1) {

        throw new RuntimeException(
            'Unable to link reservation to customer.'
        );
    }
}


/* =========================================================
   08. Check reservation ownership
   ========================================================= */

function customer_auth_owns_reservation(
    PDO $pdo,
    int $customerId,
    int $reservationId
): bool {

    $sql = "
        SELECT 1
        FROM customer_reservations cr

        INNER JOIN customers c
            ON c.id = cr.customer_id

        WHERE cr.customer_id = :customer_id
          AND cr.reservation_id = :reservation_id
          AND c.is_active = 1

        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'customer_id'    => $customerId,
        'reservation_id' => $reservationId
    ]);

    return $stmt->fetchColumn() !== false;
}


/* =========================================================
   09. Customer reservation history
   ========================================================= */

function customer_auth_get_reservations(
    PDO $pdo,
    int $customerId,
    int $limit = 20,
    int $offset = 0
): array {

    if (
        $limit < 1 ||
        $limit > 100 ||
        $offset < 0
    ) {

        throw new InvalidArgumentException(
            'Invalid pagination parameters.'
        );
    }

    $sql = "
        SELECT
            r.id,
            r.reservation_code,
            b.id AS branch_id,
            b.name AS branch_name,
            b.city,
            t.id AS table_id,
            t.table_number,
            a.area_type,
            a.name AS area_name,
            r.customer_name,
            r.phone,
            r.party_size,
            r.start_at,
            r.end_at,
            r.status,
            r.note,
            r.created_at,
            r.updated_at

        FROM customer_reservations cr

        INNER JOIN customers c
            ON c.id = cr.customer_id

        INNER JOIN reservations r
            ON r.id = cr.reservation_id

        INNER JOIN restaurant_tables t
            ON t.id = r.table_id

        INNER JOIN branches b
            ON b.id = t.branch_id

        INNER JOIN restaurant_areas a
            ON a.id = t.area_id
           AND a.branch_id = t.branch_id

        WHERE cr.customer_id = :customer_id
          AND c.is_active = 1

        ORDER BY
            r.start_at DESC,
            r.id DESC

        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->bindValue(
        ':customer_id',
        $customerId,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':limit',
        $limit,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':offset',
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/* =========================================================
   10. Count customer reservations
   ========================================================= */

function customer_auth_count_reservations(
    PDO $pdo,
    int $customerId
): int {

    $sql = "
        SELECT COUNT(*)

        FROM customer_reservations cr

        INNER JOIN customers c
            ON c.id = cr.customer_id

        WHERE cr.customer_id = :customer_id
          AND c.is_active = 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'customer_id' => $customerId
    ]);

    return (int) $stmt->fetchColumn();
}