# Test Staff Flow

Kiểm tra API và giao diện Staff trên MySQL/MariaDB thật, không dùng dữ liệu giả lập thay cho DB.

## Chạy

Từ thư mục gốc repo:

```powershell
php tests/staff/run.php              # test API
php tests/staff/run.php --browser    # test API + giao diện trên Chrome/Edge headless
```

Trên XAMPP, nếu lệnh `php` chưa có trong PATH, dùng đường dẫn đầy đủ, ví dụ `D:\xampp\php\php.exe tests/staff/run.php`.

Exit code `0` nghĩa là toàn bộ test đạt. Mọi giá trị khác `0` là có lỗi, kèm danh sách case FAIL và đường dẫn log server.

## Script làm gì

1. **Kiểm tra an toàn:** dừng nếu tên DB test không kết thúc bằng `_test`, hoặc trùng `DB_NAME` trong `.env`.
2. **Tạo lại DB test** (mặc định `tableflow_test`, đổi bằng biến `TEST_DB_NAME`):
   - Chạy lần lượt `schema-xampp.sql` (MariaDB) hoặc `schema.sql` (MySQL 8), rồi `seed.sql` và `demo-today.sql`.
   - Host, port, user, mật khẩu đọc từ `.env` qua `tf_config()`; chỉ tên DB được đổi.
3. **Bật PHP built-in server tạm** ở một cổng trống do hệ điều hành cấp. Server dùng `DB_NAME` là DB test và `LONG_POLL_TIMEOUT_SECONDS=2` để test chạy nhanh.
4. **Chạy test API** (`api_cases.php`): luồng chính, rồi tạo lại DB test và chạy các trường hợp biên.
5. **Chạy test đồng thời** (`concurrency_cases.php`) trên DB test tạo lại, dùng ba server. Test giữ khóa một hàng, đợi InnoDB báo các request đang chờ khóa rồi mới nhả, nên chúng tranh chấp thật.
6. **Nếu có `--browser`:** tạo lại DB test, chèn một lượt đặt chứa HTML (kiểm tra XSS) rồi chạy `browser_e2e.py`; sau đó tạo lại DB và chạy `benchmark_e2e.py`. Cả bước mất hơn 10 phút.
7. **Dọn dẹp:** tắt server, xóa bộ đếm giới hạn đăng nhập của `127.0.0.1`.

DB chính trong `.env` không bị đọc hay ghi.

## Test chạy riêng (không nằm trong `run.php`)

Các script này kiểm tra lỗi nghiệp vụ U1 (mất thông báo khi chuyển trang) và B1 (database mất kết nối). Cần DB test đã nạp `schema-xampp.sql`/`schema.sql`, `seed.sql` và `demo-today.sql` (ví dụ sau khi chạy `run.php`), tên DB kết thúc bằng `_test`. Các script giao diện cần Python 3, `websocket-client`, Chrome/Edge (`CHROME_PATH` nếu không tự tìm thấy) và server chạy được nhiều request song song (Apache); `BASE_URL` có thêm `/tableflow` nếu dùng Alias. Chúng dùng chung khung `cdp_harness.py`.

```powershell
# B1, phía server: DB mất kết nối trả 503, sai mật khẩu hoặc DB không tồn tại vẫn 500 (tự bật 4 PHP server tạm)
$env:TEST_DB_NAME = 'tableflow_test'
php tests/staff/b1_db_unavailable.php

# U1: không mất thông báo khi chuyển trang Staff
python tests/staff/u1_cursor_regression.py http://127.0.0.1:8095/tableflow

# U1 mở rộng: 120 sự kiện trong khoảng gián đoạn, lỗi xử lý thông báo (một lần, nhiều lần, liên tục, sau khi lưu một phần),
# đăng xuất và hết phiên khi đang thử lại, Admin qua trang thực đơn
python tests/staff/u1_cursor_extended.py http://127.0.0.1:8095/tableflow

# B1 trên trình duyệt: dừng rồi khởi động lại DATABASE TEST thật. Chỉ chạy khi đặt hai lệnh dưới đây, nếu không sẽ bỏ qua.
# Đừng trỏ vào database đang dùng thật. Ví dụ một MariaDB tạm cổng 3399 có datadir riêng:
$env:TF_DB_STOP_CMD  = 'mysqladmin --no-defaults -h127.0.0.1 -P3399 -uroot -p<mật khẩu> shutdown'
$env:TF_DB_START_CMD = 'start /B "" mysqld --no-defaults --datadir=<thư mục datadir> --port=3399 --bind-address=127.0.0.1'
python tests/staff/b1_outage_e2e.py http://127.0.0.1:8095/tableflow
```

Mỗi script giao diện làm thay đổi trạng thái bàn QT-03 và tạo thêm event (`u1_cursor_extended.py` khoảng 130 event); nạp lại DB test trước khi chạy script kế tiếp.

## Yêu cầu

