<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER AUTHENTICATION SERVICE
 * =========================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/customer_auth_limit.php';
require_once __DIR__ . '/../middleware/customer_auth.php';
require_once __DIR__ . '/../repositories/customer_auth_repository.php';


/* =========================================================
   01. Authentication configuration
   ========================================================= */

const CUSTOMER_PASSWORD_MIN_LENGTH = 8;
const CUSTOMER_PASSWORD_MAX_BYTES = 72;
const CUSTOMER_EMAIL_MAX_LENGTH = 254;


/* =========================================================
   02. Validate email
   ========================================================= */

function customer_auth_validate_email(
    mixed $value
): string {

    if (!is_string($value)) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Email không hợp lệ.',
            ['email' => 'Email không hợp lệ.']
        );

    }

    $email = strtolower(trim($value));

    if (
        $email === '' ||
        strlen($email) > CUSTOMER_EMAIL_MAX_LENGTH ||
        filter_var($email, FILTER_VALIDATE_EMAIL) === false
    ) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Email không hợp lệ.',
            ['email' => 'Vui lòng nhập email hợp lệ.']
        );

    }

    return $email;
}


/* =========================================================
   03. Validate new password
   ========================================================= */

function customer_auth_validate_password(
    mixed $value,
    string $field = 'password'
): string {

    if (!is_string($value)) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu không hợp lệ.',
            [$field => 'Mật khẩu không hợp lệ.']
        );

    }

    if (
        !mb_check_encoding($value, 'UTF-8') ||
        str_contains($value, "\0")
    ) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu chứa ký tự không hợp lệ.',
            [$field => 'Mật khẩu chứa ký tự không hợp lệ.']
        );

    }

    if (
        mb_strlen($value, 'UTF-8') <
        CUSTOMER_PASSWORD_MIN_LENGTH
    ) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu phải có ít nhất 8 ký tự.',
            [$field => 'Mật khẩu phải có ít nhất 8 ký tự.']
        );

    }

    if (strlen($value) > CUSTOMER_PASSWORD_MAX_BYTES) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu vượt quá độ dài cho phép.',
            [$field => 'Mật khẩu không được vượt quá 72 byte.']
        );

    }

    if (trim($value) === '') {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu không hợp lệ.',
            [$field => 'Mật khẩu không được chỉ chứa khoảng trắng.']
        );

    }

    return $value;
}


/* =========================================================
   04. Validate existing password
   ========================================================= */

function customer_auth_validate_login_password(
    mixed $value,
    string $field = 'password'
): string {

    if (
        !is_string($value) ||
        $value === '' ||
        strlen($value) > CUSTOMER_PASSWORD_MAX_BYTES ||
        str_contains($value, "\0")
    ) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu không hợp lệ.',
            [$field => 'Vui lòng nhập mật khẩu hợp lệ.']
        );

    }

    return $value;
}


/* =========================================================
   05. Generate password hash
   ========================================================= */

function customer_auth_hash_password(
    string $password
): string {

    return password_hash(
        $password,
        PASSWORD_DEFAULT
    );
}


/* =========================================================
   06. Check duplicate email error
   ========================================================= */

function customer_auth_is_duplicate_email(
    PDOException $exception
): bool {

    $errorInfo = $exception->errorInfo ?? [];

    $driverCode = (int) ($errorInfo[1] ?? 0);

    $message = strtolower(
        (string) ($errorInfo[2] ?? '')
    );

    return
        $driverCode === 1062 &&
        str_contains(
            $message,
            'uq_customers_email'
        );
}


/* =========================================================
   07. Register customer
   ========================================================= */

