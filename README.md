# TableFlow

Restaurant Reservation and Table Management System Using AJAX with Comparative Performance Evaluation.

Môn Web Programming & Applications (503073), HK1 2026–2027, Topic 2 AJAX. Nhóm 2 thành viên.

**Trạng thái:** Staff Flow (API và giao diện) đã chạy và có test tự động trên PHP 8.2 + MariaDB 10.4 của XAMPP; chưa kiểm tra trên MySQL 8. Customer Flow và benchmark đang phát triển; chưa có số liệu thực nghiệm.

## Chức năng dự kiến

- Customer: chọn địa phương/chi nhánh, xem sơ đồ, tìm/đặt bàn, tra cứu, xem thực đơn; Explore Space, Smart Table, Smart Menu, Smart Branch, Reservation Journey.
- Staff: đăng nhập, quản lý bàn/đặt chỗ/orders theo chi nhánh, admin quản lý thực đơn chung; Live Dashboard, Live Notification, Live Table Management, hóa đơn VIP 5%, cập nhật trạng thái đặt bàn qua Long Polling.
- Benchmark: so sánh Full-Page Reload, AJAX Fetch, Long Polling bằng Browser DevTools (Network payload size, TTFB, DOM update behavior).

## Phạm vi v2

Một thương hiệu, 5 địa phương (TP. Hồ Chí Minh, Hà Nội, Đà Nẵng, Đà Lạt, Phú Quốc), 10 chi nhánh giả lập; 4 khu vực/chi nhánh, 29 bàn/chi nhánh, 122 chỗ/chi nhánh; toàn hệ thống 40 khu vực, 290 bàn, 1.220 chỗ. 36 món/đồ uống dùng chung; 11 bảng. Không ghép bàn, không thanh toán online, không QR, không phân tích doanh thu, không đặt món trước. Phụ phí VIP 5% tiền món và nước, không tính thuế/khuyến mãi trong MVP. Xem quy tắc chi tiết và các giả định trong docs.

## Stack và tài liệu

PHP 8.x (PDO MySQL), MySQL 8.x, HTML/CSS/JavaScript, Git. Không cần Node.js cho thiết kế hiện tại. Apache/XAMPP hoặc PHP local server thích hợp. MySQL 8.0.16+ dùng `database/schema.sql`; MariaDB đi kèm XAMPP dùng `database/schema-xampp.sql`.

- [Database schema](docs/DATABASE_SCHEMA.md)
- [Business rules](docs/BUSINESS_RULES.md)
- [API contract](docs/API_CONTRACT.md)
- [Test Staff Flow](tests/staff/README.md)
- [Development instructions](docs/AGENTS.md)

## Cài đặt

