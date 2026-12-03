(() => {
    'use strict';

    const loginForm = document.querySelector('[data-staff-login]');
    const dashboard = document.querySelector('[data-staff-dashboard]');
    const management = document.querySelector('[data-staff-management]');
    const catalog = document.querySelector('[data-staff-catalog]');
    const logoutButton = document.querySelector('[data-staff-logout]');
    if (!loginForm && !dashboard && !management && !catalog && !logoutButton) return;

    const errorBox = document.querySelector('[data-staff-error]');
    function showError(message = '') {
        if (!errorBox) return;
        errorBox.textContent = message;
        errorBox.hidden = message === '';
    }

    const successBox = document.querySelector('[data-staff-success]');
    function showSuccess(message = '') {
        if (!successBox) return;
        successBox.textContent = message;
        successBox.hidden = message === '';
    }

    const api = window.TableFlowAPI;
    if (!api) {
        showError('Không tải được kết nối TableFlow. Vui lòng tải lại trang.');
        return;
    }

    const csrfToken = document.querySelector('meta[name="staff-csrf"]')?.content;
    if (csrfToken) api.setCsrfToken(csrfToken);

    // Live Notification: dùng chung luồng Long Polling của trang, không mở request thứ hai.
    const notificationRoot = document.querySelector('[data-staff-notifications]');
    const notifications = notificationRoot && typeof window.createStaffNotifications === 'function'
        ? window.createStaffNotifications(notificationRoot, notificationRoot.dataset.userId)
        : null;

    // ---- Kết thúc phiên ở mọi tab ------------------------------------------------------
    // Các tab cùng trình duyệt dùng chung cookie. Request chờ chỉ biết phiên đã mất khi nó kết thúc
    // (tối đa 20 giây), nên tab đăng xuất báo ngay cho tab khác. Kênh này chỉ mang tên sự kiện, không mang dữ liệu.
    const sessionChannel = typeof BroadcastChannel === 'function' ? new BroadcastChannel('tableflow-staff-session') : null;
    const signedIn = notificationRoot !== null;
    let liveView = null;
    let sessionEnded = false;
    let loggingOut = false;

    // Xóa cả vùng main: response về muộn chỉ còn ghi vào node đã tách khỏi trang, không thể hiện lại dữ liệu.
    function wipePage() {
        sessionEnded = true;
        liveView?.stop();
        api.stopAllPolling();
        api.setCsrfToken('');
        const link = document.createElement('a');
        link.href = 'login.php';
        link.textContent = 'Phiên làm việc đã kết thúc. Đăng nhập lại.';
        document.querySelector('main').replaceChildren(link);
        document.querySelector('[data-staff-motion]')?.remove();   // không chuyển cảnh từ trang vừa hết phiên
    }

    function endSession() {
        if (sessionEnded) return;
        // Chỉ tab bấm đăng xuất mới báo. Tab nhận 401 có thể đang giữ phiên cũ trong khi tab khác đã đăng nhập lại.
        if (loggingOut) sessionChannel?.postMessage('logout');
        wipePage();
        notifications?.clear();
        window.location.replace('login.php');
    }

    if (sessionChannel && signedIn) {
        sessionChannel.onmessage = ({ data }) => {
            if (data === 'logout') endSession();
            // Tab khác vừa đăng nhập: tài khoản và CSRF token của trang này đã cũ.
            if (data === 'login' && !sessionEnded) {
                wipePage();
                window.location.reload();
            }
        };
    }

    if (loginForm) {
        const submit = loginForm.querySelector('[type="submit"]');
        let signingIn = false;
        loginForm.addEventListener('submit', async event => {
            event.preventDefault();
            if (signingIn) return;

            const form = new FormData(loginForm);
            const username = String(form.get('username') ?? '').trim();
            const password = String(form.get('password') ?? '');
            if (!username || !password) {
                showError('Vui lòng nhập tên đăng nhập và mật khẩu.');
                return;
            }

            signingIn = true;
            if (submit) submit.disabled = true;
            loginForm.setAttribute('aria-busy', 'true');
            showError();
            try {
                await api.login({ username, password });
                sessionChannel?.postMessage('login');
                window.location.replace('dashboard.php');
            } catch (error) {
                showError(error.message || 'Đăng nhập chưa thành công.');
            } finally {
                signingIn = false;
                if (submit) submit.disabled = false;
                loginForm.setAttribute('aria-busy', 'false');
            }
        });
    }

    function dashboardView(panel) {
        const startDashboardPolling = window.startStaffDashboardPolling;
        if (typeof startDashboardPolling !== 'function') {
            showError('Không tải được chức năng cập nhật trực tiếp. Vui lòng tải lại trang.');
            return null;
        }

        const dateInput = panel.querySelector('input[name="date"]');
        if (!dateInput) return null;
        const counters = panel.querySelectorAll('[data-count]');
        const gauge = panel.querySelector('[data-gauge]');
        const shares = panel.querySelectorAll('[data-share]');
        const tasks = panel.querySelectorAll('[data-task]');
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)');

        function readCount(data, path) {
            const [group, key] = path.split('.');
            const value = key ? data?.[group]?.[key] : data?.[group];
            return Number.isSafeInteger(value) ? value : null;
        }

        function renderDashboard(data) {
            for (const counter of counters) {
                const text = String(readCount(data, counter.dataset.count) ?? '—');
                if (counter.textContent === text) continue;
                // Chỉ nhấn khi một số đổi sang số khác, không nhấn lần tải đầu hoặc khi xóa số liệu.
                if (counter.textContent !== '—' && text !== '—' && !calm.matches) {
                    counter.animate([{ opacity: .25 }, { opacity: 1 }], { duration: 200 });
                }
                counter.textContent = text;
            }
            // Biểu đồ chỉ minh họa cùng số liệu ở danh sách bên dưới; CSS vẽ từ các biến này.
            const tables = data?.table_counts ?? {};
            const total = Object.values(tables).reduce((sum, count) => sum + count, 0);
            for (const key of ['occupied', 'cleaning', 'out_of_service']) {
                gauge?.style.setProperty(`--${key}`, total ? (tables[key] / total) * 100 : 0);
            }
            for (const share of shares) share.style.setProperty('--count', readCount(data, share.dataset.share) ?? 0);
            for (const task of tasks) task.toggleAttribute('data-active', readCount(data, task.dataset.task) > 0);
        }

        return {
            content: panel.querySelector('[data-staff-metrics]') ?? panel,
            filters: [dateInput],
            clear: () => renderDashboard(),
            render: renderDashboard,
            subscribe: options => startDashboardPolling({ ...options, readDate: () => dateInput.value || undefined }),
        };
    }

    function setupLiveView(panel, view) {
        if (!view) return null;
        const branchSelect = panel.querySelector('select[name="branch_id"]');
        const status = panel.querySelector('[data-staff-connection]');
        const role = panel.dataset.role;
        if ((!view.shared && !branchSelect) || !['staff', 'admin'].includes(role)) {
            showError('Trang quản lý thiếu bộ lọc hoặc thông tin vai trò Staff.');
            return null;
        }

        let assignedBranchId = '';
        let branchesReady = false;
        let polling = null;
        let version = 0;
        // Số thứ tự của mỗi lần tải lại, để response cũ không đè lên response mới hơn
        // và response của bộ lọc cũ không hiện ra sau khi đã đổi bộ lọc.
        let issued = 0;
        let applied = 0;
        let connection = null;   // trạng thái gần nhất của luồng poll
        let retryTimer;

        function showStatus(text, state = 'idle') {
            if (!status) return;
            status.dataset.state = state;
            if (status.textContent !== text) status.textContent = text;
        }

        // Render thay toàn bộ node, nên focus được nhớ theo data-* rồi trả lại cho phần tử tương ứng.
        let writing = false;
        function focusKey() {
            const focused = document.activeElement;
            return view.content.contains(focused) && focused !== view.content
                ? { tag: focused.tagName, data: { ...focused.dataset } } : null;
        }

        function restoreFocus(key) {
            // Người dùng đã chuyển sang chỗ khác thì không giành lại focus.
            if (!key || document.activeElement !== document.body) return;
            const idNames = ['actionId', 'orderId', 'editMenuId', 'tableId'];
            const id = idNames.find(name => name in key.data);
            const candidates = [...view.content.querySelectorAll(id ? 'button:not(:disabled)' : `${key.tag}[tabindex]`)];
            const same = candidates.find(node => Object.entries(key.data).every(([name, value]) => node.dataset[name] === value));
            // Nút cũ không còn vì trạng thái đã đổi: chọn nút khác của cùng đối tượng, cuối cùng là cả danh sách.
            const sibling = id && candidates.find(node => node.dataset[id] === key.data[id]);
            const target = same ?? sibling ?? view.content;
            if (target === view.content) target.tabIndex = -1;
            target.focus({ preventScroll: true });
        }

        const selectedBranch = () => view.shared || role === 'staff' ? assignedBranchId : branchSelect.value;

        function stopPolling() {
            version++;
            clearTimeout(retryTimer);
            polling?.stop();
            polling = null;
            connection = null;
            view.content.setAttribute('aria-busy', 'false');
        }

        function showConnection() {
            const texts = {
                connected: 'Đang cập nhật trực tiếp', reconnecting: 'Đang kết nối lại…',
                stopped: 'Đã dừng cập nhật trực tiếp. Tải lại trang để kết nối.',
            };
            if (connection === 'static') showStatus('Đã tải thực đơn.');
            else if (texts[connection]) showStatus(texts[connection], connection);
        }

        // 401: kết thúc phiên. 4xx khác: lỗi của bộ lọc, báo cho người dùng và giữ nguyên luồng sự kiện.
        // Lỗi còn lại (mạng, 429, 5xx) trả true để nơi gọi thử lại.
        function shouldRetry(error) {
            if (error.status === 401) {
                endSession();
                return false;
            }
            if (error.status === 429 || error.status < 400 || error.status >= 500) return true;
            showError(error.message || 'Bộ lọc hiện tại không hợp lệ.');
            return false;
        }

        // Chỉ gọi khi mở trang hoặc đổi chi nhánh. Bootstrap lấy cursor mới nhất, nên khởi động lại
        // luồng ở chỗ khác sẽ nhảy qua các sự kiện chưa đọc. Đổi bộ lọc hoặc ghi dữ liệu thì dùng refreshNow().
        function startPolling(clear = true) {
            stopPolling();
            if (sessionEnded || !branchesReady) return;
            const branchId = selectedBranch();
            // Trang thực đơn của Admin đăng ký sự kiện qua một chi nhánh bất kỳ chỉ để nhận
            // menu.updated, nên không hiển thị thông báo chi nhánh ở trang đó.
            notifications?.selectBranch(view.shared && role !== 'staff' ? null : branchId);
            if (clear) {
                view.clear(branchId);
            }
            if (!branchId && !view.shared) {
                showStatus('Chọn chi nhánh để xem dữ liệu.');
                return;
            }

            const current = version;
            view.content.setAttribute('aria-busy', 'true');
            showStatus('Đang tải dữ liệu…', 'loading');

            applied = issued;   // bỏ response của chi nhánh trước
            let failure = null;
            let bootstrapped = false;

            function onState(state) {
                if (current !== version) return;
                connection = state;
                // Chỉ so ngay sau bootstrap. Lúc gửi lại sau lỗi, cursor chưa xác nhận nên nhỏ hơn ID đã nhận là bình thường.
                if (state === 'connecting') bootstrapped = true;
                if (state === 'connected' && bootstrapped) {
                    bootstrapped = false;
                    notifications?.resync(polling.cursor());
                    notifications?.setCursor(polling.cursor());
                }
                if (state === 'connecting' || state === 'connected') failure = null;
                showConnection();
                if (state !== 'stopped') return;
                view.content.setAttribute('aria-busy', 'false');
                // api.js dừng mọi luồng khi nhận 401 nhưng không gọi onError, nên dừng mà không có lỗi là mất phiên.
                if (failure === null) endSession();
                else if (failure.status === 403) {
                    view.clear('');
                    showError('Bạn không còn quyền truy cập chi nhánh này.');
                }
            }

            const guard = task => async (...args) => {
                try {
                    await task(...args);
                } catch (error) {
                    if (current !== version) return;
                    if (shouldRetry(error)) throw error;   // api.js thử lại, chưa xác nhận cursor
                }
            };

            polling = view.subscribe({
                branchId,
                // Gọi ngay trước khi gửi request; trả số thứ tự cho onData.
                begin: () => ++issued,
                onData(data, ticket) {
                    if (current !== version || ticket <= applied) return;
                    applied = ticket;
                    const focused = focusKey();
                    view.render(data);
                    if (!writing) restoreFocus(focused);
                    view.content.setAttribute('aria-busy', 'false');
                },
                // refresh: tải lại danh sách. snapshot: lần tải đầu. onEvents: phản ứng của trang với sự kiện.
                poll({ refresh, snapshot = refresh, onEvents }) {
                    const controller = new AbortController();
                    const context = { signal: controller.signal, branchId };
                    let stream = null;
                    if (branchId) {
                        stream = api.startPolling({
                            branchId,
                            maxRetries: Number.MAX_SAFE_INTEGER,   // mất mạng lâu vẫn giữ cursor, nghỉ tối đa 15 giây
                            initialCursor: notifications?.getCursor() ?? null,   // tiếp tục từ trang trước, không bỏ sót lúc chuyển trang
                            onSnapshot: guard(snapshot),
                            onEvents: guard(async (events, eventContext) => {
                                // Lô sự kiện của luồng cũ bị bỏ; lô gửi lại sau lỗi được khử trùng theo event.id.
                                if (current !== version) return;
                                try {
                                    notifications?.receive(events);
                                    notifications?.setCursor(events.at(-1).id);
                                } catch {
                                    // Không phải phản hồi của server: lỗi xử lý ở trình duyệt được đổi thành lỗi có thể thử lại
                                    // (status >= 500) để api.js gửi lại lô với cursor cũ. Không đưa nội dung exception ra giao diện.
                                    throw new api.ApiError('Không xử lý được thông báo mới.', 500, 'NOTIFICATION_FAILED');
                                }
                                await onEvents(events, eventContext);
                            }),
                            onState,
                            onError(error) {
                                failure = error;
                            },
                        });
                    } else {
                        // Admin vẫn quản lý được thực đơn chung khi không còn chi nhánh để đăng ký sự kiện.
                        snapshot(context).then(() => onState('static')).catch(error => {
                            failure = error;
                            onState('stopped');
                        });
                    }
                    return {
                        stop() {
                            controller.abort();
                            stream?.stop();
                        },
                        refresh: () => refresh(context),
                        cursor: () => stream.cursor,
                    };
                },
            });
        }

        // Tải lại danh sách mà không đụng tới luồng sự kiện. Lỗi tạm thời thì tự thử lại ở nền.
        async function refreshNow(attempt = 0) {
            clearTimeout(retryTimer);
            if (!polling || connection === 'stopped') {
                startPolling(false);
                return;
            }
            const current = version;
            view.content.setAttribute('aria-busy', 'true');
            try {
                await polling.refresh();
                if (current === version) showConnection();
            } catch (error) {
                if (current !== version) return;
                if (shouldRetry(error)) {
                    showStatus('Đang kết nối lại…', 'reconnecting');
                    retryTimer = setTimeout(() => refreshNow(attempt + 1), Math.min(1000 * 2 ** attempt, 15000));
                } else {
                    view.content.setAttribute('aria-busy', 'false');
                    showConnection();
                }
            }
        }

        async function loadBranches() {
            if (branchSelect) branchSelect.disabled = true;
            showStatus(view.shared ? 'Đang tải thực đơn…' : 'Đang tải chi nhánh…', 'loading');
            try {
                const branches = await api.get('staff/branches.php');
                if (sessionEnded) return;
                const active = branches.filter(branch => branch.is_active);
                if (view.shared) {
                    // Thực đơn chung. Chi nhánh hoạt động chỉ dùng để đăng ký sự kiện.
                    assignedBranchId = active.length ? String(active[0].id) : '';
                    branchesReady = true;
                    startPolling();
                    return;
                }
                branchSelect.replaceChildren(
                    new Option('Chọn chi nhánh', ''),
                    ...active.map(branch => new Option(branch.name, String(branch.id))),
                );
                if (role === 'staff' && active.length === 1) {
                    assignedBranchId = String(active[0].id);
                    branchSelect.value = assignedBranchId;
                }
                if (active.length === 0 || (role === 'staff' && !assignedBranchId)) {
                    showStatus('Không có chi nhánh hoạt động được phân quyền.');
                    return;
                }
                branchSelect.disabled = role === 'staff';
                branchesReady = true;
                startPolling();
            } catch (error) {
                if (error.status === 401) {
                    endSession();
                    return;
                }
                showStatus('Không tải được chi nhánh.', 'error');
                showError(error.message || 'Vui lòng tải lại trang.');
            }
        }

        branchSelect?.addEventListener('change', () => {
            showError();
            showSuccess();
            startPolling();
        });
        for (const input of view.filters) {
            input.addEventListener('change', () => {
                showError();
                showSuccess();
                if (!branchesReady || (!selectedBranch() && !view.shared)) return;
                applied = issued;   // response của bộ lọc cũ về muộn sẽ bị bỏ
                view.clear(selectedBranch());
                showStatus('Đang tải dữ liệu…', 'loading');
                refreshNow();
            });
        }
        view.bindActions?.(async (id, changes, message, method = 'PATCH') => {
            const branchId = selectedBranch();
            if (sessionEnded || !branchesReady || (!branchId && !view.shared)) return false;
            const stillInScope = () => !sessionEnded && branchId === selectedBranch();
            const query = view.shared ? { id } : { branch_id: branchId, id };
            showError();
            showSuccess();
            const focused = focusKey();
            writing = true;
            try {
                if (method === 'POST') {
                    await api.post(view.endpoint, changes, { query });
                } else {
                    await api.patch(view.endpoint, changes, { query });
                }
                if (stillInScope()) {
                    showSuccess(message);
                    await refreshNow();
                }
                return stillInScope();
            } catch (error) {
                if (error.status === 401) {
                    endSession();
                    return false;
                }
                if (!stillInScope()) return false;
                showError(error.code === 'CSRF_INVALID' || error.code === 'CSRF_TOKEN_MISSING'
                    ? 'Phiên đăng nhập đã thay đổi. Hãy tải lại trang rồi thử lại.'
                    : error.message || 'Không thể cập nhật. Vui lòng thử lại.');
                if (error.status === 409) await refreshNow();
                return false;
            } finally {
                writing = false;
                setTimeout(() => restoreFocus(focused));   // sau khi view bật lại các nút thao tác
            }
        });
        loadBranches();

        return { stop: stopPolling };
    }

    if (dashboard) {
        liveView = setupLiveView(dashboard, dashboardView(dashboard));
    } else if (management) {
        if (typeof window.createStaffManagementView === 'function') {
            liveView = setupLiveView(management, window.createStaffManagementView(management, api));
        } else {
            showError('Không tải được trang quản lý. Vui lòng tải lại trang.');
        }
    } else if (catalog) {
        if (typeof window.createStaffCatalogView === 'function') {
            liveView = setupLiveView(catalog, window.createStaffCatalogView(catalog, api, showError));
        } else {
            showError('Không tải được trang quản lý. Vui lòng tải lại trang.');
        }
    }
    // Trang nằm trong bộ nhớ back/forward không nhận được tín hiệu đăng xuất, nên không để dữ liệu ở lại;
    // khi quay về thì tải lại từ server để kiểm tra phiên.
    if (signedIn) {
        window.addEventListener('pagehide', event => {
            if (event.persisted) wipePage();
            else liveView?.stop();
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) window.location.reload();
        });
    }

    if (logoutButton) {
        logoutButton.addEventListener('click', async event => {
            event.preventDefault();
            if (logoutButton.disabled) return;

            logoutButton.disabled = true;
            loggingOut = true;
            showError();
            try {
                // Không dùng api.logout(): hàm đó dừng poll trước khi biết kết quả, đăng xuất lỗi sẽ mất cursor.
                await api.post('staff/logout.php');
            } catch (error) {
                if (error.status !== 401) {
                    showError(error.message || 'Đăng xuất chưa hoàn tất. Vui lòng thử lại.');
                    logoutButton.disabled = false;
                    loggingOut = false;
                    return;
                }
            }
            endSession();
        });
    }
})();




