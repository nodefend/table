<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../backend/middleware/staff_auth.php';

api_run(function (): void {
    api_require_method('GET');
    $user = staff_require_user();
    session_write_close();
    validate_fields($_GET, []);

    $sql = 'SELECT id, branch_code, name, city, address, phone, opening_time, closing_time, is_active
            FROM branches';
    $params = [];
    if ($user['role'] === 'staff') {
        $sql .= ' WHERE id = ? AND is_active = 1';
        $params[] = $user['branch_id'];
    }

    $query = db()->prepare($sql . ' ORDER BY branch_code');
    $query->execute($params);
    $branches = [];
    foreach ($query as $branch) {
        $branch['id'] = (int)$branch['id'];
        $branch['is_active'] = (bool)$branch['is_active'];
        $branches[] = $branch;
    }
    api_success($branches);
});
