'use strict';


/* ==========================================================
   1. DOM REFERENCES
   ========================================================== */

const lookupForm =
    document.getElementById('lookup-form');

const lookupFields =
    document.getElementById('lookup-fields');

const codeInput =
    document.getElementById('reservation-code');

const phoneInput =
    document.getElementById('reservation-phone');

const codeError =
    document.getElementById('code-error');

const phoneError =
    document.getElementById('phone-error');

const lookupSubmit =
    document.getElementById('lookup-submit');

const lookupSubmitText =
    document.getElementById('lookup-submit-text');

const lookupSpinner =
    document.getElementById('lookup-spinner');

const lookupMessage =
    document.getElementById('lookup-message');

const lookupResult =
    document.getElementById('lookup-result');

const refreshButton =
    document.getElementById('refresh-reservation');

const refreshButtonText =
    document.getElementById('refresh-button-text');

const refreshSpinner =
    document.getElementById('refresh-spinner');

const newLookupButton =
    document.getElementById('new-lookup');

const journeyList =
    document.getElementById('journey-list');

const journeyMessage =
    document.getElementById('journey-message');

const lastUpdated =
    document.getElementById('last-updated');


/* ==========================================================
   2. APPLICATION STATE
   ========================================================== */

const lookupState = {

    credentials: null,

    reservation: null,

    isLoading: false,

    cooldownUntil: 0,

    cooldownTimer: null

};


const VIETNAM_TIMEZONE = 'Asia/Ho_Chi_Minh';

const STATUS_CONFIG = {

    pending: {

        label: 'Chờ xác nhận',

        message:
            'Yêu cầu đặt bàn của bạn đã được gửi. ' +
            'Vui lòng chờ nhà hàng xác nhận.'

    },

    confirmed: {

        label: 'Đã xác nhận',

        message:
            'Nhà hàng đã xác nhận đặt bàn. ' +
            'Vui lòng đến đúng khung giờ đã đặt.'

    },

    checked_in: {

        label: 'Đã đến nhà hàng',

        message:
            'Bạn đã được ghi nhận đến nhà hàng. ' +
            'Chúc bạn có trải nghiệm dùng bữa vui vẻ.'

    },

    completed: {

        label: 'Hoàn thành',

        message:
            'Đơn đặt bàn đã hoàn thành. ' +
            'Cảm ơn bạn đã lựa chọn TableFlow.'

    },

    cancelled: {

        label: 'Đã hủy',

        message:
            'Đơn đặt bàn này đã được hủy. ' +
            'Vui lòng liên hệ nhà hàng nếu cần hỗ trợ.'

    }

};


const JOURNEY_STEPS = [

    {

        status: 'pending',

        title: 'Đã gửi yêu cầu',

        description:
            'Nhà hàng đã tiếp nhận yêu cầu đặt bàn.'

    },

    {

        status: 'confirmed',

        title: 'Đã xác nhận',

        description:
            'Nhà hàng xác nhận thông tin đặt bàn.'

    },

    {

        status: 'checked_in',

        title: 'Đã đến nhà hàng',

        description:
            'Nhân viên ghi nhận khách đã đến.'

    },

    {

        status: 'completed',

        title: 'Hoàn thành',

        description:
            'Quá trình phục vụ đã kết thúc.'

    }

];


/* ==========================================================
   3. SAFE DOM HELPERS
   ========================================================== */

function setText(id, value) {

    const element = document.getElementById(id);

    if (element) {

        element.textContent =
            value === null ||
            value === undefined ||
            value === ''

                ? '—'

                : String(value);

    }

}


function showMessage(message = '', type = 'info') {

    lookupMessage.textContent = message;

    lookupMessage.className = `message ${type}`;

    lookupMessage.hidden = !message;

}


function clearFieldErrors() {

    codeError.textContent = '';

    phoneError.textContent = '';

    codeInput.removeAttribute('aria-invalid');

    phoneInput.removeAttribute('aria-invalid');

}


function setFieldError(input, element, message) {

    element.textContent = message;

    input.setAttribute('aria-invalid', 'true');

}


/* ==========================================================
   4. DATE AND TIME FORMATTING
   ========================================================== */

function formatLocalDate(value) {

    const date = new Date(value);

    if (!Number.isFinite(date.getTime())) {

        return '—';

    }

    return new Intl.DateTimeFormat(

        'vi-VN',

        {

            timeZone: VIETNAM_TIMEZONE,

            day: '2-digit',

            month: '2-digit',

            year: 'numeric'

        }

    ).format(date);

}


