# TableFlow

Restaurant Reservation and Table Management System Using AJAX with Comparative Performance Evaluation.

Môn Web Programming & Applications (503073), HK1 2026–2027, Topic 2 — AJAX. Nhóm 2 thành viên.

## Thành viên và phân công

| Thành viên | Họ tên | MSSV | Phụ trách |
|---|---|---|---|
| TV1 | `Truong Tuyet Nhi` | `524H0176` | Customer Flow; benchmark Full-Page Reload và AJAX Fetch |
| TV2 | `Nguyen Thi Phuong Nhi` | `524H0175` | Staff Flow; benchmark Long Polling, lõi đo và trang điều khiển |
| Cả hai | | | Database, API Contract, Business Rules, helper, `api.js`, `common.css`, kiểm thử tích hợp, thực nghiệm, báo cáo, video |

Repository: https://github.com/nodefend/table

| Nhánh | Nội dung |
|---|---|
| `main` | Nền tảng chung và phần đã review |
| `customer-flow` | TV1 phát triển |
| `staff-flow` | TV2 phát triển |

## Chức năng

- **Customer** (nhánh `customer-flow`): chọn chi nhánh, sơ đồ bàn, tìm và đặt bàn, tra cứu lượt đặt, xem thực đơn; Explore Space, Smart Table, Smart Menu, Smart Branch, Reservation Journey.
- **Staff** (nhánh `staff-flow`): đăng nhập; Live Dashboard; Live Notification; Live Table Management; quản lý lượt đặt; đơn gọi món và phụ phí VIP 5%; Admin quản lý thực đơn chung.
- **Benchmark:** so sánh Full-Page Reload, AJAX Fetch và Long Polling bằng Browser DevTools theo Network payload size, TTFB và DOM update behavior.

Phạm vi: một thương hiệu, 10 chi nhánh giả lập ở 5 địa phương, 40 khu vực, 290 bàn, 36 món, 11 bảng. Không có thanh toán online, QR, ghép bàn, đặt món trước hay phân tích doanh thu.

## Công nghệ

| Thành phần | Yêu cầu |
|---|---|
| PHP | 8.x, extensions `pdo_mysql`, `mbstring` (thêm `curl` để chạy test) |
| Database | MySQL 8.0.16+ (thiết kế) hoặc MariaDB 10.4 của XAMPP |
| Web server | Apache có `mod_rewrite`. PHP built-in server chỉ đủ để xem nhanh |
| Frontend | HTML5, CSS3, JavaScript thuần, Fetch API |
| Thư viện ngoài | Không có. Dự án không dùng Composer hay npm nên không có dependency manifest |
| Chỉ cho test giao diện | Python 3, gói `websocket-client`, Chrome hoặc Edge |

Môi trường đã dùng để phát triển và kiểm thử: Windows 11, XAMPP, Apache 2.4.58, PHP 8.2.12, MariaDB 10.4.32.

## Cài đặt

Các lệnh dưới đây chạy trong PowerShell, từ thư mục gốc của repo. Nếu `php` hoặc `mysql` chưa có trong PATH, dùng đường dẫn đầy đủ trong thư mục XAMPP, ví dụ `C:\xampp\mysql\bin\mysql.exe`.

### 1. Lấy mã nguồn

```powershell
git clone https://github.com/nodefend/table.git tableflow
cd tableflow
```

Để dùng cách cấu hình A ở bước 4, clone thẳng vào thư mục `htdocs` của XAMPP.

### 2. Cấu hình

```powershell
Copy-Item .env.example .env
```

| Biến trong `.env` | Ý nghĩa | Mặc định |
|---|---|---|
| `DB_HOST`, `DB_PORT` | Máy chủ và cổng database | `localhost`, `3306` |
| `DB_NAME` | Tên database | `tableflow` |
| `DB_USER`, `DB_PASSWORD` | Tài khoản database | `root`, trống |
| `DB_CHARSET` | Phải là `utf8mb4` | `utf8mb4` |
| `RESERVATION_DURATION_MINUTES` | Thời lượng một lượt đặt, 1–1440 | 90 |
| `IMMEDIATE_BOOKING_WINDOW_MINUTES` | Khoảng thời gian sắp tới mà bàn `occupied`/`cleaning` không nhận khách, 0–1440 | 15 |
| `LONG_POLL_TIMEOUT_SECONDS` | Thời gian giữ một request Long Polling, 1–20 | 20 |

Các biến `APP_*` hiện chưa được mã nguồn đọc. Biến môi trường của hệ điều hành hoặc Apache (`SetEnv`) được ưu tiên hơn `.env`. Không commit `.env`.

### 3. Database

Bật MySQL/MariaDB rồi tạo database **rỗng** và import theo đúng thứ tự:

