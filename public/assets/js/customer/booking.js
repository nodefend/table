'use strict';

/* ==========================================================
   01. BOOKING STATE
   ========================================================== */

const bookingState = {
    currentStep: 1,

    city: '',

    branchId: null,
    branch: null,

    bookingDate: '',
    bookingTime: '',
    startAt: null,
    partySize: null,
    occasion: 'normal',

    areaId: null,
    area: null,

    tableId: null,
    table: null,

    customerName: '',
    phone: '',
    note: '',

    reservation: null,

    isSubmitting: false,
    submissionUnknown: false,
    needsTableRefresh: false
};


/* ==========================================================
   02. DOM ELEMENTS
   ========================================================== */

const byId = id => document.getElementById(id);

// Step 1

const citySelect = byId('city-select');
const branchList = byId('branch-list');
const branchMessage = byId('branch-message');
const retryButton = byId('retry-button');

const selectedBranchSection = byId('selected-branch');
const selectedBranchName = byId('selected-branch-name');
const selectedBranchCity = byId('selected-branch-city');

const nextToArea = byId('next-to-area');

// Step 2

const bookingForm = byId('booking-form');
const dateInput = byId('booking-date');
const timeInput = byId('booking-time');
const partyInput = byId('party-size');
const occasionInput = byId('booking-occasion');

const bookingMessage = byId('booking-message');
const checkButton = byId('check-availability');

const areaList = byId('area-list');
const areaMessage = byId('area-message');
const areaRetryButton = byId('area-retry-button');

const areaBranchName = byId('area-branch-name');
const areaBranchCity = byId('area-branch-city');

const selectedAreaSection = byId('selected-area');
const selectedAreaName = byId('selected-area-name');
const selectedAreaDescription = byId('selected-area-description');
const selectedAreaCapacity = byId('selected-area-capacity');
const selectedAreaVip = byId('selected-area-vip');

const backToBranch = byId('back-to-branch');
const nextToTable = byId('next-to-table');

// Step 3

const tableBranchName = byId('table-branch-name');
const tableAreaName = byId('table-area-name');
const backToArea = byId('back-to-area');

const tableMap = byId('table-map');
const tableMessage = byId('table-message');
const tableRetryButton = byId('table-retry-button');

const tableStatistics = byId('table-statistics');
const totalTableCount = byId('total-table-count');
const availableTableCount = byId('available-table-count');
const unavailableTableCount = byId('unavailable-table-count');

const tableDetail = byId('table-detail');
const detailTableNumber = byId('detail-table-number');
const detailTableCapacity = byId('detail-table-capacity');
const detailTableStatus = byId('detail-table-status');
const detailTableVip = byId('detail-table-vip');

const recommendation = byId('recommendation');
const selectedTableSummary = byId('selected-table-summary');
const nextToConfirm = byId('next-to-confirm');

// Step 4

const reservationForm = byId('reservation-form');
const reservationFields = byId('reservation-fields');

const customerNameInput = byId('customer-name');
const customerPhoneInput = byId('customer-phone');
const customerNoteInput = byId('customer-note');

const customerNoteCount = byId('customer-note-count');

const reservationMessage = byId('reservation-message');
const submitReservationButton = byId('submit-reservation');
const reservationSubmitText = byId('reservation-submit-text');
const reservationSpinner = byId('reservation-spinner');

const reservationConfirmation = byId('reservation-confirmation');
const backToTable = byId('back-to-table');

// Reservation success

const reservationSuccess = byId('reservation-success');
const reservationCodeElement = byId('reservation-code');
const reservationStatus = byId('reservation-status');

const successBookingDetails = byId('success-booking-details');
const copyReservationCode = byId('copy-reservation-code');
const copyMessage = byId('copy-message');
const newReservationButton = byId('new-reservation');


/* ==========================================================
   03. REQUEST MANAGEMENT AND CONFIGURATION
   ========================================================== */

let activeBranchRequest = null;
let activeAvailabilityRequest = null;
let activeTableRequest = null;

let retryBranchAction = initialize;

let availableIds = new Set();
let areaAvailability = new Map();

let currentAreas = [];
let currentTables = [];

let recommendedTable = null;

const DURATION_MINUTES = 90;
const SLOT_INTERVAL_MINUTES = 30;

const OCCASION_PRIORITY = {
    normal: [],

    date: [
        'quiet', 'vip', 'indoor', 'outdoor'
    ],

    business: [
        'vip', 'quiet', 'indoor', 'outdoor'
    ],

    family: [
        'outdoor', 'indoor', 'vip', 'quiet'
    ],

    birthday: [
        'vip', 'outdoor', 'indoor', 'quiet'
    ]
};

const OCCASION_LABELS = {
    normal: 'Thông thường',
    date: 'Hẹn hò',
    business: 'Gặp đối tác',
    family: 'Gia đình',
    birthday: 'Sinh nhật'
};


/* ==========================================================
   04. STEP NAVIGATION
   ========================================================== */

function showStep(step) {

    if (
        bookingState.isSubmitting ||
        bookingState.submissionUnknown
    ) {
        return;
    }

    if (step < 1 || step > 4) {
        return;
    }

    if (step >= 2 && !bookingState.branchId) {
        return;
    }

    if (
        step >= 3 &&
        (!bookingState.areaId || !bookingState.startAt)
    ) {
        return;
    }

    if (step === 4 && !bookingState.tableId) {
        return;
    }

    bookingState.currentStep = step;

    document.querySelectorAll('.booking-panel')
        .forEach(panel => {

            panel.hidden =
                panel.id !== `booking-step-${step}`;

        });

    document.querySelectorAll('.step')
        .forEach(item => {

            const itemStep = Number(item.dataset.step);

            item.classList.toggle(
                'active',
                itemStep === step
            );

            item.classList.toggle(
                'completed',
                itemStep < step
            );

            if (itemStep === step) {

                item.setAttribute(
                    'aria-current',
                    'step'
                );

            } else {

                item.removeAttribute('aria-current');

            }

            item.querySelector('span').textContent =
                itemStep < step
                    ? '✓'
                    : String(itemStep);

        });

    window.scrollTo({
        top: 0,
        behavior: 'auto'
    });

}


/* ==========================================================
   05. STATE RESET
   ========================================================== */

function resetSelectedTable() {

    bookingState.tableId = null;
    bookingState.table = null;

    currentTables = [];
    availableIds = new Set();
    recommendedTable = null;

    recommendation.hidden = true;

    selectedTableSummary.hidden = true;
    selectedTableSummary.textContent = '';

    nextToConfirm.disabled = true;

    if (activeTableRequest) {

        activeTableRequest.abort();
        activeTableRequest = null;

    }

    tableMap.replaceChildren();
    tableMap.hidden = true;

    tableStatistics.hidden = true;
    tableDetail.hidden = true;
    tableRetryButton.hidden = true;

    showTableMessage('');

}


function resetSelectedArea() {

    bookingState.areaId = null;
    bookingState.area = null;

    selectedAreaSection.hidden = true;
    nextToTable.disabled = true;

    resetSelectedTable();

}


function clearAreaData() {

    invalidateAvailability();

    currentAreas = [];

}


function resetSelectedBranch() {

    bookingState.branchId = null;
    bookingState.branch = null;

    selectedBranchSection.hidden = true;
    nextToArea.disabled = true;

    clearAreaData();

}


function resetReservationState() {

    bookingState.customerName = '';
    bookingState.phone = '';
    bookingState.note = '';

    bookingState.reservation = null;

    bookingState.isSubmitting = false;
    bookingState.submissionUnknown = false;
    bookingState.needsTableRefresh = false;

    reservationForm.reset();

    reservationFields.disabled = false;

    reservationConfirmation.hidden = false;
    reservationSuccess.hidden = true;

    reservationCodeElement.textContent = '';
    successBookingDetails.replaceChildren();

    copyMessage.textContent = '';

    clearReservationErrors();
    showReservationMessage('');

    updateNoteCounter();
    updateSubmissionControls();

}


