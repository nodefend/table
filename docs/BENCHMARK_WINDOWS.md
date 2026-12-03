# Đo Benchmark TableFlow bằng Windows XAMPP

Dùng [Benchmark Protocol](BENCHMARK_PROTOCOL.md) để tra định nghĩa, cỡ mẫu và quy tắc loại. Tài liệu này hướng dẫn thao tác trên máy đo. Chỉ bắt đầu warm-up và đo chính thức sau khi hai thành viên duyệt, mã đã merge và `official_enabled=true` nằm trong commit riêng. Ghi SHA đầy đủ của commit đó vào tất cả đợt đo. Khi cờ vẫn là `false`, chỉ chạy `trial`.

## 1. Chuẩn bị máy đo

1. Dùng cùng một máy và một bộ môi trường cho cả ba phương pháp. Mở PowerShell ở thư mục gốc repo, đồng bộ bản mà nhóm đã duyệt rồi kiểm tra.

   ```powershell
   git fetch origin main
   $tableflowCommit = 'THAY_BANG_SHA_DAY_DU_DA_DUYET'
   git switch --detach $tableflowCommit
   git rev-parse HEAD
   git status --short
   ```

2. Bật Apache và MySQL trong XAMPP. Thay `D:\xampp` trong ví dụ bằng thư mục cài đặt của máy. Ghi phiên bản mà máy thực sự dùng.

   ```powershell
   & 'D:\xampp\apache\bin\httpd.exe' -v
   & 'D:\xampp\php\php.exe' -v
   & 'D:\xampp\php\php.exe' -m | Select-String 'PDO|pdo_mysql|mbstring|OPcache'
   & 'D:\xampp\mysql\bin\mysql.exe' -u root -p -e "SELECT VERSION();"
   ```

3. Tạo database riêng `tableflow_bench` trong phpMyAdmin. Với MariaDB XAMPP, chọn database đó rồi import `database/schema-xampp.sql` và `database/seed.sql` theo thứ tự. Với MySQL 8, dùng `database/schema.sql` thay cho schema XAMPP. Bỏ qua `demo-today.sql`. Điền thông tin kết nối tại `.env`; tài khoản DB cần quyền đọc và ghi trên DB này. Xác nhận seed đủ 29 bàn cho HCM01 và QT-06 có trạng thái `available`.

   ```powershell
   & 'D:\xampp\mysql\bin\mysql.exe' -u root -p tableflow_bench -e "SELECT COUNT(*) AS tables_hcm01 FROM restaurant_tables WHERE branch_id=1; SELECT table_number,physical_status FROM restaurant_tables WHERE branch_id=1 AND table_number='QT-06';"
   ```

4. Chép [cấu hình Apache mẫu](../experiments/apache/tableflow-bench.conf.example) thành `tableflow-bench.conf` ngoài repo. Sửa `TF_ROOT` thành đường dẫn thư mục gốc dự án, dùng dấu `/`. Chọn cổng rảnh, ví dụ `8090`. Bật `mod_alias`, `mod_env` và `mod_headers`. Trong cấu hình XAMPP, thêm `Include "D:/xampp/apache/conf/extra/tableflow-bench.conf"` sau khi chép file vào đó. Giữ `SetEnv DB_NAME tableflow_bench` và `SetEnv LONG_POLL_TIMEOUT_SECONDS 20`. Trong VirtualHost benchmark, đặt `KeepAliveTimeout 5` và `SetEnv no-gzip 1` nếu Apache có nén gzip. Kiểm tra cú pháp rồi restart Apache. Dùng HTTP/1.1 localhost và xác nhận không có `Content-Encoding` trên các tài nguyên đo.

   ```powershell
   & 'D:\xampp\apache\bin\httpd.exe' -t
   curl.exe -sS --http1.1 -D - -o NUL http://127.0.0.1:8090/tableflow/assets/js/api.js
   curl.exe -sS --http1.1 -D - -o NUL 'http://127.0.0.1:8090/tableflow/api/customer/tables.php?branch_id=1'
   ```

   File tĩnh phải trả `Cache-Control: max-age=86400`, còn API và trang PHP trả `Cache-Control: no-store`. Dùng GET để kiểm tra API. Giữ chính sách cache như nhau ở cả ba phương pháp.

