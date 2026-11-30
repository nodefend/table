"""Test giao diện Staff trên Chrome/Edge headless qua DevTools Protocol.

Chạy qua run.php:  php tests/staff/run.php --browser
Chạy riêng:        python tests/staff/browser_e2e.py <BASE_URL>   (server phải trỏ vào DB test có demo-today.sql)
Yêu cầu: Python 3, gói websocket-client, Chrome hoặc Edge (đặt CHROME_PATH nếu không tự tìm thấy).

Ba phiên đăng nhập tách biệt cookie:
  A = staff_demo (HCM01) xem Dashboard, B = staff_hcm02 (HCM02) xem Dashboard,
  C = staff_demo phiên thứ hai: check-in và tạo đơn qua giao diện thật.
"""
import json, os, socket, subprocess, sys, time, tempfile, shutil, urllib.request
import websocket


def find_browser():
    candidates = [os.environ.get('CHROME_PATH', '')]
    for root in [os.environ.get('PROGRAMFILES', ''), os.environ.get('PROGRAMFILES(X86)', ''), os.environ.get('LOCALAPPDATA', '')]:
        candidates += [os.path.join(root, 'Google', 'Chrome', 'Application', 'chrome.exe'),
                       os.path.join(root, 'Microsoft', 'Edge', 'Application', 'msedge.exe')]
    candidates += ['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
                   shutil.which('google-chrome') or '', shutil.which('chromium') or '', shutil.which('chromium-browser') or '']
    for path in candidates:
        if path and os.path.isfile(path):
            return path
    sys.exit('Không tìm thấy Chrome/Edge. Đặt biến CHROME_PATH.')


def free_port():
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        return s.getsockname()[1]


if len(sys.argv) != 2:
    sys.exit('Cách dùng: python tests/staff/browser_e2e.py <BASE_URL>')
BASE = sys.argv[1].rstrip('/')
CHROME = find_browser()
PORT = free_port()
results, errors = [], []

def check(name, ok, detail=''):
    results.append(ok)
    print(('  PASS ' if ok else '  FAIL ') + name + (f'  [{detail}]' if detail and not ok else ''))