/* ==========================================================
   06. MESSAGE HANDLING
   ========================================================== */

function showMessage(element, message, isError = false) {

    element.textContent = message;

    element.classList.toggle(
        'error-message',
        isError
    );

}


function showBranchMessage(message, isError = false) {

    showMessage(
        branchMessage,
        message,
        isError
    );

}


function showAreaMessage(message, isError = false) {

    showMessage(
        areaMessage,
        message,
        isError
    );

}


function showTableMessage(message, isError = false) {

    showMessage(
        tableMessage,
        message,
        isError
    );

}


function showBookingMessage(message, isError = false) {

    showMessage(
        bookingMessage,
        message,
        isError
    );

}


function bookingError(error) {

    const details = error?.details;

    if (details && typeof details === 'object') {

        const message = Object.values(details)
            .find(value => typeof value === 'string');

        if (message) {

            return message;

        }

    }

    return error?.message ||
        'Không thể xử lý yêu cầu.';

}


/* ==========================================================
   07. BRANCH SELECTION - LOAD CITIES
   ========================================================== */

async function loadCities() {

    citySelect.disabled = true;
    retryButton.hidden = true;

    showBranchMessage(
        'Đang tải danh sách địa phương...'
    );

    const branches = await TableFlowAPI.get(
        'customer/branches.php'
    );

    if (!Array.isArray(branches)) {

        throw new Error(
            'Dữ liệu chi nhánh không hợp lệ.'
        );

    }

    const cities = [
        ...new Set(
            branches.map(branch => branch.city)
        )
    ];

    cities.sort(
        (a, b) => a.localeCompare(b, 'vi')
    );

    citySelect.replaceChildren(
        new Option('Chọn địa phương', '')
    );

    cities.forEach(city => {

        citySelect.add(
            new Option(city, city)
        );

    });

    citySelect.disabled =
        cities.length === 0;

    if (cities.length === 0) {

        showBranchMessage(
            'Hiện chưa có chi nhánh hoạt động.'
        );

        return;

    }

    showBranchMessage(
        'Vui lòng chọn địa phương để xem chi nhánh.'
    );

}


/* ==========================================================
   08. BRANCH SELECTION - LOAD BRANCHES
   ========================================================== */

async function loadBranches(city) {

    if (activeBranchRequest) {

        activeBranchRequest.abort();
        activeBranchRequest = null;

    }

    resetSelectedBranch();

    branchList.replaceChildren();

    retryButton.hidden = true;

    bookingState.city = city;

    if (!city) {

        showBranchMessage(
            'Vui lòng chọn địa phương.'
        );

        return;

    }

    const controller = new AbortController();

    activeBranchRequest = controller;

    showBranchMessage(
        'Đang tải danh sách chi nhánh...'
    );

    try {

        const branches = await TableFlowAPI.get(

            'customer/branches.php',

            { city },

            { signal: controller.signal }

        );

        if (activeBranchRequest !== controller) {
            return;
        }

        if (!Array.isArray(branches)) {

            throw new Error(
                'Dữ liệu chi nhánh không hợp lệ.'
            );

        }

        if (branches.length === 0) {

            showBranchMessage(
                'Không tìm thấy chi nhánh phù hợp.'
            );

            return;

        }

        renderBranches(branches);

        showBranchMessage(
            `Tìm thấy ${branches.length} chi nhánh.`
        );

    } catch (error) {

        if (
            controller.signal.aborted ||
            activeBranchRequest !== controller
        ) {
            return;
        }

        showBranchMessage(
            bookingError(error),
            true
        );

        retryBranchAction = () =>
            loadBranches(citySelect.value);

        retryButton.hidden = false;

    } finally {

        if (activeBranchRequest === controller) {

            activeBranchRequest = null;

        }

    }

}


/* ==========================================================
   09. BRANCH SELECTION - RENDER AND SELECT
   ========================================================== */

function createTextElement(tag, text, className = '') {

    const element = document.createElement(tag);

    element.textContent = text;

    if (className) {

        element.className = className;

    }

    return element;

}


function renderBranches(branches) {

    branchList.replaceChildren();

    branches.forEach(branch => {

        const card = document.createElement('article');

        card.className = 'branch-card';

        const name = createTextElement(
            'h3',
            branch.name
        );

        const city = createTextElement(
            'p',
            branch.city
        );

        const hours = createTextElement(

            'p',

            'Giờ hoạt động: ' +
            branch.opening_time.slice(0, 5) +
            ' - ' +
            branch.closing_time.slice(0, 5)

        );

        const address = createTextElement(

            'p',

            branch.address
                ? `Địa chỉ: ${branch.address}`
                : 'Địa chỉ: Chưa cập nhật'

        );

        const button = createTextElement(

            'button',
            'Chọn chi nhánh',
            'tf-btn branch-button'

        );

        button.type = 'button';

        button.setAttribute(
            'aria-pressed',
            'false'
        );

        button.addEventListener(
            'click',
            () => selectBranch(branch, card, button)
        );

        card.append(
            name,
            city,
            hours,
            address,
            button
        );

        branchList.appendChild(card);

    });

}


function selectBranch(branch, card, button) {

    if (bookingState.branchId !== branch.id) {

        clearAreaData();

        dateInput.value = '';
        timeInput.value = '';
        partyInput.value = '';

        occasionInput.value = 'normal';

        bookingState.occasion = 'normal';

        resetReservationState();

    }

    bookingState.branchId = branch.id;
    bookingState.branch = branch;

    document.querySelectorAll('.branch-card')
        .forEach(item => {

            item.classList.remove('selected');

        });

    document.querySelectorAll('.branch-button')
        .forEach(item => {

            item.textContent = 'Chọn chi nhánh';

            item.setAttribute(
                'aria-pressed',
                'false'
            );

        });

    card.classList.add('selected');

    button.textContent = 'Đã chọn';

    button.setAttribute(
        'aria-pressed',
        'true'
    );

    selectedBranchName.textContent = branch.name;
    selectedBranchCity.textContent = branch.city;

    selectedBranchSection.hidden = false;

    nextToArea.disabled = false;

}


/* ==========================================================
   10. DATE AND TIME UTILITIES
   ========================================================== */

function localDate() {

    const parts = new Intl.DateTimeFormat(

        'en-GB',

        {
            timeZone: 'Asia/Ho_Chi_Minh',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit'
        }

    ).formatToParts(new Date());

    const get = type =>
        parts.find(part => part.type === type).value;

    return `${get('year')}-${get('month')}-${get('day')}`;

}


function minutes(value) {

    const [hours, mins] =
        String(value).split(':').map(Number);

    return hours * 60 + mins;

}


function formatMinutes(value) {

    const hours = Math.floor(value / 60);
    const mins = value % 60;

    return (
        String(hours).padStart(2, '0') +
        ':' +
        String(mins).padStart(2, '0')
    );

}


function formatLocalDate(date) {

    const [year, month, day] =
        String(date).split('-');

    return `${day}/${month}/${year}`;

}


function formatVietnamDateTime(value) {

    const date = new Date(value);

    if (!Number.isFinite(date.getTime())) {

        return 'Không xác định';

    }

    return new Intl.DateTimeFormat(

        'vi-VN',

        {
            timeZone: 'Asia/Ho_Chi_Minh',
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23'
        }

    ).format(date);

}


