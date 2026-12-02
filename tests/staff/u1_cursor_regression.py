"""Test U1: thông báo Staff không bị mất khi chuyển trang (event cursor được giữ qua các trang).

    python tests/staff/u1_cursor_regression.py <BASE_URL>

BASE_URL trỏ vào server chạy DB test đã nạp schema + seed + demo-today. Cần Apache hoặc server nhiều worker:
PHP built-in server chỉ phục vụ một request một lúc, nên không dựng được khoảng chuyển trang.
So ID thông báo hiển thị (sessionStorage) với ID sự kiện server đã ghi: thiếu, thừa, lặp. Khoảng chuyển trang được
dựng bằng Fetch.requestPaused: giữ request sự kiện đầu tiên của trang mới, tạo sự kiện, rồi thả request.
Cần Python 3, websocket-client và Chrome/Edge (CHROME_PATH nếu không tự tìm thấy)."""
import base64, json, os, shutil, socket, subprocess, sys, tempfile, time, urllib.parse, urllib.request
import websocket

BASE = sys.argv[1].rstrip('/') if len(sys.argv) == 2 else sys.exit('Cách dùng: python tests/staff/u1_cursor_regression.py <BASE_URL>')


def find_chrome():
    candidates = [os.environ.get('CHROME_PATH', '')]
    for root in [os.environ.get('PROGRAMFILES', ''), os.environ.get('PROGRAMFILES(X86)', ''), os.environ.get('LOCALAPPDATA', '')]:
        for rel in [r'Google\Chrome\Application\chrome.exe', r'Microsoft\Edge\Application\msedge.exe']:
            candidates.append(os.path.join(root, rel))
    candidates += [shutil.which(n) or '' for n in ['google-chrome', 'chromium', 'chromium-browser', 'chrome']]
    for c in candidates:
        if c and os.path.isfile(c):
            return c
    sys.exit('Không tìm thấy Chrome/Edge; đặt biến CHROME_PATH.')


with socket.socket() as s:
    s.bind(('127.0.0.1', 0)); PORT = s.getsockname()[1]
