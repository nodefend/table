# Benchmark Protocol — TableFlow v2

So sánh Full-Page Reload, AJAX Fetch và Long Polling trên cùng một nghiệp vụ, theo ba chỉ số bắt buộc của đề: **Network payload size, TTFB, DOM update behavior**.

**Trạng thái:** cả ba phương pháp đã viết (TV2: lõi chung, trang điều khiển, Long Polling; TV1: Reload, Fetch). Ngày 01/12/2026 hai thành viên đã thống nhất: bản protocol này, CSV 47 cột, `Cache-Control: max-age=86400` cho file tĩnh của cả ba phương pháp, và HAR là nguồn chính thức cho số request và dung lượng truyền tải. **Chưa có số liệu đo chính thức.** Số sinh ra khi `phase=trial` không được đưa vào báo cáo.

## 1. Kịch bản

Staff đổi trạng thái một bàn bằng `PATCH /api/staff/tables.php`. Cửa sổ khác đang xem danh sách bàn của chi nhánh phải hiển thị trạng thái mới.

Thông số nằm ở một chỗ duy nhất: `backend/config/benchmark.php`.

| Thông số | Giá trị | Lý do |
|---|---|---|
| Chi nhánh, bộ lọc | HCM01, mọi khu vực, không gửi `start_at`, 29 bàn | Cùng dữ liệu cho cả ba |
| Bàn và chuyển đổi | QT-06, `available → out_of_service` | Mỗi PATCH sinh đúng một event và đảo ngược được bằng PATCH hợp lệ. `cleaning → available` chỉ lặp lại được nếu tạo lượt đặt mới cho mỗi mẫu |
| Khôi phục | PATCH ngược, không tính vào mẫu | Không UPDATE thẳng DB, vì sẽ bỏ qua `change_events` |
| Snapshot | `get_customer_tables()` của TV1 | Reload gọi trong PHP; Fetch và Long Polling gọi `GET customer/tables.php?branch_id=` |
| Đăng nhập | Cả ba trang cần phiên Staff đúng chi nhánh, hoặc Admin | Cùng chi phí xác thực khi tải trang |
| Database | Tên kết thúc bằng `_bench`, gồm schema + seed, không chạy `demo-today.sql` | Trang điều khiển từ chối chạy trên DB khác (`_test` chỉ dành cho test tự động) |
| Số mẫu | 5 warm-up (bỏ) + 3 khối × 10 mẫu cho mỗi phương pháp | 30 mẫu hợp lệ |
| Thứ tự khối | R-F-L, F-L-R, L-R-F | Giảm ảnh hưởng của thứ tự đo |
| Cache file tĩnh | `max-age=86400` cho `/assets/`, giống nhau ở ba phương pháp; trang PHP và API giữ `no-store` | Không có nó, Chrome tự quyết định lúc xác thực lại theo tuổi file, số 304 của Reload phụ thuộc lúc file được chép |
| Khoảng nghỉ | Ngẫu nhiên 6–10 s | Tránh trùng pha với vòng kiểm tra 250 ms của server |
| Tổng hợp | Median, IQR, min, max | P95 chỉ để mô tả vì n = 30 |

Không đổi thông số sau khi đã thấy số liệu. Nếu buộc phải đổi thì đo lại cả ba phương pháp.

## 2. Thành phần và phân công

| File | Chủ | Vai trò |
|---|---|---|
| `backend/config/benchmark.php` | Chung | Thông số |
| `backend/views/benchmark_page.php` | Chung (TV2 viết, TV1 review) | Phiên, `<head>`, khung trang, markup thẻ bàn phía PHP |
| `public/assets/js/benchmark/bench-core.js` | Chung (TV2 viết, TV1 review) | Snapshot, render theo khóa, hash, đo thời gian, giao tiếp hai cửa sổ, CSV |
| `public/assets/css/benchmark/benchmark.css` | Chung | Giao diện, không animation |
| `public/benchmark/control.php`, `js/benchmark/control.js` | TV2 | PATCH, khôi phục, nhịp chạy, gom CSV |
| `public/benchmark/long-polling.php`, `js/benchmark/long-polling-bench.js` | TV2 | Long Polling |
| `public/benchmark/reload.php`, `fetch.php` và JS của chúng | **TV1** | Mục 5 |
| `experiments/templates/runs.csv` | Chung | Dòng tiêu đề CSV |
| `experiments/apache/tableflow-bench.conf.example` | TV2 | Cấu hình Apache của máy đo |
| `tests/staff/benchmark_e2e.py` | TV2 | Smoke test chức năng, không lấy số đo |