5. Mở Chrome bằng profile mới cho mỗi buổi đo và mỗi lần đổi mã. Không extension, zoom 100%. Đăng nhập Staff HCM01 bằng tài khoản demo trong [README](../README.md). Đóng dashboard và các trang Staff khác. Đặt `/tableflow/benchmark/control.php` và đúng **một** trang Observer cạnh nhau trong hai cửa sổ cùng hiện. Trong Network của Observer, bật **Preserve log**, bỏ chọn **Disable cache** ở các nhóm A, B2 và B3. Để bộ lọc Network trống khi xuất.
6. Trong Control, bấm **Khôi phục bàn về trạng thái đầu** và xác nhận QT-06 `available`. Xuất bằng chứng trial cần giữ, sau đó bấm **Xóa kết quả trên trang**. Nhập mã người đo, SHA đầy đủ, `localhost`, phương pháp và giai đoạn. Dùng `warm` cho A, B2 và B3. Khi đổi observer, đóng cửa sổ cũ rồi đợi Control báo trang mới sẵn sàng.

## 2. Nhóm A — Chi phí một lần cập nhật

- Warm-up **5 mẫu mỗi phương pháp**, tổng **15 mẫu**, chọn `warmup`.
- Official **30 mẫu hợp lệ mỗi phương pháp**, tổng **90 mẫu**, chọn `measure`. Mỗi khối có 10 mẫu mỗi phương pháp.

| Khối | Thứ tự |
|---|---|
| 1 | Reload → Fetch → Long Polling |
| 2 | Fetch → Long Polling → Reload |
| 3 | Long Polling → Reload → Fetch |

Chọn `count=5` khi warm-up và `count=10` mỗi lượt chạy một phương pháp trong khối chính thức. Control tự nghỉ ngẫu nhiên 6–10 giây giữa các mẫu. Khi Control báo «Hãy bấm nút cập nhật», bấm **Cập nhật** hoặc **Alt+R** đúng một lần cho Reload/Fetch. Long Polling tự cập nhật. Đợi reset hoàn tất, tránh F5 và tránh bấm trong lúc nghỉ/khôi phục.

Vì mỗi Observer có Network log riêng, xuất **CSV và HAR sanitized sau mỗi phương pháp trong khối**. Kiểm đếm lại cả khối. Giữ warm-up riêng khỏi kết quả chính thức. Giữ mẫu bị loại và đo bù cho tới khi đủ số mẫu hợp lệ của mỗi phương pháp.

## 3. Nhóm B2 và B3 — Cửa sổ 120 giây

Hai thành viên chốt trước số cửa sổ chính thức cho mỗi nhóm và phương pháp. Chạy mỗi lần đúng một Observer. Có thể đặt `count=1` để dễ lưu từng cửa sổ.

- **B2:** Control đổi bàn một lần vào thời điểm ngẫu nhiên trong cửa sổ và khôi phục khi xong. Với Reload/Fetch, canh đồng hồ riêng từ lúc cửa sổ bắt đầu rồi bấm mỗi 10 giây. Tránh lấy thời điểm PATCH làm mốc nhịp.
- **B3:** Bàn giữ nguyên trong cửa sổ. Với Reload/Fetch, bấm theo cùng nhịp 10 giây. Long Polling tiếp tục tự gửi request và nhận timeout rỗng.
- Mở Network và bắt đầu ghi **trước khi mở Observer Long Polling**. Giữ nguyên log sau khi request chờ đầu tiên đã gửi. Khi kết thúc, chờ đủ để request chờ dang dở lúc đóng xuất hiện trong HAR rồi xuất. Request đó chỉ giúp đối chiếu `inflight_at_end`, vì hoàn thành sau cửa sổ.
- CSV có thể đếm hơn HAR. Giữ nguyên `request_count`, ghi chênh lệch và điều tra qua Network hoặc access log của Apache. Với mẫu B2 bị `change_not_seen`, lưu dòng đã loại và đếm riêng theo phương pháp.

## 4. First-page load — 60 lần tải trang

Đo **10 cold + 10 warm cho mỗi phương pháp**. Giữ phiên Staff, mở DevTools trước khi điều hướng. Cả hai chế độ đều là điều hướng thường tới đúng URL Observer; tránh Ctrl+F5 vì nó ép bỏ cache theo cơ chế khác.