```powershell
mysql -u root -p -e "CREATE DATABASE tableflow CHARACTER SET utf8mb4"

# MariaDB của XAMPP
mysql -u root -p --default-character-set=utf8mb4 tableflow -e "source database/schema-xampp.sql"

# hoặc MySQL 8.0.16+
mysql -u root -p --default-character-set=utf8mb4 tableflow -e "source database/schema.sql"

mysql -u root -p --default-character-set=utf8mb4 tableflow -e "source database/seed.sql"
mysql -u root -p --default-character-set=utf8mb4 tableflow -e "source database/migrations/customer_auth.sql"
```

Chỉ chạy **một** trong hai file schema. Kiểm tra kết quả, phải ra `10 40 290 36`:

```powershell
mysql -u root -p tableflow -e "SELECT (SELECT COUNT(*) FROM branches) b, (SELECT COUNT(*) FROM restaurant_areas) a, (SELECT COUNT(*) FROM restaurant_tables) t, (SELECT COUNT(*) FROM menu_items) m"
```

Trước khi demo Staff, tạo 3 lượt đặt check-in được ngay ở HCM01 (hiệu lực 80 phút, chạy lại được nhiều lần):

```powershell
mysql -u root -p --default-character-set=utf8mb4 tableflow -e "source database/demo-today.sql"
```

Dữ liệu là giả lập; không chạy `seed.sql` hay `demo-today.sql` trên database thật.

#### Cập nhật ảnh món trên database đã cài

Sau khi lấy bản mã nguồn có đủ ảnh, chạy lệnh từ thư mục gốc dự án. Thay `tableflow`
bằng giá trị `DB_NAME` của máy bạn.

Nếu database đang dùng chưa có Customer Login, chạy thêm
`database/migrations/customer_auth.sql` để tạo bảng tài khoản và bảng liên kết lượt đặt.

```powershell
mysql -u root -p --default-character-set=utf8mb4 tableflow -e "source database/update-menu-image-urls.sql"
```

Trên XAMPP, có thể chọn database đang dùng trong phpMyAdmin rồi import
`database/update-menu-image-urls.sql`. Script chỉ cập nhật cột `menu_items.image_url`
khi ID và tên món khớp với dữ liệu mẫu. `updated_menu_images` là số dòng thực sự đổi.
Với seed cũ chưa gán ảnh, kết quả dự kiến là 36 ở lần chạy đầu và 0 khi chạy lại.

Thông tin nguồn hiện có được ghi trong [ghi chú ảnh món](docs/MENU_IMAGE_CREDITS.md).

### 4. Apache

**Cách A: đặt repo trong `htdocs`.** Không cần sửa cấu hình. File `.htaccess` ở gốc chỉ cho truy cập `public/` (cần `mod_rewrite` và `AllowOverride All`, XAMPP bật sẵn). Địa chỉ: `http://localhost/tableflow/`.

**Cách B: Alias.** Thêm vào `httpd.conf`, thay đường dẫn theo máy, rồi khởi động lại Apache:

```apache
Alias /tableflow "C:/duong-dan/tableflow/public"
<Directory "C:/duong-dan/tableflow/public">
    AllowOverride All
    Require all granted
</Directory>
```

Không trỏ DocumentRoot hoặc Alias vào thư mục gốc của repo khi `.htaccess` không có hiệu lực, vì sẽ làm lộ `.env`, `backend/` và `database/`.

### 5. Chạy

| Trang | Địa chỉ |
|---|---|
| Staff | `http://localhost/tableflow/staff/login.php` |
| Customer | `http://localhost/tableflow/customer/index.php` (có sau khi `customer-flow` được merge) |
| Benchmark | `http://localhost/tableflow/benchmark/control.php` (cần đăng nhập Staff trước) |

### 6. Tài khoản dùng thử

| Vai trò | Tài khoản | Mật khẩu | Phạm vi |
|---|---|---|---|
| Staff | `staff_demo` | `StaffDemo@123` | HCM01 |
| Staff | `staff_hcm02`, `staff_hn01`, `staff_hn02`, `staff_dn01`, `staff_dn02`, `staff_dl01`, `staff_dl02`, `staff_pq01`, `staff_pq02` | `StaffDemo@123` | Chi nhánh tương ứng |
| Admin | `admin_demo` | `AdminDemo@123` | Toàn hệ thống |

Khách không cần tài khoản.

### Lỗi thường gặp

