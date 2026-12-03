"""Test U1 mở rộng: nhiều sự kiện, lỗi xử lý thông báo, Admin qua trang thực đơn.

    python tests/staff/u1_cursor_extended.py <BASE_URL>

BASE_URL trỏ vào server chạy DB test đã nạp schema + seed + demo-today (xem cdp_harness.py). Mỗi lần chạy tạo thêm
khoảng 130 sự kiện và đổi trạng thái bàn QT-03; nạp lại DB test trước khi chạy lại.

Lỗi xử lý thông báo được gài bằng một đoạn script chạy trước trang: bọc receive() và setCursor() của staff-notifications.js
để ném exception theo cấu hình window.__nf (không sửa mã nguồn)."""
import sys, time
from cdp_harness import Browser, Report, Scenario, LIVE

BASE = sys.argv[1] if len(sys.argv) == 2 else sys.exit('Cách dùng: python tests/staff/u1_cursor_extended.py <BASE_URL>')
SECRET = 'SECRET-INTERNAL'   # nội dung exception cố ý; không được xuất hiện trên giao diện

HOOK = """(() => { let real; Object.defineProperty(window, 'createStaffNotifications', { configurable: true,
    set(f) { real = f; },
    get() { return real && ((...a) => { const o = real(...a); const receive = o.receive, setCursor = o.setCursor;
        const mode = () => window.__nf || {};
        o.receive = (...x) => { const m = mode();
            if (m.always || m.before > 0) { if (m.before > 0) m.before--; throw new Error('SECRET-INTERNAL receive'); }
            const out = receive(...x);
            if (m.after > 0) { m.after--; throw new Error('SECRET-INTERNAL after'); }
            return out; };
        o.setCursor = (...x) => { const m = mode(); if (m.cursor > 0) { m.cursor--; throw new Error('SECRET-INTERNAL cursor'); } return setCursor(...x); };
        return o; }); } }); })()"""

