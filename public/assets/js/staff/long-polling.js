(() => {
    'use strict';

    const dashboardEvents = new Set([
        'table.status_changed',
        'reservation.created',
        'reservation.updated',
        'order.created',
        'order.updated',
    ]);

    window.startStaffDashboardPolling = function ({
        branchId, date, onData, onState, onError = () => {}, onEvents: notify,
    }) {
        const api = window.TableFlowAPI;

        async function refresh({ signal, branchId: scope }) {
            try {
                const data = await api.get('staff/dashboard.php', { branch_id: scope, date }, { signal });
                if (!signal.aborted) await onData(data);
            } catch (error) {
                // api.js dừng poll khi nhận 401, nên báo cho giao diện tại đây.
                if (error.status === 401) onError(error);
                throw error;
            }
        }

        return api.startPolling({
            branchId,
            onSnapshot: refresh,
            async onEvents(events, context) {
                notify?.(events);
                if (events.some(event => dashboardEvents.has(event.event_type))) {
                    await refresh(context);
                }
            },
            onState,
            onError,
        });
    };
})();
