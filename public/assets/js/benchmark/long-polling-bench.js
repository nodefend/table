/* Trang quan sát Long Polling: chờ event -> GET snapshot -> render theo khóa. Không setInterval, không reload. */
(() => {
    'use strict';

    const bench = window.TableFlowBench;
    const api = window.TableFlowAPI;
    const list = document.querySelector('[data-bench-list]');
    const connection = document.querySelector('[data-bench-connection]');
    const facts = { 'Request đang chờ': 0, 'Số lần timeout rỗng': 0, 'Event gần nhất': '—', 'DOM xong lúc': '—',
        'Thẻ giữ nguyên': '—', 'document tải lúc': new Date(performance.timeOrigin).toLocaleTimeString('vi-VN') };

    const states = { connecting: 'Đang kết nối', connected: 'Đang chờ sự kiện', reconnecting: 'Mất kết nối, đang thử lại', stopped: 'Đã dừng' };
    let pollStart = 0;      // thời điểm gửi request chờ hiện tại
    let waiting = false;    // request chờ chưa có kết quả
    let timeouts = 0;
    let timeoutsAtStart = 0;
    let waitersForReset = [];

    const observer = bench.createObserver({
        method: 'long_polling',
        list,
        onStart: () => { timeoutsAtStart = timeouts; },
        // Trang tự về trạng thái đầu khi event của lần PATCH ngược tới; chỉ cần chờ điều đó.
        onReset: () => isInitial() ? undefined : new Promise(resolve => waitersForReset.push(resolve)),
        windowValues: () => ({ timeouts: timeouts - timeoutsAtStart, inflight_at_end: waiting ? 1 : 0 }),
    });

    const cardStatus = () => [...list.children].find(card =>
        card.firstElementChild.textContent === bench.config.table_number)?.dataset.status;
    const isInitial = () => cardStatus() === bench.config.from_status;

    function show() {
        facts['Request đang chờ'] = waiting ? 1 : 0;
        facts['Số lần timeout rỗng'] = timeouts;
        bench.showFacts(facts);
    }

    async function refresh(signal) {
        const requestedAt = performance.now();
        const tables = await bench.snapshot(signal);
        if (signal.aborted) return null;
        const dom = bench.render(list, tables);
        observer.domUpdated(dom.ended);
        facts['DOM xong lúc'] = new Date(bench.epoch(dom.ended)).toLocaleTimeString('vi-VN');
        facts['Thẻ giữ nguyên'] = `${dom.cards_kept}/${list.children.length}`;
        bench.showError();
        if (isInitial()) {
            waitersForReset.forEach(resolve => resolve());
            waitersForReset = [];
        }
        show();
        return { requestedAt, dom };
    }

    // created_at của server có 6 chữ số lẻ; Date chỉ giữ 3 nên cộng phần micro giây còn lại.
    function serverEpoch(text) {
        const micro = /\.\d{3}(\d{3})Z$/.exec(text)?.[1] ?? '0';
        return Date.parse(text) + Number(micro) / 1000;
    }

    async function report(run, events, event, pollStartedAt, update, timeoutCount) {
        const reportFor = values => { if (observer.run?.run_id === run.run_id) observer.report(values); };
        try {
            const eventEntry = await bench.takeResource('staff/table-events.php', pollStartedAt);
            const snapshotEntry = await bench.takeResource('customer/tables.php', update.requestedAt);
            const eventTiming = bench.timing(eventEntry);
            const snapshotTiming = bench.timing(snapshotEntry);
            const created = serverEpoch(event.created_at);
            performance.measure('bench:update', { start: eventEntry.responseEnd, end: update.dom.ended });
            const row = {
                trigger: 'event',
                // Nếu có lần timeout rỗng kết thúc giữa lúc arm và lúc đổi bàn, khoảng đo bắt đầu từ request chờ
                // đã mang event về. Nhờ đó lõi đếm đúng event + snapshot.
                start_epoch_ms: bench.round(bench.epoch(eventEntry.startTime)),
                doc_or_snapshot_ttfb_ms: snapshotTiming.ttfb_ms,
                // event_ttfb_raw = hold + server_react; không so ngang với TTFB của Reload/Fetch.
                event_ttfb_raw_ms: eventTiming.ttfb_ms,
                hold_ms: bench.round(created - bench.epoch(eventEntry.requestStart)),
                server_react_ms: bench.round(bench.epoch(eventEntry.responseStart) - created),
                connect_ms: bench.round(eventTiming.connect_ms + snapshotTiming.connect_ms),
                update_total_ms: bench.round(update.dom.ended - eventEntry.responseEnd),
                dom_ms: update.dom.dom_ms,
                mutation_records: update.dom.mutation_records,
                nodes_added: update.dom.nodes_added,
                nodes_removed: update.dom.nodes_removed,
                cards_kept: update.dom.cards_kept,
                t1_epoch_ms: bench.round(bench.epoch(update.dom.ended)),
                event_id: event.id,
                timeouts: timeoutCount,
            };
            if (events.length !== 1) Object.assign(row, { valid: 0, exclude_reason: 'unexpected_event' });
            reportFor(row);
        } catch {
            reportFor({ trigger: 'event', valid: 0, exclude_reason: 'missing_resource_timing' });
        }
    }

    api.startPolling({
        branchId: bench.config.branch_id,
        onSnapshot: ({ signal }) => refresh(signal),
        async onEvents(events, { signal }) {
            waiting = false;
            const pollStartedAt = pollStart;
            facts['Event gần nhất'] = `#${events.at(-1).id} ${events.at(-1).event_type}`;
            const run = observer.run;
            const update = await refresh(signal);
            if (!update || !run) return;
            const event = events.find(item => item.event_type === 'table.status_changed' &&
                item.payload.table_id === run.table_id && item.payload.physical_status === bench.config.to_status);
            if (event) report(run, events, event, pollStartedAt, update, timeouts - timeoutsAtStart);
            else observer.report({ trigger: 'event', valid: 0, exclude_reason: 'unexpected_event' });
        },
        onState(state) {
            // api.js báo 'connected' trước mỗi request chờ. Nếu request trước chưa từng
            // đi qua onEvents/onError thì nó đã kết thúc rỗng, tức là một lần timeout.
            if (state === 'connected') {
                if (waiting) timeouts++;
                waiting = true;
                pollStart = performance.now();
                observer.ready();
            } else {
                waiting = false;
            }
            connection.textContent = states[state];
            // Khi nhận 401, api.js dừng poll mà không gọi onError.
            const box = document.querySelector('[data-bench-error]');
            if (state === 'stopped' && box.hidden) bench.showError('Kết nối đã dừng. Hãy đăng nhập lại rồi tải lại trang.');
            show();
        },
        onError(error) {
            waiting = false;
            bench.showError(bench.explain(error));
            if (observer.sampling) observer.report({ trigger: 'event', valid: 0, exclude_reason: 'request_error' });
        },
    });
})();