function updateTimeOptions() {

    const previousTime = timeInput.value;

    dateInput.min = localDate();

    timeInput.replaceChildren(
        new Option('Chọn giờ', '')
    );

    const branch = bookingState.branch;

    if (!branch) {
        return;
    }

    byId('booking-hours').textContent =

        'Giờ hoạt động: ' +
        branch.opening_time.slice(0, 5) +
        '–' +
        branch.closing_time.slice(0, 5);

    if (!dateInput.value) {
        return;
    }

    const openingMinutes =
        minutes(branch.opening_time);

    const closingMinutes =
        minutes(branch.closing_time);

    const firstSlot =
        Math.ceil(
            openingMinutes / SLOT_INTERVAL_MINUTES
        ) * SLOT_INTERVAL_MINUTES;

    for (
        let slot = firstSlot;
        slot + DURATION_MINUTES <= closingMinutes;
        slot += SLOT_INTERVAL_MINUTES
    ) {

        const value = formatMinutes(slot);

        const startAt =
            `${dateInput.value}T${value}:00+07:00`;

        if (Date.parse(startAt) > Date.now()) {

            timeInput.add(
                new Option(value, value)
            );

        }

    }

    const hasPreviousTime =
        [...timeInput.options].some(
            option => option.value === previousTime
        );

    if (hasPreviousTime) {

        timeInput.value = previousTime;

    }

}


/* ==========================================================
   11. BOOKING CRITERIA
   ========================================================== */

function invalidateAvailability() {

    if (activeAvailabilityRequest) {

        activeAvailabilityRequest.abort();
        activeAvailabilityRequest = null;

    }

    bookingState.startAt = null;
    bookingState.bookingDate = '';
    bookingState.bookingTime = '';
    bookingState.partySize = null;

    areaAvailability = new Map();

    resetSelectedArea();

    areaList.replaceChildren();

    areaRetryButton.hidden = true;

    checkButton.disabled = false;

    showBookingMessage('');

    showAreaMessage(
        'Nhập thông tin và kiểm tra khả dụng ' +
        'trước khi chọn khu vực.'
    );

}


function readBookingCriteria() {

    if (!bookingState.branch) {

        throw new Error(
            'Vui lòng chọn chi nhánh.'
        );

    }

    const date = dateInput.value;
    const time = timeInput.value;
    const party = Number(partyInput.value);

    const start = `${date}T${time}:00+07:00`;

    if (
        !date ||
        !time ||
        !Number.isFinite(Date.parse(start)) ||
        Date.parse(start) <= Date.now()
    ) {

        throw new Error(
            'Vui lòng chọn ngày giờ hợp lệ trong tương lai.'
        );

    }

    if (
        !Number.isInteger(party) ||
        party < 1 ||
        party > 8
    ) {

        throw new Error(
            'Số lượng khách phải từ 1 đến 8.'
        );

    }

    const openingMinutes =
        minutes(bookingState.branch.opening_time);

    const closingMinutes =
        minutes(bookingState.branch.closing_time);

    if (
        minutes(time) < openingMinutes ||
        minutes(time) + DURATION_MINUTES > closingMinutes
    ) {

        throw new Error(
            'Khung đặt bàn vượt giờ hoạt động.'
        );

    }

    return {
        date,
        time,
        party,
        start
    };

}


function loadAreas() {

    if (!bookingState.branchId) {
        return;
    }

    areaBranchName.textContent =
        bookingState.branch.name;

    areaBranchCity.textContent =
        bookingState.branch.city;

    if (
        !dateInput.value ||
        dateInput.value < localDate()
    ) {

        dateInput.value = localDate();

    }

    updateTimeOptions();

    if (!bookingState.startAt) {

        showAreaMessage(
            'Nhập thông tin và kiểm tra khả dụng ' +
            'trước khi chọn khu vực.'
        );

    }

}


/* ==========================================================
   12. SMART RECOMMENDATION ALGORITHM
   ========================================================== */

function areaRank(type) {

    const list =
        OCCASION_PRIORITY[bookingState.occasion] || [];

    const rank = list.indexOf(type);

    return rank < 0
        ? list.length
        : rank;

}


function rankTables(tables) {

    return [...tables].sort((a, b) => {

        const rankDifference =
            areaRank(a.area_type) -
            areaRank(b.area_type);

        if (rankDifference !== 0) {
            return rankDifference;
        }

        const unusedA =
            Number(a.capacity) - bookingState.partySize;

        const unusedB =
            Number(b.capacity) - bookingState.partySize;

        if (unusedA !== unusedB) {

            return unusedA - unusedB;

        }

        const numberDifference =
            String(a.table_number).localeCompare(

                String(b.table_number),

                'vi',

                { numeric: true }

            );

        return numberDifference ||
            Number(a.id) - Number(b.id);

    });

}


function renderCurrentAreas() {

    const areas = [...currentAreas].sort((a, b) => {

        const tablesA =
            areaAvailability.get(a.id) || [];

        const tablesB =
            areaAvailability.get(b.id) || [];

        const availabilityDifference =
            Number(tablesB.length > 0) -
            Number(tablesA.length > 0);

        if (availabilityDifference !== 0) {

            return availabilityDifference;

        }

        const priorityDifference =
            areaRank(a.area_type) -
            areaRank(b.area_type);

        if (priorityDifference !== 0) {

            return priorityDifference;

        }

        const bestA = rankTables(tablesA)[0];
        const bestB = rankTables(tablesB)[0];

        if (bestA && bestB) {

            const capacityDifference =
                Number(bestA.capacity) -
                Number(bestB.capacity);

            if (capacityDifference !== 0) {

                return capacityDifference;

            }

            const tableDifference =
                String(bestA.table_number).localeCompare(

                    String(bestB.table_number),

                    'vi',

                    { numeric: true }

                );

            if (tableDifference !== 0) {

                return tableDifference;

            }

        }

        return Number(a.id) - Number(b.id);

    });

    renderAreas(areas);

}


/* ==========================================================
   13. CHECK AVAILABILITY
   ========================================================== */

async function checkAvailability(preserveArea = false) {

    if (
        !bookingState.branchId ||
        bookingState.currentStep !== 2
    ) {
        return;
    }

    const previousAreaId =
        preserveArea ? bookingState.areaId : null;

    invalidateAvailability();

    let criteria;

    try {

        criteria = readBookingCriteria();

    } catch (error) {

        showBookingMessage(error.message, true);

        return;

    }

    const branchId = bookingState.branchId;

    const controller = new AbortController();

    activeAvailabilityRequest = controller;

    const isCurrentRequest = () =>

        activeAvailabilityRequest === controller &&

        bookingState.branchId === branchId &&

        bookingState.currentStep === 2;

    checkButton.disabled = true;

    showBookingMessage(
        'Đang kiểm tra bàn phù hợp...'
    );

    try {

        const [areas, tables] = await Promise.all([

            TableFlowAPI.get(

                'customer/areas.php',

                { branch_id: branchId },

                { signal: controller.signal }

            ),

            TableFlowAPI.get(

                'customer/availability.php',

                {
                    branch_id: branchId,
                    start_at: criteria.start,
                    party_size: criteria.party
                },

                { signal: controller.signal }

            )

        ]);

        if (!isCurrentRequest()) {
            return;
        }

        if (
            !Array.isArray(areas) ||
            !Array.isArray(tables)
        ) {

            throw new Error(
                'Phản hồi dữ liệu không hợp lệ.'
            );

        }

        bookingState.bookingDate = criteria.date;
        bookingState.bookingTime = criteria.time;
        bookingState.startAt = criteria.start;
        bookingState.partySize = criteria.party;
        bookingState.occasion = occasionInput.value;

        currentAreas = areas;

        areaAvailability = new Map(
            areas.map(area => [area.id, []])
        );

        for (const table of tables) {

            const validArea =
                areaAvailability.has(table.area_id);

            const validStatus =
                table.display_status === 'available';

            const validCapacity =
                Number(table.capacity) >= criteria.party;

            const validQuietArea =
                !(
                    table.area_type === 'quiet' &&
                    criteria.party > 4
                );

            if (
                validArea &&
                validStatus &&
                validCapacity &&
                validQuietArea
            ) {

                areaAvailability
                    .get(table.area_id)
                    .push(table);

            }

        }

        if (
            previousAreaId &&
            areaAvailability.get(previousAreaId)?.length
        ) {

            bookingState.areaId = previousAreaId;

        }

        renderCurrentAreas();

        const total =
            [...areaAvailability.values()].reduce(

                (count, tables) => count + tables.length,

                0

            );

        showBookingMessage(
            `${total} bàn phù hợp trong chi nhánh.`
        );

        if (total > 0) {

            showAreaMessage(
                'Chọn khu vực có bàn phù hợp với nhu cầu của bạn.'
            );

        } else {

            showAreaMessage(
                'Không còn bàn phù hợp. ' +
                'Hãy đổi ngày, giờ, số khách hoặc chi nhánh.'
            );

        }

    } catch (error) {

        if (
            controller.signal.aborted ||
            !isCurrentRequest()
        ) {
            return;
        }

        showBookingMessage(
            bookingError(error),
            true
        );

        showAreaMessage(
            'Không thể kiểm tra khả dụng.',
            true
        );

        areaRetryButton.hidden = false;

    } finally {

        if (activeAvailabilityRequest === controller) {

            activeAvailabilityRequest = null;
            checkButton.disabled = false;

        }

    }

}


