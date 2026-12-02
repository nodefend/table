<?php

declare(strict_types=1);

/*
 * =========================================================
 * TABLEFLOW - CUSTOMER AUTHENTICATION RATE LIMIT
 * =========================================================
 *
 * Login: 10 attempts per 300 seconds per IP.
 * Registration: 5 attempts per 900 seconds per IP.
 * Password change: 5 attempts per 300 seconds per IP.
 *
 * File locking prevents concurrent requests from
 * bypassing the configured request limits.
 */

require_once __DIR__ . '/validation.php';


/* =========================================================
   01. Rate limit configuration
   ========================================================= */

function customer_auth_limit_config(string $action): array
{
    return match ($action) {

        'login' => [
            'limit' => 10,
            'window' => 300
        ],

        'register' => [
            'limit' => 5,
            'window' => 900
        ],

        'change-password' => [
            'limit' => 5,
            'window' => 300
        ],

        default => throw new InvalidArgumentException(
            'Unsupported customer authentication action.'
        )

    };
}


/* =========================================================
   02. Get rate limit directory
   ========================================================= */

function customer_auth_limit_directory(): string
{
    $projectKey = substr(

        hash(
            'sha256',
            dirname(__DIR__, 2)
        ),

        0,

        16

    );

    $directory = rtrim(

        sys_get_temp_dir(),

        DIRECTORY_SEPARATOR

    ) . DIRECTORY_SEPARATOR
      . 'tableflow_customer_auth_'
      . $projectKey;

    if (
        !is_dir($directory) &&
        !@mkdir($directory, 0700, true) &&
        !is_dir($directory)
    ) {

        throw new RuntimeException(
            'Customer authentication cache is not writable.'
        );

    }

    return $directory;
}


/* =========================================================
   03. Identify client
   ========================================================= */

function customer_auth_limit_client_key(
    string $action
): string {

    $address = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!is_string($address)) {

        throw new RuntimeException(
            'Invalid client address.'
        );

    }

    $packedAddress = inet_pton($address);

    if ($packedAddress === false) {

        throw new RuntimeException(
            'Missing valid client address.'
        );

    }

    /*
     * Do not trust X-Forwarded-For or other
     * client-controlled forwarding headers.
     */

    return hash(

        'sha256',

        $action . ':' . bin2hex($packedAddress)

    );
}


/* =========================================================
   04. Consume one authentication attempt
   ========================================================= */

function customer_auth_limit_attempt(
    string $action
): void {

    $config = customer_auth_limit_config($action);

    $directory = customer_auth_limit_directory();

    $filePath = $directory
        . DIRECTORY_SEPARATOR
        . customer_auth_limit_client_key($action)
        . '.json';

    $file = @fopen($filePath, 'c+');

    if ($file === false) {

        throw new RuntimeException(
            'Could not open customer authentication counter.'
        );

    }

    try {

        if (!flock($file, LOCK_EX)) {

            throw new RuntimeException(
                'Could not lock customer authentication counter.'
            );

        }

        $raw = stream_get_contents($file);

        if ($raw === false) {

            throw new RuntimeException(
                'Could not read customer authentication counter.'
            );

        }

        $now = time();

        if ($raw === '') {

            $counter = [
                'expires' => $now + $config['window'],
                'attempts' => 0
            ];

        } else {

            $counter = json_decode(

                $raw,

                true,

                512,

                JSON_THROW_ON_ERROR

            );

            if (
                !is_array($counter) ||
                !isset(
                    $counter['expires'],
                    $counter['attempts']
                ) ||
                !is_int($counter['expires']) ||
                !is_int($counter['attempts']) ||
                $counter['attempts'] < 0
            ) {

                throw new RuntimeException(
                    'Invalid customer authentication counter.'
                );

            }

        }

        /*
         * Reset the counter after the current
         * rate limiting window has expired.
         */

        if ($counter['expires'] <= $now) {

            $counter = [
                'expires' => $now + $config['window'],
                'attempts' => 0
            ];

        }

        if ($counter['attempts'] >= $config['limit']) {

            $retryAfter = max(

                1,

                $counter['expires'] - $now

            );

            header('Retry-After: ' . $retryAfter);

            throw new ApiException(

                429,

                'RATE_LIMITED',

                'Bạn đã thực hiện quá nhiều yêu cầu. '
                . 'Vui lòng thử lại sau.'

            );

        }

        /*
         * Reserve an attempt before authentication
         * to prevent concurrent requests from
         * bypassing the limit.
         */

        $counter['attempts']++;

        $value = json_encode(

            $counter,

            JSON_THROW_ON_ERROR

        );

        if (
            !rewind($file) ||
            !ftruncate($file, 0) ||
            fwrite($file, $value) !== strlen($value) ||
            !fflush($file)
        ) {

            throw new RuntimeException(
                'Could not update customer authentication counter.'
            );

        }

    } finally {

        fclose($file);

    }

}