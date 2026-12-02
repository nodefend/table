<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../backend/helpers/response.php';
require_once __DIR__ . '/../../../backend/repositories/branch_repository.php';

api_run(function (): void {

    api_require_method('GET');

    $city = $_GET['city'] ?? null;

    if ($city !== null) {

        if (!is_string($city)) {
            throw new ApiException(
                422,
                'VALIDATION_ERROR',
                'Invalid city.',
                ['city' => 'City must be a string.']
            );
        }

        $city = trim($city);

        if (mb_strlen($city) > 100) {
            throw new ApiException(
                422,
                'VALIDATION_ERROR',
                'Invalid city.',
                ['city' => 'City must not exceed 100 characters.']
            );
        }
    }

    $branches = get_active_branches($city);

    api_success($branches);
});