/* ==========================================================
   14. EXPLORE SPACE
   ========================================================== */

const areaTypes = {

    outdoor: {
        title: 'Outdoor',
        label: 'Không gian ngoài trời',
        className: 'area-outdoor'
    },

    indoor: {
        title: 'Indoor',
        label: 'Không gian trong nhà',
        className: 'area-indoor'
    },

    vip: {
        title: 'VIP',
        label: 'Không gian riêng tư',
        className: 'area-vip'
    },

    quiet: {
        title: 'Quiet',
        label: 'Không gian yên tĩnh',
        className: 'area-quiet'
    }

};


function renderAreas(areas) {

    areaList.replaceChildren();

    areas.forEach(area => {

        const config = areaTypes[area.area_type] || {

            title: 'Restaurant',
            label: 'Không gian nhà hàng',
            className: 'area-default'

        };

        const suitableTables =
            areaAvailability.get(area.id) || [];

        const card = document.createElement('article');

        card.className = 'area-card';

        const visual = document.createElement('div');

        visual.className =
            `area-visual ${config.className}`;

        visual.appendChild(
            createTextElement('span', config.title)
        );

        const content = document.createElement('div');

        content.className = 'area-content';

        const name = createTextElement(
            'h3',
            area.name
        );

        const description = createTextElement(

            'p',

            area.description || config.label,

            'area-description'

        );

        const statistics = document.createElement('div');

        statistics.className = 'area-statistics';

        const count = createTextElement(

            'span',

            `${suitableTables.length}/${area.table_count} bàn phù hợp`

        );

        const capacity = createTextElement(

            'span',

            `Tối đa ${area.max_capacity} khách/bàn`

        );

        statistics.append(count, capacity);

        content.append(
            name,
            description,
            statistics
        );

        if (Number(area.vip_rate) > 0) {

            content.appendChild(

                createTextElement(

                    'p',

                    `Phụ phí VIP: ${area.vip_rate}%`,

                    'vip-notice'

                )

            );

        }

        const button = createTextElement(

            'button',

            suitableTables.length
                ? 'Chọn khu vực'
                : 'Không có bàn phù hợp',

            'tf-btn area-button'

        );

        button.type = 'button';

        button.disabled =
            !bookingState.startAt ||
            suitableTables.length === 0;

        button.setAttribute(
            'aria-pressed',
            'false'
        );

        button.addEventListener(

            'click',

            () => selectArea(area, card, button)

        );

        content.appendChild(button);

        card.append(visual, content);

        areaList.appendChild(card);

        if (
            bookingState.areaId === area.id &&
            !button.disabled
        ) {

            selectArea(area, card, button);

        }

    });

}


function selectArea(area, card, button) {

    const suitableTables =
        areaAvailability.get(area.id) || [];

    if (
        !bookingState.startAt ||
        suitableTables.length === 0
    ) {
        return;
    }

    if (bookingState.areaId !== area.id) {

        resetSelectedTable();

    }

    bookingState.areaId = area.id;
    bookingState.area = area;

    document.querySelectorAll('.area-card')
        .forEach(item => {

            item.classList.remove('selected');

        });

    document.querySelectorAll('.area-button')
        .forEach(item => {

            item.textContent = item.disabled
                ? 'Không có bàn phù hợp'
                : 'Chọn khu vực';

            item.setAttribute(
                'aria-pressed',
                'false'
            );

        });

    card.classList.add('selected');

    button.textContent = 'Đã chọn';

    button.setAttribute(
        'aria-pressed',
        'true'
    );

    selectedAreaName.textContent =
        area.name;

    selectedAreaDescription.textContent =
        area.description || '';

    selectedAreaCapacity.textContent =

        `${suitableTables.length}/${area.table_count} bàn phù hợp — ` +
        `Tối đa ${area.max_capacity} khách/bàn`;

    if (Number(area.vip_rate) > 0) {

        selectedAreaVip.textContent =
            `Khu vực VIP áp dụng phụ phí ${area.vip_rate}%.`;

        selectedAreaVip.hidden = false;

    } else {

        selectedAreaVip.textContent = '';
        selectedAreaVip.hidden = true;

    }

    selectedAreaSection.hidden = false;

    nextToTable.disabled = false;

}


/* ==========================================================
   15. TABLE STATUS CONFIGURATION
   ========================================================== */

const tableStatusConfig = {

    available: {
        label: 'Bàn trống',
        className: 'available'
    },

    reserved: {
        label: 'Đã đặt',
        className: 'reserved'
    },

    occupied: {
        label: 'Đang sử dụng',
        className: 'occupied'
    },

    cleaning: {
        label: 'Đang dọn dẹp',
        className: 'cleaning'
    },

    out_of_service: {
        label: 'Ngừng phục vụ',
        className: 'out-of-service'
    }

};


function getTableStatus(status) {

    if (Object.hasOwn(tableStatusConfig, status)) {

        return tableStatusConfig[status];

    }

    return {
        label: 'Không xác định',
        className: 'out-of-service'
    };

}


/* ==========================================================
   16. SMART TABLE - LOAD TABLES
   ========================================================== */

