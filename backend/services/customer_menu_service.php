<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../helpers/validation.php';

require_once __DIR__ .
    '/../repositories/customer_menu_repository.php';

/**
 * Return all active public menu filters.
 */
function get_customer_menu_filters(): array
{
    return [
        'categories' =>
            get_customer_menu_categories(),

        'cuisines' =>
            get_customer_menu_cuisines()
    ];
}

/**
 * Validate public menu query parameters.
 */
function validate_customer_menu_query(
    array $input
): array {

    validate_fields(
        $input,
        [
            'category_id',
            'cuisine_id',
            'q'
        ]
    );

    $categoryId = null;

    $cuisineId = null;

    $q = null;

    if (array_key_exists('category_id', $input)) {

        $categoryId = validate_id(
            $input['category_id'],
            'category_id'
        );
    }

    if (array_key_exists('cuisine_id', $input)) {

        $cuisineId = validate_id(
            $input['cuisine_id'],
            'cuisine_id'
        );
    }

    if (array_key_exists('q', $input)) {

        $q = validate_text(
            $input['q'],
            'q',
            150,
            true
        );

        if ($q === '') {
            $q = null;
        }
    }

    return [
        'category_id' => $categoryId,
        'cuisine_id' => $cuisineId,
        'q' => $q
    ];
}

/**
 * Retrieve public menu items with optional filters.
 */
function get_customer_menu(
    array $input = []
): array {

    $filters = validate_customer_menu_query(
        $input
    );

    return get_customer_menu_items(
        $filters['category_id'],
        $filters['cuisine_id'],
        $filters['q']
    );
}