function formatLocalTime(value) {

    const date = new Date(value);

    if (!Number.isFinite(date.getTime())) {

        return '—';

    }

    return new Intl.DateTimeFormat(

        'vi-VN',

        {

            timeZone: VIETNAM_TIMEZONE,

            hour: '2-digit',

            minute: '2-digit',

            hourCycle: 'h23'

        }

    ).format(date);

}


function formatTimeRange(startAt, endAt) {

    const startDate = formatLocalDate(startAt);

    const endDate = formatLocalDate(endAt);

    const startTime = formatLocalTime(startAt);

    const endTime = formatLocalTime(endAt);

    if (startDate !== endDate) {

        return (
            `${startTime} ${startDate} – ` +
            `${endTime} ${endDate}`
        );

    }

    return `${startTime} – ${endTime}`;

}


function formatUpdatedTime() {

    return new Intl.DateTimeFormat(

        'vi-VN',

        {

            timeZone: VIETNAM_TIMEZONE,

            day: '2-digit',

            month: '2-digit',

            year: 'numeric',

            hour: '2-digit',

            minute: '2-digit',

            second: '2-digit',

            hourCycle: 'h23'

        }

    ).format(new Date());

}


/* ==========================================================
   5. INPUT VALIDATION
   ========================================================== */

function normalizePhone(value) {

    return value.replace(/[\s().-]+/gu, '');

}


function validateLookupForm() {

    clearFieldErrors();

    const reservationCode =
        codeInput.value.trim();

    const phone =
        normalizePhone(phoneInput.value.trim());

    let valid = true;

    if (
        !reservationCode ||
        Array.from(reservationCode).length > 40
    ) {

        setFieldError(

            codeInput,

            codeError,

            'Vui lòng nhập mã đặt bàn hợp lệ, tối đa 40 ký tự.'

        );

        valid = false;

    }

    if (!/^\+?[0-9]{8,15}$/.test(phone)) {

        setFieldError(

            phoneInput,

            phoneError,

            'Số điện thoại phải có từ 8 đến 15 chữ số.'

        );

        valid = false;

    }

    if (!valid) {

        if (codeInput.hasAttribute('aria-invalid')) {

            codeInput.focus();

        } else {

            phoneInput.focus();

        }

        return null;

    }

    return {

        reservation_code: reservationCode,

        phone: phone

    };

}


/* ==========================================================
   6. RESPONSE VALIDATION
   ========================================================== */

function validateReservationResponse(
    reservation,
    credentials
) {

    if (
        !reservation ||
        typeof reservation !== 'object' ||
        Array.isArray(reservation)
    ) {

        return false;

    }

    const requiredStrings = [

        'reservation_code',

        'branch_name',

        'city',

        'table_number',

        'area_type',

        'area_name',

        'customer_name',

        'start_at',

        'end_at',

        'status'

    ];

    for (const field of requiredStrings) {

        if (
            typeof reservation[field] !== 'string' ||
            !reservation[field].trim()
        ) {

            return false;

        }

    }

    if (
        reservation.reservation_code.toUpperCase() !==
        credentials.reservation_code.toUpperCase()
    ) {

        return false;

    }

    if (
        !Object.hasOwn(
            STATUS_CONFIG,
            reservation.status
        )
    ) {

        return false;

    }

    if (
        !Number.isSafeInteger(reservation.branch_id) ||
        reservation.branch_id < 1 ||

        !Number.isSafeInteger(reservation.table_id) ||
        reservation.table_id < 1 ||

        !Number.isInteger(reservation.party_size) ||
        reservation.party_size < 1 ||
        reservation.party_size > 8
    ) {

        return false;

    }

    if (
        !['indoor', 'outdoor', 'quiet', 'vip']
            .includes(reservation.area_type)
    ) {

        return false;

    }

    if (
        reservation.note !== null &&
        typeof reservation.note !== 'string'
    ) {

        return false;

    }

    const start = Date.parse(reservation.start_at);

    const end = Date.parse(reservation.end_at);

    if (
        !reservation.start_at.endsWith('Z') ||
        !reservation.end_at.endsWith('Z') ||
        !Number.isFinite(start) ||
        !Number.isFinite(end) ||
        end <= start
    ) {

        return false;

    }

    // The public response must not expose the phone.

    if (Object.hasOwn(reservation, 'phone')) {

        return false;

    }

    return true;

}


/* ==========================================================
   7. RATE LIMIT COOLDOWN
   ========================================================== */

function getCooldownSeconds() {

    return Math.max(

        0,

        Math.ceil(

            (lookupState.cooldownUntil - Date.now()) /
            1000

        )

    );

}