async function loadTables() {

    if (
        !bookingState.branchId ||
        !bookingState.areaId ||
        !bookingState.startAt ||
        bookingState.currentStep !== 3
    ) {
        return;
    }

    resetSelectedTable();

    const branchId = bookingState.branchId;
    const areaId = bookingState.areaId;
    const startAt = bookingState.startAt;
    const partySize = bookingState.partySize;

    const controller = new AbortController();

    activeTableRequest = controller;

    showTableMessage(
        'Đang tải sơ đồ và kiểm tra bàn phù hợp...'
    );

    const isCurrentRequest = () =>

        activeTableRequest === controller &&

        bookingState.branchId === branchId &&

        bookingState.areaId === areaId &&

        bookingState.startAt === startAt &&

        bookingState.partySize === partySize &&

        bookingState.currentStep === 3;

    try {

        const [tables, availableTables] =
            await Promise.all([

                TableFlowAPI.get(

                    'customer/tables.php',

                    {
                        branch_id: branchId,
                        area_id: areaId,
                        start_at: startAt
                    },

                    { signal: controller.signal }

                ),

                TableFlowAPI.get(

                    'customer/availability.php',

                    {
                        branch_id: branchId,
                        area_id: areaId,
                        start_at: startAt,
                        party_size: partySize
                    },

                    { signal: controller.signal }

                )

            ]);

        if (!isCurrentRequest()) {
            return;
        }

        if (
            !Array.isArray(tables) ||
            !Array.isArray(availableTables)
        ) {

            throw new Error(
                'Dữ liệu bàn không hợp lệ.'
            );

        }

        currentTables = tables;

        if (tables.length === 0) {

            showTableMessage(
                'Khu vực này chưa có bàn.'
            );

            return;

        }

        const apiAvailableIds = new Set(

            availableTables.map(table => table.id)

        );

        const suitableTables = tables.filter(

            table =>

                apiAvailableIds.has(table.id) &&

                table.display_status === 'available' &&

                Number(table.capacity) >= partySize &&

                !(
                    table.area_type === 'quiet' &&
                    partySize > 4
                )

        );

        availableIds = new Set(

            suitableTables.map(table => table.id)

        );

        updateRecommendation(suitableTables);

        renderTableMap(tables);

        updateTableStatistics(tables);

        if (suitableTables.length > 0) {

            showTableMessage(
                `Tìm thấy ${suitableTables.length}/${tables.length} bàn phù hợp.`
            );

        } else {

            showTableMessage(
                'Khu vực không còn bàn phù hợp. ' +
                'Hãy quay lại để chọn khu vực khác.'
            );

        }

    } catch (error) {

        if (
            controller.signal.aborted ||
            !isCurrentRequest()
        ) {
            return;
        }

        currentTables = [];

        availableIds = new Set();

        recommendedTable = null;

        tableMap.replaceChildren();

        tableMap.hidden = true;
        tableStatistics.hidden = true;
        tableDetail.hidden = true;

        recommendation.hidden = true;
        selectedTableSummary.hidden = true;

        nextToConfirm.disabled = true;

        showTableMessage(
            bookingError(error),
            true
        );

        tableRetryButton.hidden = false;

    } finally {

        if (activeTableRequest === controller) {

            activeTableRequest = null;

        }

    }

}


function updateRecommendation(tables) {

    const rankedTables = rankTables(tables);

    recommendedTable = rankedTables[0] || null;

    if (!recommendedTable) {

        recommendation.hidden = true;

        byId('recommendation-text').textContent = '';

        return;

    }

    const unusedSeats =

        Number(recommendedTable.capacity) -

        bookingState.partySize;

    const reason = unusedSeats === 0

        ? 'Vừa đủ số lượng khách'

        : `Dư ${unusedSeats} ghế`;

    byId('recommendation-text').textContent =

        `${recommendedTable.table_number} — ` +

        `${recommendedTable.capacity} ghế. ` +

        `${reason}.`;

    recommendation.hidden = false;

}


/* ==========================================================
   17. TABLE MAP - RENDER TABLES
   ========================================================== */

function renderTableMap(tables) {

    tableMap.replaceChildren();

    const clamp = value =>
        Math.min(86, Math.max(14, value));

    const positions = tables.map(table => ({

        x: clamp(Number(table.position_x)),

        y: clamp(Number(table.position_y))

    }));

    const validLayout = tables.every(table =>

        table.position_x !== null &&

        table.position_x !== undefined &&

        table.position_y !== null &&

        table.position_y !== undefined &&

        table.position_x !== '' &&

        table.position_y !== '' &&

        Number.isFinite(Number(table.position_x)) &&

        Number.isFinite(Number(table.position_y)) &&

        Number(table.position_x) >= 0 &&

        Number(table.position_x) <= 100 &&

        Number(table.position_y) >= 0 &&

        Number(table.position_y) <= 100

    );

    const sufficientSpacing = positions.every(

        (position, index) =>

            positions.slice(index + 1).every(other =>

                Math.abs(position.x - other.x) >= 28 ||

                Math.abs(position.y - other.y) >= 28

            )

    );

    const useCoordinates =
        validLayout && sufficientSpacing;

    tableMap.classList.toggle(
        'fallback-grid',
        !useCoordinates
    );

    tables.forEach((table, index) => {

        const status =
            getTableStatus(table.display_status);

        const selectable =
            availableIds.has(table.id);

        const node = document.createElement('button');

        node.type = 'button';

        node.className =
            `table-node ${status.className}`;

        node.dataset.tableId = table.id;

        if (
            !selectable &&
            table.display_status === 'available'
        ) {

            node.classList.add('not-eligible');

        }

        if (recommendedTable?.id === table.id) {

            node.classList.add('recommended-table');

        }

        if (Number(table.capacity) === 2) {

            node.classList.add('round-table');

        }

        if (useCoordinates) {

            node.style.left =
                `${positions[index].x}%`;

            node.style.top =
                `${positions[index].y}%`;

        }

        node.setAttribute(

            'aria-label',

            `${table.table_number}, ` +
            `${table.capacity} khách, ` +
            status.label +
            (
                selectable
                    ? ', có thể chọn'
                    : ', không thể chọn'
            )

        );

        node.setAttribute(
            'aria-pressed',
            'false'
        );

        const number = createTextElement(

            'strong',

            table.table_number,

            'table-number'

        );

        const capacity = createTextElement(

            'span',

            `${table.capacity} khách`,

            'table-capacity'

        );

        const statusText = document.createElement('span');

        statusText.className = 'table-status';

        if (selectable) {

            statusText.textContent = 'Phù hợp';

        } else if (
            table.display_status === 'available'
        ) {

            statusText.textContent =

                Number(table.capacity) < bookingState.partySize

                    ? 'Không đủ chỗ'

                    : 'Không phù hợp';

        } else {

            statusText.textContent = status.label;

        }

        node.append(
            number,
            capacity,
            statusText
        );

        node.addEventListener('click', () => {

            showTableDetail(table, node);

            selectTable(table);

        });

        tableMap.appendChild(node);

    });

    tableMap.hidden = false;

}


/* ==========================================================
   18. TABLE STATISTICS
   ========================================================== */

function updateTableStatistics(tables) {

    const total = tables.length;

    const available = tables.filter(

        table => availableIds.has(table.id)

    ).length;

    totalTableCount.textContent = total;

    availableTableCount.textContent = available;

    unavailableTableCount.textContent = total - available;

    tableStatistics.hidden = false;

}


/* ==========================================================
   19. TABLE DETAILS AND SELECTION
   ========================================================== */

function showTableDetail(table, node) {

    const status =
        getTableStatus(table.display_status);

    tableMap.querySelectorAll('.table-node')
        .forEach(item => {

            item.classList.remove('highlighted');

        });

    node.classList.add('highlighted');

    detailTableNumber.textContent =
        `Mã bàn: ${table.table_number}`;

    detailTableCapacity.textContent =
        `Sức chứa: ${table.capacity} khách`;

    detailTableStatus.textContent =
        `Trạng thái: ${status.label}`;

    if (!availableIds.has(table.id)) {

        if (Number(table.capacity) < bookingState.partySize) {

            detailTableStatus.textContent +=
                ' — Không đủ chỗ cho số khách đã chọn.';

        } else {

            detailTableStatus.textContent +=
                ' — Không thể chọn cho yêu cầu này.';

        }

    }

    const vipRate = Number(table.vip_rate);

    if (vipRate > 0) {

        detailTableVip.textContent =
            `Phụ phí VIP: ${vipRate}%`;

        detailTableVip.hidden = false;

    } else {

        detailTableVip.textContent = '';
        detailTableVip.hidden = true;

    }

    tableDetail.hidden = false;

}


