(() => {
    'use strict';

    const loginForm = document.querySelector('[data-staff-login]');
    const dashboard = document.querySelector('[data-staff-dashboard]');
    const logoutButton = document.querySelector('[data-staff-logout]');
    if (!loginForm && !dashboard && !logoutButton) return;

    const errorBox = document.querySelector('[data-staff-error]');
    function showError(message = '') {
        if (!errorBox) return;
        errorBox.textContent = message;
        errorBox.hidden = message === '';
    }

    const api = window.TableFlowAPI;
    if (!api) {
        showError('Không tải được kết nối TableFlow. Vui lòng tải lại trang.');
        return;
    }

    const csrfToken = document.querySelector('meta[name="staff-csrf"]')?.content;
    if (csrfToken) api.setCsrfToken(csrfToken);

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

    const dashboardEvents = new Set([
        'table.status_changed',
        'reservation.created',
        'reservation.updated',
        'order.created',
        'order.updated',
    ]);

    function setupDashboard(panel) {
        const branchSelect = panel.querySelector('select[name="branch_id"]');
        const dateInput = panel.querySelector('input[name="date"]');
        const status = panel.querySelector('[data-staff-connection]');
        const counters = panel.querySelectorAll('[data-count]');
        const role = panel.dataset.role;
        if (!branchSelect || !dateInput || !['staff', 'admin'].includes(role)) {
            showError('Dashboard thiếu bộ lọc hoặc thông tin vai trò Staff.');
            return null;
        }

        let assignedBranchId = '';
        let branchesReady = false;
        let polling = null;
        let version = 0;
        let paused = false;

        function showStatus(text) {
            if (status) status.textContent = text;
        }

        function renderDashboard(data) {
            for (const counter of counters) {
                const [group, key] = counter.dataset.count.split('.');
                const value = key ? data?.[group]?.[key] : data?.[group];
                counter.textContent = Number.isSafeInteger(value) ? String(value) : '—';
            }
        }

        function stopPolling() {
            version++;
            polling?.stop();
            polling = null;
            panel.setAttribute('aria-busy', 'false');
        }

        function startPolling() {
            stopPolling();
            if (paused || !branchesReady) return;
            const branchId = role === 'staff' ? assignedBranchId : branchSelect.value;
            const date = dateInput.value || undefined;
            renderDashboard();
            if (!branchId) {
                showStatus('Chọn chi nhánh để xem số liệu.');
                return;
            }

            const current = version;
            panel.setAttribute('aria-busy', 'true');
            showStatus('Đang tải số liệu…');

            async function refresh({ signal }) {
                try {
                    const data = await api.get('staff/dashboard.php', { branch_id: branchId, date }, { signal });
                    if (!signal.aborted && current === version) {
                        renderDashboard(data);
                        panel.setAttribute('aria-busy', 'false');
                    }
                } catch (error) {
                    if (current === version && error.status === 401) window.location.replace('login.php');
                    throw error;
                }
            }

            polling = api.startPolling({
                branchId,
                onSnapshot: refresh,
                async onEvents(events, context) {
                    if (events.some(event => dashboardEvents.has(event.event_type))) {
                        await refresh(context);
                    }
                },
                onState(state) {
                    if (current !== version) return;
                    if (state === 'connected') showStatus('Đang cập nhật trực tiếp');
                    if (state === 'reconnecting') showStatus('Đang kết nối lại…');
                    if (state === 'stopped') {
                        panel.setAttribute('aria-busy', 'false');
                        showStatus('Đã dừng cập nhật trực tiếp. Tải lại trang để kết nối.');
                    }
                },
                onError(error) {
                    if (current === version && error.status === 403) {
                        showError('Bạn không còn quyền truy cập chi nhánh này.');
                    }
                },
            });
        }

        async function loadBranches() {
            branchSelect.disabled = true;
            showStatus('Đang tải chi nhánh…');
            try {
                const branches = await api.get('staff/branches.php');
                const active = branches.filter(branch => branch.is_active);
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
                showStatus('Không tải được chi nhánh.');
                showError(error.message || 'Vui lòng tải lại trang.');
            }
        }

        function onFilterChange() {
            showError();
            startPolling();
        }

        branchSelect.addEventListener('change', onFilterChange);
        dateInput.addEventListener('change', onFilterChange);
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

    const liveDashboard = dashboard ? setupDashboard(dashboard) : null;
    window.addEventListener('pagehide', () => liveDashboard?.pause());
    window.addEventListener('pageshow', event => {
        if (event.persisted) liveDashboard?.resume();
    });

    if (logoutButton) {
        logoutButton.addEventListener('click', async event => {
            event.preventDefault();
            if (logoutButton.disabled) return;

            logoutButton.disabled = true;
            liveDashboard?.pause();
            showError();
            try {
                await api.logout();
                window.location.replace('login.php');
            } catch (error) {
                if (error.status === 401) {
                    window.location.replace('login.php');
                    return;
                }
                showError(error.message || 'Đăng xuất chưa hoàn tất. Vui lòng thử lại.');
                logoutButton.disabled = false;
                liveDashboard?.resume();
            }
        });
    }
})();
