(() => {
    'use strict';

    const currency = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' });
    const orderDate = new Intl.DateTimeFormat('vi-VN', {
        timeZone: 'Asia/Ho_Chi_Minh', dateStyle: 'short', timeStyle: 'short',
    });
    const orderLabels = { open: 'Đang mở', completed: 'Hoàn thành', cancelled: 'Đã hủy' };

    function node(tag, text = '', className = '') {
        const element = document.createElement(tag);
        element.textContent = text;
        if (className) element.className = className;
        return element;
    }

    function button(text, dataset) {
        const element = node('button', text, 'tf-btn tf-btn--outline');
        element.type = 'button';
        Object.assign(element.dataset, dataset);
        return element;
    }

    function badge(label, status) {
        return node('span', label, `tf-status tf-status--${status}`);
    }

    function options(select, placeholder, rows) {
        const previous = select.value;
        select.replaceChildren(new Option(placeholder, ''), ...rows.map(([id, label]) => new Option(label, String(id))));
        if (rows.some(([id]) => String(id) === previous)) select.value = previous;
    }

    function menuThumbnail(path) {
        if (!path) return null;
        let url;
        try {
            url = new URL(path, new URL('../', window.location.href));
        } catch {
            return null;
        }
        if (url.protocol !== 'https:' && !(url.protocol === 'http:' && url.origin === window.location.origin)) {
            return null;
        }
        const image = node('img', '', 'staff-menu-image');
        image.alt = '';
        image.loading = 'lazy';
        image.referrerPolicy = 'no-referrer';
        image.addEventListener('error', () => image.remove(), { once: true });
        image.src = url.href;
        return image;
    }

    function menuView(panel, api) {
        const endpoint = 'staff/menu.php';
        const content = panel.querySelector('[data-staff-content]');
        const filters = panel.querySelector('[data-menu-filters]');
        const editor = panel.querySelector('[data-menu-editor]');
        const byId = new Map();
        let editingId = null;

        // Gửi bộ lọc qua cùng luồng tải với thay đổi lựa chọn.
        filters.addEventListener('submit', event => {
            event.preventDefault();
            filters.elements.category_id.dispatchEvent(new Event('change'));
        });

        function resetEditor() {
            editor.reset();
            editingId = null;
            editor.querySelector('[data-menu-form-title]').textContent = 'Thêm món';
            editor.querySelector('[data-menu-reset]').hidden = true;
        }

        return {
            content, endpoint, shared: true,
            filters: [...filters.querySelectorAll('select')],
            clear: () => content.replaceChildren(),
            render(items) {
                byId.clear();
                // Món nổi trên đĩa: ảnh hiện có nằm trên một chiếc đĩa vẽ bằng CSS; không có ảnh hoặc ảnh lỗi thì chỉ còn đĩa.
                const cards = items.map(item => {
                    byId.set(item.id, item);
                    const card = node('article', '', 'tf-card staff-catalog-entry staff-dish');
                    card.dataset.available = String(item.is_available);
                    const plate = node('div', '', 'staff-dish__plate');
                    plate.setAttribute('aria-hidden', 'true');
                    const image = menuThumbnail(item.image_url);
                    if (image) plate.append(image);
                    const summary = node('div', '', 'staff-reservation__header');
                    summary.append(node('h2', item.name), badge(
                        item.is_available ? 'Đang bán' : 'Ngừng bán',
                        item.is_available ? 'available' : 'out_of_service',
                    ));
                    card.append(plate, summary, node('p', `${item.category_name} · ${item.cuisine_name}`, 'tf-muted'),
                        node('p', currency.format(item.price), 'tf-price staff-dish__price'));
                    if (item.description) card.append(node('p', item.description));
                    if (editor) card.append(button('Sửa món', { editMenuId: item.id }));
                    return card;
                });
                content.replaceChildren(...(cards.length ? cards : [node('p', 'Không có món phù hợp.', 'tf-empty')]));
            },
            subscribe(config) {
                async function refresh({ signal }) {
                    const ticket = config.begin();
                    const items = await api.get(endpoint, Object.fromEntries(new FormData(filters)), { signal });
                    if (!signal.aborted) config.onData(items, ticket);
                }
                return config.poll({
                    refresh,
                    async onEvents(events, context) {
                        if (events.some(event => event.event_type === 'menu.updated')) await refresh(context);
                    },
                });
            },
            bindActions(update) {
                if (!editor) return;
                const submit = editor.querySelector('[type="submit"]');
                const reset = editor.querySelector('[data-menu-reset]');
                reset.addEventListener('click', resetEditor);
                content.addEventListener('click', event => {
                    const edit = event.target.closest('[data-edit-menu-id]');
                    if (!edit || submit.disabled) return;
                    const item = byId.get(Number(edit.dataset.editMenuId));
                    editingId = item.id;
                    for (const name of ['name', 'category_id', 'cuisine_id', 'price', 'image_url', 'description']) {
                        editor.elements[name].value = item[name] ?? '';
                    }
                    editor.elements.is_available.checked = item.is_available;
                    editor.querySelector('[data-menu-form-title]').textContent = 'Sửa món';
                    reset.hidden = false;
                    editor.elements.name.focus();
                });
                editor.addEventListener('submit', async event => {
                    event.preventDefault();
                    if (submit.disabled) return;
                    const inputs = editor.elements;
                    const body = {
                        name: inputs.name.value.trim(),
                        category_id: Number(inputs.category_id.value),
                        cuisine_id: Number(inputs.cuisine_id.value),
                        price: Number(inputs.price.value),
                        image_url: inputs.image_url.value.trim() || null,
                        description: inputs.description.value.trim() || null,
                        is_available: inputs.is_available.checked,
                    };
                    submit.disabled = reset.disabled = true;
                    try {
                        const creating = editingId === null;
                        const saved = await update(editingId, body, creating ? 'Đã thêm món.' : 'Đã cập nhật món.',
                            creating ? 'POST' : 'PATCH');
                        if (saved) resetEditor();
                    } finally {
                        submit.disabled = reset.disabled = false;
                    }
                });
            },
        };
    }

    function ordersView(panel, api, showError) {
        const endpoint = 'staff/orders.php';
        const content = panel.querySelector('[data-staff-content]');
        const filters = panel.querySelector('[data-order-filters]');
        const tableFilter = filters.querySelector('[name="table_id"]');
        const reservationFilter = filters.querySelector('[name="reservation_id"]');
        const form = panel.querySelector('[data-order-create]');
        const fields = form.querySelector('fieldset');
        const bookingSelect = form.elements.reservation_id;
        const formContext = form.querySelector('[data-order-context]');
        const lines = form.querySelector('[data-order-lines]');
        const submit = form.querySelector('[type="submit"]');
        const activeCategories = new Set(panel.dataset.activeCategories.split(','));
        const activeCuisines = new Set(panel.dataset.activeCuisines.split(','));

        let branch = null;
        let branchTables = new Map();
        let reservationCodes = new Map();
        let eligible = new Map();
        let menu = [];
        let writing = false;

        function availableMenu() {
            return menu.filter(item => item.is_available && activeCategories.has(String(item.category_id))
                && activeCuisines.has(String(item.cuisine_id)));
        }

        function fillMenu(select, items) {
            options(select, 'Chọn món', items.map(item => [item.id, `${item.name} · ${currency.format(item.price)}`]));
        }

        function addLine() {
            const row = node('div', '', 'staff-order-line');
            const dishLabel = node('label', 'Món', 'tf-label');
            const qtyLabel = node('label', 'Số lượng', 'tf-label');
            const dish = node('select', '', 'tf-input');
            dish.name = 'menu_item_id';
            dish.required = true;
            fillMenu(dish, availableMenu());
            const qty = node('input', '', 'tf-input');
            Object.assign(qty, { name: 'quantity', type: 'number', min: '1', max: '4294967295', step: '1', value: '1', required: true });
            dishLabel.append(dish);
            qtyLabel.append(qty);
            row.append(dishLabel, qtyLabel, button('Bỏ dòng', { orderRemove: '' }));
            lines.append(row);
            return dish;
        }

        function updateFormState() {
            const booking = eligible.get(Number(bookingSelect.value));
            const hasItems = availableMenu().length > 0;
            fields.disabled = writing || eligible.size === 0;
            submit.disabled = !booking || !hasItems || writing;
            form.querySelector('[data-order-add]').disabled = !hasItems || writing;
            for (const remove of lines.querySelectorAll('[data-order-remove]')) {
                remove.disabled = lines.childElementCount === 1 || writing;
            }
            if (!eligible.size) {
                formContext.textContent = 'Cần lượt đặt đã check-in và bàn đang phục vụ để tạo đơn.';
            } else if (!hasItems) {
                formContext.textContent = 'Hiện không có món khả dụng để tạo đơn.';
            } else if (booking) {
                const table = branchTables.get(booking.table_id);
                formContext.textContent = `Bàn ${table.table_number} · ${table.vip_rate ? 'Phụ phí VIP 5%' : 'Không có phụ phí VIP'}`;
            } else {
                formContext.textContent = 'Chọn lượt đặt để xem thông tin bàn.';
            }
        }

        function resetBranch(next) {
            if (next === branch) return;
            branch = next;
            branchTables = new Map();
            reservationCodes = new Map();
            eligible = new Map();
            menu = [];
            options(tableFilter, 'Tất cả bàn', []);
            options(reservationFilter, 'Tất cả lượt đặt', []);
            options(bookingSelect, 'Chọn lượt đặt', []);
            tableFilter.disabled = reservationFilter.disabled = true;
            lines.replaceChildren();
            addLine();
            updateFormState();
        }

        async function loadLookups(branchId, signal, readMenu, readBranch) {
            const [items, tables, bookings] = await Promise.all([
                readMenu && api.get('staff/menu.php', {}, { signal }),
                readBranch && api.get('staff/tables.php', { branch_id: branchId }, { signal }),
                readBranch && api.get('staff/reservations.php', { branch_id: branchId }, { signal }),
            ]);
            if (signal.aborted) return;
            if (items) {
                menu = items;
                const available = availableMenu();
                for (const select of lines.querySelectorAll('select')) fillMenu(select, available);
            }
            if (tables && bookings) {
                branchTables = new Map(tables.map(table => [table.id, table]));
                reservationCodes = new Map(bookings.map(row => [row.id, row.reservation_code]));
                eligible = new Map(bookings.filter(row => row.status === 'checked_in'
                    && branchTables.get(row.table_id)?.physical_status === 'occupied').map(row => [row.id, row]));
                const bookingOptions = rows => rows.map(row => [row.id, `${row.reservation_code} · ${row.table_number}`]);
                options(tableFilter, 'Tất cả bàn', tables.map(table => [table.id, table.table_number]));
                options(reservationFilter, 'Tất cả lượt đặt', bookingOptions(bookings));
                options(bookingSelect, 'Chọn lượt đặt', bookingOptions([...eligible.values()]));
                tableFilter.disabled = tables.length === 0;
                reservationFilter.disabled = bookings.length === 0;
            }
            updateFormState();
        }

        function renderOrders(rows) {
            const names = new Map(menu.map(item => [item.id, item.name]));
            // Phiếu gọi món: đầu phiếu là số bàn, thân là các dòng món, đường xé ngăn phần tiền.
            const cards = rows.map(order => {
                const card = node('article', '', 'tf-card staff-catalog-entry staff-ticket');
                card.dataset.status = order.status;
                const heading = node('div', '', 'staff-reservation__header staff-ticket__header');
                heading.append(node('h2', `Đơn #${order.id}`), badge(orderLabels[order.status], order.status));
                const table = branchTables.get(order.table_id);
                const booking = reservationCodes.get(order.reservation_id) ?? '#' + order.reservation_id;
                const seat = node('p', `Bàn ${table?.table_number ?? order.table_id}`, 'staff-ticket__table');
                const meta = node('p', `Lượt đặt ${booking} · ${orderDate.format(new Date(order.created_at))}`, 'tf-muted');
                const items = node('ul', '', 'staff-order-items');
                for (const item of order.items) {
                    const line = node('li', '', 'staff-ticket__line');
                    const name = node('span', names.get(item.menu_item_id) ?? 'Món #' + item.menu_item_id, 'staff-ticket__dish');
                    name.append(node('small', `${currency.format(item.unit_price)} / phần`));
                    line.append(node('span', `${item.quantity}×`, 'staff-ticket__qty'), name,
                        node('span', currency.format(item.unit_price * item.quantity), 'staff-ticket__amount'));
                    items.append(line);
                }
                const tear = node('div', '', 'staff-ticket__tear');
                tear.setAttribute('aria-hidden', 'true');
                const totals = node('dl', '', 'staff-order-totals');
                for (const [label, amount] of [
                    ['Tiền món', order.subtotal_amount],
                    [`Phụ phí VIP (${order.vip_rate}%)`, order.vip_fee],
                    ['Tổng cộng', order.total_amount],
                ]) {
                    totals.append(node('dt', label), node('dd', currency.format(amount), 'tf-price'));
                }
                card.append(heading, seat, meta, items, tear, totals);
                if (order.status === 'open') {
                    const actions = node('div', '', 'staff-management__actions');
                    actions.append(button('Hoàn thành đơn', { orderId: order.id, orderStatus: 'completed' }),
                        button('Hủy đơn', { orderId: order.id, orderStatus: 'cancelled' }));
                    for (const action of actions.children) action.disabled = writing;
                    card.append(actions);
                }
                return card;
            });
            content.replaceChildren(...(cards.length ? cards : [node('p', 'Không có đơn phù hợp.', 'tf-empty')]));
        }

        addLine();
        return {
            content, endpoint,
            filters: [...filters.querySelectorAll('select:not([name="branch_id"])')],
            clear(branchId) {
                resetBranch(branchId);
                content.replaceChildren();
            },
            render: renderOrders,
            subscribe(config) {
                const { branchId } = config;
                resetBranch(branchId);
                async function readOrders({ signal }) {
                    const ticket = config.begin();
                    const rows = await api.get(endpoint, {
                        branch_id: branchId, table_id: tableFilter.value, reservation_id: reservationFilter.value,
                        status: filters.querySelector('[name="status"]').value,
                    }, { signal });
                    if (!signal.aborted) config.onData(rows, ticket);
                }
                return config.poll({
                    refresh: readOrders,
                    async snapshot(context) {
                        await loadLookups(branchId, context.signal, true, true);
                        if (!context.signal.aborted) await readOrders(context);
                    },
                    async onEvents(events, context) {
                        const menuChanged = events.some(event => event.event_type === 'menu.updated');
                        const branchChanged = events.some(event => event.event_type === 'table.status_changed'
                            || event.event_type.startsWith('reservation.'));
                        if (menuChanged || branchChanged) await loadLookups(branchId, context.signal, menuChanged, branchChanged);
                        if (!context.signal.aborted && (menuChanged || branchChanged
                            || events.some(event => event.event_type.startsWith('order.')))) {
                            await readOrders(context);
                        }
                    },
                });
            },
            bindActions(update) {
                async function save(...args) {
                    if (writing) return false;
                    writing = true;
                    updateFormState();
                    for (const action of content.querySelectorAll('[data-order-id]')) action.disabled = true;
                    try {
                        return await update(...args);
                    } finally {
                        writing = false;
                        updateFormState();
                        for (const action of content.querySelectorAll('[data-order-id]')) action.disabled = false;
                    }
                }

                bookingSelect.addEventListener('change', updateFormState);
                form.querySelector('[data-order-add]').addEventListener('click', () => {
                    addLine().focus();
                    updateFormState();
                });
                lines.addEventListener('click', event => {
                    if (!event.target.closest('[data-order-remove]') || lines.childElementCount === 1) return;
                    event.target.closest('.staff-order-line').remove();
                    updateFormState();
                });
                form.addEventListener('submit', async event => {
                    event.preventDefault();
                    const booking = eligible.get(Number(bookingSelect.value));
                    if (!booking || writing) return;
                    const items = [...lines.children].map(row => ({
                        menu_item_id: Number(row.querySelector('select').value),
                        quantity: Number(row.querySelector('input').value),
                    }));
                    if (new Set(items.map(item => item.menu_item_id)).size !== items.length) {
                        showError('Mỗi món chỉ xuất hiện một lần. Hãy tăng số lượng trên cùng một dòng.');
                        return;
                    }
                    const saved = await save(null, { reservation_id: booking.id, table_id: booking.table_id, items },
                        'Đã tạo đơn gọi món.', 'POST');
                    if (saved) {
                        lines.replaceChildren();
                        addLine();
                        updateFormState();
                    }
                });
                content.addEventListener('click', event => {
                    const action = event.target.closest('[data-order-id]');
                    if (!action || writing) return;
                    const status = action.dataset.orderStatus;
                    if (status === 'cancelled' && !window.confirm('Hủy đơn gọi món này?')) return;
                    save(Number(action.dataset.orderId), { status }, status === 'completed' ? 'Đã hoàn thành đơn.' : 'Đã hủy đơn.');
                });
            },
        };
    }

    window.createStaffCatalogView = (panel, api, showError) => panel.dataset.staffCatalog === 'menu'
        ? menuView(panel, api)
        : ordersView(panel, api, showError);
})();
