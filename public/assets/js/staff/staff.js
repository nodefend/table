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
        function renderDashboard(data) {
            for (const counter of counters) {
                const [group, key] = counter.dataset.count.split('.');
                const value = key ? data?.[group]?.[key] : data?.[group];
                counter.textContent = Number.isSafeInteger(value) ? String(value) : '—';
            }
        }

        return {
            content: panel.querySelector('[data-staff-metrics]') ?? panel,
            filters: [dateInput],
            clear: () => renderDashboard(),
            render: renderDashboard,
            subscribe: options => startDashboardPolling({ ...options, date: dateInput.value || undefined }),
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
        let paused = false;

        function showStatus(text, state = 'idle') {
            if (!status) return;
            status.dataset.state = state;
            if (status.textContent !== text) status.textContent = text;
        }

        const selectedBranch = () => view.shared || role === 'staff' ? assignedBranchId : branchSelect.value;

        function stopPolling() {
            version++;
            polling?.stop();
            polling = null;
            view.content.setAttribute('aria-busy', 'false');
        }

        function startPolling(clear = true) {
            stopPolling();
            if (paused || !branchesReady) return;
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

            polling = view.subscribe({
                branchId,
                // Gọi trước khi view tải lại snapshot; bỏ qua lô sự kiện của luồng cũ khi đã đổi chi nhánh.
                onEvents(events) {
                    if (current !== version) return;
                    notifications?.receive(events);
                },
                onData(data) {
                    if (current !== version) return;
                    view.render(data);
                    view.content.setAttribute('aria-busy', 'false');
                },
                onState(state) {
                    if (current !== version) return;
                    if (state === 'connected') showStatus('Đang cập nhật trực tiếp', state);
                    if (state === 'static') showStatus('Đã tải thực đơn.');
                    if (state === 'reconnecting') showStatus('Đang kết nối lại…', state);
                    if (state === 'stopped') {
                        view.content.setAttribute('aria-busy', 'false');
                        showStatus('Đã dừng cập nhật trực tiếp. Tải lại trang để kết nối.', state);
                    }
                },
                onError(error) {
                    if (current !== version) return;
                    if (error.status === 401) {
                        window.location.replace('login.php');
                    } else if (error.status === 403) {
                        showError('Bạn không còn quyền truy cập chi nhánh này.');
                    } else if (error.status === 422) {
                        showError(error.message || 'Bộ lọc hiện tại không hợp lệ.');
                    }
                },
            });
        }

        async function loadBranches() {
            if (branchSelect) branchSelect.disabled = true;
            showStatus(view.shared ? 'Đang tải thực đơn…' : 'Đang tải chi nhánh…', 'loading');
            try {
                const branches = await api.get('staff/branches.php');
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
                    window.location.replace('login.php');
                    return;
                }
                showStatus('Không tải được chi nhánh.', 'error');
                showError(error.message || 'Vui lòng tải lại trang.');
            }
        }

        function onFilterChange() {
            showError();
            showSuccess();
            startPolling();
        }

        branchSelect?.addEventListener('change', onFilterChange);
        for (const input of view.filters) input.addEventListener('change', onFilterChange);
        view.bindActions?.(async (id, changes, message, method = 'PATCH') => {
            const branchId = selectedBranch();
            if (paused || !branchesReady || (!branchId && !view.shared)) return false;
            const stillInScope = () => !paused && branchId === selectedBranch();
            const query = view.shared ? { id } : { branch_id: branchId, id };
            showError();
            showSuccess();
            try {
                if (method === 'POST') {
                    await api.post(view.endpoint, changes, { query });
                } else {
                    await api.patch(view.endpoint, changes, { query });
                }
                if (stillInScope()) {
                    showSuccess(message);
                    startPolling(false);
                }
                return stillInScope();
            } catch (error) {
                if (!stillInScope()) return false;
                if (error.status === 401) {
                    window.location.replace('login.php');
                    return false;
                }
                showError(error.message || 'Không thể cập nhật. Vui lòng thử lại.');
                if (error.status === 409) startPolling(false);
                return false;
            }
        });
        loadBranches();

        return {
            pause() {
                paused = true;
                stopPolling();
            },
            resume() {
                paused = false;
                startPolling();
            },
        };
    }

    let liveView = null;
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
    window.addEventListener('pagehide', () => liveView?.pause());
    window.addEventListener('pageshow', event => {
        if (event.persisted) liveView?.resume();
    });

    if (logoutButton) {
        logoutButton.addEventListener('click', async event => {
            event.preventDefault();
            if (logoutButton.disabled) return;

            logoutButton.disabled = true;
            liveView?.pause();
            showError();
            try {
                await api.logout();
                notifications?.clear();
                window.location.replace('login.php');
            } catch (error) {
                if (error.status === 401) {
                    notifications?.clear();
                    window.location.replace('login.php');
                    return;
                }
                showError(error.message || 'Đăng xuất chưa hoàn tất. Vui lòng thử lại.');
                logoutButton.disabled = false;
                liveView?.resume();
            }
        });
    }
})();




