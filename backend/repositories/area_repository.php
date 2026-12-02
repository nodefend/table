<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';

/**
 * Retrieve active areas belonging to an active branch.
 */
function get_active_areas(int $branchId): array
{
    $pdo = db();

    // Check whether the branch exists.
    $stmt = $pdo->prepare("
        SELECT id, is_active
        FROM branches
        WHERE id = :branch_id
    ");

    $stmt->execute([
        'branch_id' => $branchId
    ]);

    $branch = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$branch) {
        throw new ApiException(
            404,
            'NOT_FOUND',
            'Không tìm thấy chi nhánh.'
        );
    }

    // Reject inactive branches.
    if (!(bool) $branch['is_active']) {
        throw new ApiException(
            409,
            'BRANCH_UNAVAILABLE',
            'Chi nhánh hiện không hoạt động.'
        );
    }

    // Retrieve areas and table statistics.
    $sql = "
        SELECT
            a.id,
            a.branch_id,
            a.name,
            a.area_type,
            a.description,
            a.image_url,
            a.is_active,

            COUNT(t.id) AS table_count,

            COALESCE(
                MAX(t.capacity), 0
            ) AS max_capacity,

            CASE
                WHEN a.area_type = 'vip' THEN 5
                ELSE 0
            END AS vip_rate

        FROM restaurant_areas AS a

        LEFT JOIN restaurant_tables AS t
            ON t.area_id = a.id
            AND t.branch_id = a.branch_id

        WHERE a.branch_id = :branch_id
            AND a.is_active = 1

        GROUP BY
            a.id,
            a.branch_id,
            a.name,
            a.area_type,
            a.description,
            a.image_url,
            a.is_active

        ORDER BY a.id ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'branch_id' => $branchId
    ]);

    $areas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Normalize response data types.
    foreach ($areas as &$area) {

        $area['id'] = (int) $area['id'];

        $area['branch_id'] =
            (int) $area['branch_id'];

        $area['is_active'] =
            (bool) $area['is_active'];

        $area['table_count'] =
            (int) $area['table_count'];

        $area['max_capacity'] =
            (int) $area['max_capacity'];

        $area['vip_rate'] =
            (int) $area['vip_rate'];
    }

    unset($area);

    return $areas;
}