function updateControls() {

    const seconds = getCooldownSeconds();

    const blocked =

        lookupState.isLoading ||

        seconds > 0;

    lookupFields.disabled =
        lookupState.isLoading;

    lookupSubmit.disabled = blocked;

    refreshButton.disabled =

        blocked ||

        !lookupState.credentials;

    newLookupButton.disabled =
        lookupState.isLoading;

    if (seconds > 0 && !lookupState.isLoading) {

        lookupSubmitText.textContent =
            `Thử lại sau ${seconds}s`;

        refreshButtonText.textContent =
            `Thử lại sau ${seconds}s`;

    } else {

        lookupSubmitText.textContent =
            'Tra cứu đặt bàn';

        refreshButtonText.textContent =
            'Cập nhật trạng thái';

    }

}


function startCooldown(seconds = 60) {

    if (lookupState.cooldownTimer !== null) {

        clearInterval(lookupState.cooldownTimer);

    }

    lookupState.cooldownUntil =

        Date.now() + seconds * 1000;

    updateControls();

    lookupState.cooldownTimer = setInterval(() => {

        updateControls();

        if (getCooldownSeconds() === 0) {

            clearInterval(lookupState.cooldownTimer);

            lookupState.cooldownTimer = null;

            lookupState.cooldownUntil = 0;

            if (
                lookupMessage.dataset.errorCode ===
                'RATE_LIMITED'
            ) {

                showMessage(
                    'Bạn có thể tiếp tục tra cứu.',
                    'info'
                );

                delete lookupMessage.dataset.errorCode;

            }

        }

    }, 1000);

}


/* ==========================================================
   8. LOADING STATE
   ========================================================== */

function setLoading(isLoading, isRefresh = false) {

    lookupState.isLoading = isLoading;

    lookupForm.setAttribute(
        'aria-busy',
        String(isLoading)
    );

    lookupResult.setAttribute(
        'aria-busy',
        String(isLoading && isRefresh)
    );

    lookupSpinner.hidden =

        !isLoading || isRefresh;

    refreshSpinner.hidden =

        !isLoading || !isRefresh;

    updateControls();

    if (isLoading) {

        if (isRefresh) {

            refreshButtonText.textContent =
                'Đang cập nhật...';

        } else {

            lookupSubmitText.textContent =
                'Đang tra cứu...';

        }

    }

}


/* ==========================================================
   9. RENDER RESERVATION STATUS
   ========================================================== */

function renderStatus(status) {

    const element =
        document.getElementById('result-status');

    element.className =
        `status-badge status-${status}`;

    element.textContent =
        STATUS_CONFIG[status].label;

}


/* ==========================================================
   10. RENDER RESERVATION DETAILS
   ========================================================== */

function renderReservation(reservation, isRefresh = false) {

    setText(
        'result-code',
        reservation.reservation_code
    );

    setText(
        'result-customer',
        reservation.customer_name
    );

    setText(
        'result-branch',
        reservation.branch_name
    );

    setText(
        'result-city',
        reservation.city
    );

    setText(
        'result-party',
        `${reservation.party_size} khách`
    );

    setText(
        'result-date',
        formatLocalDate(reservation.start_at)
    );

    setText(
        'result-time',

        formatTimeRange(

            reservation.start_at,

            reservation.end_at

        )
    );

    setText(
        'result-area',
        reservation.area_name
    );

    setText(
        'result-table',
        reservation.table_number
    );

    const noteContainer =
        document.getElementById(
            'result-note-container'
        );

    const hasNote = Boolean(

        reservation.note &&

        reservation.note.trim()

    );

    noteContainer.hidden = !hasNote;

    setText(
        'result-note',
        hasNote ? reservation.note : ''
    );

    renderStatus(reservation.status);

    renderJourney(reservation.status);

    lastUpdated.textContent =
        formatUpdatedTime();

    lookupResult.hidden = false;

    if (!isRefresh) {

        document
            .getElementById('result-title')
            .focus();

        lookupResult.scrollIntoView({

            behavior: 'smooth',

            block: 'start'

        });

    }

}


/* ==========================================================
   11. CREATE JOURNEY STEP
   ========================================================== */

