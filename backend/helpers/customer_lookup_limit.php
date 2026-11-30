<?php

declare(strict_types=1);

require_once __DIR__ . '/response.php';

/**
 * Limit reservation lookup requests per IP address.
 *
 * Default: 20 requests per 60 seconds.
 * File locking prevents concurrent counter updates.
 */
function customer_lookup_rate_limit(): void
{
    $limit = 20;
    $window = 60;

    // Do not trust client-supplied forwarded headers.
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    $projectKey = hash(
        'sha256',
        dirname(__DIR__, 2)
    );

    $directory =
        sys_get_temp_dir() .
        DIRECTORY_SEPARATOR .
        'tableflow_lookup_' .
        substr($projectKey, 0, 16);

    if (
        !is_dir($directory) &&
        !@mkdir($directory, 0700, true) &&
        !is_dir($directory)
    ) {
        throw new ApiException(
            503,
            'SERVICE_UNAVAILABLE',
            'Tra cứu tạm thời không khả dụng.'
        );
    }

    $filename =
        $directory .
        DIRECTORY_SEPARATOR .
        hash('sha256', $ip) .
        '.json';

    $handle = @fopen($filename, 'c+');

    if ($handle === false) {
        throw new ApiException(
            503,
            'SERVICE_UNAVAILABLE',
            'Tra cứu tạm thời không khả dụng.'
        );
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException(
                'Cannot lock lookup counter.'
            );
        }

        rewind($handle);

        $raw = stream_get_contents($handle);

        $state = json_decode(
            $raw ?: '{}',
            true
        );

        $now = time();

        if (
            !is_array($state) ||
            !isset($state['started_at'], $state['count']) ||
            $now < (int) $state['started_at'] ||
            $now - (int) $state['started_at'] >= $window
        ) {
            $state = [
                'started_at' => $now,
                'count' => 0
            ];
        }

        if ((int) $state['count'] >= $limit) {

            $retryAfter = max(
                1,
                $window -
                ($now - (int) $state['started_at'])
            );

            header(
                'Retry-After: ' . $retryAfter
            );

            throw new ApiException(
                429,
                'RATE_LIMITED',
                'Bạn tra cứu quá nhiều lần. Vui lòng thử lại sau.'
            );
        }

        $state['count']++;

        $encoded = json_encode(
            $state,
            JSON_THROW_ON_ERROR
        );

        rewind($handle);

        if (
            !ftruncate($handle, 0) ||
            fwrite($handle, $encoded) !== strlen($encoded) ||
            !fflush($handle)
        ) {
            throw new RuntimeException(
                'Cannot update lookup counter.'
            );
        }

    } finally {

        flock($handle, LOCK_UN);

        fclose($handle);
    }
}
