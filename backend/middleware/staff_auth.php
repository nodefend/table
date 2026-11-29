<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/validation.php';

function staff_request_is_https(): bool
{
    $https = strtolower($_SERVER['HTTPS'] ?? '');
    return $https === 'on' || $https === '1';
}

function staff_require_login_origin(): void
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $scheme = staff_request_is_https() ? 'https' : 'http';
    $expected = $scheme . '://' . strtolower($host);
    $origin = strtolower($_SERVER['HTTP_ORIGIN'] ?? '');

    if ($host === '' || $origin !== $expected) {
        throw new ApiException(403, 'FORBIDDEN', 'Nguồn yêu cầu đăng nhập không hợp lệ.');
    }
}

function staff_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() !== 'TableFlowStaff') {
            throw new LogicException('Staff endpoints require the TableFlowStaff session');
        }
        return;
    }

    session_name('TableFlowStaff');
    if (!session_start([
        'use_strict_mode' => true,
        'use_cookies' => true,
        'use_only_cookies' => true,
        'use_trans_sid' => false,
        'cookie_lifetime' => 0,
        'cookie_path' => '/',
        'cookie_domain' => '',
        'cookie_secure' => staff_request_is_https(),
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ])) {
        throw new RuntimeException('Could not start staff session');
    }
}

// Dùng giới hạn theo địa chỉ kết nối thực, không đọc header chuyển tiếp do client gửi.
function staff_limit_login_attempts(): void
{
    $limit = 10;
    $windowSeconds = 300;
    $directory = dirname(__DIR__, 2) . '/cache/staff-login';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Staff login cache is not writable');
    }

    $address = inet_pton($_SERVER['REMOTE_ADDR'] ?? '');
    if ($address === false) {
        throw new RuntimeException('Missing valid client address for login limit');
    }
    $key = hash('sha256', $address);
    $file = fopen($directory . '/' . $key, 'c+');
    if ($file === false) {
        throw new RuntimeException('Could not open staff login counter');
    }

    try {
        if (!flock($file, LOCK_EX)) {
            throw new RuntimeException('Could not lock staff login counter');
        }
        $raw = stream_get_contents($file);
        if ($raw === false) {
            throw new RuntimeException('Could not read staff login counter');
        }
        $counter = json_decode($raw, true);
        $now = time();
        $expires = (int)($counter['expires'] ?? 0);
        $attempts = (int)($counter['attempts'] ?? 0);
        if ($expires <= $now) {
            $expires = $now + $windowSeconds;
            $attempts = 0;
        }
        if ($attempts >= $limit) {
            header('Retry-After: ' . ($expires - $now));
            throw new ApiException(429, 'RATE_LIMITED', 'Quá nhiều lần đăng nhập. Vui lòng thử lại sau.');
        }

        $value = json_encode(['expires' => $expires, 'attempts' => $attempts + 1], JSON_THROW_ON_ERROR);
        if (!rewind($file) || !ftruncate($file, 0) || fwrite($file, $value) !== strlen($value) || !fflush($file)) {
            throw new RuntimeException('Could not update staff login counter');
        }
    } finally {
        fclose($file);
    }
}

function staff_find_active_account(int|string $identity): ?array
{
    // Kiểu của khóa do PHP xác định. Tên cột lấy từ hai hằng SQL, giá trị lấy qua PDO.
    $key = is_int($identity) ? 'u.id' : 'u.username';
    $query = db()->prepare(
        "SELECT u.id, u.username, u.display_name, u.role, u.branch_id, u.password_hash
         FROM users AS u
         LEFT JOIN branches AS b ON b.id = u.branch_id
         WHERE $key = ? AND u.is_active = 1
           AND (u.role = 'admin' OR (u.role = 'staff' AND b.is_active = 1))"
    );
    $query->execute([$identity]);
    $account = $query->fetch();
    return $account === false ? null : $account;
}

function staff_public_user(array $account): array
{
    return [
        'id' => (int)$account['id'],
        'username' => $account['username'],
        'display_name' => $account['display_name'],
        'role' => $account['role'],
        'branch_id' => $account['branch_id'] === null ? null : (int)$account['branch_id'],
    ];
}

function staff_require_user(): array
{
    staff_start_session();
    $id = $_SESSION['staff_user_id'] ?? null;
    if (is_int($id) && $id > 0) {
        $account = staff_find_active_account($id);
        if ($account !== null) {
            return staff_public_user($account);
        }
        staff_destroy_session();
    }

    throw new ApiException(401, 'UNAUTHENTICATED', 'Vui lòng đăng nhập lại.');
}

function staff_require_csrf(): void
{
    $token = $_SESSION['staff_csrf_token'] ?? '';
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($token === '' || !hash_equals($token, $sent)) {
        throw new ApiException(403, 'CSRF_INVALID', 'Mã xác thực yêu cầu không hợp lệ.');
    }
}

// Gọi với user từ staff_require_user(). Khi truy vấn theo ID, endpoint vẫn
// phải đối chiếu bàn, lượt đặt hoặc đơn gọi món với chi nhánh được trả về.
function staff_require_branch(array $user, mixed $requestedBranch = null): int
{
    if ($user['role'] === 'staff') {
        $assignedBranch = $user['branch_id'];
        if ($requestedBranch !== null && validate_id($requestedBranch, 'branch_id') !== $assignedBranch) {
            throw new ApiException(403, 'FORBIDDEN', 'Bạn không có quyền truy cập chi nhánh này.');
        }
        return $assignedBranch;
    }

    $branchId = validate_id($requestedBranch, 'branch_id');
    $query = db()->prepare('SELECT id FROM branches WHERE id = ? AND is_active = 1');
    $query->execute([$branchId]);
    if ($query->fetchColumn() === false) {
        throw new ApiException(403, 'FORBIDDEN', 'Chi nhánh không khả dụng.');
    }
    return $branchId;
}

function staff_destroy_session(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    if (!session_destroy()) {
        throw new RuntimeException('Could not destroy staff session');
    }
    if (!setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $cookie['path'],
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'],
    ])) {
        throw new RuntimeException('Could not clear staff session cookie');
    }
}