function selectTable(table) {

    if (
        bookingState.currentStep !== 3 ||
        !availableIds.has(table.id)
    ) {
        return;
    }

    bookingState.tableId = table.id;
    bookingState.table = table;

    bookingState.needsTableRefresh = false;

    tableMap.querySelectorAll('.table-node')
        .forEach(node => {

            const selected =

                Number(node.dataset.tableId) ===

                Number(table.id);

            node.classList.toggle(
                'chosen-table',
                selected
            );

            node.setAttribute(
                'aria-pressed',
                String(selected)
            );

        });

    selectedTableSummary.textContent =

        `Bàn đã chọn: ${table.table_number} — ` +

        `${bookingState.partySize} khách / ` +

        `${table.capacity} ghế`;

    selectedTableSummary.hidden = false;

    nextToConfirm.disabled = false;

}


/* ==========================================================
   20. BOOKING CONFIRMATION - RB11
   ========================================================== */

function bookingContext() {

    const endTime = formatMinutes(

        minutes(bookingState.bookingTime) +

        DURATION_MINUTES

    );

    return (

        `${formatLocalDate(bookingState.bookingDate)} · ` +

        `${bookingState.bookingTime}–${endTime} · ` +

        `${bookingState.partySize} khách ` +

        '(giờ Việt Nam)'

    );

}


function appendSummaryRow(container, label, value) {

    const row = document.createElement('div');

    row.className = 'summary-row';

    const labelElement = createTextElement(
        'span',
        label,
        'summary-label'
    );

    const valueElement = createTextElement(
        'strong',
        String(value),
        'summary-value'
    );

    row.append(
        labelElement,
        valueElement
    );

    container.appendChild(row);

}


function renderConfirmation() {

    const summary = byId('confirmation-summary');

    summary.replaceChildren();

    summary.appendChild(

        createTextElement(
            'h3',
            'Thông tin đặt bàn'
        )

    );

    const endTime = formatMinutes(

        minutes(bookingState.bookingTime) +

        DURATION_MINUTES

    );

    const items = [

        [
            'Chi nhánh',
            bookingState.branch.name
        ],

        [
            'Địa phương',
            bookingState.branch.city
        ],

        [
            'Không gian',
            bookingState.area.name
        ],

        [
            'Mã bàn',
            bookingState.table.table_number
        ],

        [
            'Ngày đặt',
            formatLocalDate(bookingState.bookingDate)
        ],

        [
            'Khung giờ',
            `${bookingState.bookingTime}–${endTime}`
        ],

        [
            'Số khách',
            `${bookingState.partySize} khách`
        ],

        [
            'Sức chứa',
            `${bookingState.table.capacity} ghế`
        ],

        [
            'Dịp sử dụng',
            OCCASION_LABELS[bookingState.occasion] ||
            'Thông thường'
        ],

        [
            'Phụ phí VIP',
            `${bookingState.table.vip_rate}%`
        ]

    ];

    items.forEach(([label, value]) => {

        appendSummaryRow(
            summary,
            label,
            value
        );

    });

    reservationConfirmation.hidden = false;

    reservationSuccess.hidden = true;

    customerNameInput.value =
        bookingState.customerName;

    customerPhoneInput.value =
        bookingState.phone;

    customerNoteInput.value =
        bookingState.note;

    bookingState.needsTableRefresh = false;

    clearReservationErrors();

    showReservationMessage('');

    updateNoteCounter();

    updateSubmissionControls();

}


/* ==========================================================
   21. CUSTOMER INFORMATION VALIDATION
   ========================================================== */

const RESERVATION_FIELD_MAP = {

    customer_name: {
        input: customerNameInput,
        error: byId('customer-name-error')
    },

    phone: {
        input: customerPhoneInput,
        error: byId('customer-phone-error')
    },

    note: {
        input: customerNoteInput,
        error: byId('customer-note-error')
    }

};


function showReservationMessage(message, type = 'info') {

    reservationMessage.textContent = message;

    reservationMessage.hidden = !message;

    reservationMessage.classList.remove(
        'is-error',
        'is-warning',
        'is-info'
    );

    if (message) {

        reservationMessage.classList.add(
            `is-${type}`
        );

    }

}


function setReservationFieldError(field, message) {

    const config = RESERVATION_FIELD_MAP[field];

    if (!config) {
        return;
    }

    config.error.textContent = message;

    config.error.hidden = !message;

    if (message) {

        config.input.setAttribute(
            'aria-invalid',
            'true'
        );

    } else {

        config.input.removeAttribute(
            'aria-invalid'
        );

    }

}


function clearReservationErrors() {

    Object.keys(RESERVATION_FIELD_MAP)
        .forEach(field => {

            setReservationFieldError(field, '');

        });

}


function updateNoteCounter() {

    const length = customerNoteInput.value.length;

    customerNoteCount.textContent =
        `${length}/500`;

}


function normalizePhone(phone) {

    return String(phone)

        .trim()

        .replace(/[\s().-]+/gu, '');

}


function validateCustomerInformation() {

    clearReservationErrors();

    const customerName =
        customerNameInput.value.trim();

    const phone =
        normalizePhone(customerPhoneInput.value);

    const note =
        customerNoteInput.value.trim();

    const errors = {};

    if (!customerName) {

        errors.customer_name =
            'Vui lòng nhập họ và tên.';

    } else if (Array.from(customerName).length > 120) {

        errors.customer_name =
            'Họ và tên không được vượt quá 120 ký tự.';

    }

    // Match the backend phone validation rule.

    if (!/^\+?[0-9]{8,15}$/.test(phone)) {

        errors.phone =
            'Số điện thoại phải có từ 8 đến 15 chữ số.';

    }

    if (Array.from(note).length > 500) {

        errors.note =
            'Ghi chú không được vượt quá 500 ký tự.';

    }

    Object.entries(errors).forEach(([field, message]) => {

        setReservationFieldError(field, message);

    });

    if (Object.keys(errors).length > 0) {

        showReservationMessage(

            'Vui lòng kiểm tra lại thông tin liên hệ.',

            'error'

        );

        const firstField = Object.keys(errors)[0];

        RESERVATION_FIELD_MAP[firstField].input.focus();

        return null;

    }

    bookingState.customerName = customerName;
    bookingState.phone = phone;
    bookingState.note = note;

    return {
        customerName,
        phone,
        note
    };

}


/* ==========================================================
   22. RESERVATION SUBMISSION STATE
   ========================================================== */

function updateSubmissionControls() {

    const blocked =

        bookingState.isSubmitting ||

        bookingState.submissionUnknown ||

        bookingState.needsTableRefresh ||

        Boolean(bookingState.reservation);

    reservationFields.disabled =

        bookingState.isSubmitting ||

        bookingState.submissionUnknown ||

        Boolean(bookingState.reservation);

    submitReservationButton.disabled = blocked;

    backToTable.disabled =

        bookingState.isSubmitting ||

        bookingState.submissionUnknown ||

        Boolean(bookingState.reservation);

    reservationSpinner.hidden =
        !bookingState.isSubmitting;

    reservationForm.setAttribute(

        'aria-busy',

        String(bookingState.isSubmitting)

    );

    if (bookingState.isSubmitting) {

        reservationSubmitText.textContent =
            'Đang gửi yêu cầu...';

    } else if (bookingState.submissionUnknown) {

        reservationSubmitText.textContent =
            'Chưa xác định kết quả';

    } else if (bookingState.needsTableRefresh) {

        reservationSubmitText.textContent =
            'Vui lòng chọn lại bàn';

    } else {

        reservationSubmitText.textContent =
            'Xác nhận đặt bàn';

    }

}


