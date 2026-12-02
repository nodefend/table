"""Khung dùng chung cho các test giao diện Staff chạy riêng bằng Chrome DevTools Protocol.

Dùng bởi u1_cursor_extended.py và b1_outage_e2e.py. Không phụ thuộc đường dẫn cá nhân: Chrome tìm theo CHROME_PATH hoặc
các vị trí cài đặt thông dụng, hồ sơ trình duyệt tạo trong thư mục tạm của hệ điều hành và xóa khi xong.
Cần Python 3 và gói websocket-client. Dữ liệu: DB test đã nạp schema + seed + demo-today, phục vụ qua Apache hoặc server
nhiều worker (PHP built-in server chỉ phục vụ một request một lúc nên không dựng được khoảng chuyển trang)."""
import json, os, shutil, socket, subprocess, sys, tempfile, time, urllib.parse, urllib.request
import websocket


def find_chrome():
    candidates = [os.environ.get('CHROME_PATH', '')]
    for root in [os.environ.get('PROGRAMFILES', ''), os.environ.get('PROGRAMFILES(X86)', ''), os.environ.get('LOCALAPPDATA', '')]:
        for rel in [r'Google\Chrome\Application\chrome.exe', r'Microsoft\Edge\Application\msedge.exe']:
            candidates.append(os.path.join(root, rel))
    candidates += [shutil.which(n) or '' for n in ['google-chrome', 'chromium', 'chromium-browser', 'chrome']]
    for path in candidates:
        if path and os.path.isfile(path):
            return path
    sys.exit('Không tìm thấy Chrome/Edge; đặt biến CHROME_PATH.')


class Report:
    def __init__(self):
        self.results = []

    def check(self, name, ok, detail=''):
        ok = bool(ok)
        self.results.append(ok)
        print(('  PASS ' if ok else '  FAIL ') + name + ('' if ok else f'  {detail}'), flush=True)
        return ok

    @staticmethod
    def info(name, text):
        print(f'  INFO {name}: {text}', flush=True)

    def finish(self, title):
        failed = len(self.results) - sum(self.results)
        print(f'== {title}: {sum(self.results)} PASS, {failed} FAIL', flush=True)
        return 0 if failed == 0 else 1


