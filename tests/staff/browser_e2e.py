"""Test giao diện Staff trên Chrome/Edge headless qua DevTools Protocol.

Chạy qua run.php:  php tests/staff/run.php --browser
Chạy riêng:        python tests/staff/browser_e2e.py <BASE_URL>   (server phải trỏ vào DB test có demo-today.sql)
Yêu cầu: Python 3, gói websocket-client, Chrome hoặc Edge (đặt CHROME_PATH nếu không tự tìm thấy).

Ba phiên đăng nhập tách biệt cookie:
  A = staff_demo (HCM01) xem Dashboard, B = staff_hcm02 (HCM02) xem Dashboard,
  C = staff_demo phiên thứ hai: check-in và tạo đơn qua giao diện thật.
"""
import json, os, socket, subprocess, sys, time, tempfile, shutil, urllib.request
from datetime import datetime, timedelta, timezone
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
            if m == 'Fetch.requestPaused':
                # Trả 204 cho lần chuyển trang: trình duyệt ở lại trang cũ, để kiểm tra nội dung còn lại trên đó.
                seq[0] += 1
                ws.send(json.dumps({'id': seq[0], 'sessionId': data['sessionId'], 'method': 'Fetch.fulfillRequest',
                                    'params': {'requestId': data['params']['requestId'], 'responseCode': 204}}))
            elif m == 'Runtime.exceptionThrown':
                errors.append(data['params']['exceptionDetails'].get('exception', {}).get('description', 'exception'))
            elif m == 'Runtime.consoleAPICalled' and data['params']['type'] == 'error':
                errors.append(' '.join(str(a.get('value', a.get('description'))) for a in data['params']['args']))

    def new_context():
        return send('Target.createBrowserContext')['browserContextId']   # cookie riêng

    def new_page(ctx=None):   # truyền cùng ctx để mở hai tab chung một phiên đăng nhập
        ctx = ctx or new_context()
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

    for page in [A, B, C]: goto(page, '/staff/login.php')   # dừng các luồng poll của phần trên

    # ---- Thông báo khi nhiều nhân viên thao tác đồng thời ----------------------------------
    # So ID thông báo của từng trang với ID sự kiện do server trả: không thiếu, không thừa, không lặp.
    def open_tables(sid, admin_branch=None):
        goto(sid, '/staff/tables.php')
        if admin_branch:
            wait(sid, f"!!document.querySelector('[name=branch_id] option[value=\"{admin_branch}\"]')")
            ev(sid, f"""(() => {{ const s = document.querySelector('[name=branch_id]'); s.value = '{admin_branch}';
                                 s.dispatchEvent(new Event('change')); return true; }})()""")
        wait(sid, f"{live} && document.querySelectorAll('[data-table-id]').length === 29")
        ev(sid, "sessionStorage.clear(); window.confirm = () => true; true")

    def cursor(sid, branch):
        return ev(sid, f"TableFlowAPI.get('staff/table-events.php', {{branch_id: {branch}, bootstrap: 1}}).then(d => d.next_since_id)")

    def server_ids(sid, branch, since):
        return ev(sid, f"TableFlowAPI.get('staff/table-events.php', {{branch_id: {branch}, since_id: {since}}}, {{timeout: 30000}}).then(d => d.events.map(e => e.id))")

    def shown_ids(sid, since=0):
        return ev(sid, f"""Object.keys(sessionStorage).filter(k => k.startsWith('tableflow.staff.notifications.'))
            .flatMap(k => JSON.parse(sessionStorage[k]).items.map(i => i.id)).filter(id => id > {since}).reverse()""")

    def settled(sid, branch, since, seconds=30):
        expected = server_ids(sid, branch, since)
        end = time.time() + seconds
        while time.time() < end and shown_ids(sid, since) != expected: time.sleep(0.3)
        time.sleep(1.5)   # chờ thêm để bắt thông báo lặp tới muộn
        return expected, shown_ids(sid, since)

    # Bấm trên giao diện thật: chọn bàn, đổi trạng thái, chờ trang hiện trạng thái mới. Chạy trong trang để hai bên song song.
    toggle = """(async (number, times, filter) => { window.done = false; window.failed = '';
        const pause = ms => new Promise(r => setTimeout(r, ms));
        const until = async (what, test) => { for (let i = 0; i < 600; i++) { const v = test(); if (v) return v; await pause(50); } throw new Error(what); };
        try { for (let i = 0; i < times; i++) {
            const pin = await until('pin', () => [...document.querySelectorAll('[data-table-id]')].find(p => p.textContent.startsWith(number)));
            pin.click();
            const button = await until('button', () => document.querySelector('[data-staff-table-details] [data-action-id]:not(:disabled)'));
            const target = button.dataset.actionStatus;
            button.click();
            // Đổi bộ lọc ngay trong lúc PATCH đang chạy: trước đây thao tác này khởi động lại luồng và mất sự kiện.
            if (filter) document.querySelector('[name=start_at]').dispatchEvent(new Event('change'));
            await until('status', () => document.querySelector('[data-staff-table-details] .tf-status--' + target)
                && document.querySelector('[data-staff-success]').textContent);
        } } catch (e) { window.failed = e.message; } window.done = true; })(%s, %d, %s); true"""

    D = new_page()
    login(A, 'staff_demo', 'StaffDemo@123'); login(B, 'staff_hcm02', 'StaffDemo@123'); login(D, 'admin_demo', 'AdminDemo@123')
    open_tables(A); open_tables(D, 1); open_tables(B)

    start = cursor(A, 1)
    ev(A, toggle % (json.dumps('OUT-02'), 1, 'false'))
    wait(A, 'window.done'); expected, shown = settled(A, 1, start)
    check('Thông báo của chính mình: 1 thao tác → đúng 1 sự kiện → đúng 1 thông báo',
          len(expected) == 1 and shown == expected, (ev(A, 'window.failed'), expected, shown))
    settled(D, 1, start)

    start = cursor(A, 1)
    ev(A, toggle % (json.dumps('OUT-02'), 7, 'true')); ev(D, toggle % (json.dumps('IN-02'), 7, 'true')); ev(B, toggle % (json.dumps('OUT-02'), 6, 'true'))
    ok = all([wait(p, 'window.done', 150) for p in [A, D, B]])
    failed = [ev(p, 'window.failed') for p in [A, D, B]]
    check('Ba nhân viên thao tác đồng thời: mọi thao tác hoàn tất', ok and failed == ['', '', ''], failed)
    for name, page, count in [('staff HCM01', A, 14), ('admin ở HCM01', D, 14)]:
        expected, shown = settled(page, 1, start)
        check(f'Cùng chi nhánh, {name}: nhận đủ {count} sự kiện, không lặp', len(expected) == count and shown == expected, (expected, shown))
    expected, shown = settled(B, 2, start)
    check('Khác chi nhánh: HCM02 chỉ nhận 6 sự kiện của mình', len(expected) == 6 and shown == expected, (expected, shown))
    expected, shown = settled(A, 1, start)
    check('Khác chi nhánh: HCM01 không nhận sự kiện của HCM02', not set(shown) & set(server_ids(B, 2, start)), shown)

    # ---- Kết nối lại -----------------------------------------------------------------------
    start = cursor(A, 1)
    ev(A, """(() => { const real = window.fetch; let failures = 2;
        window.fetch = (url, options) => String(url).includes('staff/tables.php') && failures-- > 0
            ? Promise.resolve(new Response('{"success":false,"message":"x"}', {status: 500})) : real(url, options);
        return true; })()""")
    ev(D, toggle % (json.dumps('IN-02'), 1, 'false')); wait(D, 'window.done')
    expected, shown = settled(A, 1, start)
    check('Tải snapshot lỗi 500 hai lần, lô sự kiện được gửi lại: đúng 1 thông báo', len(expected) == 1 and shown == expected, (expected, shown))

    start = cursor(A, 1)
    send('Network.enable', session=A)
    offline = {'latency': 0, 'downloadThroughput': -1, 'uploadThroughput': -1}
    send('Network.emulateNetworkConditions', {'offline': True, **offline}, A)
    ev(D, toggle % (json.dumps('IN-02'), 3, 'false')); wait(D, 'window.done')
    time.sleep(40)   # lâu hơn 5 lần thử lại (khoảng 31 giây) mà trước đây luồng sẽ dừng hẳn
    send('Network.emulateNetworkConditions', {'offline': False, **offline}, A)
    wait(A, live, 40); expected, shown = settled(A, 1, start, 40)
    check('Mất mạng 40 giây rồi có lại: nhận đủ 3 sự kiện, không lặp', len(expected) == 3 and shown == expected, (expected, shown))

    start = cursor(A, 1)
    ev(A, """(() => { const real = window.fetch; let first = true;
        window.fetch = (url, options) => String(url).includes('logout.php') && first
            ? (first = false, new Promise((_, reject) => setTimeout(() => reject(new TypeError('offline')), 3000))) : real(url, options);
        document.querySelector('[data-staff-logout]').click(); return true; })()""")
    ev(D, toggle % (json.dumps('IN-02'), 1, 'false')); wait(D, 'window.done')
    reported = wait(A, "!document.querySelector('[data-staff-error]').hidden", 10)
    expected, shown = settled(A, 1, start)
    check('Đăng xuất lỗi mạng: vẫn ở lại trang và không mất sự kiện',
          reported and len(expected) == 1 and shown == expected, (reported, expected, shown))
    for page in [A, B, D]: goto(page, '/staff/login.php')

    # ---- Kết thúc phiên ở nhiều tab --------------------------------------------------------
    pii = "/DEMO-|Khach Demo|00000002/.test(document.documentElement.innerHTML)"
    at_login = "location.pathname.endsWith('/staff/login.php') && document.readyState === 'complete'"
    ctx = new_context()
    T1, T2 = new_page(ctx), new_page(ctx)

    def two_tabs(page):
        login(T1, 'staff_demo', 'StaffDemo@123')
        goto(T2, f'/staff/{page}.php')
        return wait(T2, live)

    def logout(sid):
        ev(sid, "document.querySelector('[data-staff-logout]').click(); true")
        return wait(sid, at_login)

    for page in ['dashboard', 'tables', 'reservations', 'menu', 'orders']:
        ready = two_tabs(page)
        logout(T1)
        check(f'Đăng xuất ở tab 1 → tab 2 ({page}) về login, không còn dữ liệu',
              ready and wait(T2, at_login, 4) and not ev(T2, pii) and ev(T2, 'sessionStorage.length') == 0, ev(T2, 'location.pathname'))
    check('Sau đăng xuất, cookie của tab 2 gọi API nhận 401',
          ev(T2, "fetch('../api/staff/reservations.php').then(r => r.status)") == 401)

    # Dữ liệu khách đang hiện mà việc chuyển trang không thực hiện được: trang vẫn phải tự xóa.
    hold = {'patterns': [{'urlPattern': '*login.php*', 'resourceType': 'Document'}]}
    ready = two_tabs('reservations') and wait(T2, pii)
    send('Fetch.enable', hold, T2)
    logout(T1); time.sleep(2)
    check('Không chuyển được trang sau đăng xuất: dữ liệu khách đang hiện vẫn bị xóa',
          ready and ev(T2, "location.pathname.endsWith('/reservations.php')") and not ev(T2, pii), ev(T2, 'location.pathname'))
    send('Fetch.disable', session=T2)

    # Request reservations đang chờ và chỉ trả về SAU khi đăng xuất. Giữ tab 2 ở lại trang bằng 204.
    # fetch thay thế cố ý bỏ qua AbortSignal: kiểm tra trang tự chặn chứ không dựa vào việc hủy request.
    ready = two_tabs('reservations') and wait(T2, pii)
    ev(T2, """(() => { const real = window.fetch; window.late = 0;
        window.fetch = async (url, options) => { if (!String(url).includes('reservations.php')) return real(url, options);
            const text = await (await real(url)).text(); await new Promise(r => setTimeout(r, 5000)); window.late++;
            return new Response(text, {status: 200}); };
        document.querySelector('[name=status]').dispatchEvent(new Event('change')); return true; })()""")
    time.sleep(1.5)   # response thật đã về tới trình duyệt trước khi đăng xuất
    send('Fetch.enable', hold, T2)
    logout(T1)
    wait(T2, 'window.late > 0', 15); time.sleep(1)
    check('Request về muộn sau đăng xuất: không hiện lại dữ liệu khách', ready and ev(T2, 'window.late') > 0 and not ev(T2, pii),
          (ready, ev(T2, 'window.late')))
    check('  trang chỉ còn liên kết đăng nhập lại', ev(T2, "document.querySelector('main').textContent").startswith('Phiên làm việc đã kết thúc'))
    check('  thông báo đã lưu của tab 2 cũng bị xóa', ev(T2, 'sessionStorage.length') == 0)
    send('Fetch.disable', session=T2)

    # Không có BroadcastChannel: phải tự phát hiện khi request chờ trả 401.
    script = send('Page.addScriptToEvaluateOnNewDocument', {'source': 'delete window.BroadcastChannel'}, T2)['identifier']
    ready = two_tabs('reservations') and wait(T2, pii)
    logout(T1)
    check('Không có tín hiệu giữa các tab: 401 của Long Polling tự kết thúc phiên', ready and wait(T2, at_login, 30) and not ev(T2, pii), ev(T2, 'location.pathname'))
    send('Page.removeScriptToEvaluateOnNewDocument', {'identifier': script}, T2)

    two_tabs('reservations'); wait(T2, pii)
    goto(T2, '/staff/menu.php'); logout(T1); wait(T2, at_login, 30)
    ev(T2, 'history.back(); true'); time.sleep(2)
    check('Nút Back sau đăng xuất không hiện lại dữ liệu khách', wait(T2, at_login, 10) and not ev(T2, pii), ev(T2, 'location.pathname'))

    ready = two_tabs('reservations') and wait(T2, pii)
    login(T1, 'staff_hcm02', 'StaffDemo@123')
    switched = wait(T2, f"{live} && document.querySelector('[name=branch_id]').value === '2'", 30)
    check('Tab 1 đăng nhập tài khoản HCM02 → tab 2 tải lại theo HCM02, không còn dữ liệu HCM01',
          ready and switched and 'DEMO-T' not in ev(T2, 'document.documentElement.innerHTML'), ev(T2, 'location.pathname'))

    # ---- A4: ngày mặc định, head, focus, import lại DB, tương phản -------------------------
    clear_date = "(() => { const d = document.querySelector('[name=date]'); d.value = ''; d.dispatchEvent(new Event('change')); return true; })()"
    today = (datetime.now(timezone.utc) + timedelta(hours=7)).strftime('%Y-%m-%d')
    login(A, 'staff_demo', 'StaffDemo@123')
    check('Dashboard: ngày mặc định là hôm nay (giờ Việt Nam)', ev(A, "document.querySelector('[name=date]').value") == today)
    check('Dashboard: head từ staff_page_head(), đủ script, không lặp',
          ev(A, "document.title") == 'Tổng quan Staff | TableFlow' and ev(A, "document.querySelectorAll('meta[name=staff-csrf]').length") == 1
          and ev(A, "[...document.scripts].map(s => s.src.split('/').pop()).join()") == 'api.js,long-polling.js,staff-notifications.js,staff.js')
    wait(A, live); ev(A, clear_date)   # xóa số liệu cũ ngay, nên số hiện sau đó là của lần tải mới
    check('Dashboard: xóa ngày được, vẫn có số liệu',
          wait(A, f"{live} && document.querySelector('[data-count=\"table_counts.available\"]').textContent !== '—'", 15)
          and ev(A, "document.querySelector('[name=date]').value") == '')
    goto(A, '/staff/reservations.php'); wait(A, f"{live} && {pii}")
    starts = "TableFlowAPI.get('staff/reservations.php').then(r => r.length)"
    day = ev(A, "document.querySelectorAll('.staff-reservation').length")
    check('Lượt đặt: ngày mặc định là hôm nay', ev(A, "document.querySelector('[name=date]').value") == today)
    ev(A, clear_date); total = ev(A, starts)
    check('Lượt đặt: xóa ngày hiện mọi ngày', wait(A, f"document.querySelectorAll('.staff-reservation').length === {total}", 10) and total > day, (day, total))

    # Focus: admin ở phiên khác đổi bàn làm trang của A render lại
    login(D, 'admin_demo', 'AdminDemo@123')
    api_patch = "TableFlowAPI.patch('staff/%s.php', %s, {query: {branch_id: 1, id: %d}}).then(r => true)"
    open_tables(A)
    tid = ev(A, "Number([...document.querySelectorAll('[data-table-id]')].find(p => p.textContent.startsWith('QT-04')).dataset.tableId)")
    other = ev(A, "Number([...document.querySelectorAll('[data-table-id]')].find(p => p.textContent.startsWith('QT-03')).dataset.tableId)")
    pick = "document.querySelector('[data-table-id=\"%d\"]').click(); true"
    def other_changes(status):
        ev(D, api_patch % ('tables', json.dumps({'physical_status': status}), other))
        wait(A, f"document.querySelector('[data-table-id=\"{other}\"]').className.includes('--{status}')", 10); time.sleep(0.3)
    ev(A, pick % tid); ev(A, "document.querySelector('[data-action-id]').focus(); true"); other_changes('out_of_service')
    check('Focus: nút thao tác bàn giữ focus khi người khác đổi bàn khác', ev(A, "document.activeElement.dataset.actionId") == str(tid), ev(A, 'document.activeElement.outerHTML.slice(0,80)'))
    ev(A, pick % tid); other_changes('available')
    check('Focus: tiêu đề chi tiết bàn giữ focus', ev(A, "document.activeElement.tagName") == 'H2', ev(A, 'document.activeElement.tagName'))
    ev(A, f"document.querySelector('[data-table-id=\"{tid}\"]').focus(); true"); other_changes('out_of_service')
    check('Focus: bàn trên sơ đồ giữ focus', ev(A, "document.activeElement.dataset.tableId") == str(tid))
    ev(A, pick % tid); ev(A, "document.querySelector('[data-action-id]').focus(); document.activeElement.click(); true")
    moved = wait(A, "document.activeElement.dataset.actionStatus === 'available'", 10)
    check('Focus: sau thao tác của mình chuyển sang nút mới của cùng bàn', moved and ev(A, "document.activeElement.dataset.actionId") == str(tid), ev(A, 'document.activeElement.outerHTML.slice(0,80)'))
    ev(A, "document.querySelector('[name=start_at]').focus(); true"); other_changes('available')
    check('Focus: không giành focus khi người dùng đang ở bộ lọc', ev(A, "document.activeElement.name") == 'start_at')
    ev(A, pick % tid); ev(A, "document.querySelector('[data-action-id]').click(); true")   # trả bàn về available
    wait(A, "document.querySelector('[data-staff-table-details] .tf-status--available')", 10)

    goto(A, '/staff/reservations.php'); wait(A, f"{live} && {pii}")
    first = ev(A, "(() => { const b = document.querySelector('[data-action-status=checked_in]'); b.focus(); return b.dataset.actionId; })()")
    victim = ev(A, f"[...document.querySelectorAll('[data-action-status=checked_in]')].map(b => b.dataset.actionId).find(id => id !== '{first}')")
    ev(D, api_patch % ('reservations', json.dumps({'status': 'cancelled'}), int(victim)))
    wait(A, f"!document.querySelector('[data-action-id=\"{victim}\"]')", 10); time.sleep(0.3)
    check('Focus: nút của lượt đặt giữ focus khi lượt khác bị hủy',
          ev(A, "document.activeElement.dataset.actionId") == first and ev(A, "document.activeElement.dataset.actionStatus") == 'checked_in')
    ev(D, api_patch % ('reservations', json.dumps({'status': 'cancelled'}), int(first)))
    wait(A, f"!document.querySelector('[data-action-id=\"{first}\"]')", 10); time.sleep(0.3)
    check('Focus: lượt không còn nút thì focus về danh sách', ev(A, "document.activeElement.hasAttribute('data-staff-content')"))

    # Import lại DB: ID event về nhỏ hơn ID đã lưu. Ghi sessionStorage giống trạng thái trước khi import.
    key = 'tableflow.staff.notifications.1.1'
    stale = json.dumps({'items': [{'id': 900000, 'type': 'order.created', 'createdAt': '2026-01-01T00:00:00Z'}], 'unread': 1, 'readThrough': 0})
    open_tables(A); goto(A, '/staff/login.php')
    ev(A, f"sessionStorage.setItem({json.dumps(key)}, {json.dumps(stale)}); true")
    goto(A, '/staff/tables.php'); wait(A, live)
    start = cursor(A, 1); cleared = ev(A, badge) == 0 and ev(A, items) == 0
    other_changes('out_of_service'); other_changes('available')
    expected, shown = settled(A, 1, start)
    check('Import lại DB: bỏ thông báo cũ, nhận đủ event mới không lặp', cleared and len(expected) == 2 and shown == expected, (cleared, expected, shown))
    goto(A, '/staff/tables.php'); wait(A, live); time.sleep(0.5)
    check('Bootstrap bình thường không xóa thông báo đã có', ev(A, items) == 2, ev(A, items))

    # Tương phản WCAG AA của mọi chữ đang hiện, kể cả bảng thông báo; bỏ điều khiển bị tắt theo chuẩn.
    contrast = r"""(() => { const rgb = c => c.match(/[\d.]+/g).map(Number);
        const lum = c => { const v = c.slice(0, 3).map(x => (x /= 255) <= .03928 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4); return .2126 * v[0] + .7152 * v[1] + .0722 * v[2]; };
        const bad = new Set(); document.querySelectorAll('details').forEach(d => d.open = true);
        for (const el of document.body.querySelectorAll('*')) {
            if (![...el.childNodes].some(n => n.nodeType === 3 && n.data.trim()) || !el.getClientRects().length || el.closest(':disabled, option, .tf-sr-only')) continue;
            const s = getComputedStyle(el), layers = []; let bgs = [[255, 255, 255]];
            for (let p = el; p; p = p.parentElement) { const b = getComputedStyle(p), c = rgb(b.backgroundColor);
                // Nền gradient: xét mọi điểm màu và giữ tỷ lệ thấp nhất, chứ không chỉ backgroundColor.
                layers.unshift((b.backgroundImage.match(/rgba?\([^)]*\)/g) || []).map(rgb)); layers.unshift([c]);
                if (c.length < 4 || c[3] === 1) { layers.shift(); bgs = [c]; break; } }
            for (const stops of layers) for (const c of stops) { const a = c[3] ?? 1; if (a) bgs = [...new Map([...bgs, ...bgs.map(b => b.slice(0, 3).map((v, i) => Math.round(c[i] * a + v * (1 - a))))].map(b => [b.join(), b])).values()]; }
            const ratio = Math.min(...bgs.map(bg => { const [a, b] = [lum(rgb(s.color)), lum(bg)].sort((x, y) => y - x); return (a + .05) / (b + .05); }));
            const size = parseFloat(s.fontSize), large = size >= 24 || (size >= 18.66 && s.fontWeight >= 700);
            if (ratio < (large ? 3 : 4.5)) bad.add(`${el.tagName}.${el.className} ${ratio.toFixed(2)}`); }
        return [...bad].join('; '); })()"""
    for page in ['dashboard', 'tables', 'reservations', 'menu', 'orders']:
        goto(A, f'/staff/{page}.php'); wait(A, live)
        bad = ev(A, contrast)
        check(f'Tương phản chữ ≥ 4,5:1: {page}.php', bad == '', bad)
    goto(T1, '/staff/login.php'); bad = ev(T1, contrast)
    check('Tương phản chữ ≥ 4,5:1: login.php', bad == '', bad)

    # ---- Giao diện: khung chung, Dashboard, sơ đồ bàn --------------------------------------
    def size(sid, width, height=900):
        send('Emulation.setDeviceMetricsOverride', {'width': width, 'height': height, 'deviceScaleFactor': 1, 'mobile': width <= 600}, sid)

    for page in ['dashboard', 'tables', 'reservations', 'menu', 'orders']:
        goto(A, f'/staff/{page}.php'); wait(A, live); time.sleep(0.3)
        bad = []
        for width in [1440, 1280, 1279, 1100, 1099, 901, 768, 601, 600, 390, 320]:
            size(A, width)
            if ev(A, 'document.documentElement.scrollWidth') > width: bad.append(width)
        check(f'Không tràn ngang từ 320 đến 1440px: {page}.php', bad == [], bad)
    goto(A, '/staff/dashboard.php'); wait(A, live)
    check('Menu nằm trong <main> để bị xóa khi hết phiên', ev(A, "!!document.querySelector('main .staff-nav') && !document.querySelector('body > .staff-nav')"))
    nav_box = "(() => { const r = document.querySelector('.staff-nav').getBoundingClientRect(); return [r.left, r.top, r.right, r.bottom].map(Math.round); })()"
    size(A, 1440); box = ev(A, nav_box)
    check('1440px: menu là cột bên trái, không đè nội dung', box[0] < 60 and box[3] - box[1] > 600
          and ev(A, "document.querySelector('.staff-dashboard__header').getBoundingClientRect().left") >= box[2], box)
    check('1440px: menu cao không kéo giãn khoảng cách nội dung', ev(A, """(() => { const h = document.querySelector('.staff-dashboard__header').getBoundingClientRect(),
        f = document.querySelector('.staff-dashboard__filters').getBoundingClientRect(); return f.top - h.bottom; })()""") < 40)
    for width, low, high in [(1100, 90, 120), (1279, 90, 120), (1280, 200, 240)]:
        size(A, width); box = ev(A, nav_box)
        check(f'{width}px: menu {"thu gọn" if high < 200 else "mở rộng"} và nhãn không bị cắt', low <= box[2] - box[0] <= high
              and ev(A, "[...document.querySelectorAll('.staff-nav a')].every(a => a.scrollWidth <= a.clientWidth)"), box)
    size(A, 390); box = ev(A, nav_box)
    check('390px: dock nổi, cách mép màn hình', box[0] == 12 and box[2] == 378 and box[3] == 888, box)
    check('390px: khoảng chừa --staff-dock đủ cho dock và mục nhô lên', ev(A, """(() => { const probe = document.body.appendChild(document.createElement('i'));
        probe.style.cssText = 'display:block;height:var(--staff-dock)'; const space = probe.getBoundingClientRect().height; probe.remove();
        return Math.min(...[...document.querySelectorAll('.staff-nav, .staff-nav a')].map(e => e.getBoundingClientRect().top)) >= innerHeight - space; })()"""))
    check('390px: cuộn hết trang thì menu không che nội dung cuối', ev(A, """(() => { scrollTo(0, 1e6);
        return document.querySelector('[data-staff-metrics]').getBoundingClientRect().bottom <= document.querySelector('.staff-nav').getBoundingClientRect().top; })()"""))
    size(A, 320)
    check('320px: vùng bấm trên dock ít nhất 48 × 48px', ev(A, "Math.min(...[...document.querySelectorAll('.staff-nav a')].flatMap(a => { const r = a.getBoundingClientRect(); return [r.width, r.height]; }))") >= 48)
    size(A, 1440); goto(A, '/staff/dashboard.php'); wait(A, live)
    geometry = "JSON.stringify([...document.querySelectorAll('main > *, [data-staff-metrics] > *, .staff-task, .staff-nav a')].map(e => [e.offsetLeft, e.offsetTop, e.offsetWidth, e.offsetHeight]))"
    moved = []
    for selector in ['.staff-task', '.staff-shortcut', '.staff-nav a[href="tables.php"]', '[data-staff-logout]']:
        x, y = ev(A, f"(() => {{ const e = document.querySelector({json.dumps(selector)}); e.scrollIntoView({{ block: 'center' }}); const r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; }})()")
        before = ev(A, geometry)   # đo sau khi cuộn, vì menu sticky đổi vị trí theo trang
        send('Input.dispatchMouseEvent', {'type': 'mouseMoved', 'x': x, 'y': y}, A); time.sleep(0.3)
        if not ev(A, f"document.querySelector({json.dumps(selector)}).matches(':hover')") or ev(A, geometry) != before: moved.append(selector)
    send('Input.dispatchMouseEvent', {'type': 'mouseMoved', 'x': 1, 'y': 1}, A)
    check('Rê chuột làm nổi khối nhưng không đổi bố cục', moved == [], moved)
    check('Ô lối tắt trên Tổng quan không mang số liệu', ev(A, "[...document.querySelectorAll('.staff-shortcut')].every(a => !/\\d/.test(a.textContent) && !a.querySelector('[data-count]'))"))
    # pagereveal.viewTransition chỉ có khi trình duyệt thật sự chuyển cảnh giữa hai trang.
    send('Page.addScriptToEvaluateOnNewDocument', {'source': "addEventListener('pagereveal', e => { window.moved = !!e.viewTransition; });"}, A)
    # Máy chạy test có thể đã tắt hiệu ứng trong hệ điều hành, nên đặt rõ cả hai chế độ.
    send('Emulation.setEmulatedMedia', {'features': [{'name': 'prefers-reduced-motion', 'value': 'no-preference'}]}, A)
    goto(A, '/staff/dashboard.php'); wait(A, live); ev(A, "document.querySelector('.staff-nav a[href=\"menu.php\"]').click(); true")
    wait(A, "location.pathname.endsWith('menu.php') && window.moved !== undefined")
    check('Đổi trang: vạch menu trượt bằng View Transition', ev(A, 'window.moved') is True)
    send('Emulation.setEmulatedMedia', {'features': [{'name': 'prefers-reduced-motion', 'value': 'reduce'}]}, A)
    wait(A, live); ev(A, "document.querySelector('.staff-nav a[href=\"dashboard.php\"]').click(); true")
    wait(A, "location.pathname.endsWith('dashboard.php') && window.moved !== undefined")
    check('Đổi trang: prefers-reduced-motion thì không chuyển cảnh', ev(A, 'window.moved') is False)
    send('Emulation.setEmulatedMedia', {'features': [{'name': 'prefers-reduced-motion', 'value': 'no-preference'}]}, A)
    wait(A, live); ev(A, "document.querySelector('[data-staff-logout]').click(); true")
    wait(A, "location.pathname.endsWith('login.php') && window.moved !== undefined")
    check('Đăng xuất: trang đăng nhập không chuyển cảnh từ trang cũ', ev(A, 'window.moved') is False)
    send('Emulation.setEmulatedMedia', {'features': []}, A)
    login(A, 'staff_demo', 'StaffDemo@123')

    size(A, 1440); goto(A, '/staff/dashboard.php'); wait(A, live)
    data = ev(A, "TableFlowAPI.get('staff/dashboard.php')")
    total = sum(data['table_counts'].values())
    gauge = ev(A, "['occupied', 'cleaning', 'out_of_service'].map(k => Number(document.querySelector('[data-gauge]').style.getPropertyValue('--' + k)))")
    check('Dashboard: vòng công suất đúng tỷ lệ', all(abs(v - data['table_counts'][k] * 100 / total) < 0.01
          for v, k in zip(gauge, ['occupied', 'cleaning', 'out_of_service'])), gauge)
    shares = ev(A, "Object.fromEntries([...document.querySelectorAll('[data-share]')].map(e => [e.dataset.share.split('.')[1], Number(e.style.getPropertyValue('--count'))]))")
    check('Dashboard: thanh lượt đặt đúng số liệu', shares == data['reservation_counts'], shares)
    tasks = ev(A, "Object.fromEntries([...document.querySelectorAll('[data-task]')].map(e => [e.dataset.task, [e.textContent.trim().split(/\\s/)[0], e.hasAttribute('data-active')]]))")
    expected = {'reservation_counts.pending': data['reservation_counts']['pending'], 'table_counts.cleaning': data['table_counts']['cleaning'], 'open_order_count': data['open_order_count']}
    check('Dashboard: việc cần xử lý đúng số và chỉ nổi bật khi lớn hơn 0', tasks == {k: [str(v), v > 0] for k, v in expected.items()}, tasks)

    open_tables(A)
    for width in [1440, 1100, 768, 390, 320]:
        size(A, width); time.sleep(0.2)
        overlap = ev(A, """(() => { const bad = []; for (const floor of document.querySelectorAll('.staff-floor-map__surface')) {
            const f = floor.getBoundingClientRect(), rs = [...floor.children].map(p => [p.textContent, p.getBoundingClientRect()]);
            for (const [n, r] of rs) if (r.left < f.left || r.right > f.right || r.top < f.top || r.bottom > f.bottom) bad.push('ra ngoai ' + n);
            rs.forEach(([n, a], i) => rs.slice(i + 1).forEach(([m, b]) => { if (a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom) bad.push(n + ' x ' + m); })); }
            for (const p of document.querySelectorAll('[data-table-id]')) { const range = document.createRange(); range.selectNodeContents(p);
                const t = range.getBoundingClientRect(), b = p.getBoundingClientRect(); if (t.left < b.left || t.right > b.right || t.top < b.top || t.bottom > b.bottom) bad.push('tran chu ' + p.textContent); }
            return bad; })()""")
        check(f'Sơ đồ {width}px: bàn không chồng nhau, không ra ngoài khu vực, không tràn chữ', overlap == [], overlap[:4])
    size(A, 1440)
    check('Sơ đồ: khu vực theo thứ tự và đúng loại', ev(A, "[...document.querySelectorAll('.staff-floor-map')].map(s => s.dataset.areaType).join()") == 'outdoor,indoor,vip,quiet')
    stops = "document.querySelectorAll('[data-table-id][tabindex=\"0\"]').length"
    check('Bàn phím: mỗi khu vực một điểm dừng Tab', ev(A, stops) == 4 and ev(A, "document.querySelectorAll('[data-table-id]').length") == 29, ev(A, stops))
    active = "document.activeElement.textContent.slice(0, 6)"
    ev(A, "[...document.querySelectorAll('[data-table-id]')].find(p => p.textContent.startsWith('OUT-01')).focus(); true")
    def key(name):
        for kind in ['keyDown', 'keyUp']: send('Input.dispatchKeyEvent', {'type': kind, 'key': name, 'code': name, 'windowsVirtualKeyCode': {'ArrowRight': 39, 'ArrowDown': 40, 'ArrowLeft': 37, 'ArrowUp': 38, 'Enter': 13, 'Escape': 27}[name], **({'text': '\r'} if name == 'Enter' and kind == 'keyDown' else {})}, A)
        return ev(A, active)
    path = [key(k) for k in ['ArrowRight', 'ArrowDown', 'ArrowLeft', 'ArrowUp', 'ArrowUp']]
    check('Bàn phím: mũi tên đi đúng hướng và dừng ở mép', path == ['OUT-02', 'OUT-05', 'OUT-04', 'OUT-01', 'OUT-01'], path)
    check('Bàn phím: bàn đang focus là điểm dừng Tab của khu vực', ev(A, "document.activeElement.tabIndex") == 0 and ev(A, stops) == 4)
    key('Enter')
    check('Bàn phím: Enter mở chi tiết và đưa focus tới tiêu đề', ev(A, "document.activeElement.tagName + document.activeElement.textContent") == 'H2OUT-01')
    check('Bàn phím: Esc quay về đúng bàn', key('Escape') == 'OUT-01' and ev(A, "document.activeElement.hasAttribute('data-table-id')"))

    press = "document.querySelector('[data-status-filter=%s]').click(); true"
    muted = "[...document.querySelectorAll('[data-table-id]')].every(p => p.hasAttribute('data-muted') === (p.dataset.status !== 'cleaning'))"
    counts = "Object.fromEntries([...document.querySelectorAll('[data-status-filter]')].map(b => [b.dataset.statusFilter, Number(b.querySelector('[data-status-count]').textContent)]))"
    check('Bộ đếm trạng thái cộng lại đủ 29 bàn', sum(ev(A, counts).values()) == 29, ev(A, counts))
    ev(A, press % 'cleaning')
    check('Lọc trạng thái: làm nổi đúng bàn, không bỏ bàn nào', ev(A, muted) and ev(A, "document.querySelectorAll('[data-table-id]').length") == 29
          and ev(A, "document.querySelector('[data-status-filter=cleaning]').getAttribute('aria-pressed')") == 'true')
    bad = ev(A, contrast)
    check('Lọc trạng thái: bàn bị làm nhạt vẫn đạt tương phản', bad == '', bad)
    other_changes('out_of_service')
    check('Lọc trạng thái giữ nguyên sau khi Long Polling vẽ lại', ev(A, muted))
    check('Chỉ bàn vừa đổi được nhấn', ev(A, "[...document.querySelectorAll('.staff-floor-map__pin--changed')].map(p => p.dataset.tableId).join()") == str(other))
    send('Emulation.setEmulatedMedia', {'features': [{'name': 'prefers-reduced-motion', 'value': 'reduce'}]}, A)
    other_changes('available')
    check('prefers-reduced-motion: không có animation', ev(A, "document.getAnimations().length") == 0)
    send('Emulation.setEmulatedMedia', {'features': []}, A)
    ev(A, press % 'cleaning')
    check('Bấm lại để bỏ lọc', ev(A, "!document.querySelector('[data-muted]') && !document.querySelector('[data-status-filter][aria-pressed=true]')"))
    size(A, 390, 844)
    # Đưa bàn vào màn hình như người dùng cuộn tới, rồi chọn; thử bàn ở khu đầu, giữa và cuối.
    hidden = ev(A, """(async () => { const bad = [];
        for (const number of ['OUT-01', 'IN-05', 'VIP-06', 'QT-06']) { const pin = [...document.querySelectorAll('[data-table-id]')].find(p => p.textContent.startsWith(number));
            pin.scrollIntoView({ block: 'center' }); pin.click(); await new Promise(r => setTimeout(r, 200));
            const d = document.querySelector('[data-staff-table-details]').getBoundingClientRect(), nav = document.querySelector('.staff-nav').getBoundingClientRect();
            if (d.top < 0 || d.bottom > nav.top || d.height < 60) bad.push([number, Math.round(d.top), Math.round(d.bottom), Math.round(nav.top)]); }
        return bad; })()""")
    check('390px: chọn bàn xong thấy chi tiết, không bị menu đáy che', hidden == [], hidden)
    covered = ev(A, """(() => { const bad = []; for (const pin of document.querySelectorAll('[data-table-id]')) { pin.focus();
        const r = pin.getBoundingClientRect(), d = document.querySelector('[data-staff-table-details]').getBoundingClientRect();
        if (r.bottom > d.top && d.bottom > r.top && r.bottom > d.top + 1) bad.push(pin.textContent); } return bad; })()""")
    check('390px: bàn đang focus không bị khung chi tiết che', covered == [], covered[:4])
    send('Emulation.clearDeviceMetricsOverride', {}, A)

    # ---- XSS: dữ liệu chứa HTML phải hiện thành chữ ----------------------------------------
    xss = '<img src=x onerror="window.xss=1">'   # run.php chèn sẵn một lượt đặt có tên và ghi chú như thế này
    for page in [T1, T2]: goto(page, '/staff/login.php')
    login(A, 'staff_demo', 'StaffDemo@123'); goto(A, '/staff/reservations.php'); wait(A, live)
    ev(A, clear_date)   # lượt đặt này vào ngày mai, trang mặc định lọc hôm nay
    shown = wait(A, f"document.querySelector('[data-staff-content]').textContent.includes({json.dumps('Ghi chú: ' + xss)})", 15)
    time.sleep(1)
    check('XSS: tên và ghi chú của khách hiện thành chữ, không chạy mã',
          shown and ev(A, "window.xss === undefined && !document.querySelector('[data-staff-content] img')"))
    login(D, 'admin_demo', 'AdminDemo@123'); goto(D, '/staff/menu.php'); wait(D, live)
    ev(D, f"""(() => {{ const f = document.querySelector('[data-menu-editor]').elements;
        f.name.value = f.description.value = {json.dumps(xss)}; f.category_id.value = f.cuisine_id.value = '1'; f.price.value = '1000';
        document.querySelector('[data-menu-editor]').requestSubmit(); return true; }})()""")
    shown = wait(D, f"[...document.querySelectorAll('[data-staff-content] h2')].some(h => h.textContent === {json.dumps(xss)})", 15)
    time.sleep(1)
    check('XSS: tên và mô tả món hiện thành chữ, không chạy mã',
          shown and ev(D, "window.xss === undefined && !document.querySelector('[data-staff-content] img[src=x]')"))
    goto(A, '/staff/orders.php')
    shown = wait(A, f"[...document.querySelectorAll('[data-order-lines] option')].some(o => o.textContent.includes({json.dumps(xss)}))", 15)
    check('XSS: tên món trong form tạo đơn hiện thành chữ', shown and ev(A, 'window.xss === undefined'))

    check('Không có lỗi JavaScript trên các trang', not errors, errors[:5])
finally:
    try: ws.close()
    except Exception: pass
    chrome.terminate(); chrome.wait(10)
    shutil.rmtree(profile, ignore_errors=True)

print(f'== Kết quả giao diện: {sum(results)} PASS, {len(results) - sum(results)} FAIL')
sys.exit(0 if all(results) else 1)