- PHP 8.x có extension `pdo_mysql` và `curl` (XAMPP có sẵn).
- MySQL/MariaDB đang chạy. User trong `.env` phải có quyền `CREATE DATABASE` và `DROP DATABASE` cho DB test, và quyền `PROCESS` để test đồng thời đọc `INNODB_TRX`.
- Chỉ khi dùng `--browser`:
  - Python 3 và gói `websocket-client` (`pip install websocket-client`).
  - Chrome hoặc Edge. Nếu script không tự tìm thấy, đặt biến `CHROME_PATH`; nếu lệnh Python không phải `python`, đặt biến `PYTHON`.

## Nội dung kiểm tra

| Nhóm | Ví dụ case |
|---|---|
| Trang HTML | Chưa đăng nhập thì 302 về `login.php`; có header chống clickjacking |
| Xác thực | 401 khi chưa đăng nhập; sai mật khẩu và tài khoản không tồn tại trả cùng một lỗi; kiểm tra Origin khi login; CSRF 64 ký tự hex; không lộ `password_hash` |
| Phạm vi chi nhánh | Staff chỉ thấy chi nhánh của mình; chi nhánh khác trả 403; Admin thiếu `branch_id` trả 422 |
| Tham số query | Tham số lạ trả 422; lọc theo ID không tồn tại trả 404 |
| CSRF | Thiếu hoặc sai `X-CSRF-Token` trả 403 |
| Long Polling | Bootstrap trả cursor; chờ đủ timeout khi không có event; `since_id` quá lớn trả 422; không xem được event chi nhánh khác |
| Bàn và lượt đặt | Chuyển trạng thái hợp lệ và sai (409); check-in → `occupied`; hoàn thành → `cleaning`; không ngừng phục vụ bàn còn lượt đặt |
| Đơn và phụ phí VIP | Từ chối giá do client gửi; VIP `90000 / 5 / 4500 / 94500`; bàn thường phí 0; không hoàn thành lượt khi còn đơn mở |
| Thực đơn | Chỉ Admin được ghi; chặn giá âm và `image_url` dạng `javascript:` |
| Sự kiện | ID tăng dần; chỉ đúng chi nhánh; payload không chứa thông tin cá nhân; `menu.updated` gửi tới mọi chi nhánh |
| Giới hạn đăng nhập | Lần sai thứ 11 trả 429 kèm `Retry-After`; lần đúng không bị tính |
| HTTP và phiên | Method sai 405 kèm `Allow`; JSON sai 400; cookie `HttpOnly`, `SameSite`; khóa tài khoản, chuyển chi nhánh giữa phiên |
| SQL Injection, XSS | Payload ở đăng nhập, tìm kiếm, bộ lọc; dữ liệu chứa HTML hiện thành chữ trên trình duyệt thật |
| Trường hợp biên | Đủ bảng chuyển trạng thái; trùng giờ, liền kề, ngoài giờ; check-in sớm/muộn; ngày theo giờ Việt Nam; món ngừng bán; làm tròn phí VIP; phân trang 100 event |
| Rollback | Ép lỗi sau khi đã cập nhật nghiệp vụ ở từng API ghi: dữ liệu và event giữ nguyên |
| Đồng thời | Check-in, hủy, hoàn thành, ngừng phục vụ, tạo đơn tranh chấp; thứ tự ID event; Long Polling không giữ khóa session |
| Giao diện (`--browser`) | Đăng nhập AJAX; thanh điều hướng; Live Notification giữa 2 trình duyệt; check-in và tạo đơn VIP trên giao diện; đăng xuất xóa thông báo; nhiều nhân viên thao tác đồng thời nhận đủ, không lặp thông báo; kết nối lại sau mất mạng 40 giây; đăng xuất ở một tab xóa dữ liệu ở tab khác; bảng thông báo không tràn ngang ở 768/601/390/320 px; không có lỗi JavaScript |

`benchmark_e2e.py` kiểm tra chức năng trang benchmark, không lấy số đo (xem [BENCHMARK_PROTOCOL.md](../../docs/BENCHMARK_PROTOCOL.md)). Khi nhánh chưa có `customer/tables.php`, phần chạy thử Long Polling in `SKIP`.

## Giới hạn

- PHP built-in server chỉ xử lý **một request mỗi lúc**. Script dùng nó để test chức năng; demo và benchmark Long Polling nhiều client phải chạy bằng Apache.
- Case kiểm tra giới hạn đăng nhập tạm khóa `127.0.0.1` trong 5 phút. Script tự xóa bộ đếm khi kết thúc; nếu script bị dừng giữa chừng, chạy lại để dọn.
- Customer API tạo lượt đặt thuộc TV1 và chưa có, nên lượt đặt đầu vào được chèn thẳng vào DB test. Một case giả lập giao dịch đặt bàn theo quy ước khóa; test đặt trùng bằng Customer API thật cần thêm vào `tests/integration` sau khi có.
