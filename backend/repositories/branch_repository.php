<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Retrieve active branches.
 * Optionally filter branches by city.
 */
function get_active_branches(?string $city = null): array
{
    $pdo = db();

    $sql = "
        SELECT
            id,
            branch_code,
            name,
            city,
            address,
            phone,
            opening_time,
            closing_time,
            is_active
        FROM branches
        WHERE is_active = 1
    ";

    $params = [];

    if ($city !== null && $city !== '') {
        $sql .= " AND city = :city";
        $params['city'] = $city;
    }

    $sql .= " ORDER BY branch_code ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($branches as &$branch) {
        $branch['id'] = (int) $branch['id'];
        $branch['is_active'] = (bool) $branch['is_active'];
    }

    unset($branch);

    return $branches;
}