Không thay đổi API Contract, schema, `api.js`, `events.php` hay `table-events.php`.

## 3. Luồng một mẫu

```text
control                        observer (reload | fetch | long_polling)
  GET snapshot, kiểm tra trạng thái đầu
  ── arm(run) ───────────────▶ đặt ô kiểm tra, scroll; lưu lượt đo vào sessionStorage
  ◀────────────── armed(hash)  hash phải bằng hash trạng thái đầu
  PATCH out_of_service, ghi t0
                               Reload/Fetch: người đo bấm nút
                               Long Polling: event tự về, rồi GET snapshot
                               render, sau đó đọc Resource Timing
  ◀──────────────── row(CSV)   hash phải bằng hash trạng thái cuối
  ẩn hướng dẫn bấm nút
  PATCH available
  ── reset ──────────────────▶ về trạng thái đầu, không đo
  ◀───────── reset_done(hash)
```

Dòng "Hãy bấm nút cập nhật" chỉ hiện từ lúc bàn đã đổi tới lúc có kết quả. Không bấm khi control báo đang khôi phục hoặc đang nghỉ.

Cửa sổ B2/B3 dùng cùng luồng, thay `arm` bằng `window(run, duration)`. Control luôn gửi PATCH khôi phục trong `finally`, kể cả khi mẫu lỗi. Nếu chính PATCH này lỗi (mất mạng, hết phiên), dùng nút "Khôi phục bàn về trạng thái đầu".

Bản tin đi qua `BroadcastChannel` `tableflow-bench-v1`, chỉ giữa các cửa sổ cùng trình duyệt và cùng nguồn. Không có request phụ lên server.

## 4. API của `TableFlowBench`

| Hàm | Dùng để |
|---|---|
| `config`, `NA` | Thông số; giá trị cho ô không áp dụng (không ghi 0) |
| `snapshot(signal?)` | GET `customer/tables.php`, trả `Table[]` |
| `render(list, tables)` | Render theo khóa `table_id`. Trả `ended, dom_ms, mutation_records, nodes_added, nodes_removed, cards_kept` |
| `hashDom(list)` / `hashTables(tables)` | Dấu vân tay nội dung hiển thị |
| `takeResource(path, notBefore)` | Chờ mục Resource Timing đầu tiên của API bắt đầu sau `notBefore`. Gọi **sau** khi DOM xong |
| `timing(entry)` | `ttfb_ms`, `connect_ms`, `resource_bytes` từ Resource hoặc Navigation Timing |
| `epoch(t?)`, `clockOffset()` | Giờ tuyệt đối để so giữa hai cửa sổ |
| `createObserver({method, list, onStart, onReset, windowValues})` | Trả `ready()`, `run`, `sampling`, `report(values)`, `domUpdated(time)` |
| `showFacts`, `showError`, `explain` | Hiển thị số liệu và lỗi |

`report(values)` tự thêm mã lượt đo, hash, `document_replaced`, `ui_state_kept`, `clock_offset_ms`, `request_count`, `resource_bytes`, `start_epoch_ms`, `end_epoch_ms` và loại mẫu nếu cửa sổ bị ẩn. Trang chỉ truyền cột riêng của phương pháp. **Không truyền `request_count` và `resource_bytes`**: giá trị trang truyền sẽ ghi đè số lõi đếm, cột không còn đối chiếu được với HAR. `start_epoch_ms` của trang chỉ được thu hẹp khoảng đo, không nới về trước lúc `arm`. Gọi `report` khi không có lượt đang chờ thì không làm gì.

