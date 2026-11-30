<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../config/database.php';

/**
 * Retrieve active menu categories.
 */
function get_customer_menu_categories(): array
{
    $pdo = db();

    $stmt = $pdo->query("
        SELECT
            id,
            name,
            is_active
        FROM menu_categories
        WHERE is_active = 1
        ORDER BY id ASC
    ");

    $rows = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    return array_map(
        static function (array $row): array {

            return [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'is_active' =>
                    (bool) $row['is_active']
            ];
        },
        $rows
    );
}

/**
 * Retrieve active cuisines.
 */
function get_customer_menu_cuisines(): array
{
    $pdo = db();

    $stmt = $pdo->query("
        SELECT
            id,
            name,
            is_active
        FROM cuisines
        WHERE is_active = 1
        ORDER BY id ASC
    ");

    $rows = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    return array_map(
        static function (array $row): array {

            return [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'is_active' =>
                    (bool) $row['is_active']
            ];
        },
        $rows
    );
}

/**
 * Retrieve available public menu items.
 *
 * All optional filters are combined with AND.
 */
function get_customer_menu_items(
    ?int $categoryId = null,
    ?int $cuisineId = null,
    ?string $q = null
): array {

    $pdo = db();

    $sql = "
        SELECT
            m.id,

            m.category_id,
            c.name AS category_name,

            m.cuisine_id,
            cu.name AS cuisine_name,

            m.name,
            m.description,
            m.price,
            m.image_url,
            m.is_available

        FROM menu_items AS m

        INNER JOIN menu_categories AS c
            ON c.id = m.category_id

        INNER JOIN cuisines AS cu
            ON cu.id = m.cuisine_id

        WHERE m.is_available = 1
          AND c.is_active = 1
          AND cu.is_active = 1
    ";

    $params = [];

    // Filter by category.
    if ($categoryId !== null) {

        $sql .= "
            AND m.category_id = :category_id
        ";

        $params['category_id'] =
            $categoryId;
    }

    // Filter by cuisine.
    if ($cuisineId !== null) {

        $sql .= "
            AND m.cuisine_id = :cuisine_id
        ";

        $params['cuisine_id'] =
            $cuisineId;
    }

    // Search menu item names.
    if ($q !== null && $q !== '') {

        // Escape LIKE wildcard characters.
        $escaped = strtr(
            $q,
            [
                '!' => '!!',
                '%' => '!%',
                '_' => '!_'
            ]
        );

        $sql .= "
            AND m.name LIKE :q ESCAPE '!'
        ";

        $params['q'] =
            '%' . $escaped . '%';
    }

    // Deterministic API ordering.
    $sql .= "
        ORDER BY m.category_id ASC, m.id ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $rows = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    return array_map(
        static function (array $row): array {

            return [
                'id' =>
                    (int) $row['id'],

                'category_id' =>
                    (int) $row['category_id'],

                'category_name' =>
                    $row['category_name'],

                'cuisine_id' =>
                    (int) $row['cuisine_id'],

                'cuisine_name' =>
                    $row['cuisine_name'],

                'name' =>
                    $row['name'],

                'description' =>
                    $row['description'],

                'price' =>
                    (int) $row['price'],

                'image_url' =>
                    $row['image_url'],

                'is_available' =>
                    (bool) $row['is_available']
            ];
        },
        $rows
    );
}
