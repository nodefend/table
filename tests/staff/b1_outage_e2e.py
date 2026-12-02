"""Test B1 trên trình duyệt: dừng database thật rồi khởi động lại.

    python tests/staff/b1_outage_e2e.py <BASE_URL>

Cần hai biến môi trường chứa lệnh shell (không có đường dẫn mặc định, vì mỗi máy một khác):
    TF_DB_STOP_CMD    lệnh dừng DATABASE TEST (không phải database đang dùng thật)
    TF_DB_START_CMD   lệnh khởi động lại DATABASE TEST, trả về ngay (chạy nền)
Ví dụ PowerShell với một MariaDB tạm cổng 3399, datadir riêng:
    $env:TF_DB_STOP_CMD  = 'mysqladmin --no-defaults -h127.0.0.1 -P3399 -uroot -p<mật khẩu> shutdown'
    $env:TF_DB_START_CMD = 'start /B mysqld --no-defaults --datadir=<thư mục riêng> --port=3399 --bind-address=127.0.0.1'
Không đặt hai biến này thì test bỏ qua (SKIPPED), exit code 0.

Kiểm tra: Long Polling tự phục hồi sau khi DB sống lại (B1-04), thử lại có kiểm soát khi DB chưa sống lại (B1-12),
POST/PATCH không tự gửi lại và không ghi gì khi mất kết nối (B1-13). Dùng DB test đã nạp schema + seed + demo-today."""
import json, os, subprocess, sys, time, urllib.request, urllib.error
from cdp_harness import Browser, Report, Scenario, LIVE

BASE = sys.argv[1].rstrip('/') if len(sys.argv) == 2 else sys.exit('Cách dùng: python tests/staff/b1_outage_e2e.py <BASE_URL>')
STOP, START = os.environ.get('TF_DB_STOP_CMD'), os.environ.get('TF_DB_START_CMD')
if not STOP or not START:
    print('SKIPPED: đặt TF_DB_STOP_CMD và TF_DB_START_CMD để chạy (xem đầu file).')
    sys.exit(0)


def api_status(path):
    try:
        with urllib.request.urlopen(f'{BASE}/api/{path}', timeout=10) as response:
            return response.status
    except urllib.error.HTTPError as error:
        return error.code
    except Exception:
        return 0