function customer_auth_register(
    array $input
): array {

    customer_auth_no_cache();

    customer_require_origin();

    customer_auth_limit_attempt('register');

    validate_fields(
        $input,
        [
            'full_name',
            'email',
            'phone',
            'password',
            'confirm_password'
        ],
        [
            'full_name',
            'email',
            'phone',
            'password',
            'confirm_password'
        ]
    );

    $fullName = validate_text(
        $input['full_name'],
        'full_name',
        120
    );

    $email = customer_auth_validate_email(
        $input['email']
    );

    $phone = validate_phone(
        $input['phone']
    );

    $password = customer_auth_validate_password(
        $input['password']
    );

    $confirmPassword = $input['confirm_password'];

    if (
        !is_string($confirmPassword) ||
        $password !== $confirmPassword
    ) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu xác nhận không khớp.',
            [
                'confirm_password' =>
                    'Mật khẩu xác nhận không khớp.'
            ]
        );

    }

    /*
     * Hash the password before starting the
     * database transaction.
     */

    $passwordHash = customer_auth_hash_password(
        $password
    );

    try {

        /*
         * FIX 01:
         * db_transaction requires PDO and callback.
         */

        $account = db_transaction(

            db(),

            function (PDO $pdo) use (
                $fullName,
                $email,
                $phone,
                $passwordHash
            ): array {

                $customerId = customer_auth_create(
                    $pdo,
                    $fullName,
                    $email,
                    $phone,
                    $passwordHash
                );

                $customer = customer_auth_find_by_id(
                    $pdo,
                    $customerId
                );

                if ($customer === null) {

                    throw new RuntimeException(
                        'Could not retrieve created customer.'
                    );

                }

                return $customer;
            }

        );

    } catch (PDOException $exception) {

        if (
            customer_auth_is_duplicate_email(
                $exception
            )
        ) {

            throw new ApiException(
                409,
                'EMAIL_ALREADY_EXISTS',
                'Email này đã được sử dụng.',
                [
                    'email' =>
                        'Email này đã được đăng ký.'
                ]
            );

        }

        throw $exception;
    }

    /*
     * Registration does not automatically create
     * an authenticated session.
     */

    return customer_auth_public_data($account);
}


/* =========================================================
   08. Invalid login response
   ========================================================= */

function customer_auth_invalid_credentials(): never
{
    throw new ApiException(
        401,
        'INVALID_CREDENTIALS',
        'Email hoặc mật khẩu không chính xác.'
    );
}


/* =========================================================
   09. Login customer
   ========================================================= */

function customer_auth_login(
    array $input
): array {

    customer_auth_no_cache();

    customer_require_origin();

    customer_auth_limit_attempt('login');

    validate_fields(
        $input,
        ['email', 'password'],
        ['email', 'password']
    );

    $email = customer_auth_validate_email(
        $input['email']
    );

    $password = customer_auth_validate_login_password(
        $input['password']
    );

    $pdo = db();

    $account = customer_auth_find_by_email(
        $pdo,
        $email
    );

    /*
     * Use a dummy bcrypt hash for unknown accounts
     * to reduce timing differences.
     */

    $dummyHash =
        '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    $hash = $account === null
        ? $dummyHash
        : (string) $account['password_hash'];

    $passwordValid = password_verify(
        $password,
        $hash
    );

    if (
        $account === null ||
        !$passwordValid ||
        (int) $account['is_active'] !== 1
    ) {

        customer_auth_invalid_credentials();

    }

    /*
     * Upgrade the password hash when the current
     * PHP hashing configuration has changed.
     */

    if (
        password_needs_rehash(
            $hash,
            PASSWORD_DEFAULT
        )
    ) {

        $newHash = customer_auth_hash_password(
            $password
        );

        $updated = customer_auth_update_password(
            $pdo,
            (int) $account['id'],
            $hash,
            $newHash
        );

        if (!$updated) {

            customer_auth_invalid_credentials();

        }

        $account = customer_auth_find_by_id(
            $pdo,
            (int) $account['id']
        );

        if (
            $account === null ||
            (int) $account['is_active'] !== 1 ||
            !hash_equals(
                $newHash,
                (string) $account['password_hash']
            )
        ) {

            customer_auth_invalid_credentials();

        }

    }

    $session = customer_create_session(
        $account
    );

    customer_close_session();

    return [
        'authenticated' => true,
        'customer' => $session['customer'],
        'csrf_token' => $session['csrf_token']
    ];
}


/* =========================================================
   10. Logout customer
   ========================================================= */

