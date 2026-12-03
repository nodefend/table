(() => {
    'use strict';

    // 01. Configuration

    const CONFIG = Object.freeze({
        SESSION_API: 'customer/me.php',
        PROFILE_API: 'profile.php',
        PASSWORD_API: 'change-password.php',
        REQUEST_TIMEOUT: 15000,
        MIN_PASSWORD_LENGTH: 8,
        MAX_PASSWORD_BYTES: 72,
        MAX_NAME_LENGTH: 120,
        PASSWORD_COOLDOWN: 300,
        TOAST_DURATION: 3000,
        TIME_ZONE: 'Asia/Ho_Chi_Minh',
        LOCALE: 'vi-VN'
    });

    // 02. Application state

    const state = {
        customer: null,
        csrfToken: '',
        authenticated: false,
        loading: false,
        busy: false,
        activeOperation: null,
        initialized: false,
        requestId: 0,
        controller: null,
        toastTimer: null,
        cooldownUntil: 0,
        cooldownTimer: null,
        refreshRequired: false,
        writeUncertain: false
    };

    // 03. DOM references

    const dom = {};

    function byId(id) {
        return document.getElementById(id);
    }

    function initializeDOM() {
        Object.assign(dom, {
            loading: byId('account-loading'),
            authRequired: byId('account-auth-required'),
            error: byId('account-error'),
            errorMessage: byId('account-error-message'),
            retry: byId('account-retry'),
            content: byId('account-content'),

            avatar: byId('account-avatar'),
            displayName: byId('account-display-name'),
            displayEmail: byId('account-display-email'),
            memberSince: byId('account-member-since'),

            profileForm: byId('profile-form'),
            profileFields: byId('profile-fields'),
            fullName: byId('profile-full-name'),
            email: byId('profile-email'),
            phone: byId('profile-phone'),

            fullNameError: byId('profile-full-name-error'),
            phoneError: byId('profile-phone-error'),

            profileReset: byId('profile-reset'),
            profileSubmit: byId('profile-submit'),
            profileSpinner: byId('profile-spinner'),
            profileSubmitText: byId('profile-submit-text'),
            profileMessage: byId('profile-message'),

            passwordForm: byId('password-form'),
            passwordFields: byId('password-fields'),
            currentPassword: byId('current-password'),
            newPassword: byId('new-password'),
            confirmPassword: byId('confirm-password'),

            currentPasswordError: byId('current-password-error'),
            newPasswordError: byId('new-password-error'),
            confirmPasswordError: byId('confirm-password-error'),

            passwordReset: byId('password-reset'),
            passwordSubmit: byId('password-submit'),
            passwordSpinner: byId('password-spinner'),
            passwordSubmitText: byId('password-submit-text'),
            passwordMessage: byId('password-message'),

            toast: byId('account-toast')
        });

        const missing = Object.entries(dom)
            .filter(([, element]) => !element)
            .map(([name]) => name);

        if (missing.length > 0) {
            console.error(
                'Missing account elements:',
                missing
            );

            return false;
        }

        return true;
    }

    // 04. General utilities

    function setText(element, value) {
        if (element) {
            element.textContent =
                value === null || value === undefined
                    ? ''
                    : String(value);
        }
    }

    function setHidden(element, hidden) {
        if (element) {
            element.hidden = Boolean(hidden);
        }
    }

    function isNonEmptyString(value) {
        return (
            typeof value === 'string' &&
            value.trim() !== ''
        );
    }

    function getByteLength(value) {
        return new TextEncoder().encode(value).length;
    }

    function normalizePhone(value) {
        return String(value || '')
            .trim()
            .replace(/[\s().-]/g, '');
    }

    function getInitials(fullName) {
        const parts = String(fullName || '')
            .trim()
            .split(/\s+/)
            .filter(Boolean);

        if (parts.length === 0) {
            return 'TF';
        }

        const first = Array.from(parts[0])[0] || '';

        if (parts.length === 1) {
            return first.toUpperCase();
        }

        const last = Array.from(
            parts[parts.length - 1]
        )[0] || '';

        return `${first}${last}`.toUpperCase();
    }

    // 05. Format member registration date

    function formatMemberDate(value) {
        if (!isNonEmptyString(value)) {
            return '—';
        }

        let normalized = value.trim();

        // Database timestamps without offsets are UTC.

        if (
            /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/.test(
                normalized
            )
        ) {
            normalized =
                normalized.replace(' ', 'T') + 'Z';
        }

        normalized = normalized.replace(
            /(\.\d{3})\d+(?=Z$|[+-]\d{2}:\d{2}$)/,
            '$1'
        );

        const date = new Date(normalized);

        if (!Number.isFinite(date.getTime())) {
            return '—';
        }

        return new Intl.DateTimeFormat(
            CONFIG.LOCALE,
            {
                timeZone: CONFIG.TIME_ZONE,
                day: '2-digit',
                month: '2-digit',
                year: 'numeric'
            }
        ).format(date);
    }

    // 06. Customer response validation

    function isValidCustomer(customer) {
        return Boolean(
            customer &&
            typeof customer === 'object' &&
            Number.isSafeInteger(customer.id) &&
            customer.id > 0 &&
            isNonEmptyString(customer.full_name) &&
            isNonEmptyString(customer.email) &&
            isNonEmptyString(customer.phone) &&
            customer.is_active === true
        );
    }

    function validateSession(result) {
        if (result?.authenticated === false) {
            return {
                authenticated: false,
                customer: null,
                csrfToken: ''
            };
        }

        if (
            result?.authenticated === true &&
            isValidCustomer(result.customer) &&
            typeof result.csrf_token === 'string' &&
            /^[a-f0-9]{64}$/i.test(result.csrf_token)
        ) {
            return {
                authenticated: true,
                customer: result.customer,
                csrfToken: result.csrf_token
            };
        }

        throw new Error(
            'Invalid customer session response.'
        );
    }

    // 07. Retrieve customer session

    async function getCustomerSession(signal) {
        const result =
            await window.TableFlowAPI.request(
                CONFIG.SESSION_API,
                {
                    method: 'GET',
                    timeout: CONFIG.REQUEST_TIMEOUT,
                    cache: 'no-store',
                    signal
                }
            );

        return validateSession(result);
    }

    // 08. Authenticated write requests

    async function sendCustomerRequest(
        endpoint,
        method,
        payload,
        csrfToken
    ) {
        const allowedEndpoints = {
            'profile.php': 'PATCH',
            'change-password.php': 'POST'
        };

        if (
            allowedEndpoints[endpoint] !== method ||
            !/^[a-f0-9]{64}$/i.test(csrfToken)
        ) {
            throw new Error(
                'Invalid authenticated request.'
            );
        }

        const url = new URL(
            `../api/customer/${endpoint}`,
            window.location.href
        );

        if (url.origin !== window.location.origin) {
            throw new Error(
                'Invalid customer API origin.'
            );
        }

        const controller = new AbortController();

        const timeout = window.setTimeout(
            () => controller.abort(),
            CONFIG.REQUEST_TIMEOUT
        );

        try {
            const response = await fetch(url, {
                method,
                credentials: 'same-origin',
                mode: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                signal: controller.signal,

                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },

                body: JSON.stringify(payload)
            });

            let result;

            try {
                result = await response.json();

            } catch {
                const error = new Error(
                    'Invalid JSON response.'
                );

                error.status = response.status;
                error.code = 'INVALID_JSON_RESPONSE';

                throw error;
            }

            if (
                !response.ok ||
                result?.success !== true ||
                !Object.hasOwn(result, 'data')
            ) {
                const error = new Error(
                    result?.message ||
                    'Không thể thực hiện yêu cầu.'
                );

                error.status = response.status;

                error.code =
                    result?.error?.code ||
                    'REQUEST_FAILED';

                error.details =
                    result?.error?.details || {};

                error.retryAfter =
                    response.headers.get('Retry-After');

                throw error;
            }

            return result.data;

        } finally {
            window.clearTimeout(timeout);
        }
    }

    // 09. Page state management

    function hideMainSections() {
        setHidden(dom.loading, true);
        setHidden(dom.authRequired, true);
        setHidden(dom.error, true);
        setHidden(dom.content, true);
    }

    function showLoadingState() {
        hideMainSections();
        setHidden(dom.loading, false);
    }

    function showContentState() {
        hideMainSections();
        setHidden(dom.content, false);
    }

    function showAuthRequiredState() {
        clearPrivateData();
        hideMainSections();
        setHidden(dom.authRequired, false);
        refreshNavigation();
    }

    function showErrorState(message) {
        clearPrivateData();
        hideMainSections();

        setText(
            dom.errorMessage,
            message ||
            'Không thể tải tài khoản. Vui lòng thử lại.'
        );

        setHidden(dom.error, false);
    }

    // 10. Feedback messages

    function showMessage(
        element,
        message,
        type = 'info'
    ) {
        element.className =
            `account-message account-message-${type}`;

        setText(element, message);
        setHidden(element, false);
    }

    function hideMessage(element) {
        element.className = 'account-message';

        setText(element, '');
        setHidden(element, true);
    }

    // 11. Toast notification

    function showToast(
        message,
        type = 'success'
    ) {
        hideToast();

        dom.toast.className =
            `account-toast is-${type}`;

        setText(dom.toast, message);
        setHidden(dom.toast, false);

        state.toastTimer = window.setTimeout(
            hideToast,
            CONFIG.TOAST_DURATION
        );
    }

    function hideToast() {
        if (state.toastTimer !== null) {
            window.clearTimeout(state.toastTimer);
            state.toastTimer = null;
        }

        setText(dom.toast, '');
        setHidden(dom.toast, true);
    }

    // 12. Field validation helpers

    const FIELD_MAP = {
        full_name: {
            input: 'fullName',
            error: 'fullNameError'
        },

        phone: {
            input: 'phone',
            error: 'phoneError'
        },

        current_password: {
            input: 'currentPassword',
            error: 'currentPasswordError'
        },

        new_password: {
            input: 'newPassword',
            error: 'newPasswordError'
        },

        confirm_password: {
            input: 'confirmPassword',
            error: 'confirmPasswordError'
        }
    };

    function setFieldError(field, message) {
        const config = FIELD_MAP[field];

        if (!config) {
            return;
        }

        const input = dom[config.input];
        const error = dom[config.error];

        input.setAttribute('aria-invalid', 'true');

        setText(error, message);
    }

    function clearFieldError(field) {
        const config = FIELD_MAP[field];

        if (!config) {
            return;
        }

        dom[config.input].removeAttribute(
            'aria-invalid'
        );

        setText(dom[config.error], '');
    }

    function clearProfileErrors() {
        clearFieldError('full_name');
        clearFieldError('phone');
    }

    function clearPasswordErrors() {
        clearFieldError('current_password');
        clearFieldError('new_password');
        clearFieldError('confirm_password');
    }

    function focusInvalidField(fields) {
        const first = fields.find(field => {
            const config = FIELD_MAP[field];

            return config &&
                dom[config.input].getAttribute(
                    'aria-invalid'
                ) === 'true';
        });

        if (first) {
            dom[FIELD_MAP[first].input].focus();
        }
    }

    // 13. Render account overview

    function renderCustomerOverview() {
        if (!state.customer) {
            return;
        }

        setText(
            dom.avatar,
            getInitials(state.customer.full_name)
        );

        setText(
            dom.displayName,
            state.customer.full_name
        );

        setText(
            dom.displayEmail,
            state.customer.email
        );

        setText(
            dom.memberSince,
            formatMemberDate(
                state.customer.created_at
            )
        );
    }

    // 14. Populate profile form

    function populateProfileForm() {
        if (!state.customer) {
            return;
        }

        dom.fullName.value =
            state.customer.full_name;

        dom.email.value =
            state.customer.email;

        dom.phone.value =
            state.customer.phone;

        clearProfileErrors();
    }

    function hasProfileChanges() {
        if (!state.customer) {
            return false;
        }

        return (
            dom.fullName.value.trim() !==
                state.customer.full_name ||

            normalizePhone(dom.phone.value) !==
                normalizePhone(state.customer.phone)
        );
    }

    // 15. Password visibility

    function resetPasswordVisibility() {
        const inputs = [
            dom.currentPassword,
            dom.newPassword,
            dom.confirmPassword
        ];

        inputs.forEach(input => {
            input.type = 'password';
        });

        document.querySelectorAll(
            '.account-password-toggle'
        ).forEach(button => {
            button.textContent = 'Hiện';

            button.setAttribute(
                'aria-label',
                'Hiện mật khẩu'
            );

            button.setAttribute(
                'aria-pressed',
                'false'
            );
        });
    }

    function clearPasswordValues() {
        dom.currentPassword.value = '';
        dom.newPassword.value = '';
        dom.confirmPassword.value = '';

        resetPasswordVisibility();
    }

    // 16. Clear private customer data

    function clearPrivateData() {
        state.customer = null;
        state.csrfToken = '';
        state.authenticated = false;

        dom.fullName.value = '';
        dom.email.value = '';
        dom.phone.value = '';

        clearPasswordValues();

        clearProfileErrors();
        clearPasswordErrors();

        setText(dom.avatar, 'TF');
        setText(dom.displayName, '');
        setText(dom.displayEmail, '');
        setText(dom.memberSince, '—');

        hideMessage(dom.profileMessage);
        hideMessage(dom.passwordMessage);
        hideToast();

        updateControls();
    }

    // 17. Password cooldown

    function getCooldownRemaining() {
        return Math.max(
            0,
            Math.ceil(
                (state.cooldownUntil - Date.now()) /
                1000
            )
        );
    }

    function startPasswordCooldown(seconds) {
        const duration = Number.isFinite(seconds) &&
            seconds > 0
                ? Math.min(seconds, 3600)
                : CONFIG.PASSWORD_COOLDOWN;

        state.cooldownUntil =
            Date.now() + duration * 1000;

        if (state.cooldownTimer !== null) {
            window.clearInterval(
                state.cooldownTimer
            );
        }

        state.cooldownTimer = window.setInterval(
            () => {
                updateControls();

                if (getCooldownRemaining() === 0) {
                    window.clearInterval(
                        state.cooldownTimer
                    );

                    state.cooldownTimer = null;
                }
            },
            1000
        );

        updateControls();
    }

    // 18. Update form controls

    function updateControls() {
        const blocked =
            !state.authenticated ||
            state.loading ||
            state.busy ||
            state.writeUncertain ||
            state.refreshRequired;

        const cooldown =
            getCooldownRemaining();

        dom.profileFields.disabled = blocked;

        dom.passwordFields.disabled =
            blocked || cooldown > 0;

        dom.profileSubmit.disabled =
            blocked || !hasProfileChanges();

        dom.profileReset.disabled =
            blocked || !hasProfileChanges();

        dom.passwordSubmit.disabled =
            blocked ||
            cooldown > 0 ||
            !dom.currentPassword.value ||
            !dom.newPassword.value ||
            !dom.confirmPassword.value;

        dom.passwordReset.disabled =
            blocked || cooldown > 0;

        dom.retry.disabled =
            state.loading || state.busy;

        const savingProfile =
            state.busy &&
            state.activeOperation === 'profile';

        const savingPassword =
            state.busy &&
            state.activeOperation === 'password';

        setHidden(
            dom.profileSpinner,
            !savingProfile
        );

        setHidden(
            dom.passwordSpinner,
            !savingPassword
        );

        setText(
            dom.profileSubmitText,
            savingProfile
                ? 'Đang lưu...'
                : 'Lưu thay đổi'
        );

        if (savingPassword) {
            setText(
                dom.passwordSubmitText,
                'Đang xử lý...'
            );

        } else if (cooldown > 0) {
            setText(
                dom.passwordSubmitText,
                `Thử lại sau ${cooldown}s`
            );

        } else {
            setText(
                dom.passwordSubmitText,
                'Đổi mật khẩu'
            );
        }

        dom.profileForm.setAttribute(
            'aria-busy',
            String(savingProfile)
        );

        dom.passwordForm.setAttribute(
            'aria-busy',
            String(savingPassword)
        );
    }

    function setBusy(busy, operation = null) {
        state.busy = Boolean(busy);

        state.activeOperation =
            state.busy ? operation : null;

        updateControls();
    }

    // 19. Refresh shared navigation

    async function refreshNavigation() {
        try {
            if (
                window.TableFlowCustomerAuth &&
                typeof window.TableFlowCustomerAuth.refresh ===
                    'function'
            ) {
                await window.TableFlowCustomerAuth.refresh();
            }

        } catch {
            // Navigation can be refreshed independently.
        }
    }

    // 20. Session request lifecycle

    function cancelActiveRequest() {
        if (state.controller) {
            state.controller.abort();
            state.controller = null;
        }
    }

    function createRequestContext() {
        cancelActiveRequest();

        state.controller = new AbortController();

        return {
            id: ++state.requestId,
            signal: state.controller.signal
        };
    }

    function isCurrentRequest(context) {
        return (
            context.id === state.requestId &&
            !context.signal.aborted
        );
    }

    // 21. Load account information

    async function loadAccount() {
        if (
            state.busy ||
            state.writeUncertain
        ) {
            return;
        }

        const context = createRequestContext();

        state.loading = true;
        state.refreshRequired = false;

        clearPrivateData();
        showLoadingState();
        updateControls();

        try {
            const session = await getCustomerSession(
                context.signal
            );

            if (!isCurrentRequest(context)) {
                return;
            }

            if (!session.authenticated) {
                showAuthRequiredState();
                return;
            }

            state.customer = session.customer;
            state.csrfToken = session.csrfToken;
            state.authenticated = true;

            renderCustomerOverview();
            populateProfileForm();

            showContentState();

            applyCurrentSection();

            await refreshNavigation();

        } catch (error) {
            if (!isCurrentRequest(context)) {
                return;
            }

            if (Number(error?.status) === 401) {
                showAuthRequiredState();

            } else {
                showErrorState(
                    'Không thể tải thông tin tài khoản. ' +
                    'Vui lòng kiểm tra kết nối và thử lại.'
                );
            }

        } finally {
            if (isCurrentRequest(context)) {
                state.controller = null;
                state.loading = false;
                updateControls();
            }
        }
    }

    // 22. Verify identity before writing

    async function verifyWriteSession() {
        const expectedCustomerId =
            state.customer?.id;

        if (
            !state.authenticated ||
            !expectedCustomerId
        ) {
            showAuthRequiredState();
            return null;
        }

        const session = await getCustomerSession();

        if (!session.authenticated) {
            showAuthRequiredState();
            return null;
        }

        if (
            session.customer.id !==
            expectedCustomerId
        ) {
            showErrorState(
                'Tài khoản đã thay đổi. ' +
                'Vui lòng tải lại thông tin trước khi chỉnh sửa.'
            );

            refreshNavigation();

            return null;
        }

        if (
            state.refreshRequired ||
            document.visibilityState !== 'visible'
        ) {
            return null;
        }

        state.csrfToken = session.csrfToken;

        return session;
    }

    // 23. Validate profile form

    function validateProfile() {
        clearProfileErrors();

        const fullName =
            dom.fullName.value.trim();

        const phone =
            normalizePhone(dom.phone.value);

        let valid = true;

        if (!fullName) {
            setFieldError(
                'full_name',
                'Vui lòng nhập họ và tên.'
            );

            valid = false;

        } else if (
            Array.from(fullName).length >
            CONFIG.MAX_NAME_LENGTH
        ) {
            setFieldError(
                'full_name',
                'Họ và tên không được vượt quá 120 ký tự.'
            );

            valid = false;
        }

        if (!/^\+?\d{8,15}$/.test(phone)) {
            setFieldError(
                'phone',
                'Số điện thoại không hợp lệ.'
            );

            valid = false;
        }

        if (!valid) {
            focusInvalidField([
                'full_name',
                'phone'
            ]);

            return null;
        }

        return {
            full_name: fullName,
            phone
        };
    }

    // 24. Validate password form

    function validatePassword() {
        clearPasswordErrors();

        const currentPassword =
            dom.currentPassword.value;

        const newPassword =
            dom.newPassword.value;

        const confirmPassword =
            dom.confirmPassword.value;

        let valid = true;

        if (!currentPassword) {
            setFieldError(
                'current_password',
                'Vui lòng nhập mật khẩu hiện tại.'
            );

            valid = false;

        } else if (
            currentPassword.includes('\0') ||
            getByteLength(currentPassword) >
                CONFIG.MAX_PASSWORD_BYTES
        ) {
            setFieldError(
                'current_password',
                'Mật khẩu hiện tại không hợp lệ.'
            );

            valid = false;
        }

        if (
            !newPassword.trim() ||
            Array.from(newPassword).length <
                CONFIG.MIN_PASSWORD_LENGTH
        ) {
            setFieldError(
                'new_password',
                'Mật khẩu mới phải có ít nhất 8 ký tự.'
            );

            valid = false;

        } else if (
            newPassword.includes('\0') ||
            getByteLength(newPassword) >
                CONFIG.MAX_PASSWORD_BYTES
        ) {
            setFieldError(
                'new_password',
                'Mật khẩu không được vượt quá 72 byte.'
            );

            valid = false;

        } else if (
            newPassword === currentPassword
        ) {
            setFieldError(
                'new_password',
                'Mật khẩu mới phải khác mật khẩu hiện tại.'
            );

            valid = false;
        }

        if (!confirmPassword) {
            setFieldError(
                'confirm_password',
                'Vui lòng xác nhận mật khẩu mới.'
            );

            valid = false;

        } else if (
            newPassword !== confirmPassword
        ) {
            setFieldError(
                'confirm_password',
                'Mật khẩu xác nhận không trùng khớp.'
            );

            valid = false;
        }

        if (!valid) {
            focusInvalidField([
                'current_password',
                'new_password',
                'confirm_password'
            ]);

            return null;
        }

        return {
            current_password: currentPassword,
            new_password: newPassword,
            confirm_password: confirmPassword
        };
    }

    // 25. Render backend validation errors

    function renderBackendErrors(
        error,
        allowedFields
    ) {
        const details = error?.details;

        if (
            !details ||
            typeof details !== 'object'
        ) {
            return;
        }

        Object.entries(details).forEach(
            ([field, message]) => {
                if (
                    allowedFields.includes(field) &&
                    typeof message === 'string'
                ) {
                    setFieldError(field, message);
                }
            }
        );
    }

    // 26. Handle write errors

    function handleWriteError(
        error,
        operation,
        requestSent
    ) {
        const messageElement =
            operation === 'profile'
                ? dom.profileMessage
                : dom.passwordMessage;

        const status = Number(
            error?.status || 0
        );

        const code = error?.code || '';

        if (
            status === 401 &&
            operation === 'password' &&
            code !== 'UNAUTHENTICATED' &&
            code !== 'CUSTOMER_SESSION_EXPIRED'
        ) {
            showMessage(
                messageElement,
                error.message ||
                'Mật khẩu hiện tại không chính xác.',
                'error'
            );

            return;
        }

        if (
            status === 401 ||
            code === 'UNAUTHENTICATED' ||
            code === 'CUSTOMER_SESSION_EXPIRED'
        ) {
            showAuthRequiredState();
            return;
        }

        if (!requestSent) {
            showMessage(
                messageElement,
                'Không thể xác minh phiên đăng nhập. ' +
                'Yêu cầu thay đổi chưa được gửi.',
                'error'
            );

            return;
        }

        const uncertainResult =
            status === 0 ||
            status >= 500 ||
            (status >= 200 && status < 300) ||
            code === 'INVALID_JSON_RESPONSE' ||
            error?.name === 'AbortError';

        if (uncertainResult) {
            state.writeUncertain = true;

            clearPasswordValues();

            showMessage(
                messageElement,
                operation === 'profile'
                    ? 'Chưa thể xác định thông tin đã được cập nhật hay chưa. Vui lòng tải lại trang để kiểm tra.'
                    : 'Chưa thể xác định mật khẩu đã được thay đổi hay chưa. Không gửi lại yêu cầu ngay. Hãy tải lại trang và kiểm tra đăng nhập.',
                'warning'
            );

            return;
        }

        if (status === 403) {
            state.refreshRequired = true;

            clearPasswordValues();

            showMessage(
                messageElement,
                'Phiên xác thực đã thay đổi. ' +
                'Vui lòng tải lại trang trước khi thử lại.',
                'warning'
            );

            return;
        }

        if (status === 429) {
            if (operation === 'password') {
                startPasswordCooldown(
                    Number(error.retryAfter) ||
                    CONFIG.PASSWORD_COOLDOWN
                );
            }

            clearPasswordValues();

            showMessage(
                messageElement,
                'Có quá nhiều yêu cầu. ' +
                'Vui lòng thử lại sau.',
                'warning'
            );

            return;
        }

        if (status === 422) {
            const fields =
                operation === 'profile'
                    ? ['full_name', 'phone']
                    : [
                        'current_password',
                        'new_password',
                        'confirm_password'
                    ];

            renderBackendErrors(error, fields);

            showMessage(
                messageElement,
                error.message ||
                'Thông tin nhập vào không hợp lệ.',
                'error'
            );

            return;
        }

        if (status === 409) {
            state.refreshRequired = true;

            clearPasswordValues();

            showMessage(
                messageElement,
                'Thông tin tài khoản đã thay đổi. ' +
                'Vui lòng tải lại trang và kiểm tra.',
                'warning'
            );

            return;
        }

        showMessage(
            messageElement,
            error?.message ||
            'Không thể thực hiện yêu cầu.',
            'error'
        );
    }

    // 27. Verify returned customer identity

    function assertExpectedCustomer(
        customer,
        expectedId
    ) {
        if (
            !isValidCustomer(customer) ||
            customer.id !== expectedId
        ) {
            const error = new Error(
                'Invalid customer response.'
            );

            error.code = 'INVALID_RESPONSE';

            throw error;
        }
    }

    // 28. Update personal information

    async function submitProfile(event) {
        event.preventDefault();

        if (
            !state.authenticated ||
            state.loading ||
            state.busy ||
            state.writeUncertain ||
            state.refreshRequired ||
            !hasProfileChanges()
        ) {
            return;
        }

        hideMessage(dom.profileMessage);

        const payload = validateProfile();

        if (!payload) {
            return;
        }

        const expectedId = state.customer.id;

        let requestSent = false;

        setBusy(true, 'profile');

        try {
            const session =
                await verifyWriteSession();

            if (!session) {
                return;
            }

            requestSent = true;

            const customer =
                await sendCustomerRequest(
                    CONFIG.PROFILE_API,
                    'PATCH',
                    payload,
                    session.csrfToken
                );

            assertExpectedCustomer(
                customer,
                expectedId
            );

            // Do not render data if the account changed.

            const verified =
                await getCustomerSession();

            if (
                !verified.authenticated ||
                verified.customer.id !== expectedId
            ) {
                showErrorState(
                    'Thông tin phiên đăng nhập đã thay đổi. ' +
                    'Vui lòng tải lại trang.'
                );

                return;
            }

            state.customer = verified.customer;
            state.csrfToken = verified.csrfToken;

            if (
                state.refreshRequired ||
                document.visibilityState !== 'visible'
            ) {
                return;
            }

            renderCustomerOverview();
            populateProfileForm();

            showMessage(
                dom.profileMessage,
                'Cập nhật thông tin cá nhân thành công.',
                'success'
            );

            showToast(
                'Đã lưu thay đổi.'
            );

            await refreshNavigation();

        } catch (error) {
            handleWriteError(
                error,
                'profile',
                requestSent
            );

        } finally {
            setBusy(false);

            await refreshAfterWrite();

            focusInvalidField([
                'full_name',
                'phone'
            ]);
        }
    }

    // 29. Change customer password

    async function submitPassword(event) {
        event.preventDefault();

        if (
            !state.authenticated ||
            state.loading ||
            state.busy ||
            state.writeUncertain ||
            state.refreshRequired ||
            getCooldownRemaining() > 0
        ) {
            return;
        }

        hideMessage(dom.passwordMessage);

        const payload = validatePassword();

        if (!payload) {
            return;
        }

        const expectedId = state.customer.id;

        let requestSent = false;

        setBusy(true, 'password');

        try {
            const session =
                await verifyWriteSession();

            if (!session) {
                return;
            }

            requestSent = true;

            const result =
                await sendCustomerRequest(
                    CONFIG.PASSWORD_API,
                    'POST',
                    payload,
                    session.csrfToken
                );

            const updatedSession =
                validateSession(result);

            if (!updatedSession.authenticated) {
                throw new Error(
                    'Invalid updated session.'
                );
            }

            assertExpectedCustomer(
                updatedSession.customer,
                expectedId
            );

            // Verify the new cookie and CSRF token.

            const verified =
                await getCustomerSession();

            if (
                !verified.authenticated ||
                verified.customer.id !== expectedId
            ) {
                showErrorState(
                    'Phiên đăng nhập đã thay đổi. ' +
                    'Vui lòng tải lại trang.'
                );

                return;
            }

            state.customer = verified.customer;
            state.csrfToken = verified.csrfToken;
            state.authenticated = true;

            clearPasswordValues();
            clearPasswordErrors();

            if (
                state.refreshRequired ||
                document.visibilityState !== 'visible'
            ) {
                return;
            }

            renderCustomerOverview();

            showMessage(
                dom.passwordMessage,
                'Đổi mật khẩu thành công. ' +
                'Bạn có thể tiếp tục sử dụng tài khoản.',
                'success'
            );

            showToast(
                'Đã cập nhật mật khẩu.'
            );

            // Refresh navigation with the rotated token.

            await refreshNavigation();

        } catch (error) {
            handleWriteError(
                error,
                'password',
                requestSent
            );

        } finally {
            // Remove sensitive values from the request object.

            payload.current_password = '';
            payload.new_password = '';
            payload.confirm_password = '';

            clearPasswordValues();

            setBusy(false);

            await refreshAfterWrite();

            focusInvalidField([
                'current_password',
                'new_password',
                'confirm_password'
            ]);
        }
    }

    // 30. Restore saved profile information

    function resetProfileForm() {
        if (
            state.busy ||
            state.loading ||
            !state.authenticated ||
            state.writeUncertain ||
            state.refreshRequired
        ) {
            return;
        }

        populateProfileForm();

        hideMessage(dom.profileMessage);

        updateControls();

        showToast(
            'Đã khôi phục thông tin đã lưu.'
        );
    }

    // 31. Reset password form

    function resetPasswordForm() {
        if (
            state.busy ||
            state.loading
        ) {
            return;
        }

        clearPasswordValues();
        clearPasswordErrors();

        hideMessage(dom.passwordMessage);

        updateControls();
    }

    // 32. Password toggle event listeners

    function bindPasswordToggles() {
        document.querySelectorAll(
            '.account-password-toggle'
        ).forEach(button => {
            button.addEventListener(
                'click',
                () => {
                    if (
                        state.busy ||
                        state.loading ||
                        !state.authenticated
                    ) {
                        return;
                    }

                    const target = byId(
                        button.dataset.passwordTarget
                    );

                    if (!target) {
                        return;
                    }

                    const show =
                        target.type === 'password';

                    target.type =
                        show ? 'text' : 'password';

                    button.textContent =
                        show ? 'Ẩn' : 'Hiện';

                    button.setAttribute(
                        'aria-label',
                        show
                            ? 'Ẩn mật khẩu'
                            : 'Hiện mật khẩu'
                    );

                    button.setAttribute(
                        'aria-pressed',
                        String(show)
                    );
                }
            );
        });
    }

    // 33. Account sidebar navigation

    function setActiveSection(sectionId) {
        const allowedSections = [
            'personal-information',
            'change-password'
        ];

        const selected =
            allowedSections.includes(sectionId)
                ? sectionId
                : 'personal-information';

        document.querySelectorAll(
            '[data-account-section]'
        ).forEach(link => {
            const active =
                link.dataset.accountSection === selected;

            link.classList.toggle(
                'is-active',
                active
            );

            if (active) {
                link.setAttribute(
                    'aria-current',
                    'location'
                );

            } else {
                link.removeAttribute(
                    'aria-current'
                );
            }
        });
    }

    function applyCurrentSection() {
        const sectionId =
            window.location.hash.slice(1);

        setActiveSection(sectionId);

        if (
            sectionId === 'change-password' ||
            sectionId === 'personal-information'
        ) {
            const section = byId(sectionId);

            if (section) {
                window.requestAnimationFrame(
                    () => {
                        if (!dom.content.hidden) {
                            section.scrollIntoView({
                                behavior: 'auto',
                                block: 'start'
                            });
                        }
                    }
                );
            }
        }
    }

    function bindSidebarEvents() {
        document.querySelectorAll(
            '[data-account-section]'
        ).forEach(link => {
            link.addEventListener(
                'click',
                () => {
                    setActiveSection(
                        link.dataset.accountSection
                    );
                }
            );
        });

        window.addEventListener(
            'hashchange',
            applyCurrentSection
        );
    }

    // 34. Profile form events

    function bindProfileEvents() {
        dom.profileForm.addEventListener(
            'submit',
            submitProfile
        );

        dom.profileReset.addEventListener(
            'click',
            resetProfileForm
        );

        dom.fullName.addEventListener(
            'input',
            () => {
                clearFieldError('full_name');
                hideMessage(dom.profileMessage);
                updateControls();
            }
        );

        dom.phone.addEventListener(
            'input',
            () => {
                clearFieldError('phone');
                hideMessage(dom.profileMessage);
                updateControls();
            }
        );
    }

    // 35. Password form events

    function bindPasswordEvents() {
        dom.passwordForm.addEventListener(
            'submit',
            submitPassword
        );

        dom.passwordReset.addEventListener(
            'click',
            resetPasswordForm
        );

        const fields = [
            ['current_password', dom.currentPassword],
            ['new_password', dom.newPassword],
            ['confirm_password', dom.confirmPassword]
        ];

        fields.forEach(([field, input]) => {
            input.addEventListener(
                'input',
                () => {
                    clearFieldError(field);

                    if (field === 'new_password') {
                        clearFieldError(
                            'confirm_password'
                        );
                    }

                    hideMessage(dom.passwordMessage);

                    updateControls();
                }
            );
        });
    }

    // 36. Refresh after pending write

    async function refreshAfterWrite() {
        if (
            !state.refreshRequired ||
            state.writeUncertain ||
            document.visibilityState !== 'visible'
        ) {
            return;
        }

        if (dom.content.hidden) {
            return;
        }

        // Keep an explicit security warning visible.

        if (
            !dom.profileMessage.hidden ||
            !dom.passwordMessage.hidden
        ) {
            return;
        }

        await loadAccount();
    }

    // 37. Suspend private account information

    function suspendAccountPage() {
        state.refreshRequired = true;

        clearPasswordValues();
        hideToast();

        setHidden(dom.content, true);

        if (state.busy) {
            updateControls();
            return;
        }

        ++state.requestId;

        cancelActiveRequest();

        state.loading = false;

        clearPrivateData();

        updateControls();
    }

    // 38. Browser lifecycle events

    function bindBrowserEvents() {
        document.addEventListener(
            'visibilitychange',
            () => {
                if (
                    document.visibilityState ===
                    'hidden'
                ) {
                    suspendAccountPage();
                    return;
                }

                if (
                    document.visibilityState ===
                    'visible'
                ) {
                    if (state.writeUncertain) {
                        showErrorState(
                            'Kết quả cập nhật trước đó chưa được xác nhận. ' +
                            'Vui lòng tải lại trang để kiểm tra.'
                        );

                        return;
                    }

                    if (
                        !state.busy &&
                        !state.loading
                    ) {
                        loadAccount();
                    }
                }
            }
        );

        window.addEventListener(
            'pagehide',
            suspendAccountPage
        );

        window.addEventListener(
            'pageshow',
            event => {
                if (
                    event.persisted &&
                    document.visibilityState === 'visible' &&
                    !state.busy
                ) {
                    loadAccount();
                }
            }
        );
    }

    // 39. Retry account loading

    function bindRetryEvent() {
        dom.retry.addEventListener(
            'click',
            () => {
                if (state.writeUncertain) {
                    window.location.reload();
                    return;
                }

                loadAccount();
            }
        );
    }

    // 40. Register application events

    function bindEvents() {
        bindProfileEvents();
        bindPasswordEvents();
        bindPasswordToggles();
        bindSidebarEvents();
        bindBrowserEvents();
        bindRetryEvent();
    }

    // 41. Initialize account application

    function initialize() {
        if (state.initialized) {
            return;
        }

        if (!initializeDOM()) {
            const loading =
                byId('account-loading');

            const error =
                byId('account-error');

            const message =
                byId('account-error-message');

            const retry =
                byId('account-retry');

            setHidden(loading, true);
            setHidden(error, false);

            setText(
                message,
                'Cấu trúc giao diện không hợp lệ. ' +
                'Vui lòng kiểm tra file account.php.'
            );

            if (retry) {
                retry.addEventListener(
                    'click',
                    () => window.location.reload()
                );
            }

            return;
        }

        if (
            !window.TableFlowAPI ||
            typeof window.TableFlowAPI.request !==
                'function'
        ) {
            showErrorState(
                'Không thể khởi tạo API Client. ' +
                'Vui lòng tải lại trang.'
            );

            dom.retry.addEventListener(
                'click',
                () => window.location.reload()
            );

            return;
        }

        state.initialized = true;

        bindEvents();

        updateControls();

        loadAccount();
    }

    // 42. Start application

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