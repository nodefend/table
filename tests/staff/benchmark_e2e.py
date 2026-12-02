"""Smoke test trang benchmark (chức năng, KHÔNG lấy số đo).

Chạy qua run.php:  php tests/staff/run.php --browser
Chạy riêng:        python tests/staff/benchmark_e2e.py <BASE_URL>   (server trỏ vào DB *_test hoặc *_bench)
Biến PHP: đường dẫn php dùng để so markup PHP với markup JavaScript.

Khi nhánh chưa có customer/tables.php của TV1, test chỉ kiểm tra trang báo đúng phụ thuộc còn thiếu.
"""
import json, os, pathlib, socket, subprocess, sys, tempfile, time, shutil, urllib.error, urllib.request
import websocket

ROOT = pathlib.Path(__file__).resolve().parents[2]
BASE = sys.argv[1].rstrip('/') if len(sys.argv) == 2 else sys.exit('Cách dùng: python tests/staff/benchmark_e2e.py <BASE_URL>')
results = []


def check(name, ok, detail=''):
    results.append(bool(ok))
    print(('  PASS ' if ok else '  FAIL ') + name + (f'  [{detail}]' if not ok else ''), flush=True)


def find_browser():
    candidates = [os.environ.get('CHROME_PATH', '')]
    for root in [os.environ.get('PROGRAMFILES', ''), os.environ.get('PROGRAMFILES(X86)', ''), os.environ.get('LOCALAPPDATA', '')]:
        candidates += [os.path.join(root, 'Google', 'Chrome', 'Application', 'chrome.exe'),
                       os.path.join(root, 'Microsoft', 'Edge', 'Application', 'msedge.exe')]
    candidates += ['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
                   shutil.which('google-chrome') or '', shutil.which('chromium') or '']
    return next((path for path in candidates if path and os.path.isfile(path)), None) or sys.exit('Không tìm thấy Chrome/Edge.')


def http_status(path):
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *args): return None
    try:
        with urllib.request.build_opener(NoRedirect).open(BASE + path, timeout=15) as response:
            return response.status, ''
    except urllib.error.HTTPError as error:
        return error.code, error.headers.get('Location', '')


with socket.socket() as s:
    s.bind(('127.0.0.1', 0))
    PORT = s.getsockname()[1]