1. Clone repository từ URL thực tế của nhóm: `git clone https://github.com/nodefend/table.git tableflow`; `cd tableflow`.
2. Kiểm tra `php -v`, `php -m` (pdo_mysql), `mysql --version`. Bật MySQL server; tạo DB local và user chỉ có quyền phù hợp. Chọn tên DB, host, port theo máy.
3. Copy `.env.example` thành `.env` bằng `Copy-Item .env.example .env` trên PowerShell hoặc `cp .env.example .env` trên Linux/macOS. Điền `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` và `DB_PASSWORD`. Loader `tf_config()` đọc `.env` ở gốc repo và ưu tiên biến môi trường hệ điều hành nếu đã đặt. `RESERVATION_DURATION_MINUTES` mặc định là 90, nhận số nguyên từ 1 đến 1440. `IMMEDIATE_BOOKING_WINDOW_MINUTES` (mặc định 15) và `LONG_POLL_TIMEOUT_SECONDS` (mặc định 20) cũng đọc từ `.env`. Toàn bộ lượt đặt vẫn phải nằm trong giờ mở cửa của chi nhánh theo giờ `Asia/Ho_Chi_Minh`. Không commit `.env`.
4. Import vào DB đã chọn bằng MySQL client. Ví dụ trong mysql shell: `USE tableflow;` (thay bằng tên DB đã tạo), `SOURCE database/schema.sql;`, `SOURCE database/seed.sql;` (trên XAMPP/MariaDB thay `schema.sql` bằng `schema-xampp.sql`; chạy từ root repo, hoặc dùng đường dẫn tuyệt đối). Kiểm tra các bảng và dữ liệu mẫu. Không chạy seed trên DB thật. Bản v2 không phải migration; tạo DB rỗng mới, không chạy đè bản v1. Trước khi demo Staff, chạy thêm `SOURCE database/demo-today.sql;` để có 3 lượt đặt đang trong khung giờ check-in (hiệu lực 80 phút).
5. Đặt repo trong `htdocs` của XAMPP (file `.htaccess` ở gốc chỉ cho truy cập `public/`, cần `mod_rewrite` và `AllowOverride All`), hoặc cấu hình Apache document root/Alias tới `public/`, hoặc local PHP server nếu chỉ smoke test. Long Polling cần server xử lý đồng thời nhiều request; PHP built-in server mặc định trên Windows không phù hợp benchmark nhiều client. Khuyến nghị Apache cho demo/benchmark. Đảm bảo timeout PHP/web server lớn hơn timeout polling. Không expose backend, database, .env hoặc tests qua web.
6. Mở `<BASE_URL>/staff/login.php`. BASE_URL là địa chỉ triển khai thực tế, ví dụ `http://localhost/tableflow` khi repo nằm ở `htdocs/tableflow`. Trang Customer và benchmark được bổ sung khi hoàn thành.
7. Tài khoản test/admin: `staff_demo` / `StaffDemo@123` (HCM01); các chi nhánh khác `staff_<branch_code viết thường>` (ví dụ `staff_dl01`) cùng mật khẩu; `admin_demo` / `AdminDemo@123` (toàn hệ thống). Không dùng thông tin đăng nhập thật.

## Phát triển

- `main`: nền tảng chung, tích hợp đã review.
- `customer-flow`: TV1 phát triển Customer và Reload/Fetch.
- `staff-flow`: TV2 phát triển Staff và Long Polling.

Khi nền tảng đã được merge, mỗi thành viên dùng branch của mình. Nếu chưa có branch: `git switch main`, `git pull origin main`, `git switch -c customer-flow` (TV2 thay bằng staff-flow), `git push -u origin HEAD`. Nếu branch đã tồn tại, checkout branch đó, không tạo trùng. Đồng bộ bằng `git fetch origin` và `git merge origin/main` khi working tree sạch. Commit từng chức năng bằng tiếng Việt, mở PR và review chéo.

## Kiểm thử và thực nghiệm

`tests/customer/`, `tests/staff/`, `tests/integration/` chứa test scripts tạo dần khi phát triển. Staff: `php tests/staff/run.php` (API) hoặc thêm `--browser` (cả giao diện); yêu cầu và giới hạn xem [tests/staff/README.md](tests/staff/README.md). Test Customer và integration chưa có. Dùng DB test riêng. Kiểm tra đặt trùng, validation, quyền theo chi nhánh, phụ phí VIP, CSRF, state transitions, polling reconnect và đồng bộ hai browser.

`experiments/` lưu raw data, screenshots, charts, methodology. Không có kết quả đo ở giai đoạn này. Benchmark đủ ba phương pháp trên cùng dynamic feature; lưu bằng chứng DevTools và phân tích nguyên nhân, phân biệt thời gian long-poll chờ event với thời gian phản hồi/xử lý.

## Deliverables và hoàn thiện

Theo Essay & Practical Project Guidelines v2.0 (19/11/2026): báo cáo PDF tiếng Anh theo Faculty template, Git repo có lịch sử incremental, source/database/dependencies/README và test credentials, video tối đa 10–15 phút, độ phân giải 1080p trở lên, Live Defense, AI Usage Log trong Appendix. Nhóm sẽ tổng hợp AI_USAGE_LOG.md cuối dự án, nhưng ghi bằng chứng sử dụng AI ngay khi làm. Thành viên và MSSV thực tế, URL repo, phiên bản môi trường, lệnh test, tài khoản mẫu và kết quả benchmark cần cập nhật khi xác minh.