## 5. Hai trang của TV1

Hai trang dùng chung khung sau và JavaScript riêng:

```php
require_once __DIR__ . '/../../backend/views/benchmark_page.php';
$session = bench_page_session();
// trong <head>: bench_page_head('AJAX Fetch', $session, ['fetch-bench.js']);
// trong <body>: bench_observer_body('Benchmark: AJAX Fetch', $session, [], 'Cập nhật');
// Reload truyền get_customer_tables($session['config']['branch_id']) làm tham số thứ ba.
```

| Quy ước | `fetch.php` | `reload.php` |
|---|---|---|
| `method` | `fetch` | `reload` |
| Tải trang lần đầu | `snapshot()` rồi `render()` | HTML do PHP sinh, không gọi `snapshot()` |
| Bắt đầu đo | Ngay trước `snapshot()` | Ngay trước `location.reload()`; lưu `epoch()` vào `sessionStorage` |
| Kết thúc đo | `ended` của `render()` | `DOMContentLoaded` của document mới, gửi sau sự kiện `load` |
| `trigger` | `user` | `user` |
| `request_count`, `resource_bytes` | Không truyền, lõi tự đếm | Không truyền, lõi tự đếm |
| `start_epoch_ms` | Ngay trước `snapshot()` | Ngay trước `location.reload()` |
| `doc_or_snapshot_ttfb_ms` | TTFB của GET snapshot | TTFB của document (Navigation Timing) |
| DOM | Lấy từ `render()` | `cards_kept = 0`, cột mutation ghi `NA` |
| Báo sẵn sàng | `observer.ready()` sau lần render đầu | `observer.ready()` sau `load` |
| Báo DOM đổi | `observer.domUpdated(dom.ended)` | `observer.domUpdated()` khi script chạy |
| `onReset` | `snapshot()` + `render()` | Cập nhật về trạng thái đầu mà không tính mẫu |

Lưu ý:

- Không viết renderer riêng. Nếu Fetch render khác Long Polling thì cột DOM sẽ đo renderer, không đo phương pháp.
- Sửa markup phải sửa đồng thời `bench_render_tables()` (PHP) và `createCard()` (JS). `benchmark_e2e.py` so hai kết quả từng ký tự.
- Bấm nút làm ô kiểm tra mất focus, khiến `ui_state_kept = 0` vì cú bấm chứ không phải vì phương pháp. Chặn bằng `preventDefault()` trong `mousedown` của nút, hoặc dùng phím tắt, ở **cả hai** trang.
- Không đặt `disabled` cho nút khi đang tải: bấm đúp vào nút bị khóa làm ô kiểm tra mất focus, `ui_state_kept` ghi sai 0. Chặn bấm trùng bằng biến trạng thái.
- Nhịp bấm trong B2/B3 là `refresh_interval_ms` (10 s). Trang của TV1 hiển thị con số này nhưng không đếm nhịp, người đo tự canh bằng đồng hồ. Không tự động bấm thay người đo.
- `windowValues()` chỉ cần khi có số liệu riêng. Core tự cộng request qua nhiều document.

## 6. Nhóm đo

- **A, chi phí cập nhật:** một mẫu như mục 3. Với Long Polling, mẫu này đồng thời cho **B1** (`detect_ms`).
- **B2, cửa sổ 120 s có một thay đổi:** thời điểm đổi ngẫu nhiên trong khoảng 20%–80%. Control không nhắc cho người đo biết thời điểm này.
- **B3, cửa sổ 120 s không thay đổi:** lộ chi phí timeout của Long Polling và chi phí làm mới vô ích của Reload/Fetch.
- **Tải trang lần đầu:** 10 lần cold, 10 lần warm mỗi trang, lấy từ HAR. Long Polling gồm cả bootstrap và snapshot đầu.