function setSubmitting(isSubmitting) {

    bookingState.isSubmitting = isSubmitting;

    updateSubmissionControls();

}


/* ==========================================================
   23. AJAX RESERVATION SUBMISSION - RB12
   ========================================================== */

async function submitReservation(event) {

    event.preventDefault();

    // Prevent duplicate requests.

    if (

        bookingState.isSubmitting ||

        bookingState.submissionUnknown ||

        bookingState.needsTableRefresh ||

        bookingState.reservation ||

        bookingState.currentStep !== 4

    ) {
        return;
    }

    clearReservationErrors();

    showReservationMessage('');

    // Verify the current booking state.

    if (
        !bookingState.branchId ||
        !bookingState.areaId ||
        !bookingState.tableId ||
        !bookingState.startAt ||
        !availableIds.has(bookingState.tableId)
    ) {

        bookingState.needsTableRefresh = true;

        showReservationMessage(

            'Thông tin bàn không còn hợp lệ. ' +
            'Vui lòng quay lại chọn bàn.',

            'error'

        );

        updateSubmissionControls();

        return;

    }

    // Reject expired booking criteria.

    if (
        !Number.isFinite(Date.parse(bookingState.startAt)) ||
        Date.parse(bookingState.startAt) <= Date.now()
    ) {

        bookingState.needsTableRefresh = true;

        showReservationMessage(

            'Khung giờ đã qua. ' +
            'Vui lòng quay lại chọn ngày giờ mới.',

            'error'

        );

        updateSubmissionControls();

        return;

    }

    const customer = validateCustomerInformation();

    if (!customer) {
        return;
    }

    // Build the exact API contract payload.
    // Internal state fields are not sent to the backend.

    const payload = {

        branch_id: Number(bookingState.branchId),

        table_id: Number(bookingState.tableId),

        customer_name: customer.customerName,

        phone: customer.phone,

        party_size: Number(bookingState.partySize),

        start_at: bookingState.startAt,

        note: customer.note || null

    };

    setSubmitting(true);

    showReservationMessage(
        'Đang kiểm tra và gửi yêu cầu đặt bàn...'
    );

    try {

        // The shared API client returns response.data.

        const reservation = await TableFlowAPI.post(

            'customer/reservations.php',

            payload,

            {
                timeout: 15000
            }

        );

        // Validate the successful response.
        // A malformed success response may still mean
        // that the reservation was committed.

        if (

            !reservation ||

            typeof reservation.reservation_code !== 'string' ||

            !reservation.reservation_code.trim() ||

            reservation.status !== 'pending' ||

            Number(reservation.branch_id) !== payload.branch_id ||

            Number(reservation.table_id) !== payload.table_id ||

            Number(reservation.party_size) !== payload.party_size ||

            !Number.isFinite(Date.parse(reservation.start_at)) ||

            !Number.isFinite(Date.parse(reservation.end_at)) ||

            Date.parse(reservation.start_at) !==
                Date.parse(payload.start_at) ||

            Date.parse(reservation.end_at) <=
                Date.parse(reservation.start_at)

        ) {

            const error = new Error(

                'Phản hồi đặt bàn không hợp lệ.'

            );

            error.code = 'INVALID_RESPONSE';

            throw error;

        }

        bookingState.reservation = reservation;

        renderReservationSuccess(reservation);

    } catch (error) {

        handleReservationError(error);

    } finally {

        setSubmitting(false);

    }

}


/* ==========================================================
   24. RESERVATION ERROR HANDLING
   ========================================================== */

function handleReservationError(error) {

    const status = Number(error?.status || 0);

    const code = error?.code || '';

    // A reservation may already have been committed
    // if the response was lost or malformed.

    const uncertainResult =

        status === 0 ||

        status >= 500 ||

        (status >= 200 && status < 300) ||

        [
            'NETWORK_ERROR',
            'TIMEOUT',
            'ABORTED',
            'INVALID_RESPONSE',
            'INVALID_JSON_RESPONSE'
        ].includes(code);

    if (uncertainResult) {

        bookingState.submissionUnknown = true;

        showReservationMessage(

            'Chưa thể xác định yêu cầu đặt bàn đã được lưu hay chưa. ' +

            'Không gửi lại yêu cầu ngay. ' +

            'Vui lòng liên hệ nhà hàng để kiểm tra bằng số điện thoại đã nhập.',

            'warning'

        );

        reservationMessage.focus();

        return;

    }

    // The table or branch is no longer available.

    if (
        status === 409 ||
        status === 404
    ) {

        bookingState.needsTableRefresh = true;

        if (code === 'TABLE_ALREADY_BOOKED') {

            showReservationMessage(

                'Bàn này vừa được đặt trong khung giờ đã chọn. ' +

                'Vui lòng quay lại để tải sơ đồ mới và chọn bàn khác.',

                'error'

            );

        } else if (code === 'BRANCH_UNAVAILABLE') {

            showReservationMessage(

                'Chi nhánh hiện không hoạt động. ' +

                'Vui lòng quay lại và chọn chi nhánh khác.',

                'error'

            );

        } else {

            showReservationMessage(

                'Bàn hoặc chi nhánh không còn khả dụng. ' +

                'Vui lòng quay lại để kiểm tra lại.',

                'error'

            );

        }

        reservationMessage.focus();

        return;

    }

    // Server-side validation errors.

    if (status === 422) {

        const details = error?.details;

        let firstInvalidField = null;

        if (details && typeof details === 'object') {

            Object.entries(details)
                .forEach(([field, message]) => {

                    if (typeof message !== 'string') {
                        return;
                    }

                    if (RESERVATION_FIELD_MAP[field]) {

                        setReservationFieldError(
                            field,
                            message
                        );

                        if (!firstInvalidField) {

                            firstInvalidField = field;

                        }

                    }

                });

            if (

                'branch_id' in details ||

                'table_id' in details ||

                'party_size' in details ||

                'start_at' in details ||

                'area_id' in details

            ) {

                bookingState.needsTableRefresh = true;

            }

        }

        showReservationMessage(

            bookingError(error),

            'error'

        );

        if (firstInvalidField) {

            // Focus after the submission controls are restored.

            requestAnimationFrame(() => {

                RESERVATION_FIELD_MAP[firstInvalidField]
                    .input.focus();

            });

        } else {

            reservationMessage.focus();

        }

        return;

    }

    // Other rejected HTTP requests.

    showReservationMessage(

        error?.message ||

        'Không thể gửi yêu cầu đặt bàn.',

        'error'

    );

    reservationMessage.focus();

}


/* ==========================================================
   25. RESERVATION SUCCESS - RB13
   ========================================================== */

function renderReservationSuccess(reservation) {

    reservationConfirmation.hidden = true;

    reservationSuccess.hidden = false;

    reservationCodeElement.textContent =
        reservation.reservation_code;

    reservationStatus.textContent =
        'Chờ xác nhận';

    reservationStatus.className =
        'reservation-status pending';

    copyMessage.textContent = '';

    successBookingDetails.replaceChildren();

    successBookingDetails.appendChild(

        createTextElement(
            'h3',
            'Chi tiết đặt bàn'
        )

    );

    // Use the server response instead of stale client data.

    const items = [

        [
            'Khách hàng',
            reservation.customer_name
        ],

        [
            'Chi nhánh',
            reservation.branch_name
        ],

        [
            'Địa phương',
            reservation.city
        ],

        [
            'Không gian',
            reservation.area_name
        ],

        [
            'Mã bàn',
            reservation.table_number
        ],

        [
            'Số khách',
            `${reservation.party_size} khách`
        ],

        [
            'Giờ đến',
            formatVietnamDateTime(reservation.start_at)
        ],

        [
            'Giờ kết thúc',
            formatVietnamDateTime(reservation.end_at)
        ],

        [
            'Trạng thái',
            'Chờ nhà hàng xác nhận'
        ],

        [
            'Ghi chú',
            reservation.note || 'Không có'
        ]

    ];

    items.forEach(([label, value]) => {

        appendSummaryRow(

            successBookingDetails,

            label,

            value

        );

    });

    // Mark all four booking steps as completed.

    document.querySelectorAll('.step')
        .forEach(step => {

            step.classList.remove('active');

            step.classList.add('completed');

            step.removeAttribute('aria-current');

            step.querySelector('span').textContent = '✓';

        });

    // Clear personal information from the editable form.

    reservationForm.reset();

    bookingState.customerName = '';
    bookingState.phone = '';
    bookingState.note = '';

    updateNoteCounter();

    window.scrollTo({
        top: 0,
        behavior: 'auto'
    });

    reservationSuccess.focus();

}


