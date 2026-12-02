/* Trang điều khiển: PATCH bàn qua Staff API thật, phát lệnh cho trang quan sát, gom kết quả thành CSV. */
(() => {
    'use strict';

    const bench = window.TableFlowBench;
    const api = window.TableFlowAPI;
    const { config } = bench;
    api.setCsrfToken(document.querySelector('meta[name="staff-csrf"]').content);

    const form = document.querySelector('[data-bench-form]');
    const startButton = document.querySelector('[data-start]');
    const stopButton = document.querySelector('[data-stop]');
    const restoreButton = document.querySelector('[data-restore]');
    const statusBox = document.querySelector('[data-status]');
    const logBox = document.querySelector('[data-log]');
    const storageKey = `${bench.channelName}:rows`;
    const channel = new BroadcastChannel(bench.channelName);
    let rows = loadRows();
    let running = false;
    let stopRequested = false;
    const waiters = new Set();

    function loadRows() {
        try { return JSON.parse(localStorage.getItem(storageKey)) ?? []; } catch { return []; }
    }
    function saveRows() {
        try { localStorage.setItem(storageKey, JSON.stringify(rows)); } catch { bench.showError('Không lưu được kết quả, hãy tải CSV ngay.'); }
        bench.showFacts({ 'Số dòng': rows.length, 'Hợp lệ': rows.filter(row => row.valid === 1).length });
    }
    function log(text) {
        const item = document.createElement('li');
        item.textContent = text;
        logBox.append(item);
        item.scrollIntoView({ block: 'nearest' });
    }

    channel.onmessage = ({ data }) => {
        if (data.type === 'ready' || data.type === 'armed') {
            const label = document.querySelector(`[data-ready="${data.method}"]`);
            if (label) label.textContent = 'đang mở';
        }
        for (const waiter of waiters) waiter(data);
    };

    function waitMessage(type, runId, timeout) {
        return new Promise((resolve, reject) => {
            const finish = () => { clearTimeout(timer); waiters.delete(check); };
            const check = data => {
                const id = data.row?.run_id ?? data.run_id;
                if (data.type !== type || id !== runId) return;
                finish();
                resolve(data);
            };
            const timer = setTimeout(() => { finish(); reject(new Error(`Trang quan sát không gửi "${type}" sau ${timeout / 1000} giây.`)); }, timeout);
            waiters.add(check);
        });
    }

    const setTable = (table, status) => api.patch('staff/tables.php', { physical_status: status },
        { query: { id: table.id, branch_id: config.branch_id } });

    async function baseline() {
        const tables = await bench.snapshot();
        const table = tables.find(item => item.table_number === config.table_number);
        if (!table || tables.length !== config.expected_tables) {
            throw new Error(`Dữ liệu không đúng kịch bản: cần ${config.expected_tables} bàn và có bàn ${config.table_number}.`);
        }
        if (table.physical_status !== config.from_status || table.display_status !== config.from_status) {
            throw new Error(`Bàn ${config.table_number} đang "${table.display_status}", không phải "${config.from_status}". Hãy khôi phục trước khi đo.`);
        }
        return { table, tables, hash: bench.hashTables(tables) };
    }

    function finalHash(base) {
        return bench.hashTables(base.tables.map(table => table.id === base.table.id
            ? { ...table, physical_status: config.to_status, display_status: config.to_status } : table));
    }

    // Mốc thời gian chéo cửa sổ chỉ dùng được khi đồng hồ của hai cửa sổ khớp nhau.
    function addDetection(row, t0) {
        const worst = Math.max(Math.abs(row.clock_offset_ms), Math.abs(bench.clockOffset()));
        row.clock_offset_ms = bench.round(worst);
        row.t0_epoch_ms = t0;
        if (row.method !== 'long_polling' || row.t1_epoch_ms === bench.NA) return;
        if (worst > config.max_clock_offset_ms) {
            // Chỉ loại các cột chéo cửa sổ; chi phí cập nhật của mẫu vẫn dùng được.
            row.t0_epoch_ms = row.t1_epoch_ms = row.detect_ms = row.hold_ms = row.server_react_ms = bench.NA;
            row.exclude_reason = [row.exclude_reason, 'clock_offset_cross_window_only'].filter(Boolean).join(';');
            return;
        }
        // Event có thể tới trước khi PATCH trả về cửa sổ này, nên giá trị âm là hợp lệ.
        row.detect_ms = bench.round(row.t1_epoch_ms - t0);
    }

    async function runOne(run) {
        const base = await baseline();
        run.table_id = base.table.id;
        const isWindow = run.group !== 'A';
        const post = message => channel.postMessage({ ...message, target: run.method });
        let changed = false;
        let row = null;
        try {
            const armed = waitMessage('armed', run.run_id, 5000);
            post(isWindow ? { type: 'window', run, duration: config.window_ms } : { type: 'arm', run });
            const state = await armed;
            if (state.hash !== base.hash) throw new Error('Trang quan sát không hiển thị đúng trạng thái đầu.');
            if (state.hidden || document.visibilityState !== 'visible') throw new Error('Cả hai cửa sổ phải cùng hiện.');

            const result = waitMessage('row', run.run_id, (isWindow ? config.window_ms : 0) + 60000);
            result.catch(() => {});   // lỗi được xử lý ở await bên dưới
            let t0 = null;
            if (run.group !== 'B3') {
                // B2: thời điểm thay đổi ngẫu nhiên trong khoảng 20%–80% cửa sổ.
                if (run.group === 'B2') await bench.pause(config.window_ms * (0.2 + 0.6 * Math.random()));
                changed = true;   // đặt trước PATCH: mất phản hồi không có nghĩa là server chưa ghi
                await setTable(base.table, config.to_status);
                t0 = bench.round(bench.epoch());
                post({ type: 'changed', run_id: run.run_id });
                // B2 không được báo: người đo biết lúc đổi sẽ bấm đúng lúc và làm lệch kết quả.
                if (run.group === 'A') {
                    statusBox.textContent = run.method === 'long_polling' ? 'Đã đổi trạng thái, đang chờ trang quan sát.'
                        : 'Đã đổi trạng thái. Hãy bấm nút cập nhật ở trang quan sát.';
                }
            }
            row = (await result).row;
            if (t0 !== null) addDetection(row, t0);
            // Cửa sổ B2 có thể đóng trước lần bấm cập nhật cuối, khi đó change_not_seen đã được ghi.
            const expected = run.group === 'B3' ? base.hash : finalHash(base);
            // Trang quan sát có thể đã tự báo mã này (ví dụ Fetch nhận thiếu bàn), nên không ghi thêm lần nữa.
            const reported = row.exclude_reason.split(';').includes('hash_mismatch');
            if (row.snapshot_hash !== expected && !reported) bench.exclude(row, 'hash_mismatch');
        } finally {
            // Đã có kết quả hoặc đã lỗi: không còn chờ thao tác của người đo.
            statusBox.textContent = 'Đang khôi phục bàn về trạng thái đầu.';
            if (changed) await setTable(base.table, config.from_status);
            const done = waitMessage('reset_done', run.run_id, 25000);
            done.catch(() => {});
            post({ type: 'reset', run_id: run.run_id });
            const reset = await done.catch(() => null);
            if (row) {
                rows.push(row);
                saveRows();
                log(`${row.run_id}: ${row.valid ? 'hợp lệ' : 'loại'}${row.exclude_reason ? ` (${row.exclude_reason})` : ''}`);
            }
            if (row && reset?.hash !== base.hash) throw new Error('Trang quan sát chưa về trạng thái đầu sau khi khôi phục.');
        }
    }

    const rest = () => bench.pause(config.rest_min_ms + Math.random() * (config.rest_max_ms - config.rest_min_ms));

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (running) return;
        const values = Object.fromEntries(new FormData(form));
        if (values.phase !== 'trial' && !config.official_enabled) return;
        running = true;
        stopRequested = false;
        startButton.disabled = restoreButton.disabled = true;
        stopButton.disabled = false;
        bench.showError();
        const count = Number(values.count);
        try {
            for (let index = 1; index <= count && !stopRequested; index++) {
                statusBox.textContent = `Đang chạy mẫu ${index}/${count}.`;
                await runOne({
                    // Mã ngắn và duy nhất để ghép với file HAR.
                    run_id: `${values.group}-${values.method}-${Date.now().toString(36)}-${index}`,
                    group: values.group, phase: values.phase, method: values.method, block: Number(values.block), seq: index,
                    cache: values.cache, network: values.network, operator: values.operator, commit_hash: values.commit_hash,
                });
                if (index < count && !stopRequested) {
                    statusBox.textContent = `Đang nghỉ trước mẫu ${index + 1}/${count}.`;
                    await rest();
                }
            }
            statusBox.textContent = stopRequested ? 'Đã dừng theo yêu cầu.' : 'Đã chạy xong.';
        } catch (error) {
            statusBox.textContent = 'Đã dừng vì lỗi.';
            bench.showError(bench.explain(error));
        } finally {
            running = false;
            startButton.disabled = restoreButton.disabled = false;
            stopButton.disabled = true;
        }
    });

    stopButton.addEventListener('click', () => {
        stopRequested = true;
        stopButton.disabled = true;
    });

    restoreButton.addEventListener('click', async () => {
        bench.showError();
        try {
            const table = (await bench.snapshot()).find(item => item.table_number === config.table_number);
            if (table?.physical_status === config.to_status) await setTable(table, config.from_status);
            statusBox.textContent = 'Bàn đã ở trạng thái đầu.';
            await baseline();
        } catch (error) {
            statusBox.textContent = 'Chưa khôi phục được.';
            bench.showError(bench.explain(error));
        }
    });

    document.querySelector('[data-export]').addEventListener('click', () => {
        const link = document.createElement('a');
        // BOM để Excel đọc đúng tiếng Việt.
        link.href = URL.createObjectURL(new Blob(['﻿', bench.csv(rows)], { type: 'text/csv;charset=utf-8' }));
        link.download = `runs-${new Date().toISOString().slice(0, 19).replaceAll(':', '')}.csv`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    });

    document.querySelector('[data-clear]').addEventListener('click', () => {
        if (running || !confirm('Xóa toàn bộ kết quả đang lưu trên trình duyệt này? Hãy tải CSV trước.')) return;
        rows = [];
        logBox.replaceChildren();
        saveRows();
    });

    saveRows();
    channel.postMessage({ type: 'ping' });
    if (!config.safe_database) {
        startButton.disabled = restoreButton.disabled = true;
        running = true;   // khóa cả đường submit bằng phím Enter
        bench.showError('Chỉ chạy được khi DB_NAME kết thúc bằng _bench hoặc _test, để không thay đổi dữ liệu chính.');
    }
})();
