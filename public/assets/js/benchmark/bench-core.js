/* Lõi đo dùng chung cho Reload, Fetch và Long Polling. Quy ước: docs/BENCHMARK_PROTOCOL.md */
(() => {
    'use strict';

    const api = window.TableFlowAPI;
    const config = JSON.parse(document.querySelector('#bench-config').textContent);
    const channelName = `tableflow-bench-v${config.protocol_version}`;
    const armedKey = `${channelName}:armed`;
    const windowKey = `${channelName}:window`;
    const NA = 'NA';   // ô không áp dụng hoặc chưa có; không ghi 0 thay cho NA

    const columns = [
        'run_id', 'timestamp_utc', 'operator', 'commit_hash', 'group', 'phase', 'method', 'block', 'seq', 'cache',
        'network', 'branch_id', 'table_number', 'from_status', 'to_status', 'trigger', 'request_count',
        'har_request_count', 'start_epoch_ms', 'end_epoch_ms', 'transferred_bytes', 'resource_bytes', 'doc_or_snapshot_ttfb_ms', 'event_ttfb_raw_ms', 'hold_ms',
        'server_react_ms', 'connect_ms', 'update_total_ms', 'dom_ms', 'mutation_records', 'nodes_added',
        'nodes_removed', 'cards_kept', 'document_replaced', 'ui_state_kept', 't0_epoch_ms', 't1_epoch_ms',
        'detect_ms', 'event_id', 'timeouts', 'window_ms', 'inflight_at_end', 'clock_offset_ms', 'snapshot_hash',
        'valid', 'exclude_reason', 'evidence_file',
    ];

    // Bộ đệm mặc định 250 mục sẽ đầy khi chạy chuỗi dài.
    performance.setResourceTimingBufferSize(5000);

    const round = value => Math.round(value * 1000) / 1000;
    const epoch = (time = performance.now()) => performance.timeOrigin + time;
    const clockOffset = () => Date.now() - epoch();
    const pause = ms => new Promise(resolve => setTimeout(resolve, ms));

    // ---- Snapshot và DOM ---------------------------------------------------------------

    // Cùng nguồn snapshot cho mọi phương pháp: Customer API của TV1.
    function snapshot(signal) {
        return api.get('customer/tables.php', { branch_id: config.branch_id }, { signal });
    }

    const labels = {
        available: 'Sẵn sàng', reserved: 'Có lượt đặt', occupied: 'Đang phục vụ',
        cleaning: 'Đang dọn', out_of_service: 'Ngừng phục vụ',
    };
    const fields = ['number', 'area', 'capacity', 'fee', 'status'];

    function cardText(table) {
        return {
            number: table.table_number,
            area: table.area_name,
            capacity: `${table.capacity} chỗ`,
            fee: table.vip_rate > 0 ? `Phụ phí ${table.vip_rate}%` : 'Không phụ phí',
            status: labels[table.display_status],
        };
    }

    // Phải khớp bench_render_tables() trong backend/views/benchmark_page.php.
    function createCard(table) {
        const card = document.createElement('li');
        card.className = 'tf-card bench-table';
        card.dataset.tableId = table.id;
        card.dataset.status = table.display_status;
        const text = cardText(table);
        for (const field of fields) {
            const node = document.createElement(field === 'number' ? 'strong' : 'span');
            node.dataset.field = field;
            if (field === 'status') node.className = `tf-status tf-status--${table.display_status}`;
            node.textContent = text[field];
            card.append(node);
        }
        return card;
    }

    function updateCard(card, table) {
        const text = cardText(table);
        for (const field of fields) {
            const node = card.querySelector(`[data-field="${field}"]`);
            if (node.textContent !== text[field]) node.textContent = text[field];
        }
        if (card.dataset.status !== table.display_status) {
            card.dataset.status = table.display_status;
            card.querySelector('[data-field="status"]').className = `tf-status tf-status--${table.display_status}`;
        }
    }

    // Render theo khóa table_id: chỉ đụng vào thẻ thay đổi. Fetch và Long Polling đều dùng hàm này.
    function render(list, tables) {
        const before = new Set(list.children);
        const observer = new MutationObserver(() => {});
        observer.observe(list, { childList: true, subtree: true, attributes: true, characterData: true });

        const started = performance.now();
        const cards = new Map([...list.children].map(card => [Number(card.dataset.tableId), card]));
        let position = list.firstElementChild;
        for (const table of tables) {
            let card = cards.get(table.id);
            if (card) {
                updateCard(card, table);
                cards.delete(table.id);
            } else {
                card = createCard(table);
            }
            if (card === position) position = position.nextElementSibling;
            else list.insertBefore(card, position);
        }
        for (const card of cards.values()) card.remove();
        const ended = performance.now();

        const records = observer.takeRecords();
        observer.disconnect();
        performance.measure('bench:dom', { start: started, end: ended });
        return {
            ended,
            dom_ms: round(ended - started),
            mutation_records: records.length,
            nodes_added: records.reduce((sum, record) => sum + record.addedNodes.length, 0),
            nodes_removed: records.reduce((sum, record) => sum + record.removedNodes.length, 0),
            cards_kept: [...list.children].filter(card => before.has(card)).length,
        };
    }

    // Dấu vân tay của nội dung ĐANG HIỂN THỊ (FNV-1a 32 bit). Dùng để kiểm tra ba trang
    // hiển thị giống nhau, không phải để bảo mật.
    function hashDom(list) {
        const content = [...list.children].map(card => [card.dataset.tableId, card.dataset.status,
            ...[...card.children].map(node => node.textContent)].join('|')).join('\n');
        let hash = 0x811c9dc5;
        for (const byte of new TextEncoder().encode(content)) {
            hash = Math.imul(hash ^ byte, 0x01000193) >>> 0;
        }
        return hash.toString(16).padStart(8, '0');
    }

    function hashTables(tables) {
        const list = document.createElement('ul');
        list.append(...tables.map(createCard));
        return hashDom(list);
    }

    // ---- Network -----------------------------------------------------------------------

    // Mục Resource Timing xuất hiện hơi trễ sau khi fetch xong, nên chờ ngắn.
    // Gọi hàm này SAU khi DOM đã cập nhật để không làm chậm phần được đo.
    async function takeResource(path, notBefore) {
        for (let attempt = 0; attempt < 40; attempt++) {
            const entry = performance.getEntriesByType('resource')
                .find(item => item.startTime >= notBefore && new URL(item.name).pathname.endsWith(`/api/${path}`));
            if (entry) return entry;
            await pause(25);
        }
        throw new Error(`Không có Resource Timing cho ${path}.`);
    }

    // entry là PerformanceResourceTiming hoặc PerformanceNavigationTiming.
    function timing(entry) {
        return {
            ttfb_ms: round(entry.responseStart - entry.requestStart),
            connect_ms: round(entry.connectEnd - entry.connectStart),
            resource_bytes: entry.decodedBodySize,
        };
    }

    // Đếm request HOÀN THÀNH trong khoảng [start, end] (epoch ms) của document hiện tại.
    // Chỉ để đối chiếu: số request và số byte chính thức lấy từ HAR (har_request_count, transferred_bytes).
    // transferSize ở đây chỉ dùng để phân loại, không dùng làm số byte:
    //   0 = lấy từ cache, không qua mạng; 304 = qua mạng nhưng không truyền body; còn lại = có truyền body.
    function countRequests(start, end) {
        const total = { request_count: 0, resource_bytes: 0 };
        for (const entry of [...performance.getEntriesByType('navigation'), ...performance.getEntriesByType('resource')]) {
            if (entry.name.startsWith('data:') || !entry.responseEnd) continue;
            const ended = epoch(entry.responseEnd);
            if (ended < start || ended > end || entry.transferSize === 0) continue;
            total.request_count++;
            const notModified = entry.deliveryType === 'cache' || entry.transferSize < entry.encodedBodySize;
            if (!notModified) total.resource_bytes += entry.decodedBodySize;
        }
        return total;
    }

    // ---- Giao tiếp với trang điều khiển --------------------------------------------------

    function read(key) {
        try { return JSON.parse(sessionStorage.getItem(key)); } catch { return null; }
    }
    function write(key, value) {
        if (value === null) sessionStorage.removeItem(key);
        else sessionStorage.setItem(key, JSON.stringify(value));
    }

    function newRow(run, values = {}) {
        const row = Object.fromEntries(columns.map(name => [name, NA]));
        return Object.assign(row, {
            run_id: run.run_id, timestamp_utc: new Date().toISOString(), operator: run.operator,
            commit_hash: run.commit_hash, group: run.group, phase: run.phase, method: run.method,
            block: run.block, seq: run.seq, cache: run.cache, network: run.network,
            branch_id: config.branch_id, table_number: config.table_number,
            from_status: config.from_status, to_status: config.to_status,
            valid: 1, exclude_reason: '', evidence_file: '',
        }, values);
    }

    function exclude(row, reason) {
        row.valid = 0;
        row.exclude_reason = [row.exclude_reason, reason].filter(Boolean).join(';');
    }

    /*
     * Phía quan sát. method: 'reload' | 'fetch' | 'long_polling'.
     *   onStart(run): bắt đầu một mẫu hoặc một cửa sổ, để đặt lại bộ đếm riêng.
     *   onReset(): đưa trang về trạng thái đầu, KHÔNG tính vào mẫu đo.
     *   windowValues(): số liệu riêng khi cửa sổ B2/B3 kết thúc.
     * Lượt đang chờ được giữ trong sessionStorage vì Reload thay cả document.
     */
    function createObserver({ method, list, onStart = () => {}, onReset = async () => {}, windowValues = () => ({}) }) {
        const channel = new BroadcastChannel(channelName);
        const probe = document.querySelector('[data-bench-probe]');
        const send = message => channel.postMessage({ ...message, method });
        const own = saved => (saved?.run.method === method ? saved : null);
        let armed = own(read(armedKey));
        let windowRun = own(read(windowKey));
        let windowTimer;
        let leaving = false;

        const uiState = () => JSON.stringify({
            value: probe.value, focused: document.activeElement === probe,
            caret: probe.selectionStart, scroll: Math.round(scrollY),
        });
        const isHidden = () => document.visibilityState !== 'visible';

        // Cửa sổ bị ẩn thì trình duyệt làm chậm timer, nên mẫu đó bị loại.
        // Rời trang để reload cũng phát visibilitychange, nhưng pagehide đến trước nên phân biệt được.
        document.addEventListener('visibilitychange', () => {
            if (leaving || !isHidden()) return;
            if (armed) { armed.hidden = true; write(armedKey, armed); }
            if (windowRun) { windowRun.hidden = true; write(windowKey, windowRun); }
        });

        function arm(run) {
            probe.value = run.run_id;
            probe.focus({ preventScroll: true });
            probe.setSelectionRange(1, 1);
            scrollTo(0, 120);
            armed = { run, ui: uiState(), timeOrigin: performance.timeOrigin, start_epoch: epoch(), hidden: isHidden() };
            write(armedKey, armed);
            onStart(run);
            send({ type: 'armed', run_id: run.run_id, hash: hashDom(list), hidden: armed.hidden });
        }

        // Gửi kết quả một mẫu. values: số liệu riêng của phương pháp, được ưu tiên hơn số lõi tự điền.
        // Khoảng đo từ lúc arm tới lúc report. start_epoch_ms của phương pháp chỉ được thu hẹp khoảng này,
        // không nới về trước lúc arm, để không cộng nhầm request của lượt trước.
        function report(values = {}) {
            if (!armed) return;
            const start = Math.max(armed.start_epoch, values.start_epoch_ms ?? 0);
            const end = epoch();
            const row = newRow(armed.run, { clock_offset_ms: round(clockOffset()), snapshot_hash: hashDom(list),
                ...countRequests(start, end), ...values, start_epoch_ms: round(start), end_epoch_ms: round(end) });
            row.document_replaced = performance.timeOrigin === armed.timeOrigin ? 0 : 1;
            row.ui_state_kept = uiState() === armed.ui ? 1 : 0;
            if (armed.hidden) exclude(row, 'window_hidden');
            armed = null;
            write(armedKey, null);
            send({ type: 'row', row });
        }

        // Cửa sổ B2/B3: cộng dồn qua nhiều document để Reload đo được như hai cách còn lại.
        // Tính request HOÀN THÀNH trong cửa sổ. Request chờ của Long Polling đang dở lúc mở cửa sổ
        // được tính, lúc đóng cửa sổ thì không, nên tổng không bị thiếu ở cả hai đầu.
        function addRequests() {
            const counted = countRequests(windowRun.start_epoch, windowRun.end_epoch);
            windowRun.request_count += counted.request_count;
            windowRun.resource_bytes += counted.resource_bytes;
        }

        function finishWindow() {
            addRequests();
            const ended = windowRun;
            windowRun = null;
            write(windowKey, null);
            const row = newRow(ended.run, {
                trigger: method === 'long_polling' ? 'event' : 'user',
                request_count: ended.request_count, resource_bytes: ended.resource_bytes,
                start_epoch_ms: round(ended.start_epoch), end_epoch_ms: round(ended.end_epoch),
                window_ms: round(ended.end_epoch - ended.start_epoch), t1_epoch_ms: ended.t1 ?? NA,
                clock_offset_ms: round(clockOffset()), snapshot_hash: hashDom(list), ...windowValues(),
            });
            if (ended.hidden) exclude(row, 'window_hidden');
            if (ended.run.group === 'B2' && ended.t1 === null) exclude(row, 'change_not_seen');
            send({ type: 'row', row });
        }

        function scheduleWindow() {
            windowTimer = setTimeout(finishWindow, Math.max(0, windowRun.end_epoch - epoch()));
        }

        function startWindow(run, duration) {
            const start = epoch();
            windowRun = { run, start_epoch: start, end_epoch: start + duration,
                request_count: 0, resource_bytes: 0, t1: null, hidden: isHidden() };
            write(windowKey, windowRun);
            onStart(run);
            scheduleWindow();
            send({ type: 'armed', run_id: run.run_id, hash: hashDom(list), hidden: windowRun.hidden });
        }

        // Mỗi phương pháp gọi sau mỗi lần DOM được cập nhật (Reload: sau khi trang tải xong).
        function domUpdated(time = performance.now()) {
            if (windowRun?.run.group !== 'B2' || windowRun.t1 !== null) return;
            const card = list.querySelector(`[data-table-id="${windowRun.run.table_id}"]`);
            if (card?.dataset.status !== config.to_status) return;
            windowRun.t1 = round(epoch(time));
            write(windowKey, windowRun);
        }

        addEventListener('pagehide', () => {
            leaving = true;
            if (!windowRun) return;
            addRequests();
            write(windowKey, windowRun);
        });

        channel.onmessage = async ({ data }) => {
            if (data.type === 'ping') send({ type: 'ready' });
            if (data.target !== method) return;
            if (data.type === 'arm') arm(data.run);
            if (data.type === 'window') startWindow(data.run, data.duration);
            if (data.type === 'reset') {
                clearTimeout(windowTimer);
                armed = windowRun = null;
                write(armedKey, null);
                write(windowKey, null);
                try { await onReset(); } catch (error) { showError(explain(error)); }
                send({ type: 'reset_done', run_id: data.run_id, hash: hashDom(list) });
            }
        };
        if (windowRun) scheduleWindow();

        return Object.freeze({
            ready: () => send({ type: 'ready' }),
            get run() { return armed?.run ?? null; },
            get sampling() { return armed !== null; },
            report,
            domUpdated,
        });
    }

    // ---- Tiện ích giao diện --------------------------------------------------------------

    function csv(rows) {
        const cell = value => {
            let text = String(value ?? '');
            // Ô do người dùng nhập không được biến thành công thức khi mở bằng Excel.
            if (typeof value === 'string' && /^[=+@-]/.test(text)) text = `'${text}`;
            return /[",\r\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text;
        };
        return [columns, ...rows.map(row => columns.map(name => row[name]))]
            .map(line => line.map(cell).join(',')).join('\r\n') + '\r\n';
    }

    function showFacts(values) {
        const box = document.querySelector('[data-bench-facts]');
        box.replaceChildren(...Object.entries(values).map(([name, value]) => {
            const group = document.createElement('div');
            const term = document.createElement('dt');
            const detail = document.createElement('dd');
            term.textContent = name;
            detail.textContent = value;
            group.append(term, detail);
            return group;
        }));
    }

    function showError(message = '') {
        const box = document.querySelector('[data-bench-error]');
        box.textContent = message;
        box.hidden = message === '';
    }

    function explain(error) {
        if (error.status === 404 && error.code === 'INVALID_JSON_RESPONSE') {
            return 'Thiếu phụ thuộc: nhánh này chưa có API customer/tables.php của TV1.';
        }
        if (error.status === 401) return 'Phiên đăng nhập đã kết thúc. Hãy đăng nhập lại.';
        return error.message;
    }

    window.TableFlowBench = Object.freeze({
        config, columns, NA, channelName, round, epoch, clockOffset, pause, snapshot, render, hashDom, hashTables,
        takeResource, timing, exclude, createObserver, csv, showFacts, showError, explain,
    });
})();