class Browser:
    def __init__(self, base):
        self.base = base.rstrip('/')
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        self.profile = tempfile.mkdtemp(prefix='tf-cdp-')
        self.chrome = subprocess.Popen([find_chrome(), '--headless=new', f'--remote-debugging-port={port}',
                                        f'--user-data-dir={self.profile}', '--no-first-run', 'about:blank'],
                                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.errors, self.paused, self.requests, self.responses = [], [], [], []
        self.seq = 0
        for _ in range(50):
            try:
                url = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json/version', timeout=1))['webSocketDebuggerUrl']
                break
            except Exception:
                time.sleep(0.2)
        else:
            self.close()
            sys.exit('Không kết nối được Chrome.')
        self.ws = websocket.create_connection(url, timeout=60, suppress_origin=True)

    def close(self):
        try: self.ws.close()
        except Exception: pass
        self.chrome.terminate()
        try: self.chrome.wait(15)
        except Exception: self.chrome.kill()
        shutil.rmtree(self.profile, ignore_errors=True)

    def send(self, method, params=None, sid=None):
        self.seq += 1
        mid = self.seq
        message = {'id': mid, 'method': method, 'params': params or {}}
        if sid: message['sessionId'] = sid
        self.ws.send(json.dumps(message))
        while True:
            data = json.loads(self.ws.recv())
            if data.get('id') == mid:
                if 'error' in data: raise RuntimeError(f'{method}: {data["error"]}')
                return data.get('result', {})
            name = data.get('method')
            params = data.get('params', {})
            if name == 'Fetch.requestPaused':
                self.paused.append((data['sessionId'], params['requestId']))
            elif name == 'Network.requestWillBeSent':
                # wallTime là thời điểm trình duyệt thật sự gửi request, không phụ thuộc lúc test đọc sự kiện này.
                self.requests.append({'sid': data['sessionId'], 'id': params['requestId'], 'url': params['request']['url'],
                                      'method': params['request']['method'], 't': params.get('wallTime', time.time())})
            elif name == 'Network.responseReceived':
                self.responses.append({'sid': data['sessionId'], 'id': params['requestId'], 'url': params['response']['url'], 'status': params['response']['status']})
            elif name == 'Runtime.exceptionThrown':
                self.errors.append(params['exceptionDetails'].get('exception', {}).get('description', 'exception'))

    def page(self, init_script=None):
        ctx = self.send('Target.createBrowserContext')['browserContextId']
        tid = self.send('Target.createTarget', {'url': 'about:blank', 'browserContextId': ctx})['targetId']
        sid = self.send('Target.attachToTarget', {'targetId': tid, 'flatten': True})['sessionId']
        self.send('Runtime.enable', sid=sid); self.send('Page.enable', sid=sid); self.send('Network.enable', {}, sid)
        if init_script:
            self.send('Page.addScriptToEvaluateOnNewDocument', {'source': init_script}, sid)
        return sid

    def ev(self, sid, expression):
        result = self.send('Runtime.evaluate', {'expression': expression, 'returnByValue': True, 'awaitPromise': True}, sid)
        if 'exceptionDetails' in result: raise RuntimeError(result['exceptionDetails'].get('text'))
        return result['result'].get('value')

    def pump(self, sid):
        """Đọc nốt các sự kiện mạng đang chờ trong websocket."""
        self.ev(sid, '1')

    def wait(self, sid, expression, timeout=25):
        end = time.time() + timeout
        while time.time() < end:
            try:
                if self.ev(sid, expression): return True
            except Exception: pass
            time.sleep(0.25)
        return False

    def goto(self, sid, path):
        self.send('Page.navigate', {'url': self.base + path}, sid)
        time.sleep(0.3)
        self.wait(sid, "document.readyState === 'complete'")

    def login(self, sid, user, password):
        self.goto(sid, '/staff/login.php')
        self.ev(sid, f"""document.querySelector('#staff-username').value={json.dumps(user)};
            document.querySelector('#staff-password').value={json.dumps(password)}; document.querySelector('form').requestSubmit(); true""")
        self.wait(sid, "location.pathname.endsWith('dashboard.php')")

    def requests_from(self, sid, since_index, needle='table-events.php'):
        return [r for r in self.requests[since_index:] if r['sid'] == sid and needle in r['url']]


LIVE = "document.querySelector('[data-staff-connection]')?.dataset.state === 'connected'"


class Scenario:
    """Admin demo đăng nhập sẵn ở trang D, dùng để tạo sự kiện nghiệp vụ thật (đổi trạng thái bàn QT-03 của HCM01)."""

    def __init__(self, browser):
        self.b = browser
        self.D = browser.page()
        browser.login(self.D, 'admin_demo', 'AdminDemo@123')
        browser.goto(self.D, '/staff/tables.php')
        browser.wait(self.D, "!!document.querySelector('[name=branch_id] option[value=\"1\"]')")
        self.tid = browser.ev(self.D, "TableFlowAPI.get('staff/tables.php', {branch_id: 1}).then(t => t.find(x => x.table_number === 'QT-03').id)")

    def toggle(self, times=1):
        for _ in range(times):
            self.b.ev(self.D, f"""TableFlowAPI.get('staff/tables.php', {{branch_id: 1}}).then(t => {{ const x = t.find(y => y.id === {self.tid});
                return TableFlowAPI.patch('staff/tables.php', {{physical_status: x.physical_status === 'available' ? 'out_of_service' : 'available'}}, {{query: {{branch_id: 1, id: {self.tid}}}}}); }}).then(() => true)""")

    def toggle_many(self, n):
        self.b.ev(self.D, f"""(async () => {{ const t = await TableFlowAPI.get('staff/tables.php', {{branch_id: 1}});
            let cur = t.find(y => y.id === {self.tid}).physical_status;
            for (let i = 0; i < {n}; i++) {{ cur = cur === 'available' ? 'out_of_service' : 'available';
                await TableFlowAPI.patch('staff/tables.php', {{physical_status: cur}}, {{query: {{branch_id: 1, id: {self.tid}}}}}); }}
            return true; }})()""")

    def cursor(self):
        return self.b.ev(self.D, "TableFlowAPI.get('staff/table-events.php', {branch_id: 1, bootstrap: 1}).then(d => d.next_since_id)")

    def all_ids(self, since):
        """ID mọi sự kiện của HCM01 sau `since`, đọc hết các lô 100."""
        return self.b.ev(self.D, f"""(async () => {{ let c = {since}, ids = [];
            for (;;) {{ const d = await TableFlowAPI.get('staff/table-events.php', {{branch_id: 1, since_id: c}}, {{timeout: 30000}});
                ids.push(...d.events.map(e => e.id)); c = d.next_since_id; if (!d.has_more) return ids; }} }})()""")

    def stored(self, sid, branch=1):
        return self.b.ev(sid, f"""(() => {{ const k = Object.keys(sessionStorage).find(k => k.startsWith('tableflow.staff.notifications.') && k.endsWith('.{branch}'));
            return k ? JSON.parse(sessionStorage[k]) : null; }})()""")

    def shown_ids(self, sid, since=0):
        """ID thông báo đang lưu của trang `sid`, tăng dần."""
        return self.b.ev(sid, f"""Object.keys(sessionStorage).filter(k => k.startsWith('tableflow.staff.notifications.'))
            .flatMap(k => JSON.parse(sessionStorage[k]).items.map(i => i.id)).filter(id => id > {since}).reverse()""")

    def settle(self, sid, since, expected, seconds=15):
        end = time.time() + seconds
        while time.time() < end and self.shown_ids(sid, since) != expected:
            time.sleep(0.3)
        time.sleep(1.5)
        return self.shown_ids(sid, since)

    def transition(self, sid, path, make_events):
        """Chuyển trang, giữ request sự kiện đầu tiên của trang mới, gọi make_events() trong lúc đó, rồi thả request."""
        b = self.b
        b.paused.clear()
        b.send('Fetch.enable', {'patterns': [{'urlPattern': '*table-events.php*', 'requestStage': 'Request'}]}, sid)
        b.send('Page.navigate', {'url': b.base + path}, sid)
        end = time.time() + 20
        while not b.paused and time.time() < end:
            b.pump(self.D); time.sleep(0.1)
        held = bool(b.paused)
        make_events()
        for paused_sid, request_id in list(b.paused):
            b.send('Fetch.continueRequest', {'requestId': request_id}, paused_sid)
        b.send('Fetch.disable', {}, sid)
        b.wait(sid, LIVE)
        return held

    def choose_branch(self, value):
        self.b.ev(self.D, f"(() => {{ const s = document.querySelector('[name=branch_id]'); s.value = '{value}'; s.dispatchEvent(new Event('change', {{ bubbles: true }})); return true; }})()")
