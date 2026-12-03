<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER AUTHENTICATION MIDDLEWARE
 * =========================================================
 *
 * Responsibilities:
 * - Manage an independent customer session.
 * - Validate same-origin requests.
 * - Authenticate customer accounts.
 * - Generate and validate CSRF tokens.
 * - Enforce session expiration.
 * - Invalidate sessions after password changes.
 * - Destroy customer sessions on logout.
 *
 * Staff authentication is not modified.
 */

require_once __DIR__ . '/../helpers/validation.php';

require_once __DIR__ . '/../config/database.php';

require_once __DIR__
    . '/../repositories/customer_auth_repository.php';


/* =========================================================
   01. Session configuration
   ========================================================= */

const CUSTOMER_SESSION_NAME = 'TableFlowCustomer';

const CUSTOMER_SESSION_IDLE_TIMEOUT = 1800;

const CUSTOMER_SESSION_MAX_LIFETIME = 43200;


/* =========================================================
   02. Check HTTPS
   ========================================================= */

function customer_request_is_https(): bool
{
    $https = strtolower(

        (string) ($_SERVER['HTTPS'] ?? '')

    );

    return $https === 'on' || $https === '1';
}


/* =========================================================
   03. Validate same-origin requests
   ========================================================= */

/*
 * Required for registration, login and
 * authenticated state-changing requests.
 */

function customer_require_origin(): void
{
    $host = strtolower(

        (string) ($_SERVER['HTTP_HOST'] ?? '')

    );

    $scheme = customer_request_is_https()

        ? 'https'

        : 'http';

    $expected = $scheme . '://' . $host;

    $origin = strtolower(

        (string) ($_SERVER['HTTP_ORIGIN'] ?? '')

    );

    if (
        $host === '' ||
        $origin === '' ||
        $origin !== $expected
    ) {

        throw new ApiException(

            403,

            'FORBIDDEN',

            'Nguồn yêu cầu không hợp lệ.'

        );

    }
}


/* =========================================================
   04. Start customer session
   ========================================================= */

function customer_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {

        if (session_name() !== CUSTOMER_SESSION_NAME) {

            throw new LogicException(

                'Customer endpoints require '
                . 'the TableFlowCustomer session.'

            );

        }

        return;

    }

    session_name(CUSTOMER_SESSION_NAME);

    $started = session_start([

        'use_strict_mode' => true,

        'use_cookies' => true,

        'use_only_cookies' => true,

        'use_trans_sid' => false,

        'cookie_lifetime' => 0,

        'cookie_path' => '/',

        'cookie_domain' => '',

        'cookie_secure' => customer_request_is_https(),

        'cookie_httponly' => true,

        'cookie_samesite' => 'Lax'

    ]);

    if (!$started) {

        throw new RuntimeException(

            'Could not start customer session.'

        );

    }
}


/* =========================================================
   05. Prevent caching private customer responses
   ========================================================= */

function customer_auth_no_cache(): void
{
    header('Cache-Control: no-store, private');

    header('Pragma: no-cache');

    header('X-Content-Type-Options: nosniff');
}


/* =========================================================
   06. Generate password fingerprint
   ========================================================= */

/*
 * Used to invalidate existing sessions when
 * the customer's password hash changes.
 *
 * The actual password hash is never stored
 * in frontend responses.
 */

function customer_password_fingerprint(
    string $passwordHash
): string {

    return hash('sha256', $passwordHash);
}


/* =========================================================
   07. Create authenticated customer session
   ========================================================= */

function customer_create_session(array $account): array
{
    customer_start_session();

    if (
        !isset($account['id'], $account['password_hash']) ||
        (int) $account['id'] <= 0 ||
        (int) ($account['is_active'] ?? 0) !== 1
    ) {

        throw new LogicException(

            'Cannot create session for an invalid customer.'

        );

    }

    /*
     * Regenerate the session ID after authentication
     * to prevent session fixation.
     */

    if (!session_regenerate_id(true)) {

        throw new RuntimeException(

            'Could not regenerate customer session.'

        );

    }

    $now = time();

    $_SESSION = [

        'customer_user_id' => (int) $account['id'],

        'customer_csrf_token' => bin2hex(
            random_bytes(32)
        ),

        'customer_authenticated_at' => $now,

        'customer_last_activity' => $now,

        'customer_password_fingerprint' =>
            customer_password_fingerprint(
                (string) $account['password_hash']
            )

    ];

    return [

        'customer' => customer_auth_public_data($account),

        'csrf_token' => $_SESSION['customer_csrf_token']

    ];
}


/* =========================================================
   08. Destroy customer session
   ========================================================= */

function customer_destroy_session(): void
{
    customer_start_session();

    $cookie = session_get_cookie_params();

    $_SESSION = [];

    if (!session_destroy()) {

        throw new RuntimeException(

            'Could not destroy customer session.'

        );

    }

    $removed = setcookie(

        CUSTOMER_SESSION_NAME,

        '',

        [

            'expires' => time() - 3600,

            'path' => $cookie['path'],

            'domain' => $cookie['domain'],

            'secure' => $cookie['secure'],

            'httponly' => $cookie['httponly'],

            'samesite' => $cookie['samesite']

        ]

    );

    if (!$removed) {

        throw new RuntimeException(

            'Could not clear customer session cookie.'

        );

    }

    unset($_COOKIE[CUSTOMER_SESSION_NAME]);
}


/* =========================================================
   09. Validate session lifetime
   ========================================================= */

