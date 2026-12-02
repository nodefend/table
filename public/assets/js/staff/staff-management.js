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
    const clock = new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', hour: '2-digit', minute: '2-digit' });
    const dayKey = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Ho_Chi_Minh' });   // dạng YYYY-MM-DD
    const dayLabel = new Intl.DateTimeFormat('vi-VN', {
        timeZone: 'Asia/Ho_Chi_Minh', weekday: 'long', day: 'numeric', month: 'numeric', year: 'numeric',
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
        const statusFilters = panel.querySelector('[data-status-filters]');
        // Thứ tự hiển thị khu vực; loại lạ xếp cuối.
        const areaOrder = ['outdoor', 'indoor', 'vip', 'quiet'];
        let tables = [];
        let selectedId = null;
        let statusFilter = '';
        let shownStatus = new Map();   // trạng thái lần vẽ trước, để chỉ nhấn bàn vừa đổi

        const pins = () => [...map.querySelectorAll('[data-table-id]')];

        // Mỗi khu vực chỉ có một điểm dừng Tab; trong khu vực di chuyển bằng phím mũi tên.
        function setTabStop(floor, preferred) {
            const items = [...floor.querySelectorAll('[data-table-id]')];
            const stop = items.includes(preferred) ? preferred
                : items.find(pin => pin.getAttribute('aria-pressed') === 'true') ?? items[0];
            for (const pin of items) pin.tabIndex = pin === stop ? 0 : -1;
        }

        // Bàn gần nhất theo hướng phím; lệch ngang hướng bị phạt gấp đôi để ưu tiên bàn thẳng hàng.
        function neighbour(pin, key) {
            const axis = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[key];
            let best = null;
            let bestScore = Infinity;
            for (const other of pin.parentElement.children) {
                const dx = other.offsetLeft - pin.offsetLeft;
                const dy = other.offsetTop - pin.offsetTop;
                const along = dx * axis[0] + dy * axis[1];
                const score = along + 2 * Math.abs(dx * axis[1] + dy * axis[0]);
                if (along > 0 && score < bestScore) [best, bestScore] = [other, score];
            }
            return best;
        }

        // Làm nổi bật bàn theo trạng thái. Bàn không khớp vẫn bấm được và vẫn đủ tương phản.
        function applyStatusFilter() {
            for (const button of statusFilters.querySelectorAll('[data-status-filter]')) {
                const status = button.dataset.statusFilter;
                button.setAttribute('aria-pressed', String(status === statusFilter));
                button.querySelector('[data-status-count]').textContent = pins().filter(pin => pin.dataset.status === status).length;
            }
            for (const pin of pins()) pin.toggleAttribute('data-muted', statusFilter !== '' && pin.dataset.status !== statusFilter);
        }

        function renderDetails(pending) {
            const table = tables.find(row => row.id === selectedId);
            if (!table) {
                details.replaceChildren(element('p', 'Chọn một bàn để xem chi tiết.', 'tf-muted'));
                return;
            }
            // Mô hình thu nhỏ của bàn đang chọn: chỉ trang trí, trình đọc màn hình bỏ qua.
            const stage = element('div', '', 'staff-table-stage');
            stage.dataset.areaType = table.area_type;
            stage.setAttribute('aria-hidden', 'true');
            const model = element('div', '', 'staff-table-model');
            model.dataset.capacity = table.capacity;
            model.dataset.status = table.display_status;
            stage.append(model);
            const title = element('h2', table.table_number);
            title.tabIndex = -1;
            const facts = element('dl', '', 'staff-table-facts');
            for (const [label, value] of [
                ['Khu vực', table.area_name],
                ['Sức chứa', `${table.capacity} chỗ`],
                ['Phụ phí', table.vip_rate ? `${table.vip_rate}%` : 'Không'],
            ]) {
                facts.append(element('dt', label), element('dd', value));
            }
            const shown = element('p', 'Theo thời điểm xem ');
            shown.append(badge(table.display_status));
            const physical = element('p', 'Trạng thái vật lý hiện tại ');
            physical.append(badge(table.physical_status));
            const actions = element('div', '', 'staff-management__actions');
            appendActions(actions, table.id, tableActions[table.physical_status], pending);
            details.replaceChildren(stage, title, facts, shown, physical, actions);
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
            const rank = group => (areaOrder.indexOf(group[0].area_type) + 1) || areaOrder.length + 1;
            for (const group of [...groups.values()].sort((a, b) => rank(a) - rank(b))) {
                const section = element('section', '', 'tf-card staff-floor-map');
                section.dataset.areaType = group[0].area_type;
                const seats = group.reduce((sum, table) => sum + table.capacity, 0);
                const floor = element('div', '', 'staff-floor-map__surface');
                for (const table of group) {
                    const pin = element('button', table.table_number, `tf-status tf-status--${table.display_status} staff-floor-map__pin`);
                    pin.type = 'button';
                    pin.dataset.tableId = table.id;
                    pin.dataset.capacity = table.capacity;
                    pin.dataset.status = table.display_status;
                    const previous = shownStatus.get(table.id);
                    if (previous && previous !== table.display_status) pin.classList.add('staff-floor-map__pin--changed');
                    pin.append(element('span', labels[table.display_status], 'staff-floor-map__label'));
                    pin.setAttribute('aria-label', `${table.table_number}, ${table.capacity} chỗ, ${labels[table.display_status]}`);
                    pin.setAttribute('aria-pressed', String(table.id === selectedId));
                    pin.style.setProperty('--table-x', `${table.position_x}%`);
                    pin.style.setProperty('--table-y', `${table.position_y}%`);
                    floor.append(pin);
                }
                section.append(element('h2', group[0].area_name),
                    element('p', `${group.length} bàn · ${seats} chỗ`, 'tf-muted'), floor);
                sections.push(section);
            }
            map.replaceChildren(...(sections.length ? sections : [empty('Không có bàn trong khu vực đã chọn.')]));
            shownStatus = new Map(tables.map(table => [table.id, table.display_status]));
            const focused = focusedId && map.querySelector(`[data-table-id="${focusedId}"]`);
            for (const floor of map.querySelectorAll('.staff-floor-map__surface')) setTabStop(floor, focused);
            focused?.focus({ preventScroll: true });
            applyStatusFilter();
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
                shownStatus = new Map();
                map.replaceChildren();
                applyStatusFilter();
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
                statusFilters.addEventListener('click', event => {
                    const button = event.target.closest('[data-status-filter]');
                    if (!button) return;
                    statusFilter = statusFilter === button.dataset.statusFilter ? '' : button.dataset.statusFilter;
                    applyStatusFilter();
                });
                map.addEventListener('keydown', event => {
                    const pin = event.target.closest('[data-table-id]');
                    if (!pin || !event.key.startsWith('Arrow')) return;
                    event.preventDefault();
                    neighbour(pin, event.key)?.focus();
                });
                map.addEventListener('focusin', event => {
                    const pin = event.target.closest('[data-table-id]');
                    if (!pin) return;
                    setTabStop(pin.parentElement, pin);
                    // focus() không tính scroll-margin, nên bàn có thể nằm dưới khung chi tiết ghim đáy.
                    if (pin.matches(':focus-visible')) pin.scrollIntoView({ block: 'nearest' });
                });
                // Chọn bàn đưa focus sang khung chi tiết; Esc đưa về lại bàn đó.
                details.addEventListener('keydown', event => {
                    if (event.key === 'Escape') map.querySelector(`[data-table-id="${selectedId}"]`)?.focus();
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

    // Một mốc trên timeline: cột giờ bên trái, thẻ lượt đặt bên phải. Lớp staff-reservation và h2 giữ nguyên cho test.
    function reservationItem(row, start, now, pending) {
        const item = element('li', '', 'staff-timeline__item');
        item.dataset.status = row.status;
        const minutes = (start.getTime() - now) / 60000;
        const soon = (row.status === 'pending' || row.status === 'confirmed') && minutes >= 0 && minutes <= 60;
        const when = element('p', '', 'staff-timeline__time');
        const begin = element('time', clock.format(start));
        begin.dateTime = row.start_at;
        const end = element('time', `đến ${clock.format(new Date(row.end_at))}`);
        end.dateTime = row.end_at;
        when.append(begin, end);
        const article = element('article', '', 'staff-reservation');
        const header = element('header', '', 'staff-reservation__header');
        header.append(element('h2', row.reservation_code), badge(row.status));
        if (soon) header.append(element('span', `Còn ${Math.round(minutes)} phút`, 'staff-timeline__soon'));
        const contact = element('p', `${row.customer_name} · ${row.phone}`, 'staff-reservation__guest');
        const party = element('p', `Bàn ${row.table_number} · ${row.area_name} · ${row.party_size} khách`, 'tf-muted');
        const range = element('p', `${vietnamTime.format(start)} – ${vietnamTime.format(new Date(row.end_at))}`, 'tf-sr-only');
        article.append(header, contact, party, range);
        if (row.note) article.append(element('p', `Ghi chú: ${row.note}`, 'staff-reservation__note'));
        const actions = element('div', '', 'staff-management__actions');
        appendActions(actions, row.id, reservationActions[row.status], pending);
        if (actions.childElementCount) article.append(actions);
        item.append(when, article);
        return item;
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
            // Timeline: nhóm theo ngày (giờ Việt Nam), mỗi lượt một mốc giờ; vạch "Bây giờ" chỉ có ở ngày hôm nay.
            render(rows, pending) {
                const now = Date.now();
                const today = dayKey.format(now);
                const days = new Map();
                for (const row of rows) {
                    const key = dayKey.format(new Date(row.start_at));
                    if (!days.has(key)) days.set(key, []);
                    days.get(key).push(row);
                }
                const sections = [];
                for (const [key, dayRows] of days) {
                    const section = element('section', '', 'staff-timeline');
                    const label = element('p', '', 'staff-timeline__day');
                    const date = element('time', dayLabel.format(new Date(dayRows[0].start_at)));
                    date.dateTime = key;
                    label.append(date, element('span', ` · ${dayRows.length} lượt${key === today ? ' · Hôm nay' : ''}`));
                    const list = element('ol', '', 'staff-timeline__list');
                    let nowShown = key !== today;
                    for (const row of dayRows) {
                        const start = new Date(row.start_at);
                        if (!nowShown && start.getTime() > now) {
                            list.append(element('li', `Bây giờ · ${clock.format(now)}`, 'staff-timeline__now'));
                            nowShown = true;
                        }
                        list.append(reservationItem(row, start, now, pending));
                    }
                    if (!nowShown) list.append(element('li', `Bây giờ · ${clock.format(now)}`, 'staff-timeline__now'));
                    section.append(label, list);
                    sections.push(section);
                }
                content.replaceChildren(...(sections.length ? sections : [empty('Không có lượt đặt phù hợp với bộ lọc.')]));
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
            subscribe({ branchId, begin, onData, poll }) {
                if (branch !== branchId) {
                    branch = branchId;
                    loadedTableList = false;
                    view.resetBranch();
                }

                async function refresh({ signal }) {
                    if (view.setTables && !loadedTableList) {
                        const rows = await api.get('staff/tables.php', { branch_id: branchId }, { signal });
                        if (signal.aborted) return;
                        view.setTables(rows);
                        loadedTableList = true;
                    }
                    const ticket = begin();
                    // Đọc bộ lọc tại thời điểm gửi, vì luồng poll không khởi động lại khi đổi bộ lọc.
                    const data = await api.get(endpoint, { branch_id: branchId, ...view.query() }, { signal });
                    if (!signal.aborted) onData(data, ticket);
                }

                return poll({
                    refresh,
                    async onEvents(events, context) {
                        if (events.some(event => event.event_type.startsWith('reservation.')
                            || (tables && event.event_type === 'table.status_changed'))) {
                            await refresh(context);
                        }
                    },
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
