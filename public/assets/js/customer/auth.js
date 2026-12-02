(() => {

    'use strict';

    /*
     * =====================================================
     * TABLEFLOW CUSTOMER AUTHENTICATION
     * =====================================================
     *
     * Responsibilities:
     * - Login and registration forms.
     * - Client-side validation.
     * - Password visibility.
     * - Authentication API integration.
     * - Loading and error states.
     * - Session verification.
     *
     * No changes to shared api.js or Staff authentication.
     */


    /* =====================================================
       01. Configuration
       ===================================================== */

    const PAGE = document.body.dataset.authPage;

    const IS_REGISTER = PAGE === 'register';

    const LOGIN_URL = 'login.php';

    const REGISTER_URL = 'register.php';

    const BOOKING_URL = 'index.php';

    const PASSWORD_MIN_LENGTH = 8;

    const PASSWORD_MAX_BYTES = 72;

    const REQUEST_TIMEOUT = 15000;

    const FIELDS = IS_REGISTER

        ? [
            'full_name',
            'email',
            'phone',
            'password',
            'confirm_password'
        ]

        : [
            'email',
            'password'
        ];


    /* =====================================================
       02. DOM references
       ===================================================== */

    const form = document.getElementById('auth-form');

    const fieldset = document.getElementById('auth-fields');

    const submitButton = document.getElementById(
        'auth-submit'
    );

    const submitText = document.getElementById(
        'auth-submit-text'
    );

    const spinner = document.getElementById(
        'auth-spinner'
    );

    const messageBox = document.getElementById(
        'auth-message'
    );

    const passwordToggles = document.querySelectorAll(
        '[data-password-target]'
    );

    if (
        !form ||
        !fieldset ||
        !submitButton ||
        !submitText ||
        !spinner ||
        !messageBox
    ) {

        console.error(
            'Customer authentication form is incomplete.'
        );

        return;

    }


    /* =====================================================
       03. Application state
       ===================================================== */

    const state = {

        busy: false,

        redirecting: false,

        cooldownUntil: 0,

        cooldownTimer: null

    };


    /* =====================================================
       04. Display status message
       ===================================================== */

    function showMessage(message, type = 'error') {

        messageBox.classList.remove(

            'is-error',

            'is-success',

            'is-warning'

        );

        if (
            ['error', 'success', 'warning'].includes(type)
        ) {

            messageBox.classList.add(`is-${type}`);

        }

        messageBox.textContent = message;

        messageBox.hidden = false;

    }


    /* =====================================================
       05. Clear status message
       ===================================================== */

    function clearMessage() {

        messageBox.hidden = true;

        messageBox.textContent = '';

        messageBox.classList.remove(

            'is-error',

            'is-success',

            'is-warning'

        );

    }


    /* =====================================================
       06. Display field validation error
       ===================================================== */

    function setFieldError(field, message) {

        if (!FIELDS.includes(field)) {

            return;

        }

        const input = document.getElementById(field);

        const error = document.getElementById(
            `${field}-error`
        );

        if (error) {

            error.textContent = String(message);

        }

        if (input) {

            input.setAttribute(
                'aria-invalid',
                'true'
            );

        }

    }


    /* =====================================================
       07. Clear field validation error
       ===================================================== */

    function clearFieldError(field) {

        const input = document.getElementById(field);

        const error = document.getElementById(
            `${field}-error`
        );

        if (error) {

            error.textContent = '';

        }

        if (input) {

            input.removeAttribute(
                'aria-invalid'
            );

        }

    }


    /* =====================================================
       08. Clear all validation errors
       ===================================================== */

    function clearErrors() {

        FIELDS.forEach(clearFieldError);

        clearMessage();

    }


    /* =====================================================
       09. Focus the first invalid field
       ===================================================== */

    function focusFirstError() {

        const invalid = form.querySelector(
            '[aria-invalid="true"]'
        );

        if (invalid) {

            invalid.focus();

        }

    }


    /* =====================================================
       10. Submit button state
       ===================================================== */

    function syncSubmitButton() {

        const coolingDown =

            Date.now() < state.cooldownUntil;

        submitButton.disabled =

            state.busy ||

            state.redirecting ||

            coolingDown;

        if (state.redirecting) {

            submitText.textContent =

                'Đang chuyển trang...';

            return;

        }

        if (state.busy) {

            submitText.textContent = IS_REGISTER

                ? 'Đang đăng ký...'

                : 'Đang đăng nhập...';

            return;

        }

        if (coolingDown) {

            const remaining = Math.max(

                1,

                Math.ceil(

                    (state.cooldownUntil - Date.now())
                    / 1000

                )

            );

            submitText.textContent =

                `Thử lại sau ${remaining}s`;

            return;

        }

        submitText.textContent = IS_REGISTER

            ? 'Đăng ký tài khoản'

            : 'Đăng nhập';

    }


    /* =====================================================
       11. Loading state
       ===================================================== */

    function setBusy(busy) {

        state.busy = busy;

        fieldset.disabled = busy;

        spinner.hidden = !busy;

        form.setAttribute(

            'aria-busy',

            String(busy)

        );

        syncSubmitButton();

    }


    /* =====================================================
       12. Rate limit cooldown
       ===================================================== */

    function startCooldown() {

        /*
         * The shared API helper does not expose
         * the Retry-After response header.
         *
         * Use the configured full rate-limit window.
         */

        const seconds = IS_REGISTER

            ? 900

            : 300;

        state.cooldownUntil =

            Date.now() + seconds * 1000;

        if (state.cooldownTimer !== null) {

            clearInterval(
                state.cooldownTimer
            );

        }

        state.cooldownTimer = setInterval(() => {

            if (Date.now() >= state.cooldownUntil) {

                clearInterval(
                    state.cooldownTimer
                );

                state.cooldownTimer = null;

            }

            syncSubmitButton();

        }, 1000);

        syncSubmitButton();

    }


    /* =====================================================
       13. Password visibility
       ===================================================== */

    function initializePasswordToggles() {

        passwordToggles.forEach((button) => {

            button.addEventListener('click', () => {

                const targetId =

                    button.dataset.passwordTarget;

                const input =

                    document.getElementById(targetId);

                if (!input) {

                    return;

                }

                const visible =

                    input.type === 'password';

                input.type = visible

                    ? 'text'

                    : 'password';

                button.setAttribute(

                    'aria-pressed',

                    String(visible)

                );

                button.setAttribute(

                    'aria-label',

                    visible

                        ? 'Ẩn mật khẩu'

                        : 'Hiện mật khẩu'

                );

            });

        });

    }


    /* =====================================================
       14. Normalize phone number
       ===================================================== */

    function normalizePhone(value) {

        return value

            .trim()

            .replace(/[\s().-]/g, '');

    }


    /* =====================================================
       15. Read form values
       ===================================================== */

    function readForm() {

        const getValue = (name) => {

            const input =

                document.getElementById(name);

            return input

                ? input.value

                : '';

        };

        const data = {

            email: getValue('email')

                .trim()

                .toLowerCase(),

            /*
             * Never trim the actual password.
             */

            password: getValue('password')

        };

        if (IS_REGISTER) {

            data.full_name =

                getValue('full_name').trim();

            data.phone = normalizePhone(

                getValue('phone')

            );

            data.confirm_password =

                getValue('confirm_password');

        }

        return data;

    }


    /* =====================================================
       16. Validate email
       ===================================================== */

    function validateEmail(value) {

        const emailInput =

            document.getElementById('email');

        if (!value) {

            return 'Vui lòng nhập địa chỉ email.';

        }

        if (
            value.length > 254 ||
            emailInput.validity.typeMismatch
        ) {

            return 'Địa chỉ email không hợp lệ.';

        }

        return '';

    }


    /* =====================================================
       17. Validate password
       ===================================================== */

    function validatePassword(value) {

        if (!value) {

            return 'Vui lòng nhập mật khẩu.';

        }

        if (value.includes('\0')) {

            return 'Mật khẩu chứa ký tự không hợp lệ.';

        }

        const byteLength =

            new TextEncoder().encode(value).length;

        if (byteLength > PASSWORD_MAX_BYTES) {

            return 'Mật khẩu không được vượt quá 72 byte.';

        }

        if (IS_REGISTER) {

            const characterCount =

                Array.from(value).length;

            if (
                characterCount < PASSWORD_MIN_LENGTH
            ) {

                return 'Mật khẩu phải có ít nhất 8 ký tự.';

            }

            if (value.trim() === '') {

                return 'Mật khẩu không được chỉ chứa khoảng trắng.';

            }

        }

        return '';

    }


    /* =====================================================
       18. Validate complete form
       ===================================================== */

    function validateForm(data) {

        const errors = {};

        const emailError = validateEmail(

            data.email

        );

        if (emailError) {

            errors.email = emailError;

        }

        const passwordError = validatePassword(

            data.password

        );

        if (passwordError) {

            errors.password = passwordError;

        }

        if (IS_REGISTER) {

            if (!data.full_name) {

                errors.full_name =

                    'Vui lòng nhập họ và tên.';

            } else if (
                Array.from(data.full_name).length > 120
            ) {

                errors.full_name =

                    'Họ và tên không được vượt quá 120 ký tự.';

            }

            if (!data.phone) {

                errors.phone =

                    'Vui lòng nhập số điện thoại.';

            } else if (
                !/^\+?\d{8,15}$/.test(data.phone)
            ) {

                errors.phone =

                    'Số điện thoại không hợp lệ.';

            }

            if (!data.confirm_password) {

                errors.confirm_password =

                    'Vui lòng xác nhận mật khẩu.';

            } else if (
                data.confirm_password !== data.password
            ) {

                errors.confirm_password =

                    'Mật khẩu xác nhận không khớp.';

            }

        }

        return errors;

    }


    /* =====================================================
       19. Render field validation errors
       ===================================================== */

    function renderErrors(errors) {

        Object.entries(errors).forEach(

            ([field, message]) => {

                setFieldError(field, message);

            }

        );

    }


    /* =====================================================
       20. Render backend validation errors
       ===================================================== */

    function renderBackendErrors(details) {

        if (
            !details ||
            typeof details !== 'object'
        ) {

            return;

        }

        const fieldErrors =

            details.fields &&

            typeof details.fields === 'object'

                ? details.fields

                : details;

        Object.entries(fieldErrors).forEach(

            ([field, value]) => {

                if (!FIELDS.includes(field)) {

                    return;

                }

                if (typeof value === 'string') {

                    setFieldError(field, value);

                } else if (
                    Array.isArray(value) &&
                    typeof value[0] === 'string'
                ) {

                    setFieldError(
                        field,
                        value[0]
                    );

                } else if (
                    value &&
                    typeof value.message === 'string'
                ) {

                    setFieldError(
                        field,
                        value.message
                    );

                }

            }

        );

    }


    /* =====================================================
       21. Handle API error
       ===================================================== */

    function handleApiError(error) {

        const status = Number(

            error?.status || 0

        );

        const code = error?.code || '';

        if (status === 422) {

            renderBackendErrors(
                error.details
            );

            showMessage(

                error.message ||

                'Vui lòng kiểm tra thông tin đã nhập.',

                'error'

            );

            return;

        }

        if (status === 409 && IS_REGISTER) {

            if (code === 'EMAIL_ALREADY_EXISTS') {

                setFieldError(

                    'email',

                    'Email này đã được đăng ký.'

                );

            }

            showMessage(

                error.message ||

                'Không thể tạo tài khoản.',

                'error'

            );

            return;

        }

        if (status === 401) {

            showMessage(

                'Email hoặc mật khẩu không chính xác.',

                'error'

            );

            return;

        }

        if (status === 403) {

            showMessage(

                'Yêu cầu không hợp lệ. '
                + 'Vui lòng tải lại trang và thử lại.',

                'error'

            );

            return;

        }

        if (status === 429) {

            startCooldown();

            showMessage(

                'Bạn đã thực hiện quá nhiều yêu cầu. '
                + 'Vui lòng thử lại sau.',

                'warning'

            );

            return;

        }

        if (
            status >= 500 ||
            status === 0 ||
            code === 'NETWORK_ERROR' ||
            code === 'TIMEOUT' ||
            code === 'INVALID_JSON_RESPONSE' ||
            code === 'INVALID_RESPONSE'
        ) {

            const message = IS_REGISTER

                ? 'Không thể xác nhận kết quả đăng ký. '
                  + 'Tài khoản có thể đã được tạo. '
                  + 'Hãy thử đăng nhập trước khi đăng ký lại.'

                : 'Không thể xác nhận kết quả đăng nhập. '
                  + 'Vui lòng kiểm tra kết nối và tải lại trang.';

            showMessage(

                message,

                'warning'

            );

            return;

        }

        showMessage(

            'Không thể thực hiện yêu cầu. '
            + 'Vui lòng thử lại.',

            'error'

        );

    }


    /* =====================================================
       22. Validate public customer response
       ===================================================== */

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


    /* =====================================================
       23. Redirect after successful authentication
       ===================================================== */

    function redirectTo(url, message) {

        state.redirecting = true;

        fieldset.disabled = true;

        spinner.hidden = true;

        clearErrors();

        showMessage(

            message,

            'success'

        );

        syncSubmitButton();

        /*
         * All redirect destinations are fixed local URLs.
         * No user-controlled redirect parameter is used.
         */

        window.location.replace(url);

    }


    /* =====================================================
       24. Register API
       ===================================================== */

    async function registerCustomer(data) {

        const customer =

            await window.TableFlowAPI.request(

                'customer/register.php',

                {

                    method: 'POST',

                    body: data,

                    timeout: REQUEST_TIMEOUT

                }

            );

        if (!isValidCustomer(customer)) {

            throw new Error(

                'Invalid registration response.'

            );

        }

        form.reset();

        redirectTo(

            `${LOGIN_URL}?registered=1`,

            'Đăng ký thành công. Đang chuyển đến trang đăng nhập...'

        );

    }


    /* =====================================================
       25. Login API
       ===================================================== */

    async function loginCustomer(data) {

        const result =

            await window.TableFlowAPI.request(

                'customer/login.php',

                {

                    method: 'POST',

                    body: data,

                    timeout: REQUEST_TIMEOUT

                }

            );

        if (
            result?.authenticated !== true ||
            !isValidCustomer(result.customer) ||
            typeof result.csrf_token !== 'string' ||
            result.csrf_token === ''
        ) {

            throw new Error(

                'Invalid authentication response.'

            );

        }

        /*
         * The customer session is stored by PHP.
         *
         * Do not store credentials, passwords,
         * or CSRF tokens in localStorage.
         *
         * Other customer pages can retrieve the
         * current CSRF token from customer/me.php.
         */

        form.reset();

        redirectTo(

            BOOKING_URL,

            'Đăng nhập thành công.'

        );

    }


    /* =====================================================
       26. Handle form submission
       ===================================================== */

    async function handleSubmit(event) {

        event.preventDefault();

        if (
            state.busy ||
            state.redirecting ||
            Date.now() < state.cooldownUntil
        ) {

            return;

        }

        clearErrors();

        const data = readForm();

        const errors = validateForm(data);

        if (Object.keys(errors).length > 0) {

            renderErrors(errors);

            showMessage(

                'Vui lòng kiểm tra thông tin đã nhập.',

                'error'

            );

            focusFirstError();

            return;

        }

        setBusy(true);

        try {

            if (IS_REGISTER) {

                await registerCustomer(data);

            } else {

                await loginCustomer(data);

            }

        } catch (error) {

            handleApiError(error);

        } finally {

            if (!state.redirecting) {

                setBusy(false);

                focusFirstError();

            }

        }

    }


    /* =====================================================
       27. Check existing customer session
       ===================================================== */

    async function checkCurrentSession() {

        try {

            const result =

                await window.TableFlowAPI.request(

                    'customer/me.php',

                    {

                        method: 'GET',

                        timeout: 10000

                    }

                );

            if (
                result?.authenticated === true &&
                isValidCustomer(result.customer)
            ) {

                redirectTo(

                    BOOKING_URL,

                    'Bạn đã đăng nhập.'

                );

                return true;

            }

            if (
                result?.authenticated !== false
            ) {

                throw new Error(

                    'Invalid customer session response.'

                );

            }

            return false;

        } catch {

            showMessage(

                'Chưa thể kiểm tra trạng thái đăng nhập. '
                + 'Bạn có thể thử đăng nhập hoặc tải lại trang.',

                'warning'

            );

            return false;

        }

    }


    /* =====================================================
       28. Registration success notification
       ===================================================== */

    function showRegistrationSuccess() {

        if (IS_REGISTER) {

            return;

        }

        const params =

            new URLSearchParams(

                window.location.search

            );

        if (params.get('registered') === '1') {

            showMessage(

                'Đăng ký tài khoản thành công. '
                + 'Vui lòng đăng nhập để tiếp tục.',

                'success'

            );

            /*
             * Remove the notification parameter
             * without reloading the document.
             */

            const cleanUrl = new URL(

                window.location.href

            );

            cleanUrl.searchParams.delete(

                'registered'

            );

            window.history.replaceState(

                null,

                '',

                cleanUrl

            );

        }

    }


    /* =====================================================
       29. Initialize field listeners
       ===================================================== */

    function initializeFields() {

        FIELDS.forEach((field) => {

            const input =

                document.getElementById(field);

            if (!input) {

                return;

            }

            input.addEventListener('input', () => {

                clearFieldError(field);

                if (
                    IS_REGISTER &&
                    field === 'password'
                ) {

                    clearFieldError(
                        'confirm_password'
                    );

                }

            });

        });

    }


    /* =====================================================
       30. Initialize authentication page
       ===================================================== */

    async function initialize() {

        /*
         * Always prevent native form submission.
         */

        form.addEventListener(

            'submit',

            handleSubmit

        );

        if (
            !window.TableFlowAPI ||
            typeof window.TableFlowAPI.request !== 'function'
        ) {

            showMessage(

                'Không thể tải hệ thống kết nối API. '
                + 'Vui lòng tải lại trang.',

                'error'

            );

            submitButton.disabled = true;

            return;

        }

        initializePasswordToggles();

        initializeFields();

        showRegistrationSuccess();

        fieldset.disabled = true;

        submitText.textContent =

            'Đang kiểm tra phiên đăng nhập...';

        const authenticated =

            await checkCurrentSession();

        if (authenticated) {

            return;

        }

        fieldset.disabled = false;

        syncSubmitButton();

    }

    initialize();

})();