function createJourneyStep(
    title,
    description,
    type,
    number
) {

    const item = document.createElement('li');

    item.className = `journey-step ${type}`;

    const marker = document.createElement('span');

    marker.className = 'journey-marker';

    marker.setAttribute('aria-hidden', 'true');

    if (type === 'done') {

        marker.textContent = '✓';

    } else if (type === 'cancelled') {

        marker.textContent = '×';

    } else {

        marker.textContent = String(number);

    }

    const content = document.createElement('div');

    content.className = 'journey-content';

    const heading = document.createElement('h3');

    heading.textContent = title;

    const paragraph = document.createElement('p');

    paragraph.textContent = description;

    const label = document.createElement('span');

    label.className = 'journey-step-label';

    const stateLabels = {

        done: 'Đã hoàn thành',

        current: 'Trạng thái hiện tại',

        upcoming: 'Chưa thực hiện',

        cancelled: 'Đã hủy'

    };

    label.textContent = stateLabels[type];

    if (
        type === 'current' ||
        type === 'cancelled'
    ) {

        item.setAttribute(
            'aria-current',
            'step'
        );

    }

    content.append(

        heading,

        paragraph,

        label

    );

    item.append(marker, content);

    return item;

}


/* ==========================================================
   12. RENDER RESERVATION JOURNEY
   ========================================================== */

function renderJourney(status) {

    journeyList.replaceChildren();

    journeyMessage.className =
        `journey-message journey-${status}`;

    journeyMessage.textContent =
        STATUS_CONFIG[status].message;

    // Cancellation is a separate terminal state.
    //
    // Do not claim that confirmation or check-in
    // occurred when the API only returns "cancelled".

    if (status === 'cancelled') {

        journeyList.append(

            createJourneyStep(

                'Đã gửi yêu cầu',

                'Yêu cầu đặt bàn đã được tạo.',

                'done',

                1

            ),

            createJourneyStep(

                'Đơn đặt bàn đã hủy',

                'Đơn đặt bàn không còn hiệu lực.',

                'cancelled',

                2

            )

        );

        return;

    }

    const activeIndex = JOURNEY_STEPS.findIndex(

        step => step.status === status

    );

    JOURNEY_STEPS.forEach((step, index) => {

        let type = 'upcoming';

        if (index < activeIndex) {

            type = 'done';

        } else if (index === activeIndex) {

            type = status === 'completed'

                ? 'done'

                : 'current';

        }

        journeyList.append(

            createJourneyStep(

                step.title,

                step.description,

                type,

                index + 1

            )

        );

    });

}


/* ==========================================================
   13. CLEAR RESERVATION DATA
   ========================================================== */

function clearReservationResult() {

    lookupResult.hidden = true;

    lookupState.credentials = null;

    lookupState.reservation = null;

    const resultFields = [

        'result-code',

        'result-customer',

        'result-branch',

        'result-city',

        'result-party',

        'result-date',

        'result-time',

        'result-area',

        'result-table',

        'result-note',

        'result-status'

    ];

    resultFields.forEach(id => {

        const element =
            document.getElementById(id);

        if (element) {

            element.textContent = '';

        }

    });

    document
        .getElementById('result-note-container')
        .hidden = true;

    journeyList.replaceChildren();

    journeyMessage.textContent = '';

    lastUpdated.textContent = '';

    updateControls();

}


/* ==========================================================
   14. ERROR HANDLING
   ========================================================== */

function handleLookupError(error, isRefresh = false) {

    const status = Number(error?.status || 0);

    const code = error?.code || '';

    lookupMessage.dataset.errorCode = code;

    let message;

    if (status === 404) {

        clearReservationResult();

        message =
            'Không tìm thấy thông tin đặt bàn phù hợp. ' +
            'Vui lòng kiểm tra lại mã đặt bàn và số điện thoại.';

    } else if (status === 422) {

        message =
            'Thông tin tra cứu không hợp lệ. ' +
            'Vui lòng kiểm tra lại dữ liệu đã nhập.';

        if (!isRefresh) {

            const details = error.details;

            if (details?.reservation_code) {

                setFieldError(

                    codeInput,

                    codeError,

                    String(details.reservation_code)

                );

            }

            if (details?.phone) {

                setFieldError(

                    phoneInput,

                    phoneError,

                    String(details.phone)

                );

            }

        }

    } else if (status === 429) {

        message =
            'Bạn đã tra cứu quá nhiều lần. ' +
            'Vui lòng thử lại sau 60 giây.';

        startCooldown(60);

    } else if (status >= 500) {

        message =
            'Máy chủ tạm thời không khả dụng. ' +
            'Vui lòng thử lại sau.';

    } else if (code === 'TIMEOUT') {

        message =
            'Máy chủ phản hồi quá thời gian. ' +
            'Vui lòng thử lại.';

    } else if (code === 'INVALID_RESPONSE') {

        message =
            'Phản hồi từ máy chủ không hợp lệ. ' +
            'Vui lòng thử lại.';

    } else if (status === 0) {

        message =
            'Không thể kết nối máy chủ. ' +
            'Vui lòng kiểm tra kết nối mạng.';

    } else {

        message =
            'Không thể tra cứu đặt bàn. ' +
            'Vui lòng thử lại.';

    }

    // Preserve a previous valid snapshot when refresh
    // fails because of network or temporary server issues.

    if (
        isRefresh &&
        lookupState.reservation
    ) {

        journeyMessage.textContent =

            message +

            ' Thông tin đang hiển thị là lần cập nhật ' +
            'thành công gần nhất.';

        journeyMessage.className =
            'journey-message journey-warning';

    }

    showMessage(message, 'error');

    lookupMessage.focus();

}