browser = Browser(BASE)
report = Report()
check, info = report.check, report.info
code = 1
try:
    s = Scenario(browser)
    b, D = browser, s.D
    A = b.page()
    b.login(A, 'staff_demo', 'StaffDemo@123')
    b.goto(A, '/staff/dashboard.php'); b.wait(A, LIVE); time.sleep(1)

    def table_status():
        return b.ev(D, f"TableFlowAPI.get('staff/tables.php', {{branch_id: 1}}).then(t => t.find(x => x.id === {s.tid}).physical_status)")

    def reservation_names():
        return b.ev(D, "TableFlowAPI.get('staff/reservations.php', {branch_id: 1}).then(r => r.map(x => x.customer_name))")

    print('--- B1 mất kết nối database thật:', BASE, flush=True)
    status_before, names_before, events_before = table_status(), reservation_names(), s.cursor()
    subprocess.run(STOP, shell=True, check=False, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    t_down = time.time()
    while time.time() - t_down < 20 and api_status('customer/branches.php') != 503:
        b.pump(A); time.sleep(0.5)
    check('B1-00 Sau khi dừng DB, API trả 503', api_status('customer/branches.php') == 503)
    b.pump(A)
    mark = len(b.requests); mark_resp = len(b.responses)   # chỉ đếm từ lúc DB đã tắt: poll đang chờ lúc dừng có thể vẫn kết thúc bằng 200
    while time.time() - t_down < 8:
        b.pump(A); time.sleep(0.5)

    # B1-13: ghi dữ liệu khi DB đang hỏng
    mark_write = len(b.requests)
    patch = b.ev(D, f"TableFlowAPI.patch('staff/tables.php', {{physical_status: 'out_of_service'}}, {{query: {{branch_id: 1, id: {s.tid}}}}}).then(() => ({{ok: true}}), e => ({{status: e.status, code: e.code}}))")
    post = b.ev(D, "TableFlowAPI.post('customer/reservations.php', {branch_id: 1, table_id: %d, customer_name: 'Khach Mat Ket Noi', phone: '0911222333', party_size: 2, start_at: '2030-05-05T18:00:00+07:00'}).then(() => ({ok: true}), e => ({status: e.status, code: e.code}))" % s.tid)
    while time.time() - t_down < 30:
        b.pump(A); time.sleep(0.5)
    writes = [(r['method'], r['url']) for r in b.requests[mark_write:] if r['sid'] == D and r['method'] in ('PATCH', 'POST')]
    check('B1-13a PATCH khi DB hỏng: nhận 503, đúng một request, không tự gửi lại', patch.get('status') == 503 and sum(m == 'PATCH' for m, _ in writes) == 1, (patch, writes))
    check('B1-13b POST đặt bàn khi DB hỏng: nhận 503, đúng một request, không tự gửi lại', post.get('status') == 503 and sum(m == 'POST' for m, _ in writes) == 1, (post, writes))

    # B1-12: thử lại có kiểm soát (đo từ lúc DB đã tắt đến giây thứ 30)
    calls = b.requests_from(A, mark)
    stamps = [r['t'] for r in calls]
    gaps = [round(y - x, 1) for x, y in zip(stamps, stamps[1:])]
    sent = {r['id'] for r in calls}   # chỉ tính request gửi sau khi DB đã tắt
    statuses = [r['status'] for r in b.responses[mark_resp:] if r['id'] in sent]
    check('B1-12a Trong lúc DB hỏng, Staff thử lại có kiểm soát (2 đến 8 request, không vòng lặp nóng)', 2 <= len(calls) <= 8, {'so_request': len(calls), 'khoang_cach_giay': gaps})
    check('B1-12b Khoảng cách giữa các lần thử không dưới 0,9 giây và không giảm dần (backoff)', all(g >= 0.9 for g in gaps[1:]) and gaps[-1] >= gaps[1], gaps)
    check('B1-12c Giao diện báo đang kết nối lại', b.ev(A, "document.querySelector('[data-staff-connection]')?.dataset.state") == 'reconnecting')
    check('B1-12d Mọi phản hồi khi DB tắt là 503 (không có 500)', statuses and all(x == 503 for x in statuses), statuses)

    # B1-04: khởi động lại DB
    subprocess.run(START, shell=True, check=False, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    t_up = time.time()
    while time.time() - t_up < 120 and api_status('customer/branches.php') != 200:
        time.sleep(1)
    info('DB phản hồi lại sau', f'{time.time() - t_up:.1f}s')
    check('B1-04a Sau khi DB hoạt động lại, Long Polling tự phục hồi (connected) không cần tải lại trang', b.wait(A, LIVE, 60), f'{time.time() - t_up:.1f}s')
    check('B1-13c Sau khi DB sống lại: bàn, đặt bàn và event không có thay đổi nào do lệnh ghi lúc mất kết nối',
          table_status() == status_before and reservation_names() == names_before and 'Khach Mat Ket Noi' not in reservation_names(), (status_before, table_status()))
    start = s.cursor()
    check('B1-04b Số event không đổi trong thời gian DB hỏng', start == events_before, (events_before, start))
    s.toggle(1)
    expected = s.all_ids(start); got = s.settle(A, start, expected)
    check('B1-04c Sau phục hồi: sự kiện mới đến đúng một lần', got == expected and len(expected) == 1, (expected, got))
    check('B1-04d Client quản trị đọc/ghi lại bình thường', b.ev(D, "TableFlowAPI.get('staff/tables.php', {branch_id: 1}).then(t => t.length > 0)"))
    code = report.finish('B1 mất kết nối DB thật')
finally:
    browser.close()
sys.exit(code)