- **Cold:** giữ **Disable cache** bật khi DevTools mở trong mỗi lượt cold. Từ tab trống cùng profile đã đăng nhập, mở Network rồi điều hướng tới trang. Lưu một HAR cho mỗi lần. Giữ cùng cách ép cold cho đủ 30 lượt và ghi cách làm vào `environment.md`.
- **Warm:** bỏ chọn **Disable cache**. Mở URL một lần làm ấm cache rồi đóng Observer đó. Tạo lượt điều hướng mới trong cùng profile để giữ cache file tĩnh. Lưu HAR riêng từng lượt. Chỉ luôn có một Observer.
- Với Reload, giữ phần tải document và tài nguyên khởi tạo. Với Fetch, giữ cả snapshot đầu. Với Long Polling, giữ cả bootstrap và snapshot đầu; request chờ sự kiện tiếp theo thuộc giai đoạn quan sát. Dừng vùng phân tích sau khi trang khởi tạo xong, ghi rõ mốc và tách request chờ tiếp theo khi tổng hợp. Giữ nguyên HAR gốc. Dữ liệu tải trang đầu lưu riêng vì Control không sinh dòng CSV A/B2/B3 cho nhóm này.

## 5. Lưu và kiểm chứng

```text
experiments/raw/<YYYY-MM-DD>_<ma-nguoi-do>/
  environment.md
  trial/
  warmup/
  measure/
    A-b01-reload-01.csv
    A-b01-reload-01.har
    B2-fetch-01.csv
    B2-fetch-01.har
    B3-long-polling-01.csv
    B3-long-polling-01.har
    first-load-cold-reload-01.har
    first-load-warm-reload-01.har
```

- Đặt CSV và HAR dùng cùng tên gốc cho mỗi cụm bằng chứng. Trang có thể xuất CSV tích lũy, giữ bản gốc và chỉ khử trùng theo `run_id` ở bản tổng hợp.
- Trong Network chọn **Export HAR (sanitized)**. Trước khi chia sẻ, kiểm tra cả headers, cookies, query, payload và body. Xóa Cookie, Set-Cookie, Authorization, X-CSRF-Token, thông tin tài khoản và nội dung body khỏi bản chia sẻ. Giữ các trường thời gian, đường dẫn, status, cache và `response._transferSize`. Nếu cần chứng minh event và timeout, lưu riêng số lượng event đã kiểm tra trước khi bỏ body.
- CSV giữ đúng 47 cột, lọc HAR theo **thời điểm hoàn thành** `startedDateTime + time` trong khoảng của từng `run_id`. Bỏ request từ memory/disk cache, tính HTTP 304 qua mạng, cộng `response._transferSize`. Trường hợp DevTools HAR không có trường này, giữ `NA` cho tới khi đối chiếu cột Size thủ công.
- Mục BM-05 dùng ít nhất 5 request nhóm A. Đối chiếu **Timing → Waiting (TTFB)** của document (Reload) hoặc snapshot (Fetch/Long Polling) với `doc_or_snapshot_ttfb_ms`. Sai lệch từng request phải ≤2 ms. TTFB của request chờ chứa thời gian giữ kết nối, giữ riêng.
- Kiểm tra [quy tắc loại mẫu](BENCHMARK_PROTOCOL.md#8-quy-tắc-loại-mẫu). Giữ dòng `valid=0`, lý do và cả lượt dừng không có CSV trong `environment.md`. Chỉ đếm mẫu nhóm A đúng SHA, `phase=measure`, `valid=1` và có HAR, đạt 30 mỗi phương pháp trước khi đưa vào Chapter 4.

Từ thư mục gốc repo, dùng Python 3.10+ và hai thư mục riêng:

```powershell
$tableflowSession = 'YYYY-MM-DD_ma-nguoi-do'
py -3 experiments/reconcile_benchmark.py ".\experiments\raw\$tableflowSession\measure" ".\experiments\processed\$tableflowSession"
```

Rà `har-audit.csv` trước khi dùng `chapter-4.csv`. Bảng Chapter 4 chỉ thống kê các dòng `measure` hợp lệ đã ghép HAR, theo commit, nhóm và phương pháp. IQR dùng phân vị nội suy tuyến tính kiểu inclusive. Nếu ghép tay, giữ cùng quy tắc. Lưu kết quả trial ra thư mục riêng.

### Mẫu `environment.md`

```text
Ngày giờ, timezone:
Mã người đo:
SHA đầy đủ và git status:
Windows / XAMPP:
CPU / RAM:
Chrome và profile, zoom:
Apache / PHP / OPcache / MariaDB:
DB riêng và schema/seed đã nhập:
Cổng, mạng, HTTP, nén, cache headers:
Số cửa sổ B2 / B3 đã chốt:
Cách tạo cold/warm:
SHA commit bật official_enabled, xác nhận của hai thành viên:
Lượt dừng, loại, đo bù và chênh lệch HAR:
Tệp minh chứng:
```
