<?php
declare(strict_types=1);

// Công cụ dùng chung cho test Staff: HTTP client có cookie riêng và hàm ghi kết quả.

final class StaffTestClient
{
    private CurlHandle $curl;
    public string $csrf = '';

    // Mỗi client là một "trình duyệt" riêng: cookie session lưu trong bộ nhớ của handle cURL.
    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt($this->curl, CURLOPT_COOKIEFILE, '');
    }

    /** @return array{status:int, json:?array, headers:array<string,string>, ms:float} */
    public function request(string $method, string $path, array $query = [], mixed $body = null, array $headers = []): array
    {
        $url = $this->base . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
        $responseHeaders = [];
        $send = ['Accept: application/json'];
        if ($method !== 'GET') {
            $send[] = 'Content-Type: application/json';
        }
        foreach ($headers as $name => $value) {
            $send[] = "$name: $value";
        }
        // Handle được dùng lại để giữ cookie: GET phải xóa body của request trước,
        // còn POST/PATCH luôn gửi body JSON mới.
        if ($method === 'GET') {
            curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt($this->curl, CURLOPT_POSTFIELDS, json_encode($body ?? (object)[], JSON_THROW_ON_ERROR));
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
        $started = hrtime(true);
        $raw = curl_exec($this->curl);
        $ms = (hrtime(true) - $started) / 1e6;
        if ($raw === false) {
            throw new RuntimeException('HTTP request failed: ' . curl_error($this->curl));
        }
        $json = json_decode($raw, true);
        return [
            'status' => curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE),
            'json' => is_array($json) ? $json : null,
            'headers' => $responseHeaders,
            'ms' => $ms,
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