Mốc bắt đầu `update_total_ms` khác nhau (Reload/Fetch: lúc bấm; Long Polling: lúc nhận xong event). Cột này chỉ so phần **sau kích hoạt**, không dùng để nói phương pháp nào phát hiện thay đổi nhanh hơn. Reload và Fetch không tự phát hiện, nên `detect_ms = NA`.

Nhóm A và B2/B3 dùng chung một quy tắc đếm (mục 7). Trong B2/B3, core đếm request **hoàn thành** trong cửa sổ. Request chờ còn dở lúc đóng ghi ở `inflight_at_end`.

## 7. Định nghĩa số đo

| Cột | Định nghĩa |
|---|---|
| `request_count` | Số request **hoàn thành** trong khoảng [`start_epoch_ms`, `end_epoch_ms`], lõi đếm từ Resource/Navigation Timing của document hiện tại, B2/B3 cộng dồn qua nhiều document. Lấy hoàn toàn từ cache (`transferSize = 0`) không tính; 304 có qua mạng nên tính 1. **Chỉ để đối chiếu**, không đưa vào bảng kết quả; có thể đếm thừa (mục 11) |
| `har_request_count` | **Số request chính thức.** Đếm trong HAR theo cùng quy tắc: hoàn thành trong khoảng đo, bỏ mục lấy từ cache, 304 tính 1. Trang để `NA`, người đo điền theo `run_id` |
| `start_epoch_ms`, `end_epoch_ms` | Khoảng đo theo giờ tuyệt đối (epoch ms), dùng để lọc HAR cho đúng `run_id`. Nhóm A: lúc kích hoạt tới lúc gửi kết quả (Long Polling bắt đầu từ request chờ đã mang event về, nhưng không sớm hơn lúc `arm`). B2/B3: đúng cửa sổ đo |
| `transferred_bytes` | **Payload chính.** Header + body đi qua mạng, cộng mọi request của lượt, lấy từ HAR `_transferSize` hoặc cột Size của DevTools. Trang luôn để `NA`, người đo điền theo `run_id`. Không dùng `transferSize` của JavaScript vì Chrome cộng cố định 300 byte thay cho header thật |
| `resource_bytes` | Tổng body sau giải nén (`decodedBodySize`) của các request có truyền body. Cache và 304 không cộng |
| `doc_or_snapshot_ttfb_ms` | `responseStart − requestStart` của document hoặc GET snapshot. Cột duy nhất so TTFB giữa ba phương pháp |
| `event_ttfb_raw_ms` | TTFB của request chờ, **gồm thời gian chờ chủ ý** |
| `hold_ms` | `event.created_at − requestStart`: chờ thay đổi xảy ra |
| `server_react_ms` | `responseStart − event.created_at`: phần còn lại của transaction, vòng kiểm tra ≤ 250 ms, xử lý PHP. `created_at` là lúc INSERT, trước commit |
| `connect_ms` | Thời gian mở kết nối (Apache đóng kết nối rảnh sau 5 s). Ghi riêng, không nằm trong TTFB |
| `dom_ms` | Thời gian script đổi DOM, không phải thời gian vẽ |
| `mutation_records`, `nodes_*` | Bản ghi MutationObserver trong danh sách bàn |
| `cards_kept` | Số thẻ giữ nguyên danh tính node |
| `document_replaced` | 1 nếu `performance.timeOrigin` đổi |
| `ui_state_kept` | 1 nếu focus, nội dung ô nhập, con trỏ và scroll được giữ |
| `detect_ms` | `t1 − t0`. `t0` = control nhận PATCH 200; `t1` = DOM xong. **Giá trị âm là hợp lệ** vì event có thể về trước response của PATCH; không cắt về 0 |
| `timeouts` | Số request chờ kết thúc rỗng trong lượt |
| `clock_offset_ms` | Độ lệch đồng hồ lớn hơn của hai cửa sổ |

Kết quả DOM chỉ đúng với renderer theo khóa của trang benchmark. Trang Staff và Customer thật dùng `replaceChildren()`, không suy diễn sang chúng.