| Hiện tượng | Nguyên nhân và cách xử lý |
|---|---|
| Trang Staff báo "Hệ thống tạm thời không khả dụng", hoặc API trả 500 | MySQL chưa bật hoặc `.env` sai |
| Import báo lỗi collation `utf8mb4_0900_ai_ci` | Đang dùng MariaDB: import `schema-xampp.sql` |
| Đăng nhập trả 429 | Sai mật khẩu quá 10 lần trong 5 phút: chờ theo `Retry-After` |
| Trang tự cập nhật chậm hoặc đứng | Đang chạy `php -S`, chỉ xử lý một request mỗi lúc: dùng Apache |
| Không check-in được lượt demo | Đã quá 80 phút: chạy lại `demo-today.sql` |
| Trang điều khiển benchmark bị khóa | `DB_NAME` phải kết thúc bằng `_bench` hoặc `_test` |

## Kiểm thử

```powershell
php tests/staff/run.php              # API, trường hợp biên, thao tác đồng thời (khoảng 30 giây)
php tests/staff/run.php --browser    # thêm giao diện và trang benchmark (hơn 10 phút, đừng để máy ngủ)
```

Script tự tạo lại database `tableflow_test`, không đụng database trong `.env`. Yêu cầu, nội dung và giới hạn: [tests/staff/README.md](tests/staff/README.md).

Test của Customer do TV1 viết nằm trong `tests/` trên nhánh `customer-flow`; cách chạy: `[TV1 điền]`.

### Trạng thái kiểm thử

Cập nhật ngày 02/12/2026 (các dòng cũ giữ nguyên ngày chạy ghi trong cột commit). **PASS**: đã chạy và đạt. **BLOCKED**: chưa chạy được vì thiếu điều kiện. **NOT TESTED**: chưa chạy.

| Nội dung | Môi trường, commit | Kết quả |
|---|---|---|
| Staff API, trường hợp biên, rollback, SQL Injection, thao tác đồng thời | PHP 8.2 + MariaDB 10.4, mã nguồn của `6fa87b6` | **PASS** 306/306 |
| Giao diện Staff trên Chrome headless, PHP built-in server | Như trên | 96/97 ở lượt chạy đầy đủ gần nhất. Case FAIL do test chờ cứng 1 giây; đã sửa test và chạy riêng phần A4: **PASS**. Chưa chạy lại cả bộ |
| Giao diện Staff trên Apache 2.4.58, Long Polling 20 giây | `d9b0cf4`, `dd2a0b0` | **PASS** 74/74. **NOT TESTED** với `6fa87b6` |
| Trang benchmark: kiểm tra chức năng, không phải số đo | `ca31de7` | **PASS** 7/7 trên `staff-flow`; 27/27 khi ghép tạm với `customer-flow` (`e9f9af7`) |
| Merge thử `customer-flow` (`200c9e4`) với `staff-flow` | Trong bộ nhớ, không tạo commit | **PASS**, không xung đột |
| Thay đổi cách đếm request của lõi benchmark | Chưa commit | Đang chờ TV1 xác nhận; chưa nghiệm thu bằng bộ test đầy đủ |
| Live Notification khi event xảy ra đúng lúc chuyển trang (U1 nghiệp vụ) | Nhánh `staff-flow` (từ `4e96e60`): `initialCursor` tùy chọn trong `api.js`, cursor lưu cùng thông báo theo người dùng và chi nhánh; lỗi xử lý thông báo ở trình duyệt được đổi thành lỗi thử lại được (`ApiError` status 500, `NOTIFICATION_FAILED`, không phải phản hồi của server) để `api.js` gửi lại lô với cursor cũ. `tests/staff/u1_cursor_regression.py`: mã `4e96e60` 22 PASS / 10 FAIL, mã đã sửa **PASS** 32/32. `tests/staff/u1_cursor_extended.py` (120 sự kiện trong khoảng gián đoạn, `receive()` hoặc ghi cursor lỗi một lần, nhiều lần, liên tục, sau khi đã lưu một phần, đăng xuất và hết phiên khi đang thử lại, Admin qua trang thực đơn): mã trước khi sửa lỗi xử lý thông báo 14 PASS / 8 FAIL, mã đã sửa **PASS** 22/22 | **Đã sửa, chờ TV1 tích hợp vào `main`.** Giới hạn: `sessionStorage` bị chặn hoặc tab mới thì bootstrap như cũ; không đồng bộ thông báo giữa các tab; số "chưa đọc" đếm đủ cả khi danh sách chỉ giữ 30 thông báo mới nhất; chỉ kiểm thử trên Chrome |
| API trả 503 khi mất kết nối database (B1 nghiệp vụ) | `api_run()` trả 503 `SERVICE_UNAVAILABLE` kèm `Retry-After: 5` cho lỗi driver 2002, 2003, 2006, 2013, 1040. `tests/staff/b1_db_unavailable.php`: **PASS** 71/71 (15 endpoint GET, 3 endpoint ghi/đăng nhập, ngắt kết nối giữa Long Polling, không rò thông tin; sai mật khẩu 1045, DB không tồn tại 1049 và lỗi SQL vẫn là 500). `tests/staff/b1_outage_e2e.py` (dừng rồi khởi động lại MariaDB thật, trên Chrome): **PASS** 12/12 — Long Polling tự phục hồi không cần tải lại trang, thử lại có backoff (2 đến 8 request, mọi phản hồi 503), POST và PATCH không bị tự gửi lại và không ghi gì | **Đã sửa, chờ TV1 tích hợp vào `main`.** Giới hạn: chỉ MariaDB 10.4; chưa thử MySQL 8; `b1_outage_e2e.py` cần đặt `TF_DB_STOP_CMD` và `TF_DB_START_CMD` cho DB test, không đặt thì bỏ qua |
| Khách đặt bàn thật → Staff nhận `reservation.created`; đặt trùng bằng Customer API | Cần tích hợp hai nhánh | **BLOCKED** |
| Đo benchmark chính thức ba phương pháp | Cần `reload.php`, `fetch.php` và protocol được chốt | **BLOCKED**, chưa có số liệu |
| Hồi quy sau bản sửa U1 và B1 (PHP 8.2 + MariaDB 10.4, Apache 2.4.58) | Staff API và benchmark: mã `dbff762` (không dùng `staff.js`). Giao diện Staff: mã đã sửa lỗi xử lý thông báo | **PASS**: Staff API 306/306, benchmark 42/42, giao diện Staff 97/97 |
| Customer: tìm bàn trống, lọc, đặt bàn, từ chối đặt bàn sai hoặc trùng lịch, tra cứu, thực đơn, 503 khi mất DB, trang đặt bàn trên Chrome | Cùng nhánh, script kiểm tra tạm ngoài repo | **PASS** 49/49. Customer Login và giỏ hàng: **NOT AVAILABLE** (chưa có trên `main`) |
| Test của TV1 trên nhánh `customer-flow` | – | **NOT TESTED** trong tài liệu này |
| MySQL 8 | – | **NOT TESTED** |
| Firefox, Safari, điện thoại thật, hai máy khác nhau | – | **NOT TESTED** |
| File HAR xuất từ DevTools | – | **NOT TESTED** |
| Cài đặt từ bản clone sạch trên máy khác | – | **NOT TESTED** |

