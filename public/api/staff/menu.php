<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../backend/middleware/staff_auth.php';
require_once __DIR__ . '/../../../backend/helpers/events.php';

const STAFF_MENU_SELECT = 'SELECT m.id, m.category_id, c.name AS category_name,
    m.cuisine_id, cu.name AS cuisine_name, m.name, m.description, m.price, m.image_url, m.is_available
    FROM menu_items AS m
    JOIN menu_categories AS c ON c.id = m.category_id
    JOIN cuisines AS cu ON cu.id = m.cuisine_id';

function staff_menu_item(array $row): array
{
    foreach (['id', 'category_id', 'cuisine_id', 'price'] as $field) {
        $row[$field] = (int)$row[$field];
    }
    $row['is_available'] = (bool)$row['is_available'];
    return $row;
}

function staff_menu_image_url(mixed $value): string
{
    $url = validate_text($value, 'image_url', 255);
    $parts = parse_url($url);
    $isHttps = $parts !== false && strtolower($parts['scheme'] ?? '') === 'https'
        && filter_var($url, FILTER_VALIDATE_URL) !== false
        && !isset($parts['user']) && !isset($parts['pass']);
    $isRelative = $parts !== false && !isset($parts['scheme']) && !isset($parts['host'])
        && ($parts['path'] ?? '') !== '' && !str_starts_with($url, '//');
    if ((!$isHttps && !$isRelative) || preg_match('/[\p{Z}\x00-\x20\x7f]/u', $url) || str_contains($url, "\\")) {
        invalid_field('image_url', 'Dùng đường dẫn ảnh tương đối hoặc URL HTTPS hợp lệ.');
    }
    return $url;
}

function staff_menu_changes(array $input, bool $creating): array
{
    $required = ['category_id', 'cuisine_id', 'name', 'price'];
    validate_fields(
        $input,
        [...$required, 'description', 'image_url', 'is_available'],
        $creating ? $required : []
    );
    if ($input === []) {
        throw new ApiException(422, 'VALIDATION_ERROR', 'Cần ít nhất một trường để cập nhật món.');
    }

    $changes = [];
    foreach ($input as $field => $value) {
        $changes[$field] = match ($field) {
            'category_id', 'cuisine_id' => validate_id($value, $field),
            'name' => validate_text($value, $field, 150),
            'description' => $value === null ? null : validate_text($value, $field, 500, true),
            'price' => validate_int($value, $field, 0, 999_999_999_999),
            'image_url' => $value === null ? null : staff_menu_image_url($value),
            'is_available' => (int)validate_bool($value, $field),
        };
    }
    return $changes;
}

api_run(function (): void {
    $method = api_require_method('GET', 'POST', 'PATCH');
    $user = staff_require_user();
    if ($method !== 'GET') {
        if ($user['role'] !== 'admin') {
            throw new ApiException(403, 'FORBIDDEN', 'Chỉ Admin được cập nhật thực đơn.');
        }
        staff_require_csrf();
    }
    session_write_close();
    // Thực đơn dùng chung nên không nhận branch_id; tham số lạ trả 422.
    $allowed = match ($method) {
        'GET' => ['category_id', 'cuisine_id', 'q'],
        'POST' => [],
        'PATCH' => ['id'],
    };
    validate_fields($_GET, $allowed, $method === 'PATCH' ? ['id'] : []);
    $pdo = db();

    if ($method === 'GET') {
        $conditions = [];
        $params = [];
        foreach (['category_id', 'cuisine_id'] as $field) {
            if (isset($_GET[$field])) {
                $conditions[] = "m.$field = ?";
                $params[] = validate_id($_GET[$field], $field);
            }
        }
        if (isset($_GET['q'])) {
            $term = validate_text($_GET['q'], 'q', 150, true);
            if ($term !== '') {
                $conditions[] = "m.name LIKE ? ESCAPE '!'";
                $params[] = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            }
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $query = $pdo->prepare(STAFF_MENU_SELECT . $where . ' ORDER BY m.category_id, m.id');
        $query->execute($params);
        api_success(array_map('staff_menu_item', $query->fetchAll()));
        return;
    }

    $creating = $method === 'POST';
    $id = $creating ? null : validate_id($_GET['id']);
    $changes = staff_menu_changes(json_body(), $creating);
    $item = db_transaction($pdo, function (PDO $pdo) use ($id, $changes): array {
        if ($id !== null) {
            $lock = $pdo->prepare('SELECT id FROM menu_items WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            if ($lock->fetchColumn() === false) {
                throw new ApiException(404, 'NOT_FOUND', 'Không tìm thấy món.');
            }
        }

        foreach (['category_id' => 'menu_categories', 'cuisine_id' => 'cuisines'] as $field => $table) {
            if (isset($changes[$field])) {
                $reference = $pdo->prepare("SELECT id FROM $table WHERE id = ? LOCK IN SHARE MODE");
                $reference->execute([$changes[$field]]);
                if ($reference->fetchColumn() === false) {
                    invalid_field($field, 'Không tìm thấy giá trị tham chiếu.');
                }
            }
        }

        if ($id === null) {
            $insert = $pdo->prepare('INSERT INTO menu_items
                (category_id, cuisine_id, name, description, price, image_url, is_available, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))');
            $insert->execute([
                $changes['category_id'], $changes['cuisine_id'], $changes['name'],
                $changes['description'] ?? null, $changes['price'], $changes['image_url'] ?? null,
                $changes['is_available'] ?? 1,
            ]);
            $id = (int)$pdo->lastInsertId();
        } else {
            // Các tên cột đã được giới hạn trong staff_menu_changes().
            $assignments = array_map(static fn(string $field): string => "$field = ?", array_keys($changes));
            $update = $pdo->prepare('UPDATE menu_items SET ' . implode(', ', $assignments)
                . ', updated_at = UTC_TIMESTAMP(6) WHERE id = ?');
            $update->execute([...array_values($changes), $id]);
        }

        $query = $pdo->prepare(STAFF_MENU_SELECT . ' WHERE m.id = ?');
        $query->execute([$id]);
        $result = staff_menu_item($query->fetch());
        append_event($pdo, null, 'menu.updated', $id, ['menu_item_id' => $id]);
        return $result;
    });

    api_success($item, $creating ? 'Created' : 'OK', $creating ? 201 : 200);
});