## 8. Quy tắc loại mẫu

Định trước, không loại vì "trông chậm". Mẫu bị loại vẫn giữ trong CSV với `valid=0` và lý do, rồi đo bù.

| `exclude_reason` | Khi nào |
|---|---|
| `hash_mismatch` | Nội dung hiển thị khác kết quả mong đợi, hoặc không đủ 29 bàn |
| `window_hidden` | Trang quan sát bị ẩn, timer bị trình duyệt làm chậm |
| `unexpected_event` | Có event khác xen vào |
| `request_error`, `missing_resource_timing` | Request lỗi, hoặc không đọc được thời gian |
| `change_not_seen` | B2 kết thúc mà chưa hiển thị thay đổi. Báo cáo riêng số lần này cho từng phương pháp, vì nó phản ánh nhịp bấm |
| `clock_offset_cross_window_only` | Lệch > 5 ms: chỉ các cột chéo cửa sổ thành `NA`, mẫu vẫn hợp lệ |

Một mẫu có thể có nhiều mã, ngăn bằng dấu `;`, mỗi mã ghi một lần.

Lượt bị dừng trước khi trang quan sát gửi kết quả (ví dụ cửa sổ không phản hồi) không tạo dòng CSV; ghi lại trong `environment.md`.

## 9. Điều kiện trước khi đo chính thức

`official_enabled` giữ `false` cho tới khi **đủ** các mục sau:

1. Code của hai thành viên cùng nằm trên nhánh đo và đã commit hết, để `commit_hash` trong CSV trỏ đúng bản đã đo.
2. Ba trang chạy được, hash bằng nhau, test tự động đạt.
3. Đo thử 3 mẫu mỗi phương pháp. Đối chiếu ít nhất 5 request: TTFB lệch DevTools ≤ 2 ms.
4. Bỏ toàn bộ số đo thử. Hai thành viên đồng ý đổi `official_enabled` thành `true` trong một commit riêng.

Cách chạy:

1. Tạo DB `tableflow_bench`, import schema và seed. Cấu hình Apache theo `experiments/apache/tableflow-bench.conf.example` (VirtualHost riêng, `SetEnv DB_NAME tableflow_bench` được ưu tiên hơn `.env`). Không dùng PHP built-in server. `LONG_POLL_TIMEOUT_SECONDS` chỉ nhận 1–20; giá trị khác làm mọi request chờ trả lỗi.
   Kiểm tra trước khi đo: `/assets/js/api.js` trả `Cache-Control: max-age=86400`; `/api/customer/tables.php?branch_id=1` trả `Cache-Control: no-store`.
2. Chrome profile **mới** cho mỗi buổi đo và sau mỗi lần đổi code (trình duyệt giữ file tĩnh tới 24 giờ), không extension, zoom 100%. Đăng nhập Staff HCM01.
3. Mở `benchmark/control.php` và trang cần đo ở **hai cửa sổ cùng hiện**. Đóng trang quan sát của phương pháp khác và mọi trang Staff khác, vì Long Polling của chúng tạo tải nền.
4. DevTools ở cửa sổ quan sát: Network, Preserve log, warm cache (không chọn "Disable cache").
5. Trước khối đầu, bấm "Xóa kết quả trên trang" để dòng cũ trong `localStorage` không lẫn vào CSV 47 cột.
6. Chạy warm-up rồi từng khối theo thứ tự trên trang. Mỗi mẫu bấm nút (hoặc Alt+R) đúng một lần; không dùng F5. Tải CSV và HAR sau mỗi khối.
7. Điền HAR theo `run_id`: với mỗi dòng, lấy các mục HAR có thời điểm kết thúc (`startedDateTime + time`) nằm trong [`start_epoch_ms`, `end_epoch_ms`], bỏ mục lấy từ cache. Số mục ghi vào `har_request_count`, tổng `_transferSize` ghi vào `transferred_bytes`. Nếu khác `request_count` thì ghi lại và tìm nguyên nhân; không sửa số, không dùng hệ số hiệu chỉnh.

