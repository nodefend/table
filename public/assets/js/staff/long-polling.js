(() => {
    'use strict';

    const dashboardEvents = new Set([
        'table.status_changed',
        'reservation.created',
        'reservation.updated',
        'order.created',
        'order.updated',
    ]);

    // Vòng đời luồng poll, lỗi và thông báo do config.poll() trong staff.js quản lý.
    window.startStaffDashboardPolling = function ({ branchId, readDate, begin, onData, poll }) {
        const api = window.TableFlowAPI;

        async function refresh({ signal }) {
            const ticket = begin();
            const data = await api.get('staff/dashboard.php', { branch_id: branchId, date: readDate() }, { signal });
            if (!signal.aborted) onData(data, ticket);
        }

        return poll({
            refresh,
            async onEvents(events, context) {
                if (events.some(event => dashboardEvents.has(event.event_type))) {
                    await refresh(context);
                }
            },
        });
    };
})();