profile = tempfile.mkdtemp(prefix='tf-u1-')
chrome = subprocess.Popen([find_chrome(), '--headless=new', f'--remote-debugging-port={PORT}', f'--user-data-dir={profile}',
                           '--no-first-run', 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
results, errors, paused, requests = [], [], [], []
try:
    for _ in range(50):
        try:
            url = json.load(urllib.request.urlopen(f'http://127.0.0.1:{PORT}/json/version', timeout=1))['webSocketDebuggerUrl']; break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(url, timeout=60, suppress_origin=True)
    seq = [0]

    def send(method, params=None, sid=None):
        seq[0] += 1; mid = seq[0]
        msg = {'id': mid, 'method': method, 'params': params or {}}
        if sid: msg['sessionId'] = sid
        ws.send(json.dumps(msg))
        while True:
            d = json.loads(ws.recv())
            if d.get('id') == mid:
                if 'error' in d: raise RuntimeError(f"{method}: {d['error']}")
                return d.get('result', {})
            m = d.get('method')
            if m == 'Fetch.requestPaused': paused.append((d['sessionId'], d['params']['requestId']))
            elif m == 'Network.requestWillBeSent': requests.append((d['sessionId'], d['params']['request']['url']))
            elif m == 'Runtime.exceptionThrown': errors.append(d['params']['exceptionDetails'].get('exception', {}).get('description', 'exception'))

    def page(init_script=None):
        ctx = send('Target.createBrowserContext')['browserContextId']
        tid = send('Target.createTarget', {'url': 'about:blank', 'browserContextId': ctx})['targetId']
        sid = send('Target.attachToTarget', {'targetId': tid, 'flatten': True})['sessionId']
        send('Runtime.enable', sid=sid); send('Page.enable', sid=sid); send('Network.enable', {}, sid)
        if init_script: send('Page.addScriptToEvaluateOnNewDocument', {'source': init_script}, sid)
        return sid

    def ev(sid, expr):
        r = send('Runtime.evaluate', {'expression': expr, 'returnByValue': True, 'awaitPromise': True}, sid)
        if 'exceptionDetails' in r: raise RuntimeError(r['exceptionDetails'].get('text'))
        return r['result'].get('value')

    def wait(sid, expr, timeout=25):
        end = time.time() + timeout
        while time.time() < end:
            try:
                if ev(sid, expr): return True
            except Exception: pass
            time.sleep(0.25)
        return False

    def goto(sid, path):
        send('Page.navigate', {'url': BASE + path}, sid); time.sleep(0.3)
        wait(sid, "document.readyState === 'complete'")

    def login(sid, user, pw):
        goto(sid, '/staff/login.php')
        ev(sid, f"""document.querySelector('#staff-username').value={json.dumps(user)};
            document.querySelector('#staff-password').value={json.dumps(pw)}; document.querySelector('form').requestSubmit(); true""")
        wait(sid, "location.pathname.endsWith('dashboard.php')")

    def check(name, ok, detail=''):
        ok = bool(ok); results.append(ok); print(('  PASS ' if ok else '  FAIL ') + name + ('' if ok else f'  {detail}'), flush=True)

    live = "document.querySelector('[data-staff-connection]')?.dataset.state === 'connected'"
    A, B, D = page(), page(), page()
    login(A, 'staff_demo', 'StaffDemo@123'); login(B, 'staff_hcm02', 'StaffDemo@123'); login(D, 'admin_demo', 'AdminDemo@123')
    goto(D, '/staff/tables.php'); wait(D, "!!document.querySelector('[name=branch_id] option[value=\"1\"]')")
    TID = ev(D, "TableFlowAPI.get('staff/tables.php', {branch_id: 1}).then(t => t.find(x => x.table_number === 'QT-03').id)")

    def toggle(times=1):
        """Tạo `times` sự kiện table.status_changed ở HCM01 bằng tài khoản Admin (đúng đường nghiệp vụ)."""
        for _ in range(times):
            ev(D, f"""TableFlowAPI.get('staff/tables.php', {{branch_id: 1}}).then(t => {{ const x = t.find(y => y.id === {TID});
                return TableFlowAPI.patch('staff/tables.php', {{physical_status: x.physical_status === 'available' ? 'out_of_service' : 'available'}}, {{query: {{branch_id: 1, id: {TID}}}}}); }}).then(() => true)""")

    def cursor():
        return ev(D, "TableFlowAPI.get('staff/table-events.php', {branch_id: 1, bootstrap: 1}).then(d => d.next_since_id)")

    def server_ids(since):
        return ev(D, f"TableFlowAPI.get('staff/table-events.php', {{branch_id: 1, since_id: {since}}}, {{timeout: 30000}}).then(d => d.events.map(e => e.id))")

    def shown_ids(sid, since):
        return ev(sid, f"""Object.keys(sessionStorage).filter(k => k.startsWith('tableflow.staff.notifications.'))
            .flatMap(k => JSON.parse(sessionStorage[k]).items.map(i => i.id)).filter(id => id > {since}).reverse()""")

    def settle(sid, since, expected, seconds=12):
        end = time.time() + seconds
        while time.time() < end and shown_ids(sid, since) != expected: time.sleep(0.3)
        time.sleep(1.5)
        return shown_ids(sid, since)

    def verdict(label, sid, since):
        expected = server_ids(since); got = settle(sid, since, expected)
        missing = [i for i in expected if i not in got]; dup = len(got) != len(set(got)); extra = [i for i in got if i not in expected]
        check(label, expected != [] and not missing and not dup and not extra, {'server': expected, 'hien_thi': got, 'thieu': missing, 'lap': dup, 'thua': extra})
        return missing

    def transition(sid, path, events):
        """Chuyển trang, giữ request sự kiện ĐẦU TIÊN của trang mới (bootstrap hoặc since_id), tạo sự kiện trong lúc đó, rồi thả request."""
        paused.clear()
        send('Fetch.enable', {'patterns': [{'urlPattern': '*table-events.php*', 'requestStage': 'Request'}]}, sid)
        send('Page.navigate', {'url': BASE + path}, sid)
        end = time.time() + 20
        while not paused and time.time() < end:
            ev(D, '1'); time.sleep(0.1)   # bơm thông điệp để nhận Fetch.requestPaused
        got = bool(paused)
        toggle(events)
        for psid, rid in list(paused): send('Fetch.continueRequest', {'requestId': rid}, psid)
        send('Fetch.disable', {}, sid)
        wait(sid, live)
        return got

    def events_requests(sid, since_index):
        """Query của các request table-events do trang `sid` gửi từ mốc `since_index` trong nhật ký."""
        return [urllib.parse.parse_qs(urllib.parse.urlparse(u).query) for s_, u in requests[since_index:]
                if s_ == sid and 'table-events.php' in u]

    def seed_state(sid, key_suffix, **fields):
        uid = ev(sid, "document.querySelector('[data-staff-notifications]').dataset.userId")
        state = {'items': [], 'unread': 0, 'readThrough': 0, **fields}
        ev(sid, f"sessionStorage.setItem('tableflow.staff.notifications.{uid}.{key_suffix}', {json.dumps(json.dumps(state))}); true")

    print('--- Bản đang thử:', BASE, flush=True)
    # U1-01. Đang ở Dashboard
    goto(A, '/staff/dashboard.php'); wait(A, live); ev(A, 'sessionStorage.clear(); true')
    goto(A, '/staff/dashboard.php'); wait(A, live); time.sleep(0.5)
    start = cursor(); toggle(2)
    verdict('U1-01 Sự kiện khi đang ở Dashboard', A, start)

    # U1-02. Đúng lúc chuyển Dashboard -> Quản lý bàn
    start = cursor()
    check('   (giữ được request sự kiện đầu tiên của trang mới)', transition(A, '/staff/tables.php', 1))
    verdict('U1-02 Sự kiện đúng lúc chuyển Dashboard -> Sơ đồ bàn', A, start)
    state = ev(A, f"[...(document.querySelector('[data-table-id=\"{TID}\"]')?.classList ?? [])].find(c => c.startsWith('tf-status--'))?.slice(11)")
    srv = ev(D, f"TableFlowAPI.get('staff/tables.php', {{branch_id: 1}}).then(t => t.find(x => x.id === {TID}).display_status)")
    check('   dữ liệu bàn trên trang mới vẫn đúng (snapshot lấy sau sự kiện)', state == srv, (state, srv))

    # U1-03. Nhiều sự kiện liên tiếp trong lúc chuyển trang
    start = cursor()
    transition(A, '/staff/reservations.php', 3)
    verdict('U1-03 Ba sự kiện liên tiếp trong lúc chuyển trang', A, start)

    # U1-04. Chuyển nhiều trang liên tục
    start = cursor()
    for path in ['/staff/orders.php', '/staff/tables.php', '/staff/dashboard.php']: transition(A, path, 1)
    verdict('U1-04 Chuyển ba trang liên tục, mỗi lần một sự kiện trong khe', A, start)

    # U1-05. Ngắt mạng rồi nối lại
    goto(A, '/staff/tables.php'); wait(A, live); time.sleep(0.5)
    start = cursor()
    send('Network.emulateNetworkConditions', {'offline': True, 'latency': 0, 'downloadThroughput': -1, 'uploadThroughput': -1}, A)
    toggle(2); time.sleep(3)
    send('Network.emulateNetworkConditions', {'offline': False, 'latency': 0, 'downloadThroughput': -1, 'uploadThroughput': -1}, A)
    verdict('U1-05 Ngắt kết nối rồi nối lại (cùng trang)', A, start)

    # U1-06. Đăng xuất rồi đăng nhập lại
    ev(A, "document.querySelector('[data-staff-logout]').click(); true"); wait(A, "location.pathname.endsWith('login.php')")
    left = ev(A, "Object.keys(sessionStorage).filter(k => k.startsWith('tableflow.staff.'))")
    check('U1-06a Đăng xuất xóa mọi khóa thông báo (kể cả cursor) trong sessionStorage', left == [], left)
    login(A, 'staff_demo', 'StaffDemo@123'); wait(A, live); time.sleep(0.5)
    check('U1-06b Đăng nhập lại: danh sách thông báo trống', ev(A, "document.querySelectorAll('[data-notifications-list] li').length") == 0)

    # U1-07. Chi nhánh khác
    goto(B, '/staff/tables.php'); wait(B, live); ev(B, 'sessionStorage.clear(); true'); time.sleep(0.5)
    start = cursor(); toggle(2); time.sleep(4)
    check('U1-07 Staff HCM02 không nhận thông báo của HCM01', shown_ids(B, 0) == [], shown_ids(B, 0))

    # U1-08. DB được import lại: cursor và thông báo đã lưu lớn hơn ID hiện có trên server
    seed_state(A, 1, items=[{'id': 900000, 'type': 'table.status_changed', 'createdAt': '2026-01-01T00:00:00Z'}], unread=1, cursor=900000)
    goto(A, '/staff/tables.php'); wait(A, live); time.sleep(1)
    check('U1-08a Import lại DB: bỏ thông báo cũ, không treo ở lỗi',
          ev(A, "document.querySelectorAll('[data-notifications-list] li').length") == 0 and ev(A, "document.querySelector('[data-staff-connection]').dataset.state") == 'connected')
    start = cursor(); toggle(2)
    verdict('U1-08b Import lại DB: nhận đủ sự kiện mới, không lặp', A, start)

    # U1-09. Cursor bằng 0 và dữ liệu không hợp lệ
    #   a) startPolling gọi trực tiếp (như Customer/Benchmark): không có initialCursor thì y như cũ
    C = page()
    goto(C, '/customer/menu.php'); wait(C, "typeof TableFlowAPI === 'object'")
    probe = r"""(async () => {
        const real = window.fetch, urls = [];
        window.fetch = (u, o) => { urls.push(String(u)); return real(u, o); };
        const first = async opts => {
            urls.length = 0; let snapshotAt = -1;
            const s = TableFlowAPI.startPolling({ branchId: 1, maxRetries: 0, onEvents: async () => {},
                onSnapshot: async () => { snapshotAt = urls.filter(u => u.includes('table-events')).length; }, ...opts });
            const end = Date.now() + 8000;
            while (!urls.some(u => u.includes('table-events')) && Date.now() < end) await new Promise(r => setTimeout(r, 20));
            const q = new URL(urls.find(u => u.includes('table-events')) || 'http://x/?none=1').searchParams;
            s.stop(); await s.done.catch(() => {});
            return { bootstrap: q.get('bootstrap'), since: q.get('since_id') };
        };
        const cases = { 'không truyền': {}, 'null': { initialCursor: null }, 'undefined': { initialCursor: undefined }, '0': { initialCursor: 0 },
            '7': { initialCursor: 7 }, '-1': { initialCursor: -1 }, '1.5': { initialCursor: 1.5 }, '"5"': { initialCursor: '5' },
            'NaN': { initialCursor: NaN }, 'Infinity': { initialCursor: Infinity }, '2**60': { initialCursor: 2 ** 60 }, 'true': { initialCursor: true } };
        const out = {};
        for (const [name, opts] of Object.entries(cases)) out[name] = await first(opts);
        window.fetch = real;
        return out;
    })()"""
    out = ev(C, probe)
    boot = lambda r: r['bootstrap'] == '1' and r['since'] is None
    check('U1-09a Không truyền initialCursor / null / undefined: bootstrap như cũ (Customer, Benchmark không đổi)',
          all(boot(out[k]) for k in ['không truyền', 'null', 'undefined']), out)
    check('U1-09b Cursor 0 hợp lệ: poll since_id=0, không bootstrap', out['0'] == {'bootstrap': None, 'since': '0'}, out['0'])
    check('U1-09c Cursor 7: poll since_id=7, không bootstrap', out['7'] == {'bootstrap': None, 'since': '7'}, out['7'])
    bad = ['-1', '1.5', '"5"', 'NaN', 'Infinity', '2**60', 'true']
    check('U1-09d Cursor không hợp lệ (âm, thập phân, chuỗi, NaN, Infinity, quá lớn, boolean): bỏ qua, bootstrap', all(boot(out[k]) for k in bad),
          {k: out[k] for k in bad if not boot(out[k])})

    #   b) trạng thái đã lưu hỏng: trang vẫn kết nối và nhận sự kiện bình thường
    for label, value in [('chuỗi', '"abc"'), ('âm', '-4'), ('thập phân', '1.5'), ('quá lớn', '1e300'), ('null', 'null')]:
        goto(A, '/staff/dashboard.php'); wait(A, live)
        errors_before = len(errors)
        seed_state(A, 1, cursor=json.loads(value))
        goto(A, '/staff/tables.php'); wait(A, live); time.sleep(0.5)
        i = len(requests)
        start = cursor(); toggle(1)
        got = settle(A, start, server_ids(start))
        check(f'U1-09e Cursor đã lưu không hợp lệ ({label}): kết nối được, nhận sự kiện, không lỗi JS',
              ev(A, "document.querySelector('[data-staff-connection]').dataset.state") == 'connected' and len(got) == 1 and len(errors) == errors_before,
              {'state': ev(A, "document.querySelector('[data-staff-connection]').dataset.state"), 'got': got, 'js': errors[errors_before:]})

    #   c) cursor đã lưu bằng 0 được dùng như cursor hợp lệ
    seed_state(A, 1, cursor=0)
    i = len(requests)
    goto(A, '/staff/tables.php'); wait(A, live); time.sleep(1)
    qs = events_requests(A, i)
    check('U1-09f Cursor đã lưu = 0: trang mới poll since_id=0, không bootstrap',
          qs and qs[0].get('since_id') == ['0'] and not any('bootstrap' in q for q in qs), qs[:2])
    ids = ev(A, "Object.keys(sessionStorage).filter(k => k.startsWith('tableflow.staff.notifications.')).flatMap(k => JSON.parse(sessionStorage[k]).items.map(i => i.id))")
    check('U1-09g   ... và các sự kiện từ cursor 0 hiện không trùng', len(ids) == len(set(ids)) and len(ids) > 0, ids)

    # U1-10. Sự kiện trùng ID: cursor lùi lại để server gửi lại sự kiện đã hiển thị
    before = shown_ids(A, 0)
    uid = ev(A, "document.querySelector('[data-staff-notifications]').dataset.userId")
    ev(A, f"""(() => {{ const k = 'tableflow.staff.notifications.{uid}.1'; const s = JSON.parse(sessionStorage[k]);
        s.cursor = Math.max(0, Math.min(...s.items.map(i => i.id)) - 1); sessionStorage[k] = JSON.stringify(s); return true; }})()""")
    goto(A, '/staff/dashboard.php'); wait(A, live); time.sleep(2)
    after = shown_ids(A, 0)
    check('U1-10 Server gửi lại sự kiện đã hiển thị: không trùng, không mất', len(after) == len(set(after)) and set(before) <= set(after), {'truoc': before, 'sau': after})

    # U1-11. Trang xử lý sự kiện thất bại (làm mới dữ liệu trả 500): thử lại, không mất, không lặp
    goto(A, '/staff/tables.php'); wait(A, live); time.sleep(0.5)
    start = cursor(); paused.clear()
    send('Fetch.enable', {'patterns': [{'urlPattern': '*api/staff/tables.php*', 'requestStage': 'Request'}]}, A)
    toggle(1)
    end = time.time() + 15
    while not paused and time.time() < end:
        ev(D, '1'); time.sleep(0.1)
    failed = bool(paused)
    body = base64.b64encode(json.dumps({'success': False, 'message': 'loi gia lap', 'error': {'code': 'INTERNAL_ERROR', 'message': 'loi gia lap'}}).encode()).decode()
    for psid, rid in list(paused):
        send('Fetch.fulfillRequest', {'requestId': rid, 'responseCode': 500, 'responseHeaders': [{'name': 'Content-Type', 'value': 'application/json'}], 'body': body}, psid)
    send('Fetch.disable', {}, A)
    check('   (đã làm request làm mới dữ liệu của sự kiện thất bại)', failed)
    verdict('U1-11a Xử lý sự kiện thất bại rồi thử lại: thông báo đủ và không lặp', A, start)
    wait(A, live)
    srv = ev(D, f"TableFlowAPI.get('staff/tables.php', {{branch_id: 1}}).then(t => t.find(x => x.id === {TID}).display_status)")
    state = ev(A, f"[...(document.querySelector('[data-table-id=\"{TID}\"]')?.classList ?? [])].find(c => c.startsWith('tf-status--'))?.slice(11)")
    check('U1-11b Sau khi thử lại, dữ liệu bàn khớp server', state == srv, (state, srv))
    start = cursor()
    transition(A, '/staff/dashboard.php', 1)
    verdict('U1-11c Chuyển trang sau lỗi: không mất, không lặp', A, start)

    # U1-12. sessionStorage không dùng được: không crash, rơi về bootstrap
    S = page("Object.defineProperty(window, 'sessionStorage', { get() { throw new DOMException('denied', 'SecurityError'); } });")
    errors_before = len(errors)
    login(S, 'staff_demo', 'StaffDemo@123'); wait(S, live); time.sleep(0.5)
    start = cursor(); toggle(1); time.sleep(3)
    count = ev(S, "document.querySelectorAll('[data-notifications-list] li').length")
    goto(S, '/staff/tables.php'); wait(S, live)
    check('U1-12 sessionStorage bị chặn: trang chạy, kết nối được, thông báo giữ trong trang, không lỗi JS',
          count == 1 and ev(S, "document.querySelector('[data-staff-connection]').dataset.state") == 'connected' and len(errors) == errors_before,
          {'thong_bao': count, 'js': errors[errors_before:]})

    # U1-13. Cô lập chi nhánh: Admin đổi chi nhánh thì dùng cursor của chi nhánh đó, không dùng của chi nhánh trước
    def choose_branch(value):
        ev(D, f"(() => {{ const s = document.querySelector('[name=branch_id]'); s.value = '{value}'; s.dispatchEvent(new Event('change', {{ bubbles: true }})); return true; }})()")
    goto(D, '/staff/tables.php'); wait(D, "!!document.querySelector('[name=branch_id] option[value=\"2\"]')")
    choose_branch(1); wait(D, live); time.sleep(0.5)   # Admin mặc định chưa chọn chi nhánh
    start1 = cursor(); toggle(1); time.sleep(2)
    seed_state(D, 2, cursor=3)
    i = len(requests)
    choose_branch(2)
    time.sleep(3); ev(D, '1')   # đọc nốt các sự kiện mạng đang chờ trong websocket
    qs = [q for q in events_requests(D, i) if q.get('branch_id') == ['2']]
    check('U1-13a Đổi sang chi nhánh 2: poll bằng cursor đã lưu của chi nhánh 2 (3), không phải của chi nhánh 1',
          qs and qs[0].get('since_id') == ['3'], qs[:2])
    uid = ev(D, "document.querySelector('[data-staff-notifications]').dataset.userId")
    c1 = ev(D, f"JSON.parse(sessionStorage['tableflow.staff.notifications.{uid}.1'] || 'null')?.cursor")
    check('U1-13b Cursor của chi nhánh 1 không bị ghi đè khi xem chi nhánh 2', isinstance(c1, int) and c1 >= start1, c1)

    print('lỗi JS:', errors or 'không')
    check('Không có lỗi JavaScript trong toàn bộ lượt chạy', not errors, errors[:3])
    print('== U1:', sum(results), 'PASS,', len(results) - sum(results), 'FAIL', flush=True)
    code = 0 if all(results) else 1
finally:
    try: ws.close()
    except Exception: pass
    chrome.terminate()
    try: chrome.wait(15)
    except Exception: chrome.kill()
    shutil.rmtree(profile, ignore_errors=True)
sys.exit(code)
