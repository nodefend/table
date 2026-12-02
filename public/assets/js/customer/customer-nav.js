(() => {
    'use strict';

    // 01. Configuration

    const LOGIN_URL = './login.php';
    const ACCOUNT_URL = './account.php';
    const HISTORY_URL = './my-reservations.php';
    const BOOKING_URL = './index.php';

    const LOGOUT_URL = new URL(
        '../api/customer/logout.php',
        window.location.href
    );

    const REQUEST_TIMEOUT = 10000;

    // 02. Application state

    const state = {
        customer: null,
        csrfToken: '',
        authenticated: false,
        loading: false,
        loggingOut: false,
        sessionVerified: false,
        requestId: 0
    };

    // 03. DOM references

    let navigation = null;
    let accountContainer = null;
    let accountButton = null;
    let accountDropdown = null;
    let logoutButton = null;
    let accountMessage = null;

    // 04. Create DOM element

    function createElement(
        tag,
        className = '',
        text = ''
    ) {
        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text) {
            element.textContent = text;
        }

        return element;
    }

    // 05. Create SVG icon

    function createIcon(name) {
        const namespace =
            'http://www.w3.org/2000/svg';

        const svg = document.createElementNS(
            namespace,
            'svg'
        );

        svg.setAttribute('width', '20');
        svg.setAttribute('height', '20');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '1.7');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');

        const paths = {
            user: [
                'M20 21v-2a8 8 0 0 0-16 0v2',
                'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z'
            ],

            calendar: [
                'M8 2v4',
                'M16 2v4',
                'M3 10h18',
                'M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z'
            ],

            lock: [
                'M7 11V7a5 5 0 0 1 10 0v4',
                'M5 11h14v10H5z'
            ],

            logout: [
                'M10 17l5-5-5-5',
                'M15 12H3',
                'M14 3h5a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-5'
            ],

            chevron: [
                'M6 9l6 6 6-6'
            ]
        };

        const selected = paths[name] || [];

        selected.forEach(value => {
            const path = document.createElementNS(
                namespace,
                'path'
            );

            path.setAttribute('d', value);

            svg.appendChild(path);
        });

        return svg;
    }

    // 06. Validate customer data

    function isValidCustomer(customer) {
        return Boolean(
            customer &&
            typeof customer === 'object' &&
            Number.isInteger(customer.id) &&
            customer.id > 0 &&
            typeof customer.full_name === 'string' &&
            typeof customer.email === 'string' &&
            typeof customer.phone === 'string' &&
            customer.is_active === true
        );
    }

    // 07. Reset session state

    function resetSession() {
        state.customer = null;
        state.csrfToken = '';
        state.authenticated = false;
        state.sessionVerified = false;
    }

    // 08. Detect existing navigation

    function findNavigation() {
        return document.querySelector(
            '.customer-nav, .tf-topbar__nav'
        );
    }

    // 09. Remove previous account container

    function removeAccountContainer() {
        if (accountContainer) {
            accountContainer.remove();
        }

        accountContainer = null;
        accountButton = null;
        accountDropdown = null;
        logoutButton = null;
        accountMessage = null;
    }

    // 10. Remove static login links

    function removeStaticLoginLinks() {
        if (!navigation) {
            return;
        }

        const links =
            navigation.querySelectorAll('a');

        links.forEach(link => {
            try {
                const url = new URL(
                    link.href,
                    window.location.href
                );

                if (
                    url.origin ===
                        window.location.origin &&

                    url.pathname.endsWith(
                        '/customer/login.php'
                    )
                ) {
                    link.remove();
                }

            } catch {
                // Keep unrelated navigation links.
            }
        });
    }

    // 11. Create account container

    function createAccountContainer() {
        removeAccountContainer();

        accountContainer = createElement(
            'div',
            'tf-customer-account'
        );

        navigation.appendChild(
            accountContainer
        );

        return accountContainer;
    }

    // 12. Render guest navigation

    function renderGuestNavigation() {
        const container =
            createAccountContainer();

        const link = createElement(
            'a',
            'tf-customer-login-link',
            'Đăng nhập'
        );

        link.href = LOGIN_URL;

        if (
            navigation.classList.contains(
                'tf-topbar__nav'
            )
        ) {
            link.classList.add(
                'tf-topbar__link'
            );
        }

        container.appendChild(link);
    }

    // 13. Render session checking state

    function renderCheckingNavigation() {
        const container =
            createAccountContainer();

        const label = createElement(
            'span',
            'tf-customer-checking',
            'Đang kiểm tra...'
        );

        label.setAttribute(
            'role',
            'status'
        );

        container.appendChild(label);
    }

    // 14. Render session error

    function renderSessionError() {
        const container =
            createAccountContainer();

        const retry = createElement(
            'button',
            'tf-customer-retry',
            'Kiểm tra tài khoản'
        );

        retry.type = 'button';

        retry.title =
            'Chưa thể xác định trạng thái đăng nhập';

        retry.addEventListener(
            'click',
            refreshSession
        );

        container.appendChild(retry);
    }

    // 15. Open account dropdown

    function openDropdown() {
        if (
            !accountDropdown ||
            !accountButton
        ) {
            return;
        }

        accountDropdown.hidden = false;

        accountButton.setAttribute(
            'aria-expanded',
            'true'
        );

        accountContainer.classList.add(
            'is-open'
        );
    }

    // 16. Close account dropdown

    function closeDropdown(
        restoreFocus = false
    ) {
        if (
            !accountDropdown ||
            !accountButton
        ) {
            return;
        }

        accountDropdown.hidden = true;

        accountButton.setAttribute(
            'aria-expanded',
            'false'
        );

        accountContainer.classList.remove(
            'is-open'
        );

        if (restoreFocus) {
            accountButton.focus();
        }
    }

    // 17. Toggle account dropdown

    function toggleDropdown() {
        if (!accountDropdown) {
            return;
        }

        if (accountDropdown.hidden) {
            openDropdown();

        } else {
            closeDropdown();
        }
    }

    // 18. Create dropdown menu item

    function createMenuItem(
        label,
        iconName,
        href,
        available = false
    ) {
        const item = createElement(
            available ? 'a' : 'button',
            'tf-customer-menu-item'
        );

        if (available) {
            item.href = href;

            item.addEventListener(
                'click',
                () => closeDropdown()
            );

        } else {
            item.type = 'button';
            item.disabled = true;

            item.title =
                'Chức năng đang được hoàn thiện';

            item.classList.add(
                'is-unavailable'
            );
        }

        item.appendChild(
            createIcon(iconName)
        );

        const text = createElement(
            'span',
            'tf-customer-menu-label',
            label
        );

        item.appendChild(text);

        return item;
    }

    // 19. Create logout button

    function createLogoutButton() {
        const button = createElement(
            'button',
            'tf-customer-menu-item tf-customer-logout'
        );

        button.type = 'button';

        button.appendChild(
            createIcon('logout')
        );

        const label = createElement(
            'span',
            'tf-customer-menu-label',
            'Đăng xuất'
        );

        button.appendChild(label);

        button.addEventListener(
            'click',
            handleLogout
        );

        return button;
    }

    // 20. Render authenticated navigation

    function renderAuthenticatedNavigation() {
        const container =
            createAccountContainer();

        accountButton = createElement(
            'button',
            'tf-customer-account-button'
        );

        accountButton.type = 'button';

        accountButton.setAttribute(
            'aria-expanded',
            'false'
        );

        accountButton.setAttribute(
            'aria-controls',
            'tf-customer-dropdown'
        );

        accountButton.setAttribute(
            'aria-label',
            'Mở menu tài khoản'
        );

        accountButton.appendChild(
            createIcon('user')
        );

        const name = createElement(
            'span',
            'tf-customer-account-name',
            state.customer.full_name
        );

        accountButton.appendChild(name);

        const chevron =
            createIcon('chevron');

        chevron.classList.add(
            'tf-customer-chevron'
        );

        accountButton.appendChild(chevron);

        accountButton.addEventListener(
            'click',
            toggleDropdown
        );

        accountDropdown = createElement(
            'div',
            'tf-customer-dropdown'
        );

        accountDropdown.id =
            'tf-customer-dropdown';

        accountDropdown.hidden = true;

        // 20.1. Account information

        const profile = createElement(
            'div',
            'tf-customer-dropdown-profile'
        );

        const fullName = createElement(
            'strong',
            'tf-customer-dropdown-name',
            state.customer.full_name
        );

        const email = createElement(
            'span',
            'tf-customer-dropdown-email',
            state.customer.email
        );

        profile.appendChild(fullName);
        profile.appendChild(email);

        accountDropdown.appendChild(profile);

        // 20.2. Account actions

        const actions = createElement(
            'div',
            'tf-customer-dropdown-actions'
        );

        actions.appendChild(
            createMenuItem(
                'Thông tin cá nhân',
                'user',
                ACCOUNT_URL,
                true
            )
        );

        actions.appendChild(
            createMenuItem(
                'Lịch sử đặt bàn',
                'calendar',
                HISTORY_URL,
                true
            )
        );

        actions.appendChild(
            createMenuItem(
                'Đổi mật khẩu',
                'lock',
                `${ACCOUNT_URL}#change-password`,
                true
            )
        );

        accountDropdown.appendChild(actions);

        // 20.3. Logout section

        const footer = createElement(
            'div',
            'tf-customer-dropdown-footer'
        );

        logoutButton =
            createLogoutButton();

        footer.appendChild(logoutButton);

        accountMessage = createElement(
            'p',
            'tf-customer-account-message'
        );

        accountMessage.hidden = true;

        accountMessage.setAttribute(
            'role',
            'status'
        );

        accountMessage.setAttribute(
            'aria-live',
            'polite'
        );

        footer.appendChild(
            accountMessage
        );

        accountDropdown.appendChild(footer);

        container.appendChild(
            accountButton
        );

        container.appendChild(
            accountDropdown
        );
    }

    // 21. Display account message

    function showAccountMessage(message) {
        if (!accountMessage) {
            return;
        }

        accountMessage.textContent =
            message;

        accountMessage.hidden = false;
    }

    // 22. Fetch current customer session

    async function refreshSession() {
        if (
            state.loggingOut ||
            !navigation
        ) {
            return;
        }

        const currentRequest =
            ++state.requestId;

        state.loading = true;

        // Retain the previous identity until the
        // server confirms the current session.

        renderCheckingNavigation();

        try {
            const result =
                await window.TableFlowAPI.request(
                    'customer/me.php',
                    {
                        method: 'GET',
                        timeout: REQUEST_TIMEOUT,
                        cache: 'no-store'
                    }
                );

            if (
                currentRequest !==
                state.requestId
            ) {
                return;
            }

            if (
                result?.authenticated === true &&
                isValidCustomer(result.customer) &&
                typeof result.csrf_token === 'string' &&
                result.csrf_token !== ''
            ) {
                state.authenticated = true;
                state.sessionVerified = true;
                state.customer = result.customer;
                state.csrfToken = result.csrf_token;

                renderAuthenticatedNavigation();

            } else if (
                result?.authenticated === false
            ) {
                resetSession();

                state.sessionVerified = true;

                renderGuestNavigation();

            } else {
                throw new Error(
                    'Invalid customer session response.'
                );
            }

        } catch {
            if (
                currentRequest !==
                state.requestId
            ) {
                return;
            }

            resetSession();

            renderSessionError();

        } finally {
            if (
                currentRequest ===
                state.requestId
            ) {
                state.loading = false;
            }
        }
    }

    // 23. Send logout request

    async function logoutCustomer() {
        if (
            !state.authenticated ||
            !state.csrfToken
        ) {
            throw new Error(
                'Customer session is unavailable.'
            );
        }

        if (
            LOGOUT_URL.origin !==
            window.location.origin
        ) {
            throw new Error(
                'Invalid logout endpoint.'
            );
        }

        const controller =
            new AbortController();

        const timer = window.setTimeout(
            () => controller.abort(),
            REQUEST_TIMEOUT
        );

        try {
            const response = await fetch(
                LOGOUT_URL,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    mode: 'same-origin',
                    cache: 'no-store',
                    redirect: 'error',
                    signal: controller.signal,

                    headers: {
                        'Accept': 'application/json',

                        'X-CSRF-Token':
                            state.csrfToken
                    }
                }
            );

            const result =
                await response.json();

            if (response.status === 401) {
                return;
            }

            if (
                !response.ok ||
                result?.success !== true ||
                result?.data?.authenticated !== false
            ) {
                const error = new Error(
                    result?.message ||
                    'Không thể đăng xuất.'
                );

                error.status =
                    response.status;

                throw error;
            }

        } finally {
            window.clearTimeout(timer);
        }
    }

    // 24. Handle logout

    async function handleLogout() {
        if (state.loggingOut) {
            return;
        }

        state.loggingOut = true;

        ++state.requestId;

        if (logoutButton) {
            logoutButton.disabled = true;

            const label =
                logoutButton.querySelector(
                    '.tf-customer-menu-label'
                );

            if (label) {
                label.textContent =
                    'Đang đăng xuất...';
            }
        }

        try {
            await logoutCustomer();

            resetSession();

            state.sessionVerified = true;

            window.location.replace(
                BOOKING_URL
            );

        } catch (error) {
            showAccountMessage(
                error.status === 403
                    ? 'Phiên xác thực đã thay đổi. Vui lòng tải lại trang.'
                    : 'Chưa thể xác nhận kết quả đăng xuất. Vui lòng tải lại trang để kiểm tra.'
            );

        } finally {
            state.loggingOut = false;

            if (logoutButton) {
                logoutButton.disabled = false;

                const label =
                    logoutButton.querySelector(
                        '.tf-customer-menu-label'
                    );

                if (label) {
                    label.textContent =
                        'Đăng xuất';
                }
            }
        }
    }

    // 25. Close dropdown on outside click

    document.addEventListener(
        'click',
        event => {
            if (
                accountContainer &&
                !accountContainer.contains(
                    event.target
                )
            ) {
                closeDropdown();
            }
        }
    );

    // 26. Close dropdown with Escape

    document.addEventListener(
        'keydown',
        event => {
            if (
                event.key === 'Escape' &&
                accountDropdown &&
                !accountDropdown.hidden
            ) {
                closeDropdown(true);
            }
        }
    );

    // 27. Refresh session on browser history restore

    window.addEventListener(
        'pageshow',
        event => {
            if (
                event.persisted &&
                navigation
            ) {
                refreshSession();
            }
        }
    );

    // 28. Refresh session when returning to page

    document.addEventListener(
        'visibilitychange',
        () => {
            if (
                document.visibilityState === 'visible' &&
                navigation &&
                !state.loading &&
                !state.loggingOut
            ) {
                refreshSession();
            }
        }
    );

    // 29. Expose customer session information

    window.TableFlowCustomerAuth =
        Object.freeze({
            isAuthenticated() {
                return (
                    state.sessionVerified &&
                    state.authenticated
                );
            },

            getCustomer() {
                return state.customer
                    ? { ...state.customer }
                    : null;
            },

            getCsrfToken() {
                return state.csrfToken;
            },

            refresh: refreshSession
        });

    // 30. Initialize customer navigation

    function initialize() {
        navigation = findNavigation();

        if (!navigation) {
            console.warn(
                'Customer navigation was not found.'
            );

            return;
        }

        if (
            !window.TableFlowAPI ||
            typeof window.TableFlowAPI.request !==
                'function'
        ) {
            console.error(
                'TableFlowAPI is unavailable.'
            );

            return;
        }

        removeStaticLoginLinks();

        refreshSession();
    }

    // 31. Start application

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initialize,
            { once: true }
        );

    } else {
        initialize();
    }

})();