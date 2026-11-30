<?php
declare(strict_types=1);

// Công cụ dùng chung cho test Staff: HTTP client có cookie riêng và hàm ghi kết quả.

final class StaffTestClient
{
    private CurlHandle $curl;
    private array $responseHeaders = [];
    public string $csrf = '';

    // Mỗi client là một "trình duyệt" riêng: cookie session lưu trong bộ nhớ của handle cURL.
    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt($this->curl, CURLOPT_COOKIEFILE, '');
    }

    // Cùng phiên đăng nhập nhưng gửi tới server khác (cookie không phân biệt cổng).
    public function on(string $base): self
    {
        $client = new self($base);
        $client->csrf = $this->csrf;
        foreach (curl_getinfo($this->curl, CURLINFO_COOKIELIST) as $cookie) {
            curl_setopt($client->curl, CURLOPT_COOKIELIST, $cookie);
        }
        return $client;
    }

    public function cookies(): array
    {
        return curl_getinfo($this->curl, CURLINFO_COOKIELIST);
    }

    /** @return array{status:int, json:?array, headers:array<string,string>, ms:float} */
    public function request(string $method, string $path, array $query = [], mixed $body = null, array $headers = [],
        ?string $raw = null): array
    {
        $this->prepare($method, $path, $query, $body, $headers, $raw);
        $result = curl_exec($this->curl);
        if ($result === false) {
            throw new RuntimeException('HTTP request failed: ' . curl_error($this->curl));
        }
        return $this->response($result);
    }

    // Tách riêng để race() trong concurrency_cases.php đưa handle vào curl_multi. $raw: body gửi nguyên văn.
    public function prepare(string $method, string $path, array $query = [], mixed $body = null, array $headers = [],
        ?string $raw = null): CurlHandle
    {
        $url = $this->base . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
        $this->responseHeaders = [];
        $responseHeaders = &$this->responseHeaders;
        $send = ['Accept: application/json'];
        if ($method !== 'GET') {
            $headers += ['Content-Type' => 'application/json'];
        }
        foreach ($headers as $name => $value) {
            $send[] = "$name: $value";
        }
        // Handle được dùng lại để giữ cookie: GET phải xóa body của request trước,
        // còn POST/PATCH luôn gửi body JSON mới.
        if ($method === 'GET') {
            curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt($this->curl, CURLOPT_POSTFIELDS, $raw ?? json_encode($body ?? (object)[], JSON_THROW_ON_ERROR));
        }
        curl_setopt_array($this->curl, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $send,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 40,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        return $this->curl;
    }

    public function response(string $raw): array
    {
        $json = json_decode($raw, true);
        return [
            'status' => curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE),
            'json' => is_array($json) ? $json : null,
            'headers' => $this->responseHeaders,
            'ms' => curl_getinfo($this->curl, CURLINFO_TOTAL_TIME) * 1000,
        ];
    }

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    // Ghi dữ liệu luôn kèm X-CSRF-Token như api.js.
    public function write(string $method, string $path, array $query, mixed $body): array
    {
        return $this->request($method, $path, $query, $body, ['X-CSRF-Token' => $this->csrf]);
    }

    // Đăng nhập giống trình duyệt: gửi Origin cùng nguồn.
    public function login(string $username, string $password, ?string $origin = null): array
    {
        $response = $this->request('POST', 'api/staff/login.php', [],
            ['username' => $username, 'password' => $password],
            $origin === '' ? [] : ['Origin' => $origin ?? $this->base]);
        $this->csrf = $response['json']['data']['csrf_token'] ?? '';
        return $response;
    }
}

/** Thao tác thẳng trên DB TEST: tạo dữ liệu đầu vào và đọc kết quả để đối chiếu với API. */
final class StaffTestDb
{
    public PDO $pdo;

    public function __construct(private string $name)
    {
        $this->pdo = $this->connect();
    }