Reload khi cache ấm thường chỉ có **một** request là document, vì CSS và JavaScript lấy từ cache. Đây là kết quả đúng, không phải thiếu số liệu.

Nếu hết phiên giữa mẫu, PATCH khôi phục cũng bị từ chối và QT-06 còn `out_of_service`: đăng nhập lại rồi bấm "Khôi phục bàn về trạng thái đầu".

Lưu tại `experiments/raw/<ngày>_<người đo>/`: `runs.csv`, HAR bản **sanitized** (kiểm tra không có Cookie và `X-CSRF-Token`), ảnh DevTools, `environment.md` (CPU, RAM, phiên bản Chrome, Apache, PHP, DB, OPcache, commit).

## 10. Phụ thuộc chưa có

| Phụ thuộc | Ảnh hưởng | Hiện trạng |
|---|---|---|
| Staff Flow và lõi Benchmark trên `main` | `reload.php`, `fetch.php` đã ở `main` nhưng cần `benchmark_page.php`, `bench-core.js` và Staff API của `staff-flow` mới chạy được | Chờ PR `staff-flow` → `main` |
| HAR xuất từ Chrome thật, nhóm A | Không còn | **PASS 9/9 mẫu chạy thử** ngày 02/12/2026 (3 mẫu mỗi phương pháp, Chrome hồ sơ Khách): HAR sanitized, ghép đúng `run_id`, số request trong HAR bằng `request_count`, TTFB lệch DevTools tối đa 1,0 ms |
| HAR xuất từ Chrome thật, nhóm B2/B3 | Chưa kiểm tra ghép `run_id` bằng file HAR ở cửa sổ 120 giây; mới đối chiếu qua DevTools Protocol và log Apache | **NOT TESTED**, người đo làm trước khi đo B2/B3 chính thức |

Lượt HAR nhóm A ở trên là `phase=trial`, chạy trên bản ghép cục bộ trước khi merge, nên chỉ chứng minh quy trình đo đúng. Nó **không phải dữ liệu thực nghiệm chính thức**: không đưa vào bảng kết quả, không tính median, không gộp với 30 mẫu. File HAR và CSV của lượt này không đưa vào repo. Dữ liệu chính thức chỉ gồm các dòng `phase=measure`, đo trên commit đã merge sau khi `official_enabled` được bật.

## 11. Giới hạn

- Một máy, một client quan sát, localhost, HTTP/1.1, không nén: không kết luận về khả năng chịu tải. Long Polling giữ một thread Apache cho mỗi client và chạy khoảng 12 query/giây (Staff) khi chờ.
- Trên localhost, chênh lệch payload ít ảnh hưởng thời gian.
- `server_react_ms` so đồng hồ DB với đồng hồ trình duyệt, chỉ hợp lệ khi cùng máy.
- DevTools mở làm chậm trang, nên phải mở như nhau ở cả ba.
- `request_count` của Reload có thể **cao hơn thực tế**. Khi một file CSS/JS vừa được xác thực lại (304), ở các lần tải sau Chrome lấy nó từ bộ nhớ nhưng Resource Timing vẫn ghi `transferSize = 300`, `deliveryType = 'cache'` như một 304 thật, nên lõi không phân biệt được. Đã đối chiếu với DevTools và access log của Apache: không có request nào. `resource_bytes` không bị ảnh hưởng. Không sửa bằng quy tắc suy đoán hay hệ số hiệu chỉnh, vì hai trường hợp có số liệu Resource Timing giống nhau; số chính thức là `har_request_count`.
- `max-age=86400` loại 304 của file tĩnh nên trường hợp trên không xảy ra khi cache ấm (đã thử Reload B2 và B3 đủ 120 giây: `request_count` khớp DevTools). Đổi lại, kết quả Reload chỉ đúng với trang web có đặt cache cho file tĩnh; không có cache, Reload tốn thêm request và dung lượng. Phần tải trang lần đầu (cold) cho thấy chi phí này.