profile = tempfile.mkdtemp(prefix='tf-bench-')
chrome = subprocess.Popen([find_browser(), '--headless=new', f'--remote-debugging-port={PORT}', f'--user-data-dir={profile}',
                           '--no-first-run', '--no-default-browser-check', 'about:blank'],
                          stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
ws = None
try:
    for _ in range(50):
        try:
            url = json.load(urllib.request.urlopen(f'http://127.0.0.1:{PORT}/json/version', timeout=1))['webSocketDebuggerUrl']
            break
        except Exception:
            time.sleep(0.2)
    ws = websocket.create_connection(url, timeout=60, suppress_origin=True)
    counter, errors, requests = [0], [], []

    def send(method, params=None, session=None):
        counter[0] += 1
        message = {'id': counter[0], 'method': method, 'params': params or {}}
        if session: message['sessionId'] = session
        ws.send(json.dumps(message))
        while True:
            data = json.loads(ws.recv())
            if data.get('id') == message['id']:
                if 'error' in data: raise RuntimeError(f"{method}: {data['error']}")
                return data.get('result', {})
            if data.get('method') == 'Runtime.exceptionThrown':
                errors.append(data['params']['exceptionDetails'].get('exception', {}).get('description', 'exception'))
            if data.get('method') == 'Network.requestWillBeSent':
                requests.append((data.get('sessionId'), data['params']['request']['url']))
            network_event(data)

    # Dữ liệu tab Network của DevTools (cùng nguồn với HAR), dùng làm chuẩn để đối chiếu số lõi tự đếm.
    network = {}

    def network_event(data):
        params = data.get('params', {})
        entry = network.setdefault((data.get('sessionId'), params.get('requestId')), {})
        if data.get('method') == 'Network.requestWillBeSent': entry['url'] = params['request']['url']
        if data.get('method') == 'Network.responseReceivedExtraInfo': entry['wire_status'] = params['statusCode']
        if data.get('method') == 'Network.responseReceived': entry.setdefault('wire_status', params['response']['status'])
        if data.get('method') == 'Network.loadingFinished': entry['transferred'] = params['encodedDataLength']

    # encodedDataLength = 0 khi lấy từ cache, nên không phải request mạng.
    def devtools_requests(sid, part):
        ev(sid, '1')   # nhận các sự kiện còn trong hàng đợi
        return [e for (session, _), e in network.items() if session == sid and part in e.get('url', '') and e.get('transferred', 0) > 0]

    def new_page(context):
        target = send('Target.createTarget', {'url': 'about:blank', 'browserContextId': context, 'newWindow': True})['targetId']
        sid = send('Target.attachToTarget', {'targetId': target, 'flatten': True})['sessionId']
        for method in ['Runtime.enable', 'Page.enable', 'Network.enable']: send(method, session=sid)
        send('Emulation.setFocusEmulationEnabled', {'enabled': True}, sid)   # hai cửa sổ cùng "hiện"
        return sid

    def ev(sid, expression):
        result = send('Runtime.evaluate', {'expression': expression, 'returnByValue': True, 'awaitPromise': True}, sid)
        if 'exceptionDetails' in result: raise RuntimeError(result['exceptionDetails'].get('exception', {}).get('description'))
        return result['result'].get('value')

    def wait(sid, expression, timeout=40):
        end = time.time() + timeout
        while time.time() < end:
            try:
                if ev(sid, expression): return True
            except RuntimeError:
                pass
            time.sleep(0.2)
        return False

    def goto(sid, path):
        send('Page.navigate', {'url': BASE + path}, sid)
        time.sleep(0.3)
        wait(sid, "document.readyState === 'complete'")

    def login(sid, username):
        goto(sid, '/staff/login.php')
        ev(sid, f"""document.querySelector('#staff-username').value = {json.dumps(username)};
                    document.querySelector('#staff-password').value = 'StaffDemo@123';
                    document.querySelector('[data-staff-login]').requestSubmit(); true""")
        wait(sid, "location.pathname.endsWith('/staff/dashboard.php') && document.readyState === 'complete'")
        goto(sid, '/staff/login.php')   # rời Dashboard để không còn luồng poll của trang đó

    for page in ['long-polling', 'control']:
        code, location = http_status(f'/benchmark/{page}.php')
        check(f'Chưa đăng nhập mở {page}.php → 302 về trang đăng nhập Staff', code == 302 and location == '../staff/login.php', (code, location))

    main = send('Target.createBrowserContext')['browserContextId']
    other = send('Target.createBrowserContext')['browserContextId']
    L, C, O = new_page(main), new_page(main), new_page(other)
    login(O, 'staff_hcm02')
    goto(O, '/benchmark/long-polling.php')
    check('Staff chi nhánh khác bị từ chối, không lộ dữ liệu bàn',
          ev(O, "document.body.textContent.includes('không thuộc chi nhánh') && !document.querySelector('[data-bench-list]')"))

    login(L, 'staff_demo')
    goto(L, '/benchmark/long-polling.php')
    template = (ROOT / 'experiments/templates/runs.csv').read_text(encoding='utf-8').strip()
    check('Template CSV khớp các cột trong bench-core.js', ev(L, 'TableFlowBench.columns.join()') == template)
    check('CSV chặn công thức và đặt dấu nháy đúng',
          '\'=1+1,"a,""b"' in ev(L, "TableFlowBench.csv([{run_id: '=1+1', timestamp_utc: 'a,\"b'}])"))

    # Đếm request, không cần API của TV1: tạo một observer 'fetch' ngay trên trang và điều khiển qua BroadcastChannel.
    ev(L, """(() => { const bus = new BroadcastChannel(TableFlowBench.channelName); let waiting = null;
        bus.onmessage = ({ data }) => { if (waiting && data.method === 'fetch' && data.type === waiting.type) { waiting.resolve(data); waiting = null; } };
        const until = (type, act) => new Promise(resolve => { waiting = { type, resolve }; act(); });
        const probe = TableFlowBench.createObserver({ method: 'fetch', list: document.createElement('ul') });
        const run = group => ({ run_id: 'p' + Math.random(), method: 'fetch', group, table_id: 1 });
        window.sample = async (act, values) => { const r = run('A');
            await until('armed', () => bus.postMessage({ type: 'arm', target: 'fetch', run: r })); await act();
            return (await until('row', () => probe.report(values))).row; };
        window.windowed = async (act, duration) => { const r = run('B3');
            await until('armed', () => bus.postMessage({ type: 'window', target: 'fetch', run: r, duration }));
            const row = until('row', () => {}); await act(); return (await row).row; };
        window.stub = (entries, act) => async () => { const real = performance.getEntriesByType;
            const list = entries(performance.now());   // thời điểm nằm giữa lúc arm và lúc report
            performance.getEntriesByType = type => type === 'resource' ? list : [];
            await act?.(); window.unstub = () => { performance.getEntriesByType = real; }; };
        return true; })()""")
    # Ba loại response đúng như Chrome trả (đã đo), cùng các mục phải bỏ qua.
    cases = """now => [
        { name: 'http://x/network', transferSize: 1300, encodedBodySize: 1000, decodedBodySize: 4000, deliveryType: '', responseEnd: now },
        { name: 'http://x/cache', transferSize: 0, encodedBodySize: 5427, decodedBodySize: 5427, deliveryType: 'cache', responseEnd: now },
        { name: 'http://x/304', transferSize: 300, encodedBodySize: 5427, decodedBodySize: 5427, deliveryType: 'cache', responseEnd: now },
        { name: 'http://x/304-small', transferSize: 300, encodedBodySize: 120, decodedBodySize: 120, deliveryType: 'cache', responseEnd: now },
        { name: 'data:,', transferSize: 300, encodedBodySize: 0, decodedBodySize: 0, deliveryType: '', responseEnd: now },
        { name: 'http://x/unfinished', transferSize: 900, encodedBodySize: 600, decodedBodySize: 600, deliveryType: '', responseEnd: 0 },
        { name: 'http://x/before', transferSize: 900, encodedBodySize: 600, decodedBodySize: 600, deliveryType: '', responseEnd: now - 60000 },
    ]"""
    row = ev(L, f"sample(stub({cases})).finally(() => unstub())")
    check('Đếm request: mạng 1, 304 tính 1, cache 0; bỏ data:, chưa xong và ngoài khoảng đo', row['request_count'] == 3, row)
    check('  resource_bytes chỉ gồm response có truyền body', row['resource_bytes'] == 4000, row)
    row = ev(L, f"sample(stub({cases}), {{request_count: 9, resource_bytes: 8}}).finally(() => unstub())")
    check('  trang truyền giá trị thì được ưu tiên', (row['request_count'], row['resource_bytes']) == (9, 8), row)
    row = ev(L, f"sample(stub({cases}), {{start_epoch_ms: TableFlowBench.epoch() - 120000}}).finally(() => unstub())")
    check('  trang không nới được khoảng đo về trước lúc arm', row['request_count'] == 3, row)
    row = ev(L, f"sample(stub({cases}), {{start_epoch_ms: TableFlowBench.epoch() + 60000}}).finally(() => unstub())")
    check('  trang thu hẹp khoảng đo thì số đếm theo khoảng mới', row['request_count'] == 0 and row['start_epoch_ms'] > row['end_epoch_ms'], row)
    row = ev(L, f"windowed(stub({cases}), 400).finally(() => unstub())")
    check('Cửa sổ B2/B3 dùng cùng quy tắc', (row['request_count'], row['resource_bytes']) == (3, 4000), row)
    check('  mốc khoảng đo khớp window_ms', row.get('window_ms') == 400 and abs(row.get('end_epoch_ms', 0) - row.get('start_epoch_ms', 0) - 400) < 0.01, row)
    check('  har_request_count và transferred_bytes để NA cho người đo điền', row.get('har_request_count') == 'NA' and row.get('transferred_bytes') == 'NA', row)

    # Request thật: so với DevTools. Built-in server không có ETag nên 'no-cache' ra 200; Apache ra 304. Cả hai phải khớp.
    asset = "../assets/css/benchmark/benchmark.css?probe"
    ev(L, f"fetch('{asset}').then(r => r.text()).then(() => true)")
    for mode, label in [('force-cache', 'lấy từ cache'), ('no-cache', 'xác thực lại'), ('reload', 'tải lại qua mạng')]:
        ev(L, '1'); network.clear()
        row = ev(L, f"sample(async () => {{ await (await fetch('{asset}', {{cache: '{mode}'}})).text(); await TableFlowBench.pause(150); }})")
        time.sleep(0.3)
        seen = devtools_requests(L, 'benchmark.css?probe')
        body = 0 if not seen or seen[0].get('wire_status') == 304 else len((ROOT / 'public/assets/css/benchmark/benchmark.css').read_bytes())
        others = devtools_requests(L, '/api/')   # luồng poll của trang có thể kết thúc trong khoảng đo
        check(f'Request thật, {label}: khớp DevTools ({len(seen)} request, mã {seen[0].get("wire_status") if seen else "cache"})',
              len(seen) <= row['request_count'] <= len(seen) + len(others) and (others or row['resource_bytes'] == body), (row['request_count'], row['resource_bytes'], seen, others))

    if http_status('/api/customer/tables.php?branch_id=1')[0] == 404:
        check('Thiếu customer/tables.php: trang báo rõ phụ thuộc TV1',
              wait(L, "document.querySelector('[data-bench-error]').textContent.includes('customer/tables.php')"))
        print('  SKIP Các case chạy thử Long Polling: chờ customer/tables.php của TV1 trên nhánh này.')
    else:
        ready = "document.querySelector('[data-bench-connection]').textContent === 'Đang chờ sự kiện'"
        check('Long Polling kết nối, hiển thị đủ số bàn',
              wait(L, f"{ready} && document.querySelectorAll('.bench-table').length === TableFlowBench.config.expected_tables"))

        tables = ev(L, "TableFlowBench.snapshot().then(tables => JSON.stringify(tables))")
        code = "require $argv[1] . '/backend/views/benchmark_page.php'; bench_render_tables(json_decode(stream_get_contents(STDIN), true));"
        php = subprocess.run([os.environ.get('PHP', 'php'), '-r', code, str(ROOT)], input=tables.encode(), capture_output=True).stdout.decode()
        check('Markup PHP (Reload) và JavaScript (Fetch, Long Polling) giống hệt nhau',
              php == ev(L, "document.querySelector('[data-bench-list]').innerHTML"))

        goto(C, '/benchmark/control.php')
        check('Đo chính thức đang bị khóa', ev(C, "[...document.querySelector('[name=phase]').options].filter(o => o.disabled).map(o => o.value).join()") == 'warmup,measure')
        check('Phương pháp chưa triển khai không chọn được',
              ev(C, "[...document.querySelector('[name=method]').options].every(o => o.disabled === document.querySelector(`[data-ready=${o.value}]`).parentElement.textContent.includes('chưa triển khai'))"))
        check('Trang điều khiển thấy trang quan sát', wait(C, "document.querySelector('[data-ready=long_polling]').textContent === 'đang mở'"))

        rows = "JSON.parse(localStorage.getItem('tableflow-bench-v1:rows') ?? '[]')"
        ev(L, """window.keptCard = document.querySelector('[data-bench-list]').lastElementChild; window.keptOrigin = performance.timeOrigin;""")
        ev(C, """(() => { const f = document.querySelector('[data-bench-form]');
            f.elements.method.value = 'long_polling'; f.elements.operator.value = 'smoke'; f.elements.commit_hash.value = '0000000';
            f.requestSubmit(); return true; })()""")
        done = wait(C, f"{rows}.length === 1 && document.querySelector('[data-status]').textContent === 'Đã chạy xong.'", 70)
        row = ev(C, f"{rows}[0]") or {}
        check('Chạy thử một mẫu: xong và hợp lệ', done and row.get('valid') == 1,
              (row, ev(C, "document.querySelector('[data-bench-error]').textContent")))
        check('  phase=trial, 1 event + 1 snapshot', row.get('phase') == 'trial' and row.get('request_count') == 2, row)
        # HAR lọc theo start/end_epoch_ms phải ra đúng các request mà trang đếm được.
        inside = ev(L, f"""performance.getEntriesByType('resource').filter(e => {{ const t = TableFlowBench.epoch(e.responseEnd);
            return t >= {row.get('start_epoch_ms', 0)} && t <= {row.get('end_epoch_ms', 0)}; }}).map(e => new URL(e.name).pathname.split('/api/')[1])""")
        check('  khoảng đo chứa đúng event rồi snapshot', inside == ['staff/table-events.php', 'customer/tables.php'], inside)
        # Một bàn đổi trạng thái = data-status + class + text của đúng một thẻ: 3 bản ghi, thay 1 text node.
        check('  chỉ sửa tại chỗ: 29/29 thẻ giữ nguyên, đúng 3 thay đổi DOM',
              (row.get('cards_kept'), row.get('mutation_records'), row.get('nodes_added'), row.get('nodes_removed')) == (29, 3, 1, 1), row)
        check('  document không bị thay, focus/nội dung/scroll được giữ', row.get('document_replaced') == 0 and row.get('ui_state_kept') == 1, row)
        check('  event_ttfb_raw = hold + server_react (sai số làm tròn)',
              isinstance(row.get('hold_ms'), (int, float)) and abs(row['event_ttfb_raw_ms'] - row['hold_ms'] - row['server_react_ms']) < 0.1, row)
        check('  không tự điền transferred_bytes (phải lấy từ HAR)', row.get('transferred_bytes') == 'NA', row)
        check('  có t0, t1, detect_ms', row.get('detect_ms') == 'NA' and 'clock' in row.get('exclude_reason', '')
              or abs(row['t1_epoch_ms'] - row['t0_epoch_ms'] - row['detect_ms']) < 0.1, row)
        check('  bàn đã được khôi phục, node cũ và document vẫn còn',
              ev(L, """window.keptCard === document.querySelector('[data-bench-list]').lastElementChild && window.keptOrigin === performance.timeOrigin
                  && [...document.querySelectorAll('.bench-table')].find(c => c.textContent.startsWith('QT-06')).dataset.status === 'available'"""))
        check('  performance.measure có bench:update',
              ev(L, "performance.getEntriesByName('bench:update').length") == 1)

        # B2: ghi lại mọi dòng trạng thái để chắc chắn control không mách người đo lúc bàn đổi.
        # Rút ngắn cửa sổ bằng cách thay config trong bộ nhớ trang (config là object thường, chỉ lớp ngoài bị freeze).
        ev(C, """(() => { TableFlowBench.config.window_ms = 8000; window.seen = [];
            new MutationObserver(() => seen.push(document.querySelector('[data-status]').textContent))
                .observe(document.querySelector('[data-status]'), { childList: true });
            const f = document.querySelector('[data-bench-form]'); f.elements.group.value = 'B2'; f.requestSubmit(); return true; })()""")
        done = wait(C, f"{rows}.length === 2 && document.querySelector('[data-status]').textContent === 'Đã chạy xong.'", 60)
        row = ev(C, f"{rows}[1]") or {}
        check('Cửa sổ B2: tự nhận thay đổi, dòng hợp lệ', done and row.get('valid') == 1 and row.get('t1_epoch_ms') != 'NA', row)
        check('Cửa sổ B2: control không báo thời điểm bàn đổi', not any('đổi trạng thái' in text for text in ev(C, 'window.seen')), ev(C, 'window.seen'))

        # Điều phối của control: đóng vai trang Reload qua BroadcastChannel để trả đúng các dòng cần thử.
        ev(C, """(async () => { const bus = new BroadcastChannel(TableFlowBench.channelName), tables = await TableFlowBench.snapshot();
            const base = TableFlowBench.hashTables(tables), text = () => document.querySelector('[data-status]').textContent;
            const final = TableFlowBench.hashTables(tables.map(t => t.table_number === TableFlowBench.config.table_number
                ? { ...t, physical_status: TableFlowBench.config.to_status, display_status: TableFlowBench.config.to_status } : t));
            const answers = [['window_hidden;hash_mismatch', 'khac', 0], ['request_error', 'khac', 0], ['', 'khac', 1], ['', final, 1]];
            window.steps = []; window.atReset = []; window.resting = new Set(); let run, resting = false;
            new MutationObserver(() => steps.push(text())).observe(document.querySelector('[data-status]'), { childList: true });
            setInterval(() => { if (resting) window.resting.add(text()); }, 20);
            bus.onmessage = ({ data }) => {
                if (data.type === 'arm') { run = data.run; resting = false; bus.postMessage({ type: 'armed', method: 'reload', run_id: run.run_id, hash: base }); }
                if (data.type === 'changed') setTimeout(() => { const [exclude_reason, snapshot_hash, valid] = answers[run.seq - 1];
                    bus.postMessage({ type: 'row', method: 'reload', row: { run_id: run.run_id, method: 'reload', exclude_reason, snapshot_hash, valid, clock_offset_ms: 0, t1_epoch_ms: 'NA' } }); }, 100);
                if (data.type === 'reset') { atReset.push(text()); resting = true; bus.postMessage({ type: 'reset_done', method: 'reload', run_id: data.run_id, hash: base }); } };
            Object.assign(TableFlowBench.config, { rest_min_ms: 300, rest_max_ms: 400 });
            const f = document.querySelector('[data-bench-form]'); f.elements.method.value = 'reload'; f.elements.group.value = 'A'; f.elements.count.value = 4;
            window.firstRow = JSON.parse(localStorage.getItem('tableflow-bench-v1:rows')).length; f.requestSubmit(); return true; })()""")
        wait(C, f"{rows}.length === window.firstRow + 4 && document.querySelector('[data-status]').textContent === 'Đã chạy xong.'", 30)
        reasons = ev(C, f"{rows}.slice(window.firstRow).map(r => [r.valid, r.exclude_reason])")
        check('Mã loại mẫu: không lặp, vẫn giữ đủ các nguyên nhân khác nhau',
              reasons == [[0, 'window_hidden;hash_mismatch'], [0, 'request_error;hash_mismatch'], [0, 'hash_mismatch'], [1, '']], reasons)
        guide = 'Đã đổi trạng thái. Hãy bấm nút cập nhật ở trang quan sát.'
        order = [text for i in range(1, 5) for text in [f'Đang chạy mẫu {i}/4.', guide, 'Đang khôi phục bàn về trạng thái đầu.', *([f'Đang nghỉ trước mẫu {i + 1}/4.'] if i < 4 else ['Đã chạy xong.'])]]
        check('Hướng dẫn bấm nút chỉ hiện từ lúc bàn đã đổi tới lúc có kết quả', ev(C, 'window.steps') == order, ev(C, 'window.steps'))
        during = ev(C, '[...window.atReset, ...window.resting]')
        check('  lúc khôi phục và lúc nghỉ không còn hướng dẫn', len(during) > 4 and not any('Hãy bấm' in text for text in during), during)

        before = ev(L, "Number([...document.querySelectorAll('dt')].find(d => d.textContent.startsWith('Số lần timeout')).nextSibling.textContent)")
        check('Timeout rỗng được đếm',
              wait(L, f"Number([...document.querySelectorAll('dt')].find(d => d.textContent.startsWith('Số lần timeout')).nextSibling.textContent) > {before}", 30))
        mark = len(requests)
        time.sleep(3)
        ev(L, '1')
        polled = [u for s, u in requests[mark:] if s == L]
        check('Khi không có event chỉ gọi table-events, không lấy snapshot', all('table-events.php' in u for u in polled), polled)

        for sid in [L, C]:
            send('Emulation.setDeviceMetricsOverride', {'width': 390, 'height': 844, 'deviceScaleFactor': 1, 'mobile': True}, sid)
            check('390px không tràn ngang: ' + ev(sid, 'location.pathname'), ev(sid, 'document.documentElement.scrollWidth') <= 390)
            send('Emulation.clearDeviceMetricsOverride', {}, sid)

        goto(C, '/staff/login.php')
        goto(C, '/staff/dashboard.php')
        ev(C, "document.querySelector('[data-staff-logout]').click(); true")
        check('Đăng xuất: Long Polling dừng và báo đăng nhập lại', wait(L,
              "document.querySelector('[data-bench-connection]').textContent === 'Đã dừng' && document.querySelector('[data-bench-error]').textContent.includes('đăng nhập lại')", 45))
    check('Không có lỗi JavaScript', not errors, errors[:3])
finally:
    if ws: ws.close()
    chrome.terminate()
    chrome.wait(10)
    shutil.rmtree(profile, ignore_errors=True)

print(f'== Kết quả benchmark: {sum(results)} PASS, {len(results) - sum(results)} FAIL')
sys.exit(0 if all(results) else 1)