/* ==========================================================
   26. COPY RESERVATION CODE
   ========================================================== */

async function copyBookingCode() {

    const code =
        bookingState.reservation?.reservation_code;

    if (!code) {
        return;
    }

    try {

        if (!navigator.clipboard?.writeText) {

            throw new Error(
                'Clipboard is unavailable.'
            );

        }

        await navigator.clipboard.writeText(code);

        copyMessage.textContent =
            'Đã sao chép mã đặt bàn.';

    } catch {

        // Allow manual copying when clipboard is unavailable.

        copyMessage.textContent =
            'Vui lòng bôi đen và sao chép mã đặt bàn thủ công.';

        const selection = window.getSelection();

        if (selection) {

            const range = document.createRange();

            range.selectNodeContents(
                reservationCodeElement
            );

            selection.removeAllRanges();

            selection.addRange(range);

        }

    }

}


/* ==========================================================
   27. START A NEW RESERVATION
   ========================================================== */

async function startNewReservation() {

    if (
        bookingState.isSubmitting ||
        bookingState.submissionUnknown ||
        !bookingState.reservation
    ) {
        return;
    }

    if (activeBranchRequest) {

        activeBranchRequest.abort();

        activeBranchRequest = null;

    }

    resetReservationState();

    resetSelectedBranch();

    bookingState.city = '';
    bookingState.occasion = 'normal';

    bookingForm.reset();

    branchList.replaceChildren();

    dateInput.value = '';
    timeInput.value = '';
    partyInput.value = '';

    occasionInput.value = 'normal';

    citySelect.value = '';

    byId('confirmation-summary').replaceChildren();

    await initialize();

}


/* ==========================================================
   28. EVENT LISTENERS - BRANCH AND AREA
   ========================================================== */

citySelect.addEventListener('change', event => {

    loadBranches(event.target.value);

});


retryButton.addEventListener('click', () => {

    retryBranchAction();

});


nextToArea.addEventListener('click', () => {

    if (!bookingState.branchId) {
        return;
    }

    showStep(2);

    loadAreas();

    if (bookingState.startAt) {

        checkAvailability(true);

    }

});


backToBranch.addEventListener('click', () => {

    if (activeAvailabilityRequest) {

        invalidateAvailability();

    }

    showStep(1);

});


bookingForm.addEventListener('submit', event => {

    event.preventDefault();

    checkAvailability();

});


for (const input of [
    dateInput,
    timeInput,
    partyInput
]) {

    input.addEventListener('change', () => {

        invalidateAvailability();

        if (input === dateInput) {

            updateTimeOptions();

        }

    });

}


occasionInput.addEventListener('change', () => {

    bookingState.occasion =
        occasionInput.value;

    if (bookingState.startAt) {

        renderCurrentAreas();

    }

});


areaRetryButton.addEventListener('click', () => {

    checkAvailability();

});


/* ==========================================================
   29. EVENT LISTENERS - SMART TABLE
   ========================================================== */

nextToTable.addEventListener('click', () => {

    if (
        !bookingState.branchId ||
        !bookingState.areaId ||
        !bookingState.startAt
    ) {
        return;
    }

    if (Date.parse(bookingState.startAt) <= Date.now()) {

        invalidateAvailability();

        showBookingMessage(

            'Khung giờ đã qua. Vui lòng chọn giờ mới.',

            true

        );

        updateTimeOptions();

        return;

    }

    tableBranchName.textContent =
        bookingState.branch.name;

    tableAreaName.textContent =
        bookingState.area.name;

    byId('table-booking-context').textContent =
        bookingContext();

    showStep(3);

    loadTables();

});


backToArea.addEventListener('click', () => {

    resetSelectedTable();

    showStep(2);

    checkAvailability(true);

});


tableRetryButton.addEventListener('click', () => {

    loadTables();

});


byId('choose-recommended')
    .addEventListener('click', () => {

        if (!recommendedTable) {
            return;
        }

        const node =

            [...tableMap.querySelectorAll('.table-node')]

                .find(item =>

                    Number(item.dataset.tableId) ===

                    Number(recommendedTable.id)

                );

        if (node) {

            showTableDetail(
                recommendedTable,
                node
            );

            selectTable(recommendedTable);

        }

    });


nextToConfirm.addEventListener('click', () => {

    if (
        !bookingState.table ||
        !availableIds.has(bookingState.tableId)
    ) {
        return;
    }

    if (
        Date.parse(bookingState.startAt) <= Date.now()
    ) {

        showTableMessage(

            'Khung giờ đã qua. Quay lại để chọn giờ mới.',

            true

        );

        nextToConfirm.disabled = true;

        return;

    }

    renderConfirmation();

    showStep(4);

});


/* ==========================================================
   30. EVENT LISTENERS - RESERVATION
   ========================================================== */

backToTable.addEventListener('click', () => {

    if (
        bookingState.isSubmitting ||
        bookingState.submissionUnknown ||
        bookingState.reservation
    ) {
        return;
    }

    // Preserve contact information when changing tables.

    bookingState.customerName =
        customerNameInput.value;

    bookingState.phone =
        customerPhoneInput.value;

    bookingState.note =
        customerNoteInput.value;

    bookingState.needsTableRefresh = false;

    clearReservationErrors();

    showReservationMessage('');

    // Refresh table availability instead of using old data.

    showStep(3);

    loadTables();

});


reservationForm.addEventListener(

    'submit',

    submitReservation

);


customerNameInput.addEventListener('input', () => {

    bookingState.customerName =
        customerNameInput.value;

    setReservationFieldError(
        'customer_name',
        ''
    );

});


customerPhoneInput.addEventListener('input', () => {

    bookingState.phone =
        customerPhoneInput.value;

    setReservationFieldError(
        'phone',
        ''
    );

});


customerNoteInput.addEventListener('input', () => {

    bookingState.note =
        customerNoteInput.value;

    updateNoteCounter();

    setReservationFieldError(
        'note',
        ''
    );

});


copyReservationCode.addEventListener(

    'click',

    copyBookingCode

);


newReservationButton.addEventListener(

    'click',

    startNewReservation

);


/* ==========================================================
   31. PREVENT ACCIDENTAL PAGE EXIT DURING SUBMISSION
   ========================================================== */

window.addEventListener('beforeunload', event => {

    if (
        bookingState.isSubmitting ||
        bookingState.submissionUnknown
    ) {

        event.preventDefault();

        event.returnValue = '';

    }

});


/* ==========================================================
   32. APPLICATION INITIALIZATION
   ========================================================== */

async function initialize() {

    try {

        showStep(1);

        await loadCities();

    } catch (error) {

        showBranchMessage(

            error.message ||

            'Không thể khởi tạo hệ thống.',

            true

        );

        retryBranchAction = initialize;

        retryButton.hidden = false;

    }

}


updateNoteCounter();

updateSubmissionControls();

initialize();