## Benchmark

Kịch bản, định nghĩa số đo, quy tắc loại mẫu và cách chạy: [docs/BENCHMARK_PROTOCOL.md](docs/BENCHMARK_PROTOCOL.md). Benchmark phải chạy trên Apache với database riêng `tableflow_bench` (schema + seed, không chạy `demo-today.sql`). Đo chính thức đang bị khóa trong `backend/config/benchmark.php`; số sinh ra ở chế độ chạy thử không được đưa vào báo cáo. Dữ liệu thô, ảnh DevTools và biểu đồ sẽ lưu trong `experiments/`.

## Tài liệu

| Tài liệu | Nội dung |
|---|---|
| [PROJECT_CONTEXT.md](PROJECT_CONTEXT.md) | Ngữ cảnh và định hướng sản phẩm |
| [docs/API_CONTRACT.md](docs/API_CONTRACT.md) | Hợp đồng API |
| [docs/BUSINESS_RULES.md](docs/BUSINESS_RULES.md) | Quy tắc nghiệp vụ |
| [docs/DATABASE_SCHEMA.md](docs/DATABASE_SCHEMA.md) | Thiết kế database |
| [docs/BENCHMARK_PROTOCOL.md](docs/BENCHMARK_PROTOCOL.md) | Quy trình thực nghiệm |
| [docs/LITERATURE_REVIEW.md](docs/LITERATURE_REVIEW.md) | Bản nháp Literature Review (tiếng Anh) |
| [docs/AI_USAGE_LOG.md](docs/AI_USAGE_LOG.md) | Nhật ký sử dụng AI (tiếng Anh) |
| [docs/AGENTS.md](docs/AGENTS.md) | Quy ước làm việc của nhóm |
| [tests/staff/README.md](tests/staff/README.md) | Test Staff Flow |

## Cấu trúc thư mục

```text
backend/     cấu hình, helper, middleware, view dùng chung (không truy cập qua web)
database/    schema, dữ liệu mẫu, dữ liệu demo
docs/        tài liệu thiết kế và báo cáo
experiments/ mẫu và dữ liệu thực nghiệm
public/      document root: api/, assets/, staff/, customer/, benchmark/
tests/       test tự động
```

## Quy trình phát triển

Mỗi thành viên làm trên nhánh của mình, đồng bộ bằng `git fetch origin` và `git merge origin/main` khi cây làm việc sạch. Commit từng chức năng, mở Pull Request để người còn lại review trước khi merge vào `main`. Thay đổi file dùng chung phải báo trước. Không force push, không commit `.env`.