function customer_auth_logout(): array
{
    customer_require_write_access();

    customer_destroy_session();

    return [
        'authenticated' => false
    ];
}


/* =========================================================
   11. Current customer session
   ========================================================= */

function customer_auth_me(): array
{
    customer_auth_no_cache();

    $account = customer_current_account();

    if ($account === null) {

        customer_close_session();

        return [
            'authenticated' => false,
            'customer' => null,
            'csrf_token' => null
        ];

    }

    $result = [
        'authenticated' => true,

        'customer' => customer_auth_public_data(
            $account
        ),

        'csrf_token' => customer_get_csrf_token()
    ];

    customer_close_session();

    return $result;
}


/* =========================================================
   12. Update customer profile
   ========================================================= */

function customer_auth_update_profile_service(
    array $input
): array {

    $account = customer_require_write_access();

    validate_fields(
        $input,
        ['full_name', 'phone'],
        ['full_name', 'phone']
    );

    $fullName = validate_text(
        $input['full_name'],
        'full_name',
        120
    );

    $phone = validate_phone(
        $input['phone']
    );

    $customerId = (int) $account['id'];

    /*
     * FIX 02:
     * Pass the database connection to db_transaction.
     */

    $updatedAccount = db_transaction(

        db(),

        function (PDO $pdo) use (
            $customerId,
            $fullName,
            $phone
        ): array {

            customer_auth_update_profile(
                $pdo,
                $customerId,
                $fullName,
                $phone
            );

            $customer = customer_auth_find_by_id(
                $pdo,
                $customerId
            );

            if (
                $customer === null ||
                (int) $customer['is_active'] !== 1
            ) {

                throw new ApiException(
                    401,
                    'UNAUTHENTICATED',
                    'Tài khoản không còn khả dụng.'
                );

            }

            return $customer;
        }

    );

    customer_close_session();

    return customer_auth_public_data(
        $updatedAccount
    );
}


/* =========================================================
   13. Change customer password
   ========================================================= */

function customer_auth_change_password_service(
    array $input
): array {

    $account = customer_require_write_access();

    customer_auth_limit_attempt(
        'change-password'
    );

    validate_fields(
        $input,
        [
            'current_password',
            'new_password',
            'confirm_password'
        ],
        [
            'current_password',
            'new_password',
            'confirm_password'
        ]
    );

    $currentPassword =
        customer_auth_validate_login_password(
            $input['current_password'],
            'current_password'
        );

    $newPassword =
        customer_auth_validate_password(
            $input['new_password'],
            'new_password'
        );

    $confirmPassword = $input['confirm_password'];

    if (
        !is_string($confirmPassword) ||
        $newPassword !== $confirmPassword
    ) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu xác nhận không khớp.',
            [
                'confirm_password' =>
                    'Mật khẩu xác nhận không khớp.'
            ]
        );

    }

    $oldHash = (string) $account['password_hash'];

    if (
        !password_verify(
            $currentPassword,
            $oldHash
        )
    ) {

        throw new ApiException(
            422,
            'INVALID_CURRENT_PASSWORD',
            'Mật khẩu hiện tại không chính xác.',
            [
                'current_password' =>
                    'Mật khẩu hiện tại không chính xác.'
            ]
        );

    }

    if (
        password_verify(
            $newPassword,
            $oldHash
        )
    ) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Mật khẩu mới phải khác mật khẩu hiện tại.',
            [
                'new_password' =>
                    'Vui lòng sử dụng mật khẩu mới.'
            ]
        );

    }

    $newHash = customer_auth_hash_password(
        $newPassword
    );

    $customerId = (int) $account['id'];

    /*
     * FIX 03:
     * Pass the database connection to db_transaction.
     */

    $updatedAccount = db_transaction(

        db(),

        function (PDO $pdo) use (
            $customerId,
            $oldHash,
            $newHash
        ): array {

            $updated = customer_auth_update_password(
                $pdo,
                $customerId,
                $oldHash,
                $newHash
            );

            if (!$updated) {

                throw new ApiException(
                    409,
                    'ACCOUNT_CHANGED',
                    'Tài khoản đã thay đổi. '
                    . 'Vui lòng đăng nhập lại.'
                );

            }

            $customer = customer_auth_find_by_id(
                $pdo,
                $customerId
            );

            if (
                $customer === null ||
                (int) $customer['is_active'] !== 1
            ) {

                throw new ApiException(
                    401,
                    'UNAUTHENTICATED',
                    'Tài khoản không còn khả dụng.'
                );

            }

            return $customer;
        }

    );

    /*
     * Refresh the current session and invalidate
     * older sessions through the password fingerprint.
     */

    $session = customer_refresh_password_session(
        $updatedAccount
    );

    customer_close_session();

    return [
        'authenticated' => true,
        'customer' => $session['customer'],
        'csrf_token' => $session['csrf_token']
    ];
}