    public function connect(): PDO
    {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', tf_config('DB_HOST'), tf_config('DB_PORT'), $this->name),
            tf_config('DB_USER'), tf_config('DB_PASSWORD'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }

    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public function value(string $sql, array $params = []): mixed
    {
        return $this->run($sql, $params)->fetchColumn();
    }

    public function tableId(string $number, int $branchId = 1): int
    {
        return (int)$this->value('SELECT id FROM restaurant_tables WHERE branch_id = ? AND table_number = ?', [$branchId, $number]);
    }

    public function tableStatus(int $id): string
    {
        return $this->value('SELECT physical_status FROM restaurant_tables WHERE id = ?', [$id]);
    }

    public function status(string $table, int $id): string
    {
        return $this->value("SELECT status FROM $table WHERE id = ?", [$id]);
    }

    // Lượt đặt đầu vào. Customer API tạo lượt đặt thuộc TV1 và chưa có, nên test chèn thẳng vào DB test.
    public function reservation(int $tableId, string $status, DateTimeImmutable $start, DateTimeImmutable $end,
        int $party = 2, string $name = 'Khach Test', ?string $note = null): int
    {
        static $number = 0;
        $utc = new DateTimeZone('UTC');
        $this->run('INSERT INTO reservations (reservation_code, table_id, customer_name, phone, party_size, start_at, end_at,
                status, note, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6))',
            ['FIX-' . getmypid() . '-' . ++$number, $tableId, $name, '0000000300', $party,
                $start->setTimezone($utc)->format('Y-m-d H:i:s.u'), $end->setTimezone($utc)->format('Y-m-d H:i:s.u'), $status, $note]);
        return (int)$this->pdo->lastInsertId();
    }

    /** Lượt đặt có khung giờ bao quanh thời điểm hiện tại, check-in được ngay. */
    public function current(int $tableId, string $status = 'confirmed', int $party = 2): int
    {
        return $this->reservation($tableId, $status, new DateTimeImmutable('-30 minutes'), new DateTimeImmutable('+60 minutes'), $party);
    }

    /** Lượt đang phục vụ: bàn occupied và lượt checked_in. */
    public function seated(int $tableId): int
    {
        $this->run("UPDATE restaurant_tables SET physical_status = 'occupied' WHERE id = ?", [$tableId]);
        return $this->current($tableId, 'checked_in');
    }

    public function lastEventId(): int
    {
        return (int)$this->value('SELECT MAX(id) FROM change_events');
    }

    /** Các event sau $id dạng "loại:entity_id", theo thứ tự ID. */
    public function eventsAfter(int $id): array
    {
        return $this->run("SELECT CONCAT(event_type, ':', entity_id) FROM change_events WHERE id > ? ORDER BY id", [$id])
            ->fetchAll(PDO::FETCH_COLUMN);
    }
}

/** Kết quả test toàn cục để run.php in tổng kết. */
final class StaffTestReport
{
    public static int $passed = 0;
    public static array $failures = [];

    public static function section(string $title): void
    {
        echo PHP_EOL . '== ' . $title . PHP_EOL;
    }

    public static function check(string $name, bool $ok, mixed $detail = null): bool
    {
        if ($ok) {
            self::$passed++;
            echo '  PASS ' . $name . PHP_EOL;
        } else {
            $text = $detail === null ? '' : '  [' . (is_string($detail) ? $detail
                : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ']';
            self::$failures[] = $name;
            echo '  FAIL ' . $name . $text . PHP_EOL;
        }
        return $ok;
    }

    // So mã HTTP và (nếu có) mã lỗi API; in phần thân khi sai để dễ debug.
    public static function status(string $name, array $response, int $status, ?string $errorCode = null): bool
    {
        $actualCode = $response['json']['error']['code'] ?? null;
        $ok = $response['status'] === $status && ($errorCode === null || $actualCode === $errorCode);
        return self::check($name, $ok, $ok ? null : ['status' => $response['status'], 'body' => $response['json']]);
    }
}

function check(string $name, bool $ok, mixed $detail = null): bool
{
    return StaffTestReport::check($name, $ok, $detail);
}

function expect_status(string $name, array $response, int $status, ?string $errorCode = null): bool
{
    return StaffTestReport::status($name, $response, $status, $errorCode);
}

function section(string $title): void
{
    StaffTestReport::section($title);
}
