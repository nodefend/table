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

    # ---- XSS: dữ liệu chứa HTML phải hiện thành chữ ----------------------------------------
    xss = '<img src=x onerror="window.xss=1">'   # run.php chèn sẵn một lượt đặt có tên và ghi chú như thế này
    for page in [T1, T2]: goto(page, '/staff/login.php')
    login(A, 'staff_demo', 'StaffDemo@123'); goto(A, '/staff/reservations.php')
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