/* =========================================================
   14. Convert database datetime to UTC ISO 8601
   ========================================================= */

function customer_auth_format_datetime(
    string $value
): string {

    $date = new DateTimeImmutable(
        $value,
        new DateTimeZone('UTC')
    );

    return $date
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d\TH:i:s.u\Z');
}


/* =========================================================
   15. Format customer reservation history
   ========================================================= */

function customer_auth_format_reservation(
    array $reservation
): array {

    return [

        'id' =>
            (int) $reservation['id'],

        'reservation_code' =>
            (string) $reservation['reservation_code'],

        'branch_id' =>
            (int) $reservation['branch_id'],

        'branch_name' =>
            (string) $reservation['branch_name'],

        'city' =>
            (string) $reservation['city'],

        'table_id' =>
            (int) $reservation['table_id'],

        'table_number' =>
            (string) $reservation['table_number'],

        'area_type' =>
            (string) $reservation['area_type'],

        'area_name' =>
            (string) $reservation['area_name'],

        'customer_name' =>
            (string) $reservation['customer_name'],

        'phone' =>
            (string) $reservation['phone'],

        'party_size' =>
            (int) $reservation['party_size'],

        'start_at' =>
            customer_auth_format_datetime(
                $reservation['start_at']
            ),

        'end_at' =>
            customer_auth_format_datetime(
                $reservation['end_at']
            ),

        'status' =>
            (string) $reservation['status'],

        'note' =>
            $reservation['note'] === null
                ? null
                : (string) $reservation['note'],

        'created_at' =>
            customer_auth_format_datetime(
                $reservation['created_at']
            ),

        'updated_at' =>
            customer_auth_format_datetime(
                $reservation['updated_at']
            )

    ];
}


/* =========================================================
   16. Validate pagination
   ========================================================= */

function customer_auth_validate_pagination(
    array $query
): array {

    validate_fields(
        $query,
        ['page', 'limit']
    );

    $page = filter_var(
        $query['page'] ?? 1,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 100000
            ]
        ]
    );

    $limit = filter_var(
        $query['limit'] ?? 20,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 100
            ]
        ]
    );

    if ($page === false || $limit === false) {

        throw new ApiException(
            422,
            'VALIDATION_ERROR',
            'Thông tin phân trang không hợp lệ.'
        );

    }

    return [
        'page' => $page,
        'limit' => $limit,
        'offset' => ($page - 1) * $limit
    ];
}


/* =========================================================
   17. Get customer reservation history
   ========================================================= */

function customer_auth_reservation_history(
    array $query
): array {

    customer_auth_no_cache();

    $account = customer_require_account();

    $customerId = (int) $account['id'];

    $pagination =
        customer_auth_validate_pagination(
            $query
        );

    customer_close_session();

    $pdo = db();

    $reservations = customer_auth_get_reservations(
        $pdo,
        $customerId,
        $pagination['limit'],
        $pagination['offset']
    );

    $total = customer_auth_count_reservations(
        $pdo,
        $customerId
    );

    $items = array_map(
        'customer_auth_format_reservation',
        $reservations
    );

    return [

        'items' => $items,

        'pagination' => [

            'page' => $pagination['page'],

            'limit' => $pagination['limit'],

            'total' => $total,

            'total_pages' => (int) ceil(
                $total / $pagination['limit']
            )

        ]

    ];
}