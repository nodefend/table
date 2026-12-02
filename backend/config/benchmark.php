<?php
declare(strict_types=1);

// Thông số benchmark dùng chung cho Reload, Fetch và Long Polling.
// Ý nghĩa từng mục: docs/BENCHMARK_PROTOCOL.md. Đổi ở đây là đổi cho cả ba trang.
return [
    'protocol_version' => 1,
    // false: chỉ cho chạy thử (phase=trial). Chỉ đổi thành true khi cả ba trang đã xong,
    // đã kiểm thử và hai thành viên cùng đồng ý đo chính thức.
    'official_enabled' => false,
    'branch_code' => 'HCM01',
    'table_number' => 'QT-06',
    'from_status' => 'available',
    'to_status' => 'out_of_service',
    'expected_tables' => 29,
    'warmup_samples' => 5,
    'samples_per_block' => 10,
    'block_order' => [
        ['reload', 'fetch', 'long_polling'],
        ['fetch', 'long_polling', 'reload'],
        ['long_polling', 'reload', 'fetch'],
    ],
    'rest_min_ms' => 6000,
    'rest_max_ms' => 10000,
    'window_ms' => 120000,
    'refresh_interval_ms' => 10000,
    'max_clock_offset_ms' => 5,
];
