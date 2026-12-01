/*
 * TableFlow Benchmark
 * Method: Full-page Reload
 *
 * Update by replacing the entire document.
 * Use Navigation Timing for network measurements.
 */

(() => {
    'use strict';

    const bench = window.TableFlowBench;

    const list = document.querySelector('[data-bench-list]');
    const action = document.querySelector('[data-bench-action]');
    const connection = document.querySelector(
        '[data-bench-connection]'
    );

    const method = 'reload';

    const navigationKey =
        `${bench.channelName}:reload-navigation`;

    const resetKey =
        `${bench.channelName}:reload-reset`;

    const resetChannel =
        new BroadcastChannel(bench.channelName);

    let navigating = false;
    let resetRequested = false;
    let pendingResetId = null;

    function readStorage(key) {
        try {
            return JSON.parse(
                sessionStorage.getItem(key)
            );
        } catch {
            return null;
        }
    }

    function writeStorage(key, value) {
        sessionStorage.setItem(
            key,
            JSON.stringify(value)
        );
    }

    function removeStorage(key) {
        sessionStorage.removeItem(key);
    }

    /*
     * Prevent a mouse click from changing the focus
     * of the benchmark probe before navigation.
     */

    action.addEventListener('mousedown', event => {
        event.preventDefault();
    });

    /*
     * Reset requires an actual document reload.
     *
     * The shared observer invokes onReset without
     * passing run_id. Capture it through the same
     * BroadcastChannel protocol.
     */

    function performResetIfReady() {

        if (
            !resetRequested ||
            pendingResetId === null ||
            navigating
        ) {
            return;
        }

        navigating = true;

        removeStorage(navigationKey);

        writeStorage(resetKey, {
            run_id: pendingResetId
        });

        connection.textContent =
            'Đang khôi phục trạng thái đầu';

        window.location.reload();
    }

    resetChannel.addEventListener(
        'message',
        ({ data }) => {

            if (
                data?.type !== 'reset' ||
                data.target !== method
            ) {
                return;
            }

            pendingResetId = data.run_id;

            performResetIfReady();
        }
    );

    /*
     * Shared benchmark observer.
     */

    const observer = bench.createObserver({

        method,

        list,

        onStart() {
            connection.textContent =
                'Sẵn sàng thực nghiệm';

            bench.showError();
        },

        onReset() {

            resetRequested = true;

            performResetIfReady();

            /*
             * Do not acknowledge reset from the old
             * document. The new document will send
             * reset_done after loading.
             */

            return new Promise(() => {});
        }

    });

    /*
     * Display benchmark information.
     */

    function showFacts(navigation, updateTime = bench.NA) {

        const timing = navigation
            ? bench.timing(navigation)
            : null;

        bench.showFacts({

            'Phương pháp':
                'Full-page Reload',

            'Số bàn':
                list.children.length,

            'Chu kỳ cập nhật':
                `${bench.config.refresh_interval_ms / 1000} giây`,

            'TTFB document (ms)':
                timing?.ttfb_ms ?? bench.NA,

            'Thời gian kết nối (ms)':
                timing?.connect_ms ?? bench.NA,

            'Thời gian cập nhật (ms)':
                updateTime,

            'Thẻ DOM giữ nguyên':
                `0/${list.children.length}`,

            'Document tải lúc':
                new Date(
                    performance.timeOrigin
                ).toLocaleTimeString('vi-VN'),

            'Snapshot hash':
                bench.hashDom(list)

        });
    }

    /*
     * Start a manual full-page reload.
     *
     * Store the trigger time before navigation,
     * because the existing document will be replaced.
     */

    function reloadPage() {

        if (
            navigating ||
            resetRequested
        ) {
            return;
        }

        navigating = true;

        bench.showError();

        writeStorage(navigationKey, {

            run_id:
                observer.run?.run_id ?? null,

            start_epoch:
                bench.epoch()

        });

        window.location.reload();
    }

    action.addEventListener(
        'click',
        reloadPage
    );

    /*
     * Alternative keyboard trigger:
     * Alt + R.
     *
     * Does not move focus away from the probe.
     */

    document.addEventListener('keydown', event => {

        if (
            event.altKey &&
            !event.ctrlKey &&
            !event.metaKey &&
            !event.shiftKey &&
            event.key.toLowerCase() === 'r' &&
            !event.repeat
        ) {

            event.preventDefault();

            reloadPage();
        }

    });

    /*
     * Capture DOMContentLoaded as the end point.
     */

    let domReadyTime = null;

    function captureDomReady() {

        domReadyTime = performance.now();

        observer.domUpdated(domReadyTime);
    }

    if (document.readyState === 'loading' ||
        document.readyState === 'interactive') {

        document.addEventListener(
            'DOMContentLoaded',
            captureDomReady,
            { once: true }
        );

    } else {

        captureDomReady();
    }

    /*
     * Finish measurements after window.load so that
     * Navigation Timing and subresources are available.
     */

    function finishNavigation() {

        const navigation =
            performance.getEntriesByType(
                'navigation'
            )[0];

        const savedNavigation =
            readStorage(navigationKey);

        const savedReset =
            readStorage(resetKey);

        removeStorage(navigationKey);
        removeStorage(resetKey);

        connection.textContent = 'Sẵn sàng';

        /*
         * Reject an incomplete snapshot.
         */

        if (
            list.children.length !==
            bench.config.expected_tables
        ) {

            connection.textContent =
                'Dữ liệu không hợp lệ';

            bench.showError(
                `Số bàn không đúng. Mong đợi ` +
                `${bench.config.expected_tables}, ` +
                `nhận được ${list.children.length}.`
            );

            if (observer.sampling) {

                observer.report({
                    trigger: 'user',
                    valid: 0,
                    exclude_reason: 'hash_mismatch'
                });
            }

            return;
        }

        /*
         * Complete a reset in the new document.
         * This navigation is not a measured sample.
         */

        if (savedReset !== null) {

            resetChannel.postMessage({

                type: 'reset_done',

                method,

                run_id: savedReset.run_id,

                hash: bench.hashDom(list)

            });

            showFacts(navigation);

            observer.ready();

            return;
        }

        /*
         * Report a single measured reload.
         */

        const run = observer.run;

        if (
            savedNavigation !== null &&
            run !== null &&
            savedNavigation.run_id === run.run_id
        ) {

            if (
                !navigation ||
                domReadyTime === null
            ) {

                observer.report({
                    trigger: 'user',
                    valid: 0,
                    exclude_reason:
                        'missing_resource_timing'
                });

            } else {

                const timing =
                    bench.timing(navigation);

                const endEpoch =
                    bench.epoch(domReadyTime);

                const updateTime =
                    bench.round(
                        endEpoch -
                        savedNavigation.start_epoch
                    );

                showFacts(
                    navigation,
                    updateTime
                );

                observer.report({

                    trigger: 'user',

                    start_epoch_ms:
                        bench.round(
                            savedNavigation.start_epoch
                        ),

                    doc_or_snapshot_ttfb_ms:
                        timing.ttfb_ms,

                    connect_ms:
                        timing.connect_ms,

                    update_total_ms:
                        updateTime,

                    dom_ms: bench.NA,

                    mutation_records: bench.NA,

                    nodes_added: bench.NA,

                    nodes_removed: bench.NA,

                    cards_kept: 0,

                    t1_epoch_ms:
                        bench.round(endEpoch),

                    detect_ms: bench.NA,

                    timeouts: bench.NA

                });
            }

        } else {

            showFacts(navigation);
        }

        observer.ready();
    }

    function afterLoad() {

        /*
         * Defer reporting until the load event has
         * completed.
         */

        setTimeout(
            finishNavigation,
            0
        );
    }

    if (document.readyState === 'complete') {

        afterLoad();

    } else {

        window.addEventListener(
            'load',
            afterLoad,
            { once: true }
        );
    }

})();