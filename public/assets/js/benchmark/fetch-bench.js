/*
 * TableFlow Benchmark
 * Method: AJAX Fetch
 *
 * Retrieve a JSON snapshot and update the existing
 * document using the shared keyed renderer.
 */

(() => {
    'use strict';

    const bench = window.TableFlowBench;

    const list = document.querySelector('[data-bench-list]');

    const action = document.querySelector(
        '[data-bench-action]'
    );

    const connection = document.querySelector(
        '[data-bench-connection]'
    );

    const method = 'fetch';

    let busy = false;

    let activeTask = null;

    let initialized = false;

    let inflight = 0;

    let resetting = false;

    /*
     * Prevent mouse clicks from moving focus away
     * from the benchmark probe.
     */

    action.addEventListener('mousedown', event => {
        event.preventDefault();
    });

    /*
     * Shared observer.
     */

    const observer = bench.createObserver({

        method,

        list,

        onStart() {

            connection.textContent =
                'Sẵn sàng thực nghiệm';

            bench.showError();
        },

        async onReset() {

            resetting = true;

            action.disabled = true;

            try {

                if (activeTask !== null) {

                    await activeTask;
                }

                /*
                 * Refresh the snapshot after the
                 * controller restores the table.
                 *
                 * Reset is not a measured sample.
                 */

                await refresh({
                    measure: false
                });

            } finally {

                resetting = false;

                action.disabled =
                    !initialized || busy;
            }
        },

        windowValues() {

            return {
                inflight_at_end: inflight
            };
        }

    });

    /*
     * Display current benchmark information.
     */

    function showFacts(
        dom = null,
        timing = null,
        updateTime = bench.NA
    ) {

        bench.showFacts({

            'Phương pháp':
                'AJAX Fetch',

            'Số bàn':
                list.children.length,

            'Chu kỳ cập nhật':
                `${bench.config.refresh_interval_ms / 1000} giây`,

            'TTFB snapshot (ms)':
                timing?.ttfb_ms ?? bench.NA,

            'Thời gian kết nối (ms)':
                timing?.connect_ms ?? bench.NA,

            'Thời gian cập nhật (ms)':
                updateTime,

            'DOM update (ms)':
                dom?.dom_ms ?? bench.NA,

            'Mutation records':
                dom?.mutation_records ?? bench.NA,

            'Node được thêm':
                dom?.nodes_added ?? bench.NA,

            'Node bị xóa':
                dom?.nodes_removed ?? bench.NA,

            'Thẻ DOM giữ nguyên':
                dom === null
                    ? bench.NA
                    : `${dom.cards_kept}/${list.children.length}`,

            'Document tải lúc':
                new Date(
                    performance.timeOrigin
                ).toLocaleTimeString('vi-VN'),

            'Snapshot hash':
                bench.hashDom(list)

        });
    }

    /*
     * Validate the snapshot size before rendering.
     */

    function validateSnapshot(tables) {

        if (!Array.isArray(tables)) {

            throw new Error(
                'Snapshot không phải danh sách bàn.'
            );
        }

        if (
            tables.length !==
            bench.config.expected_tables
        ) {

            const error = new Error(

                `Số bàn không đúng. Mong đợi ` +
                `${bench.config.expected_tables}, ` +
                `nhận được ${tables.length}.`

            );

            error.benchReason = 'hash_mismatch';

            throw error;
        }
    }

    /*
     * Retrieve one snapshot.
     *
     * For measured updates:
     * start = immediately before snapshot()
     * end   = shared renderer's dom.ended
     */

    async function refresh({
        measure = false
    } = {}) {

        if (busy) {
            return;
        }

        busy = true;

        action.disabled = true;

        connection.textContent =
            'Đang cập nhật dữ liệu';

        bench.showError();

        const run =
            measure ? observer.run : null;

        const reportFor = values => {

            if (
                run !== null &&
                observer.run?.run_id ===
                run.run_id
            ) {

                observer.report(values);
            }
        };

        let requestedAt;

        let tables;

        let dom;

        try {

            /*
             * Stage 1: network request.
             */

            inflight = 1;

            try {

                requestedAt =
                    performance.now();

                tables =
                    await bench.snapshot();

            } finally {

                inflight = 0;
            }

            validateSnapshot(tables);

            /*
             * Stage 2: update existing DOM nodes.
             *
             * Use exactly the same renderer as
             * Long Polling.
             */

            dom = bench.render(
                list,
                tables
            );

            observer.domUpdated(dom.ended);

            initialized = true;

            /*
             * Stage 3: collect timing AFTER rendering.
             */

            let entry;

            try {

                entry = await bench.takeResource(

                    'customer/tables.php',

                    requestedAt

                );

            } catch (error) {

                reportFor({

                    trigger: 'user',

                    valid: 0,

                    exclude_reason:
                        'missing_resource_timing'

                });

                connection.textContent =
                    'Không đọc được số liệu Timing';

                bench.showError(
                    bench.explain(error)
                );

                showFacts(dom);

                return;
            }

            const timing = bench.timing(entry);

            const updateTime = bench.round(

                dom.ended - requestedAt

            );

            performance.measure(
                'bench:update',
                {
                    start: requestedAt,
                    end: dom.ended
                }
            );

            connection.textContent =
                'Đã cập nhật';

            showFacts(
                dom,
                timing,
                updateTime
            );

            /*
             * Stage 4: report the sample.
             *
             * The shared observer calculates
             * document_replaced, ui_state_kept,
             * snapshot_hash and common CSV columns.
             */

            reportFor({

                trigger: 'user',

                start_epoch_ms:
                    bench.round(
                        bench.epoch(requestedAt)
                    ),

                request_count: 1,

                doc_or_snapshot_ttfb_ms:
                    timing.ttfb_ms,

                connect_ms:
                    timing.connect_ms,

                update_total_ms:
                    updateTime,

                dom_ms:
                    dom.dom_ms,

                mutation_records:
                    dom.mutation_records,

                nodes_added:
                    dom.nodes_added,

                nodes_removed:
                    dom.nodes_removed,

                cards_kept:
                    dom.cards_kept,

                t1_epoch_ms:
                    bench.round(
                        bench.epoch(dom.ended)
                    ),

                detect_ms:
                    bench.NA,

                timeouts:
                    bench.NA

            });

        } catch (error) {

            connection.textContent =
                'Cập nhật thất bại';

            bench.showError(
                bench.explain(error)
            );

            reportFor({

                trigger: 'user',

                valid: 0,

                exclude_reason:
                    error.benchReason ??
                    'request_error'

            });

            /*
             * Let the shared observer detect
             * reset failures as well.
             */

            if (resetting) {

                throw error;
            }

        } finally {

            busy = false;

            action.disabled = resetting;

        }
    }

    /*
     * User-triggered AJAX update.
     *
     * No setInterval.
     * No automatic polling.
     * No location.reload().
     */

    function manualRefresh() {

        if (
            busy ||
            resetting
        ) {
            return;
        }

        activeTask = refresh({
            measure: true
        });

        activeTask.finally(() => {

            activeTask = null;

        });
    }

    action.addEventListener(
        'click',
        manualRefresh
    );

    /*
     * Alternative keyboard trigger:
     * Alt + R.
     */

    document.addEventListener(
        'keydown',
        event => {

            if (
                event.altKey &&
                !event.ctrlKey &&
                !event.metaKey &&
                !event.shiftKey &&
                event.key.toLowerCase() === 'r' &&
                !event.repeat
            ) {

                event.preventDefault();

                manualRefresh();
            }
        }
    );

    /*
     * Initial snapshot.
     *
     * Do not include the initial page setup
     * in a measured update.
     */

    async function initialize() {

        action.disabled = true;

        connection.textContent =
            'Đang tải danh sách bàn';

        activeTask = refresh({
            measure: false
        });

        try {

            await activeTask;

        } finally {

            activeTask = null;
        }

        if (initialized) {

            connection.textContent =
                'Sẵn sàng';

            observer.ready();
        }
    }

    initialize();

})();