profile = tempfile.mkdtemp(prefix='tf-chrome-')
chrome = subprocess.Popen([CHROME, '--headless=new', f'--remote-debugging-port={PORT}',
    f'--user-data-dir={profile}', '--no-first-run', '--no-default-browser-check', 'about:blank'],
    stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
try:
    for _ in range(50):
        try:
            ws_url = json.load(urllib.request.urlopen(f'http://127.0.0.1:{PORT}/json/version', timeout=1))['webSocketDebuggerUrl']; break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(ws_url, timeout=60, suppress_origin=True)
    seq = [0]

    def send(method, params=None, session=None):
        seq[0] += 1; mid = seq[0]
        msg = {'id': mid, 'method': method, 'params': params or {}}
        if session: msg['sessionId'] = session
        ws.send(json.dumps(msg))
        while True:
            data = json.loads(ws.recv())
            if data.get('id') == mid:
                if 'error' in data: raise RuntimeError(f"{method}: {data['error']}")
                return data.get('result', {})
            m = data.get('method')
            if m == 'Runtime.exceptionThrown':
                errors.append(data['params']['exceptionDetails'].get('exception', {}).get('description', 'exception'))
            elif m == 'Runtime.consoleAPICalled' and data['params']['type'] == 'error':
                errors.append(' '.join(str(a.get('value', a.get('description'))) for a in data['params']['args']))

    def new_page():
        ctx = send('Target.createBrowserContext')['browserContextId']   # cookie/sessionStorage riêng
        tid = send('Target.createTarget', {'url': 'about:blank', 'browserContextId': ctx})['targetId']
        sid = send('Target.attachToTarget', {'targetId': tid, 'flatten': True})['sessionId']
        send('Runtime.enable', session=sid); send('Page.enable', session=sid)
        return sid

    def ev(sid, expr):
        r = send('Runtime.evaluate', {'expression': expr, 'returnByValue': True, 'awaitPromise': True}, sid)
        if 'exceptionDetails' in r: raise RuntimeError(r['exceptionDetails'].get('text'))
        return r['result'].get('value')

    def wait(sid, expr, timeout=40):
        end = time.time() + timeout
        while time.time() < end:
            try:
                if ev(sid, expr): return True
            except Exception: pass
            time.sleep(0.3)
        return False

    def goto(sid, path):
        send('Page.navigate', {'url': BASE + path}, sid)
        time.sleep(0.3); wait(sid, "document.readyState === 'complete'")

    def login(sid, user, pw):
        goto(sid, '/staff/login.php')
        ev(sid, f"""document.querySelector('#staff-username').value={json.dumps(user)};
                    document.querySelector('#staff-password').value={json.dumps(pw)};
                    document.querySelector('[data-staff-login]').requestSubmit(); true""")
        return wait(sid, "location.pathname.endsWith('/staff/dashboard.php') && document.readyState==='complete'")

    live = "document.querySelector('[data-staff-connection]')?.textContent === 'Đang cập nhật trực tiếp'"
    badge = "(() => { const c = document.querySelector('[data-notification-count]'); return c.hidden ? 0 : Number(c.textContent); })()"
    items = "document.querySelectorAll('[data-notifications-list] li').length"

    A, B, C = new_page(), new_page(), new_page()
    check('A: staff_demo đăng nhập qua form AJAX', login(A, 'staff_demo', 'StaffDemo@123'))
    check('B: staff_hcm02 đăng nhập', login(B, 'staff_hcm02', 'StaffDemo@123'))
    check('C: staff_demo phiên thứ hai đăng nhập', login(C, 'staff_demo', 'StaffDemo@123'))

    # Nav + header
    nav = ev(A, "[...document.querySelectorAll('.staff-nav a')].map(a => a.getAttribute('href'))")
    check('Dashboard có thanh nav 5 trang', nav == ['dashboard.php', 'tables.php', 'reservations.php', 'menu.php', 'orders.php'], nav)
    check('Nav đánh dấu trang hiện tại', ev(A, "document.querySelector('.staff-nav [aria-current=page]')?.getAttribute('href')") == 'dashboard.php')
    check('Header có khu vực thông báo + user id', ev(A, "document.querySelector('[data-staff-notifications]')?.dataset.userId") == '1')
    check('Header hiện tên nhân viên', bool(ev(A, "document.querySelector('.staff-header__actions .tf-muted')?.textContent.trim()")))
    check('A: Long Polling kết nối', wait(A, live))
    check('B: Long Polling kết nối', wait(B, live))
    check('A: badge ban đầu ẩn (0)', ev(A, badge) == 0)
    check('A: danh sách trống hiện "Chưa có thông báo."', ev(A, "document.querySelector('[data-notifications-empty]').textContent") == 'Chưa có thông báo.')
    occupied0 = ev(A, "document.querySelector('[data-count=\"table_counts.occupied\"]').textContent")
    checked0 = ev(A, "document.querySelector('[data-count=\"reservation_counts.checked_in\"]').textContent")

    # C: check-in lượt VIP qua giao diện trang Lượt đặt
    goto(C, '/staff/reservations.php')
    check('C: trang Lượt đặt có nav + thông báo', ev(C, "!!document.querySelector('.staff-nav') && !!document.querySelector('[data-staff-notifications]')"))
    found = wait(C, "[...document.querySelectorAll('.staff-reservation')].some(a => a.querySelector('h2').textContent.endsWith('-VIP'))")
    check('C: thấy lượt DEMO-T…-VIP từ demo-today.sql', found)
    ev(C, """(() => { const a = [...document.querySelectorAll('.staff-reservation')].find(a => a.querySelector('h2').textContent.endsWith('-VIP'));
             a.querySelector('[data-action-status="checked_in"]').click(); return true; })()""")
    check('C: check-in thành công trên giao diện', wait(C, "document.querySelector('[data-staff-success]')?.textContent === 'Đã cập nhật lượt đặt bàn.'"))

    # A nhận 2 event (reservation.updated + table.status_changed) không reload
    check('A: badge tăng lên 2 không reload trang', wait(A, f"{badge} === 2"), ev(A, badge))
    check('A: danh sách có đúng 2 thông báo', ev(A, items) == 2)
    check('A: dashboard số "Đang phục vụ" tăng 1', wait(A, f"document.querySelector('[data-count=\"table_counts.occupied\"]').textContent === '{int(occupied0) + 1}'"))
    check('A: dashboard số "Đã check-in" tăng 1', ev(A, "document.querySelector('[data-count=\"reservation_counts.checked_in\"]').textContent") == str(int(checked0) + 1))
    labels = ev(A, "[...document.querySelectorAll('[data-notifications-list] li span')].map(s => s.textContent)")
    check('A: nội dung thông báo đúng loại, không có PII', sorted(labels) == ['Đã cập nhật lượt đặt bàn', 'Đã đổi trạng thái bàn'], labels)

    # C: tạo đơn VIP qua giao diện trang Đơn gọi món
    goto(C, '/staff/orders.php')
    ok = wait(C, "[...document.querySelector('[data-order-create] select[name=reservation_id]').options].some(o => o.textContent.includes('-VIP'))")
    check('C: lượt VIP đã check-in xuất hiện trong form tạo đơn', ok)
    ev(C, """(() => { const f = document.querySelector('[data-order-create]');
             const s = f.elements.reservation_id; s.value = [...s.options].find(o => o.textContent.includes('-VIP')).value;
             s.dispatchEvent(new Event('change'));
             const line = f.querySelector('.staff-order-line'); line.querySelector('select').value = '1';
             line.querySelector('input').value = '2'; f.requestSubmit(); return true; })()""")
    check('C: tạo đơn thành công', wait(C, "document.querySelector('[data-staff-success]')?.textContent === 'Đã tạo đơn gọi món.'"))
    # Danh sách đơn tải lại bất đồng bộ sau thông báo thành công: chờ card của lượt VIP đang mở.
    vip_card = "[...document.querySelectorAll('.staff-catalog-list article')].find(c => c.querySelector('.tf-status--open') && c.textContent.includes('-VIP'))"
    wait(C, f"!!({vip_card})")
    totals = ev(C, f"(() => {{ const c = {vip_card}; return c ? c.querySelector('.staff-order-totals').textContent : ''; }})()") or ''
    check('C: hóa đơn hiển thị 90.000 / VIP 5% 4.500 / tổng 94.500', all(x in totals for x in ['90.000', '(5%)', '4.500', '94.500']), totals)
    check('A: nhận thêm order.created → badge 3', wait(A, f"{badge} === 3"), ev(A, badge))

    # Phân vùng chi nhánh
    time.sleep(4)
    check('B (HCM02): không nhận thông báo của HCM01', ev(B, badge) == 0 and ev(B, items) == 0)

    # Đánh dấu đã đọc + giữ qua reload + không nhân đôi
    ev(A, "document.querySelector('[data-staff-notifications]').open = true; document.querySelector('[data-notifications-read]').click(); true")
    check('A: đánh dấu đã đọc → badge ẩn', wait(A, f"{badge} === 0"))
    goto(A, '/staff/dashboard.php'); wait(A, live)
    check('A: sau reload vẫn còn 3 thông báo, 0 chưa đọc (sessionStorage)', ev(A, items) == 3 and ev(A, badge) == 0)

    # Trang khác dùng chung header
    for page in ['tables', 'menu', 'orders']:
        goto(A, f'/staff/{page}.php')
        check(f'A: {page}.php có nav + thông báo, giữ lịch sử 3 mục',
              wait(A, "!!document.querySelector('.staff-nav') && document.querySelectorAll('[data-notifications-list] li').length === 3", 15))

    # Responsive: mở bảng thông báo trên điện thoại, trang không tràn ngang và bảng nằm trọn trong màn hình
    for width in [768, 601, 390, 320]:
        send('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 844, 'deviceScaleFactor': 1, 'mobile': True}, A)
        for page in ['dashboard', 'tables', 'reservations', 'menu', 'orders']:
            goto(A, f'/staff/{page}.php')
            wait(A, "document.querySelectorAll('[data-notifications-list] li').length === 3", 15)
            box = ev(A, """(() => { document.querySelector('[data-staff-notifications]').open = true;
                const r = document.querySelector('.staff-notifications__panel').getBoundingClientRect();
                return {scroll: document.documentElement.scrollWidth, left: Math.round(r.left), right: Math.round(r.right)}; })()""")
            check(f'A: {page}.php rộng {width}px, mở thông báo không tràn ngang',
                  box['scroll'] <= width and box['left'] >= 0 and box['right'] <= width, box)
    send('Emulation.clearDeviceMetricsOverride', {}, A)

    # Đăng xuất xóa thông báo đã lưu
    goto(A, '/staff/dashboard.php'); wait(A, live)
    ev(A, "document.querySelector('[data-staff-logout]').click(); true")
    check('A: đăng xuất về login.php', wait(A, "location.pathname.endsWith('/staff/login.php')"))
    keys = ev(A, "Object.keys(sessionStorage).filter(k => k.startsWith('tableflow.staff.notifications.'))")
    check('A: đăng xuất đã xóa thông báo trong sessionStorage', keys == [], keys)

    check('Không có lỗi JavaScript trên các trang', not errors, errors[:5])
finally:
    try: ws.close()
    except Exception: pass
    chrome.terminate(); chrome.wait(10)
    shutil.rmtree(profile, ignore_errors=True)

print(f'== Kết quả giao diện: {sum(results)} PASS, {len(results) - sum(results)} FAIL')
sys.exit(0 if all(results) else 1)
