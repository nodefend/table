(() => {
    'use strict';

    const labels = {
        available: 'Sẵn sàng', reserved: 'Có lượt đặt', occupied: 'Đang phục vụ',
        cleaning: 'Đang dọn', out_of_service: 'Ngừng phục vụ',
        pending: 'Chờ xác nhận', confirmed: 'Đã xác nhận', checked_in: 'Đã check-in',
        completed: 'Hoàn thành', cancelled: 'Đã hủy',
    };
    const tableActions = {
        cleaning: { available: 'Dọn xong' },
        available: { out_of_service: 'Ngừng phục vụ' },
        out_of_service: { available: 'Mở lại bàn' },
    };
    const reservationActions = {
        pending: { confirmed: 'Xác nhận', cancelled: 'Hủy lượt đặt' },
        confirmed: { checked_in: 'Check-in', cancelled: 'Hủy lượt đặt' },
        checked_in: { completed: 'Hoàn thành' },
    };
    const vietnamTime = new Intl.DateTimeFormat('vi-VN', {
        timeZone: 'Asia/Ho_Chi_Minh', dateStyle: 'short', timeStyle: 'short',
    });

    function element(tag, text = '', className = '') {
        const node = document.createElement(tag);
        node.textContent = text;
        if (className) node.className = className;
        return node;
    }

    function badge(status) {
        return element('span', labels[status], `tf-status tf-status--${status}`);
    }

    function empty(text) {
        return element('p', text, 'tf-empty');
    }

    function fillOptions(select, placeholder, entries) {
        const previous = select.value;
        select.replaceChildren(new Option(placeholder, ''), ...entries.map(([id, label]) => new Option(label, String(id))));
        if (entries.some(([id]) => String(id) === previous)) select.value = previous;
        select.disabled = entries.length === 0;
    }

    function appendActions(container, id, actions, pending) {
        for (const [status, label] of Object.entries(actions ?? {})) {
            const button = element('button', label, 'tf-btn tf-btn--outline');
            button.type = 'button';
            button.dataset.actionId = id;
            button.dataset.actionStatus = status;
            button.disabled = pending;
            container.append(button);
        }
    }

    function tableView(panel) {
        const map = panel.querySelector('[data-staff-table-map]');
        const details = panel.querySelector('[data-staff-table-details]');
        const area = panel.querySelector('select[name="area_id"]');
        const time = panel.querySelector('input[name="start_at"]');
        let tables = [];
        let selectedId = null;

        function renderDetails(pending) {
            const table = tables.find(row => row.id === selectedId);
            if (!table) {
                details.replaceChildren(element('p', 'Chọn một bàn để xem chi tiết.', 'tf-muted'));
                return;
            }
            const title = element('h2', table.table_number);
            title.tabIndex = -1;
            const shown = element('p', 'Theo thời điểm xem ');
            shown.append(badge(table.display_status));
            const physical = element('p', 'Trạng thái vật lý hiện tại ');
            physical.append(badge(table.physical_status));
            const actions = element('div', '', 'staff-management__actions');
            appendActions(actions, table.id, tableActions[table.physical_status], pending);
            details.replaceChildren(
                title,
                element('p', `${table.area_name} · ${table.capacity} chỗ`, 'tf-muted'),
                shown, physical, actions,
            );
        }

        function renderMap(pending) {
            const groups = new Map();
            for (const table of tables) {
                if (area.value && String(table.area_id) !== area.value) continue;
                if (!groups.has(table.area_id)) groups.set(table.area_id, []);
                groups.get(table.area_id).push(table);
            }
            const focusedId = map.contains(document.activeElement) ? document.activeElement.dataset.tableId : null;
            const sections = [];
            for (const group of groups.values()) {
                const section = element('section', '', 'tf-card staff-floor-map');
                const floor = element('div', '', 'staff-floor-map__surface');
                for (const table of group) {
                    const pin = element('button', table.table_number, `tf-status tf-status--${table.display_status} staff-floor-map__pin`);
                    pin.type = 'button';
                    pin.dataset.tableId = table.id;
                    pin.append(element('span', labels[table.display_status], 'staff-floor-map__label'));
                    pin.setAttribute('aria-label', `${table.table_number}, ${table.capacity} chỗ, ${labels[table.display_status]}`);
                    pin.setAttribute('aria-pressed', String(table.id === selectedId));
                    pin.style.setProperty('--table-x', `${table.position_x}%`);
                    pin.style.setProperty('--table-y', `${table.position_y}%`);
                    floor.append(pin);
                }
                section.append(element('h2', group[0].area_name), floor);
                sections.push(section);
            }
            map.replaceChildren(...(sections.length ? sections : [empty('Không có bàn trong khu vực đã chọn.')]));
            if (focusedId) map.querySelector(`[data-table-id="${focusedId}"]`)?.focus({ preventScroll: true });
            renderDetails(pending);
        }

        return {
            filters: [time],
            query() {
                const value = time.value;
                return { start_at: value ? `${value.length === 16 ? value + ':00' : value}+07:00` : undefined };
            },
            resetBranch() {
                selectedId = null;
                fillOptions(area, 'Tất cả khu vực', []);
            },
            clear() {
                tables = [];
                map.replaceChildren();
                details.replaceChildren(element('p', 'Chọn một bàn để xem chi tiết.', 'tf-muted'));
            },
            render(data, pending) {
                tables = data;
                const groups = new Map(data.map(table => [table.area_id, table.area_name]));
                fillOptions(area, 'Tất cả khu vực', [...groups]);
                renderMap(pending);
            },
            bind(isPending) {
                area.addEventListener('change', () => {
                    selectedId = null;
                    renderMap(isPending());
                });
                map.addEventListener('click', event => {
                    const button = event.target.closest('[data-table-id]');
                    if (!button) return;
                    selectedId = Number(button.dataset.tableId);
                    for (const pin of map.querySelectorAll('[data-table-id]')) {
                        pin.setAttribute('aria-pressed', String(pin === button));
                    }
                    renderDetails(isPending());
                    details.querySelector('h2')?.focus();
                });
            },
        };
    }

    function reservationView(panel) {
        const content = panel.querySelector('[data-staff-content]');
        const date = panel.querySelector('input[name="date"]');
        const status = panel.querySelector('select[name="status"]');
        const table = panel.querySelector('select[name="table_id"]');

        return {
            filters: [date, status, table],
            query: () => ({ date: date.value, status: status.value, table_id: table.value }),
            resetBranch: () => fillOptions(table, 'Tất cả bàn', []),
            setTables: rows => fillOptions(table, 'Tất cả bàn', rows.map(row => [row.id, row.table_number])),
            clear: () => content.replaceChildren(),
            render(rows, pending) {
                const entries = [];
                for (const row of rows) {
                    const article = element('article', '', 'staff-reservation');
                    const header = element('header', '', 'staff-reservation__header');
                    header.append(element('h2', row.reservation_code), badge(row.status));
                    const contact = element('p', `${row.customer_name} · ${row.phone}`);
                    const time = element('p', `${vietnamTime.format(new Date(row.start_at))} – ${vietnamTime.format(new Date(row.end_at))}`, 'tf-muted');
                    const party = element('p', `Bàn ${row.table_number} · ${row.area_name} · ${row.party_size} khách`, 'tf-muted');
                    article.append(header, contact, time, party);
                    if (row.note) article.append(element('p', `Ghi chú: ${row.note}`));
                    const actions = element('div', '', 'staff-management__actions');
                    appendActions(actions, row.id, reservationActions[row.status], pending);
                    if (actions.childElementCount) article.append(actions);
                    entries.push(article);
                }
                content.replaceChildren(...(entries.length ? entries : [empty('Không có lượt đặt phù hợp với bộ lọc.')]));
            },
        };
    }

    window.createStaffManagementView = function (panel, api) {
        const tables = panel.dataset.staffManagement === 'tables';
        const view = tables ? tableView(panel) : reservationView(panel);
        const endpoint = tables ? 'staff/tables.php' : 'staff/reservations.php';
        const content = panel.querySelector('[data-staff-content]');
        const field = tables ? 'physical_status' : 'status';
        let branch = null;
        let loadedTableList = false;
        let writing = false;
        view.bind?.(() => writing);

        return {
            content,
            endpoint,
            filters: view.filters,
            clear: view.clear,
            render: data => view.render(data, writing),
            subscribe({ branchId, onData, onState, onError, onEvents: notify }) {
                if (branch !== branchId) {
                    branch = branchId;
                    loadedTableList = false;
                    view.resetBranch();
                }
                const query = { branch_id: branchId, ...view.query() };

                async function refresh({ signal }) {
                    try {
                        if (view.setTables && !loadedTableList) {
                            const rows = await api.get('staff/tables.php', { branch_id: branchId }, { signal });
                            if (signal.aborted) return;
                            view.setTables(rows);
                            loadedTableList = true;
                        }
                        const data = await api.get(endpoint, query, { signal });
                        if (!signal.aborted) onData(data);
                    } catch (error) {
                        if (error.status === 401) onError(error);
                        throw error;
                    }
                }

                return api.startPolling({
                    branchId,
                    onSnapshot: refresh,
                    async onEvents(events, context) {
                        notify?.(events);
                        if (events.some(event => event.event_type.startsWith('reservation.')
                            || (tables && event.event_type === 'table.status_changed'))) {
                            await refresh(context);
                        }
                    },
                    onState,
                    onError,
                });
            },
            bindActions(update) {
                content.addEventListener('click', async event => {
                    const button = event.target.closest('[data-action-id]');
                    if (!button || writing) return;
                    const target = button.dataset.actionStatus;
                    if (target === 'cancelled' && !window.confirm('Hủy lượt đặt bàn này?')) return;
                    if (target === 'out_of_service' && !window.confirm('Bàn này sẽ ngừng nhận đặt chỗ. Tiếp tục?')) return;

                    writing = true;
                    for (const action of content.querySelectorAll('[data-action-id]')) action.disabled = true;
                    const message = tables ? 'Đã cập nhật trạng thái bàn.' : 'Đã cập nhật lượt đặt bàn.';
                    try {
                        await update(Number(button.dataset.actionId), { [field]: target }, message);
                    } finally {
                        writing = false;
                        for (const action of content.querySelectorAll('[data-action-id]')) action.disabled = false;
                    }
                });
            },
        };
    };
})();