function customer_session_is_expired(): bool
{
    $now = time();

    $authenticatedAt =

        $_SESSION['customer_authenticated_at'] ?? null;

    $lastActivity =

        $_SESSION['customer_last_activity'] ?? null;

    if (
        !is_int($authenticatedAt) ||
        !is_int($lastActivity) ||
        $authenticatedAt <= 0 ||
        $lastActivity <= 0 ||
        $authenticatedAt > $now ||
        $lastActivity > $now ||
        $lastActivity < $authenticatedAt
    ) {

        return true;

    }

    if (
        $now - $lastActivity >=
        CUSTOMER_SESSION_IDLE_TIMEOUT
    ) {

        return true;

    }

    if (
        $now - $authenticatedAt >=
        CUSTOMER_SESSION_MAX_LIFETIME
    ) {

        return true;

    }

    return false;
}


/* =========================================================
   10. Retrieve authenticated customer account
   ========================================================= */

/*
 * Returns the internal account record.
 *
 * Do not return this record directly to the frontend.
 * It contains password_hash.
 */

function customer_current_account(): ?array
{
    /*
     * Avoid creating sessions for guest customers
     * who do not have a customer session cookie.
     */

    if (
        session_status() !== PHP_SESSION_ACTIVE &&
        !isset($_COOKIE[CUSTOMER_SESSION_NAME])
    ) {

        return null;

    }

    customer_start_session();

    $id = $_SESSION['customer_user_id'] ?? null;

    if (!is_int($id) || $id <= 0) {

        return null;

    }

    if (customer_session_is_expired()) {

        customer_destroy_session();

        return null;

    }

    $account = customer_auth_find_by_id(

        db(),

        $id

    );

    if (
        $account === null ||
        (int) $account['is_active'] !== 1
    ) {

        customer_destroy_session();

        return null;

    }

    /*
     * Invalidate old sessions after a password change.
     */

    $storedFingerprint =

        $_SESSION['customer_password_fingerprint'] ?? '';

    $currentFingerprint =

        customer_password_fingerprint(

            (string) $account['password_hash']

        );

    if (
        !is_string($storedFingerprint) ||
        $storedFingerprint === '' ||
        !hash_equals(

            $currentFingerprint,

            $storedFingerprint

        )
    ) {

        customer_destroy_session();

        return null;

    }

    $_SESSION['customer_last_activity'] = time();

    return $account;
}


/* =========================================================
   11. Retrieve public customer information
   ========================================================= */

function customer_current_user(): ?array
{
    $account = customer_current_account();

    if ($account === null) {

        return null;

    }

    return customer_auth_public_data($account);
}


/* =========================================================
   12. Require authenticated customer account
   ========================================================= */

function customer_require_account(): array
{
    $account = customer_current_account();

    if ($account === null) {

        throw new ApiException(

            401,

            'UNAUTHENTICATED',

            'Vui lòng đăng nhập để tiếp tục.'

        );

    }

    return $account;
}


/* =========================================================
   13. Require authenticated customer user
   ========================================================= */

function customer_require_user(): array
{
    return customer_auth_public_data(

        customer_require_account()

    );
}


/* =========================================================
   14. Retrieve CSRF token
   ========================================================= */

function customer_get_csrf_token(): string
{
    if (
        session_status() !== PHP_SESSION_ACTIVE ||
        session_name() !== CUSTOMER_SESSION_NAME
    ) {

        throw new LogicException(

            'Customer session is not active.'

        );

    }

    $token = $_SESSION['customer_csrf_token'] ?? '';

    if (!is_string($token) || $token === '') {

        throw new ApiException(

            401,

            'UNAUTHENTICATED',

            'Phiên đăng nhập không hợp lệ.'

        );

    }

    return $token;
}


/* =========================================================
   15. Validate CSRF token
   ========================================================= */

function customer_require_csrf(): void
{
    $token = customer_get_csrf_token();

    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (
        !is_string($sent) ||
        $sent === '' ||
        !hash_equals($token, $sent)
    ) {

        throw new ApiException(

            403,

            'CSRF_INVALID',

            'Mã xác thực yêu cầu không hợp lệ.'

        );

    }
}


/* =========================================================
   16. Require an authenticated write request
   ========================================================= */

function customer_require_write_access(): array
{
    customer_auth_no_cache();

    customer_require_origin();

    $account = customer_require_account();

    customer_require_csrf();

    return $account;
}


/* =========================================================
   17. Retrieve optional authenticated customer ID
   ========================================================= */

/*
 * Used by the existing reservation endpoint.
 *
 * Guests receive null and can continue booking
 * without creating an account.
 *
 * Authenticated reservation requests must
 * include a valid CSRF token.
 */

function customer_optional_booking_id(): ?int
{
    $account = customer_current_account();

    if ($account === null) {

        return null;

    }

    customer_require_origin();

    customer_require_csrf();

    return (int) $account['id'];
}


/* =========================================================
   18. Refresh current session after password change
   ========================================================= */

/*
 * Call only after the new password has been
 * saved successfully to the database.
 */

function customer_refresh_password_session(
    array $updatedAccount
): array {

    if (
        session_status() !== PHP_SESSION_ACTIVE ||
        session_name() !== CUSTOMER_SESSION_NAME
    ) {

        throw new LogicException(

            'Customer session is not active.'

        );

    }

    $currentId = $_SESSION['customer_user_id'] ?? null;

    if (
        !is_int($currentId) ||
        $currentId !== (int) $updatedAccount['id']
    ) {

        throw new LogicException(

            'Cannot refresh another customer session.'

        );

    }

    return customer_create_session($updatedAccount);
}


/* =========================================================
   19. Release the session lock
   ========================================================= */

function customer_close_session(): void
{
    if (
        session_status() === PHP_SESSION_ACTIVE &&
        session_name() === CUSTOMER_SESSION_NAME
    ) {

        if (!session_write_close()) {

            throw new RuntimeException(

                'Could not close customer session.'

            );

        }

    }
}