/* ==========================================================
   15. AJAX LOOKUP REQUEST
   ========================================================== */

async function requestReservation(
    credentials,
    isRefresh = false
) {

    if (
        lookupState.isLoading ||
        getCooldownSeconds() > 0
    ) {

        return;

    }

    delete lookupMessage.dataset.errorCode;

    showMessage('');

    if (!isRefresh) {

        clearReservationResult();

    }

    setLoading(true, isRefresh);

    if (isRefresh) {

        journeyMessage.textContent =
            'Đang kiểm tra trạng thái mới nhất...';

    }

    try {

        const reservation = await TableFlowAPI.post(

            'customer/reservation-lookup.php',

            {

                reservation_code:
                    credentials.reservation_code,

                phone:
                    credentials.phone

            },

            {

                timeout: 10000

            }

        );

        if (
            !validateReservationResponse(
                reservation,
                credentials
            )
        ) {

            const error =
                new Error('Invalid reservation response.');

            error.code = 'INVALID_RESPONSE';

            throw error;

        }

        lookupState.credentials = {

            reservation_code:
                credentials.reservation_code,

            phone:
                credentials.phone

        };

        lookupState.reservation = reservation;

        renderReservation(

            reservation,

            isRefresh

        );

        showMessage(

            isRefresh

                ? 'Đã cập nhật trạng thái đặt bàn.'

                : 'Tra cứu đặt bàn thành công.',

            'success'

        );

    } catch (error) {

        handleLookupError(error, isRefresh);

    } finally {

        setLoading(false);

    }

}


/* ==========================================================
   16. FORM SUBMISSION
   ========================================================== */

async function handleLookupSubmit(event) {

    event.preventDefault();

    if (
        lookupState.isLoading ||
        getCooldownSeconds() > 0
    ) {

        return;

    }

    const credentials = validateLookupForm();

    if (!credentials) {

        clearReservationResult();

        showMessage(

            'Vui lòng kiểm tra thông tin tra cứu.',

            'error'

        );

        return;

    }

    await requestReservation(

        credentials,

        false

    );

}


/* ==========================================================
   17. REFRESH RESERVATION
   ========================================================== */

async function refreshReservation() {

    if (
        !lookupState.credentials ||
        lookupState.isLoading ||
        getCooldownSeconds() > 0
    ) {

        return;

    }

    const credentials = {

        ...lookupState.credentials

    };

    await requestReservation(

        credentials,

        true

    );

}


/* ==========================================================
   18. RESET LOOKUP
   ========================================================== */

function resetLookup() {

    if (lookupState.isLoading) {

        return;

    }

    lookupForm.reset();

    clearFieldErrors();

    clearReservationResult();

    if (getCooldownSeconds() === 0) {

        showMessage('');

    }

    codeInput.focus();

    lookupForm.scrollIntoView({

        behavior: 'smooth',

        block: 'center'

    });

}


/* ==========================================================
   19. INPUT CHANGE HANDLERS
   ========================================================== */

function handleCredentialChange() {

    clearFieldErrors();

    // Prevent refreshing a previously displayed
    // reservation after the credentials are edited.

    if (lookupState.reservation) {

        clearReservationResult();

    }

    if (getCooldownSeconds() === 0) {

        showMessage('');

    }

}


/* ==========================================================
   20. EVENT LISTENERS
   ========================================================== */

function initializeLookup() {

    lookupForm.addEventListener(

        'submit',

        handleLookupSubmit

    );

    if (
        !window.TableFlowAPI ||
        typeof window.TableFlowAPI.post !== 'function'
    ) {

        lookupSubmit.disabled = true;

        refreshButton.disabled = true;

        showMessage(

            'Không thể tải API Client. ' +
            'Vui lòng tải lại trang.',

            'error'

        );

        return;

    }

    refreshButton.addEventListener(

        'click',

        refreshReservation

    );

    newLookupButton.addEventListener(

        'click',

        resetLookup

    );

    codeInput.addEventListener(

        'input',

        handleCredentialChange

    );

    phoneInput.addEventListener(

        'input',

        handleCredentialChange

    );

    updateControls();

}


initializeLookup();
