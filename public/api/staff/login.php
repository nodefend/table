<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../backend/middleware/staff_auth.php';

api_run(function (): void {
api_require_method('POST');
    staff_require_login_origin();
    $input = json_body();
    validate_fields($input, ['username', 'password'], ['username', 'password']);
    $username = validate_text($input['username'], 'username', 80);
    $password = $input['password'];
    
    if (!is_string($password) || $password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
        invalid_field('password', 'Mật khẩu phải có từ 1 đến 72 byte và không chứa byte NUL.');
    }
    staff_limit_login_attempts();
    $account = staff_find_active_account($username);
    // Dùng hash bcrypt dự phòng cùng cost với seed để vẫn chạy password_verify khi không có tài khoản.
    $hash = $account['password_hash'] ?? '$2y$08$AUaaz/VD9v361bxEZpsEtO1pyI6wA3ZF36vh1ifAevB93yNWSn3Sy';
    if (!password_verify($password, $hash) || $account === null) {
        throw new ApiException(401, 'INVALID_CREDENTIALS', 'Tên đăng nhập hoặc mật khẩu không hợp lệ.');
    }
    staff_forgive_login_attempt();
    staff_start_session();
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Could not regenerate staff session');
    }
    $user = staff_public_user($account);
    $token = bin2hex(random_bytes(32));
    $_SESSION = ['staff_user_id' => $user['id'], 'staff_csrf_token' => $token];
    if (!session_write_close()) {
        throw new RuntimeException('Could not save staff session');
    }

    api_success(['user' => $user, 'csrf_token' => $token]);

});

