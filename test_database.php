<?php

declare(strict_types=1);

require_once __DIR__ . '/backend/config/database.php';

try {
    $pdo = db();

    echo "Database connection successful!" . PHP_EOL;

    $tables = [
        'branches',
        'restaurant_areas',
        'restaurant_tables',
        'menu_items'
    ];

    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM $table");

        echo $table . ": " . $stmt->fetchColumn() . PHP_EOL;
    }

} catch (Throwable $e) {
    echo "Database connection failed!" . PHP_EOL;
    echo $e->getMessage() . PHP_EOL;
    exit(1);
}