browser = Browser(BASE)
report = Report()
check, info = report.check, report.info
code = 1
try:
    s = Scenario(browser)
    b, D = browser, s.D

    def page_text(sid):
        return b.ev(sid, "document.body.innerText")

    def error_box(sid):
        return b.ev(sid, "document.querySelector('[data-staff-error]')?.textContent || ''")

    def state_of(sid):
        return b.ev(sid, "document.querySelector('[data-staff-connection]')?.dataset.state")

    def login_page(sid, user='staff_demo', password='StaffDemo@123', clear=True):
        b.login(sid, user, password)
        b.goto(sid, '/staff/tables.php'); b.wait(sid, LIVE)
        if clear:
            b.ev(sid, 'sessionStorage.clear(); true')
            b.goto(sid, '/staff/tables.php'); b.wait(sid, LIVE)
        time.sleep(0.5)

    def set_nf(sid, **fields):
        b.ev(sid, f"window.__nf = {fields!r}".replace('True', 'true').replace('False', 'false') + '; true')

    print('--- U1 mở rộng trên:', BASE, flush=True)
    errors_at_start = len(b.errors)

    # ===== U1-A: hơn 100 sự kiện trong khoảng gián đoạn polling =====
    print('== U1-A: 120 sự kiện trong lúc chuyển trang', flush=True)
    A = b.page()
    b.login(A, 'staff_demo', 'StaffDemo@123')
    b.goto(A, '/staff/tables.php'); b.wait(A, LIVE); b.ev(A, 'sessionStorage.clear(); true')
    b.goto(A, '/staff/tables.php'); b.wait(A, LIVE); time.sleep(0.5)
    start = s.cursor(); mark = len(b.requests)
    check('   (giữ được request sự kiện đầu tiên và tạo 120 sự kiện)', s.transition(A, '/staff/reservations.php', lambda: s.toggle_many(120)))
    expected = s.all_ids(start)
    end = time.time() + 20
    while time.time() < end and (s.stored(A) or {}).get('cursor') != (expected[-1] if expected else None):
        time.sleep(0.3); b.pump(A)
    state = s.stored(A) or {}
    shown = [i['id'] for i in state.get('items', [])]
    since_values = [r['url'].split('since_id=')[1].split('&')[0] for r in b.requests_from(A, mark) if 'since_id=' in r['url']]
    check('U1-A1 Server ghi đủ 120 sự kiện trong khoảng gián đoạn', len(expected) == 120, len(expected))
    check('U1-A2 Cursor đã lưu = sự kiện cuối (đọc hết cả hai lô, không dừng ở lô 100)', state.get('cursor') == (expected[-1] if expected else None), (state.get('cursor'), expected[-1:]))
    check('U1-A3 Danh sách giữ 30 thông báo mới nhất, không trùng, đúng thứ tự', shown == expected[-30:][::-1], {'so_luong': len(shown), 'dau': shown[:3]})
    check('U1-A4 Trang mới poll từ cursor cũ, không bootstrap, lấy lô thứ hai ngay',
          since_values[:1] == [str(start)] and str(expected[99]) in since_values
          and not any('bootstrap' in r['url'] for r in b.requests_from(A, mark)), since_values[:5])
    info('Số chưa đọc hiển thị', f"{state.get('unread')} (danh sách giữ {len(shown)})")

    # ===== U1-B: receive()/setCursor() ném exception =====
    print('== U1-B: lỗi xử lý thông báo ở trình duyệt', flush=True)
    R = b.page(HOOK)
    login_page(R)

    # B1. Lỗi một lần rồi phục hồi
    start = s.cursor(); set_nf(R, before=1); s.toggle(1)
    expected = s.all_ids(start); got = s.settle(R, start, expected)
    state = s.stored(R) or {}
    check('U1-B1 receive() lỗi một lần: thử lại, thông báo hiện đủ một lần, cursor tiến đúng', got == expected and state.get('cursor') == expected[-1],
          {'server': expected, 'hien_thi': got, 'cursor': state.get('cursor')})
    check('U1-B1b Không lộ nội dung exception ra giao diện; kết nối vẫn mở', SECRET not in page_text(R) and error_box(R) == '' and state_of(R) == 'connected',
          {'loi': error_box(R), 'state': state_of(R)})

    # B2. Lỗi ở sự kiện thứ nhất, sự kiện thứ hai xuất hiện trong lúc đang thử lại: không mất sự kiện nào
    start = s.cursor(); set_nf(R, before=2); s.toggle(1); time.sleep(1.5); s.toggle(1)
    expected = s.all_ids(start); got = s.settle(R, start, expected, 25)
    check('U1-B2 Lỗi ở sự kiện đầu, sự kiện sau đến khi đang thử lại: cả hai hiện đủ, đúng thứ tự, không lặp', len(expected) == 2 and got == expected,
          {'server': expected, 'hien_thi': got})

    # B3. Chuyển trang ngay sau khi lỗi: trang kế nhận lại sự kiện (cursor chưa tiến)
    start = s.cursor(); before_cursor = (s.stored(R) or {}).get('cursor'); set_nf(R, always=True); s.toggle(1); time.sleep(1.5)
    check('   (cursor lưu chưa tiến trong lúc đang lỗi)', (s.stored(R) or {}).get('cursor') == before_cursor, ((s.stored(R) or {}).get('cursor'), before_cursor))
    b.goto(R, '/staff/dashboard.php'); b.wait(R, LIVE)
    expected = s.all_ids(start); got = s.settle(R, start, expected)
    check('U1-B3 Chuyển trang ngay sau lỗi: trang kế nhận đủ sự kiện, không lặp', len(expected) == 1 and got == expected, {'server': expected, 'hien_thi': got})

    # B4. Lỗi liên tục: thử lại có kiểm soát, cursor không tiến, không vòng lặp nóng, rồi tự phục hồi
    b.goto(R, '/staff/tables.php'); b.wait(R, LIVE); time.sleep(0.5)
    start = s.cursor(); before_cursor = (s.stored(R) or {}).get('cursor'); set_nf(R, always=True)
    mark = len(b.requests); s.toggle(1)
    t0 = time.time()
    while time.time() - t0 < 24:
        b.pump(R); time.sleep(0.5)
    calls = b.requests_from(R, mark)
    stamps = [r['t'] for r in calls]
    gaps = [round(y - x, 1) for x, y in zip(stamps, stamps[1:])]
    check('U1-B4a Lỗi liên tục 24 giây: từ 3 đến 9 request (backoff 1, 2, 4, 8 giây), không vòng lặp nóng', 3 <= len(calls) <= 9 and all(g >= 0.9 for g in gaps[1:]), {'so_request': len(calls), 'khoang_cach': gaps})
    check('U1-B4b Cursor lưu không tiến, chưa có thông báo nào, không lộ exception', (s.stored(R) or {}).get('cursor') == before_cursor
          and s.shown_ids(R, start) == [] and SECRET not in page_text(R) and error_box(R) == '', {'cursor': (s.stored(R) or {}).get('cursor'), 'truoc': before_cursor})
    set_nf(R, always=False)
    expected = s.all_ids(start); got = s.settle(R, start, expected, 30)
    check('U1-B4c Hết lỗi: tự phục hồi trong tối đa 15 giây, thông báo hiện đúng một lần', got == expected and (s.stored(R) or {}).get('cursor') == expected[-1], {'server': expected, 'hien_thi': got})

    # B5. Lỗi sau khi thông báo đã được lưu (xử lý một phần): thử lại không hiển thị trùng, không đếm chưa đọc hai lần
    start = s.cursor(); unread_before = (s.stored(R) or {}).get('unread', 0); set_nf(R, after=1); s.toggle(1)
    expected = s.all_ids(start); got = s.settle(R, start, expected)
    state = s.stored(R) or {}
    check('U1-B5 Lỗi sau khi đã lưu thông báo: thử lại không trùng, số chưa đọc tăng đúng 1', got == expected and state.get('unread') == unread_before + 1 and state.get('cursor') == expected[-1],
          {'server': expected, 'hien_thi': got, 'chua_doc': (unread_before, state.get('unread'))})

    # B6. Lỗi khi ghi cursor: thử lại, thông báo không trùng
    start = s.cursor(); unread_before = (s.stored(R) or {}).get('unread', 0); set_nf(R, cursor=1); s.toggle(1)
    expected = s.all_ids(start); got = s.settle(R, start, expected)
    state = s.stored(R) or {}
    check('U1-B6 Lỗi khi ghi cursor: thử lại, thông báo hiện một lần, cursor tiến đúng', got == expected and state.get('unread') == unread_before + 1 and state.get('cursor') == expected[-1],
          {'server': expected, 'hien_thi': got, 'cursor': state.get('cursor')})

    # B7. Đăng xuất trong lúc đang thử lại
    set_nf(R, always=True); s.toggle(1); time.sleep(1.5)
    b.ev(R, "document.querySelector('[data-staff-logout]').click(); true")
    check('U1-B7a Đăng xuất khi đang thử lại: về trang đăng nhập', b.wait(R, "location.pathname.endsWith('login.php')"))
    left = b.ev(R, "Object.keys(sessionStorage).filter(k => k.startsWith('tableflow.staff.'))")
    mark = len(b.requests); t0 = time.time()
    while time.time() - t0 < 6:
        b.pump(R); time.sleep(0.5)
    check('U1-B7b Sau đăng xuất: xóa mọi khóa thông báo và không còn request sự kiện nào', left == [] and not b.requests_from(R, mark), {'khoa': left, 'request': len(b.requests_from(R, mark))})

    # B8. Phiên hết hạn (server trả 401) trong lúc đang thử lại
    login_page(R)
    set_nf(R, always=True)
    b.paused.clear()
    b.send('Fetch.enable', {'patterns': [{'urlPattern': '*table-events.php*', 'requestStage': 'Request'}]}, R)
    s.toggle(1)
    expired = False; end = time.time() + 20
    while time.time() < end and not expired:
        b.pump(D)
        for sid, request_id in list(b.paused):
            body = '{"success":false,"message":"Het phien","error":{"code":"UNAUTHENTICATED","message":"Het phien"}}'
            import base64
            b.send('Fetch.fulfillRequest', {'requestId': request_id, 'responseCode': 401, 'responseHeaders': [{'name': 'Content-Type', 'value': 'application/json'}],
                                            'body': base64.b64encode(body.encode()).decode()}, sid)
            b.paused.remove((sid, request_id)); expired = True
        time.sleep(0.2)
    b.send('Fetch.disable', {}, R)
    check('U1-B8a Phiên hết hạn khi đang thử lại: về trang đăng nhập', expired and b.wait(R, "location.pathname.endsWith('login.php')"))
    left = b.ev(R, "Object.keys(sessionStorage).filter(k => k.startsWith('tableflow.staff.'))")
    mark = len(b.requests); t0 = time.time()
    while time.time() - t0 < 6:
        b.pump(R); time.sleep(0.5)
    check('U1-B8b Sau khi hết phiên: xóa thông báo đã lưu, không còn request sự kiện', left == [] and not b.requests_from(R, mark), {'khoa': left, 'request': len(b.requests_from(R, mark))})

    # ===== U1-C: Admin mở trang thực đơn rồi quay lại trang có chi nhánh =====
    print('== U1-C: Admin: trang có chi nhánh -> thực đơn -> trang có chi nhánh', flush=True)
    b.goto(D, '/staff/tables.php'); b.wait(D, "!!document.querySelector('[name=branch_id] option[value=\"2\"]')")
    s.choose_branch(1); b.wait(D, LIVE); time.sleep(0.5)
    start = s.cursor(); s.toggle(1); time.sleep(2); b.pump(D)
    cursor_before = (s.stored(D) or {}).get('cursor')
    b.goto(D, '/staff/menu.php'); b.wait(D, "document.readyState === 'complete'"); time.sleep(2)
    s.toggle(2); time.sleep(2)
    b.goto(D, '/staff/tables.php'); b.wait(D, "!!document.querySelector('[name=branch_id] option[value=\"2\"]')")
    mark = len(b.requests); s.choose_branch(1); b.wait(D, LIVE); time.sleep(3); b.pump(D)
    expected = s.all_ids(start); state = s.stored(D) or {}
    first = b.requests_from(D, mark)
    shown = [i['id'] for i in state.get('items', [])]
    check('U1-C1 Quay lại trang có chi nhánh: poll từ cursor đã lưu của chi nhánh, không bootstrap',
          first and f'since_id={cursor_before}' in first[0]['url'] and not any('bootstrap' in r['url'] for r in first), [r['url'] for r in first[:2]])
    check('U1-C2 Cả 3 sự kiện (1 trước, 2 lúc ở trang thực đơn) hiện đủ, không lặp', len(expected) == 3 and shown == expected[::-1], {'server': expected, 'hien_thi': shown})

    check('Không có lỗi JavaScript chưa bắt ngoài các lỗi cố ý', len(b.errors) == errors_at_start, b.errors[errors_at_start:][:3])
    code = report.finish('U1 mở rộng')
finally:
    browser.close()
sys.exit(code)
