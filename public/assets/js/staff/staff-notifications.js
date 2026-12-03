(() => {
    'use strict';

    const messages = new Map([
        ['reservation.created', 'Có lượt đặt bàn mới'],
        ['reservation.updated', 'Đã cập nhật lượt đặt bàn'],
        ['table.status_changed', 'Đã đổi trạng thái bàn'],
        ['order.created', 'Có đơn gọi món mới'],
        ['order.updated', 'Đã cập nhật đơn gọi món'],
    ]);
    const vietnamTime = new Intl.DateTimeFormat('vi-VN', {
        timeZone: 'Asia/Ho_Chi_Minh', dateStyle: 'short', timeStyle: 'short',
    });

    const emptyState = () => ({ items: [], unread: 0, readThrough: 0, cursor: null });

    window.createStaffNotifications = function (root, userId) {
        const count = root.querySelector('[data-notification-count]');
        const markRead = root.querySelector('[data-notifications-read]');
        const empty = root.querySelector('[data-notifications-empty]');
        const list = root.querySelector('[data-notifications-list]');
        const status = root.parentElement.querySelector('[data-notifications-status]');
        const states = new Map();
        const prefix = `tableflow.staff.notifications.${userId}.`;
        let branch = null;
        let state = emptyState();

        function loadState() {
            try {
                const saved = JSON.parse(sessionStorage.getItem(prefix + branch));
                if (Array.isArray(saved?.items) && Number.isSafeInteger(saved.unread)
                    && saved.unread >= 0 && Number.isSafeInteger(saved.readThrough)) {
                    const items = saved.items.filter(item => Number.isSafeInteger(item?.id)
                        && messages.has(item.type) && Number.isFinite(Date.parse(item.createdAt))).slice(0, 30);
                    return { items, unread: items.length ? saved.unread : 0, readThrough: saved.readThrough,
                        cursor: Number.isSafeInteger(saved.cursor) && saved.cursor >= 0 ? saved.cursor : null };
                }
            } catch {
                // Nếu trình duyệt chặn sessionStorage, vẫn hiển thị trong trang hiện tại.
            }
            return states.get(branch) ?? emptyState();
        }

        function saveState() {
            states.set(branch, state);
            try {
                sessionStorage.setItem(prefix + branch, JSON.stringify(state));
            } catch {
                // Dữ liệu vẫn có trong states cho tới khi rời trang.
            }
        }

        function render() {
            count.textContent = String(state.unread);
            count.setAttribute('aria-label', `${state.unread} thông báo chưa đọc`);
            count.hidden = state.unread === 0;
            markRead.disabled = state.unread === 0;
            empty.hidden = state.items.length > 0;
            empty.textContent = branch ? 'Chưa có thông báo.' : 'Chọn chi nhánh để xem thông báo.';
            const entries = state.items.map(item => {
                const row = document.createElement('li');
                row.className = 'staff-notifications__item';
                if (item.id > state.readThrough) row.dataset.unread = 'true';
                const label = document.createElement('span');
                label.textContent = messages.get(item.type);
                const time = document.createElement('time');
                time.dateTime = item.createdAt;
                time.textContent = vietnamTime.format(new Date(item.createdAt));
                row.append(label, time);
                return row;
            });
            list.replaceChildren(...entries);
        }

        function selectBranch(branchId) {
            const next = branchId ? String(branchId) : null;
            if (branch === next) return;
            branch = next;
            root.open = false;
            status.textContent = '';
            state = branch ? loadState() : emptyState();
            render();
        }

        function receive(events) {
            if (!branch) return;
            // api.js xác nhận ID tăng dần trong mỗi lô. Cursor riêng ngăn lặp thông báo sau retry.
            let lastId = state.items[0]?.id ?? 0;
            let added = 0;
            for (const event of events) {
                if (String(event.branch_id) !== branch || !messages.has(event.event_type)
                    || !Number.isSafeInteger(event.id) || event.id <= lastId
                    || !Number.isFinite(Date.parse(event.created_at))) continue;
                const { id, event_type: type, created_at: createdAt } = event;
                state.items.unshift({ id, type, createdAt });
                lastId = id;
                added++;
            }
            if (added === 0) return;
            state.items = state.items.slice(0, 30);
            state.unread += added;
            saveState();
            render();
            status.textContent = `Có ${state.unread} thông báo chưa đọc.`;
            showToast(state.items[0], added);
        }

        // Toast nổi chỉ để nhìn thấy nhanh; trình đọc màn hình đã nghe qua vùng status ở trên nên toast bị ẩn với nó.
        // Đặt trong <main> để bị xóa cùng trang khi phiên kết thúc.
        function showToast(item, added) {
            const main = root.closest('main');
            if (!main) return;
            let stack = main.querySelector('.staff-toasts');
            if (!stack) {
                stack = document.createElement('div');
                stack.className = 'staff-toasts';
                stack.setAttribute('aria-hidden', 'true');
                main.append(stack);
            }
            const toast = document.createElement('div');
            toast.className = 'staff-toast';
            toast.dataset.kind = item.type.split('.')[0];
            const title = document.createElement('strong');
            title.textContent = messages.get(item.type);
            const detail = document.createElement('span');
            detail.textContent = added > 1 ? `và ${added - 1} thông báo khác` : vietnamTime.format(new Date(item.createdAt));
            toast.append(title, detail);
            stack.prepend(toast);
            while (stack.childElementCount > 3) stack.lastElementChild.remove();
            setTimeout(() => {
                toast.remove();
                if (!stack.childElementCount) stack.remove();
            }, 6000);
        }

        // Gọi sau mỗi lần bootstrap. Cursor mới nhất mà nhỏ hơn ID đã lưu nghĩa là DB vừa được import lại:
        // thông báo cũ thuộc DB trước, nếu giữ thì mọi ID mới sẽ bị coi là trùng.
        function resync(cursor) {
            if (!branch || !(cursor < (state.items[0]?.id ?? 0))) return;
            state = emptyState();
            saveState();
            render();
        }

        function clear() {
            states.clear();
            try {
                for (let index = sessionStorage.length - 1; index >= 0; index--) {
                    const key = sessionStorage.key(index);
                    if (key?.startsWith(prefix)) sessionStorage.removeItem(key);
                }
            } catch {}
            root.closest('main')?.querySelector('.staff-toasts')?.remove();
            selectBranch(null);
        }

        markRead.addEventListener('click', () => {
            state.unread = 0;
            state.readThrough = state.items[0]?.id ?? 0;
            saveState();
            render();
            status.textContent = 'Đã đánh dấu tất cả thông báo đã đọc.';
            root.querySelector('summary').focus();
        });

        // Cursor sự kiện đã xác nhận của chi nhánh đang xem, để trang kế tiếp tiếp tục từ đó.
        function getCursor() {
            return branch ? state.cursor : null;
        }

        function setCursor(id) {
            if (!branch || !Number.isSafeInteger(id) || id < 0 || id === state.cursor) return;
            state.cursor = id;
            saveState();
        }

        return { selectBranch, receive, resync, clear, getCursor, setCursor };
    };
})();
