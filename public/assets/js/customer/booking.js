'use strict';

/* ========================================
   01. BOOKING STATE
   ======================================== */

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
    table: null
};


/* ========================================
   02. DOM ELEMENTS
   ======================================== */

const byId = id => document.getElementById(id);


// Step 1 - Branch Selection

const citySelect = byId('city-select');

const branchList = byId('branch-list');

const branchMessage = byId('branch-message');

const retryButton = byId('retry-button');

const selectedBranchSection = byId('selected-branch');

const selectedBranchName = byId('selected-branch-name');

const selectedBranchCity = byId('selected-branch-city');

const nextToArea = byId('next-to-area');


// Step 2 - Booking Form

const bookingForm = byId('booking-form');

const dateInput = byId('booking-date');

const timeInput = byId('booking-time');

const partyInput = byId('party-size');

const occasionInput = byId('booking-occasion');

const bookingMessage = byId('booking-message');

const checkButton = byId('check-availability');


// Step 2 - Explore Space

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


// Step 3 - Table Map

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


// Step 3 - Smart Table

const recommendation = byId('recommendation');

const selectedTableSummary = byId('selected-table-summary');

const nextToConfirm = byId('next-to-confirm');


// Request management

let activeBranchRequest = null;

let activeAvailabilityRequest = null;

let activeTableRequest = null;

let retryBranchAction = initialize;


// Availability data

let availableIds = new Set();

let areaAvailability = new Map();

let currentAreas = [];

let currentTables = [];

let recommendedTable = null;


// Booking configuration

const DURATION_MINUTES = 90;

const SLOT_INTERVAL_MINUTES = 30;


// Occasion-based area priorities

const OCCASION_PRIORITY = {

    normal: [],

    date: [
        'quiet',
        'vip',
        'indoor',
        'outdoor'
    ],

    business: [
        'vip',
        'quiet',
        'indoor',
        'outdoor'
    ],

    family: [
        'outdoor',
        'indoor',
        'vip',
        'quiet'
    ],

    birthday: [
        'vip',
        'outdoor',
        'indoor',
        'quiet'
    ]

};


/* ========================================
   03. STEP NAVIGATION
   ======================================== */

function showStep(step) {

    if (step < 1 || step > 4) {
        return;
    }

    // Branch selection is required.

    if (step >= 2 && !bookingState.branchId) {
        return;
    }

    // Booking information and area are required.

    if (
        step >= 3 &&
        (
            !bookingState.areaId ||
            !bookingState.startAt
        )
    ) {
        return;
    }

    // A suitable table is required.

    if (
        step === 4 &&
        !bookingState.tableId
    ) {
        return;
    }

    bookingState.currentStep = step;


    // Show only the current booking panel.

    document.querySelectorAll('.booking-panel')
        .forEach(panel => {

            panel.hidden =
                panel.id !== `booking-step-${step}`;

        });


    // Update the progress indicator.

    document.querySelectorAll('.step')
        .forEach(item => {

            const itemStep =
                Number(item.dataset.step);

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

                item.removeAttribute(
                    'aria-current'
                );

            }

            const circle =
                item.querySelector('span');

            circle.textContent =
                itemStep < step
                    ? '✓'
                    : String(itemStep);

        });


    // Scroll to the beginning of the booking form.

    window.scrollTo({
        top: 0,
        behavior: 'auto'
    });

}


/* ========================================
   04. STATE RESET
   ======================================== */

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


    // Cancel any running table request.

    if (activeTableRequest) {

        activeTableRequest.abort();

        activeTableRequest = null;

    }


    // Clear the previous table map.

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


/* ========================================
   05. MESSAGE HANDLING
   ======================================== */

function showBranchMessage(
    message,
    isError = false
) {

    branchMessage.textContent = message;

    branchMessage.classList.toggle(
        'error-message',
        isError
    );

}


function showAreaMessage(
    message,
    isError = false
) {

    areaMessage.textContent = message;

    areaMessage.classList.toggle(
        'error-message',
        isError
    );

}


function showTableMessage(
    message,
    isError = false
) {

    tableMessage.textContent = message;

    tableMessage.classList.toggle(
        'error-message',
        isError
    );

}


function showBookingMessage(
    message,
    isError = false
) {

    bookingMessage.textContent = message;

    bookingMessage.classList.toggle(
        'error-message',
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
        'Không thể kiểm tra khả dụng.';

}


/* ========================================
   06. BRANCH SELECTION - LOAD CITIES
   ======================================== */

async function loadCities() {

    citySelect.disabled = true;

    retryButton.hidden = true;

    showBranchMessage(
        'Đang tải danh sách địa phương...'
    );


    // Retrieve all active branches.

    const branches = await TableFlowAPI.get(
        'customer/branches.php'
    );


    // Validate the API response.

    if (!Array.isArray(branches)) {

        throw new Error(
            'Dữ liệu chi nhánh không hợp lệ.'
        );

    }


    // Extract unique city names.

    const cities = [
        ...new Set(
            branches.map(branch => branch.city)
        )
    ];


    // Sort cities alphabetically.

    cities.sort(
        (a, b) => a.localeCompare(b, 'vi')
    );


    // Populate the city dropdown.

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


/* ========================================
   07. BRANCH SELECTION - LOAD BRANCHES
   ======================================== */

async function loadBranches(city) {

    // Cancel the previous request.

    if (activeBranchRequest) {

        activeBranchRequest.abort();

        activeBranchRequest = null;

    }


    // Reset dependent selections.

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


    const controller =
        new AbortController();

    activeBranchRequest = controller;

    showBranchMessage(
        'Đang tải danh sách chi nhánh...'
    );


    try {

        const branches = await TableFlowAPI.get(

            'customer/branches.php',

            {
                city: city
            },

            {
                signal: controller.signal
            }

        );


        // Ignore outdated responses.

        if (
            activeBranchRequest !== controller
        ) {
            return;
        }


        // Validate the response.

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

            error.message ||
            'Không thể tải danh sách chi nhánh.',

            true

        );

        retryBranchAction = () =>
            loadBranches(citySelect.value);

        retryButton.hidden = false;


    } finally {

        if (
            activeBranchRequest === controller
        ) {

            activeBranchRequest = null;

        }

    }

}


/* ========================================
   08. BRANCH SELECTION - RENDER CARDS
   ======================================== */

function renderBranches(branches) {

    branchList.replaceChildren();

    branches.forEach(branch => {

        const card =
            document.createElement('article');

        card.className = 'branch-card';


        // Branch name

        const name =
            document.createElement('h3');

        name.textContent = branch.name;


        // Branch city

        const city =
            document.createElement('p');

        city.textContent = branch.city;


        // Opening hours

        const hours =
            document.createElement('p');

        hours.textContent =

            'Giờ hoạt động: ' +

            branch.opening_time.slice(0, 5) +

            ' - ' +

            branch.closing_time.slice(0, 5);


        // Branch address

        const address =
            document.createElement('p');

        address.textContent = branch.address

            ? `Địa chỉ: ${branch.address}`

            : 'Địa chỉ: Chưa cập nhật';


        // Select branch button

        const button =
            document.createElement('button');

        button.type = 'button';

        button.className =
            'tf-btn branch-button';

        button.textContent =
            'Chọn chi nhánh';

        button.setAttribute(
            'aria-pressed',
            'false'
        );

        button.addEventListener(
            'click',
            () => {

                selectBranch(
                    branch,
                    card,
                    button
                );

            }
        );


        // Append all card elements.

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


/* ========================================
   09. BRANCH SELECTION - SELECT BRANCH
   ======================================== */

function selectBranch(branch, card, button) {

    // Clear dependent data when the branch changes.

    if (
        bookingState.branchId !== branch.id
    ) {

        clearAreaData();

        dateInput.value = '';

        timeInput.value = '';

        partyInput.value = '';

        occasionInput.value = 'normal';

        bookingState.occasion = 'normal';

    }


    // Save the selected branch.

    bookingState.branchId = branch.id;

    bookingState.branch = branch;


    // Remove previous card selections.

    document.querySelectorAll('.branch-card')
        .forEach(item => {

            item.classList.remove('selected');

        });

    document.querySelectorAll('.branch-button')
        .forEach(item => {

            item.textContent =
                'Chọn chi nhánh';

            item.setAttribute(
                'aria-pressed',
                'false'
            );

        });


    // Highlight the selected branch.

    card.classList.add('selected');

    button.textContent = 'Đã chọn';

    button.setAttribute(
        'aria-pressed',
        'true'
    );


    // Update the branch summary.

    selectedBranchName.textContent =
        branch.name;

    selectedBranchCity.textContent =
        branch.city;

    selectedBranchSection.hidden = false;


    // Enable the next step.

    nextToArea.disabled = false;

}


/* ========================================
   10. BOOKING FORM AND AVAILABILITY
   ======================================== */

// Get the current calendar date in Vietnam.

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
        parts.find(
            part => part.type === type
        ).value;

    return `${get('year')}-${get('month')}-${get('day')}`;

}


// Convert HH:mm to minutes.

function minutes(value) {

    const [hours, mins] =
        String(value)
            .split(':')
            .map(Number);

    return hours * 60 + mins;

}


// Convert minutes to HH:mm.

function formatMinutes(value) {

    const hours =
        Math.floor(value / 60);

    const mins =
        value % 60;

    return (

        String(hours).padStart(2, '0') +

        ':' +

        String(mins).padStart(2, '0')

    );

}


// Generate valid booking time slots.

function updateTimeOptions() {

    const previousTime =
        timeInput.value;

    dateInput.min = localDate();

    timeInput.replaceChildren(
        new Option('Chọn giờ', '')
    );

    const branch = bookingState.branch;

    if (!branch) {
        return;
    }

    byId('booking-hours').textContent =

        `Giờ hoạt động: ` +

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

            openingMinutes /
            SLOT_INTERVAL_MINUTES

        ) * SLOT_INTERVAL_MINUTES;


    for (

        let slot = firstSlot;

        slot + DURATION_MINUTES <= closingMinutes;

        slot += SLOT_INTERVAL_MINUTES

    ) {

        const value =
            formatMinutes(slot);

        const startAt =

            `${dateInput.value}T${value}:00+07:00`;


        // Exclude times in the past.

        if (
            Date.parse(startAt) > Date.now()
        ) {

            timeInput.add(
                new Option(value, value)
            );

        }

    }


    // Restore a previously selected valid time.

    const hasPreviousTime =

        [...timeInput.options].some(

            option =>
                option.value === previousTime

        );

    if (hasPreviousTime) {

        timeInput.value = previousTime;

    }

}


// Invalidate previous availability results.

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


// Read and validate booking criteria.

function readBookingCriteria() {

    if (!bookingState.branch) {

        throw new Error(
            'Vui lòng chọn chi nhánh.'
        );

    }

    const date = dateInput.value;

    const time = timeInput.value;

    const party = Number(partyInput.value);

    const start =
        `${date}T${time}:00+07:00`;


    // Validate date and time.

    if (

        !date ||

        !time ||

        !Number.isFinite(Date.parse(start)) ||

        Date.parse(start) <= Date.now()

    ) {

        throw new Error(

            'Vui lòng chọn ngày giờ hợp lệ ' +
            'trong tương lai.'

        );

    }


    // Validate party size.

    if (

        !Number.isInteger(party) ||

        party < 1 ||

        party > 8

    ) {

        throw new Error(
            'Số lượng khách phải từ 1 đến 8.'
        );

    }


    // Validate opening hours.

    const openingMinutes =
        minutes(
            bookingState.branch.opening_time
        );

    const closingMinutes =
        minutes(
            bookingState.branch.closing_time
        );

    if (

        minutes(time) < openingMinutes ||

        minutes(time) + DURATION_MINUTES >
            closingMinutes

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


// Initialize the booking form.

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


// Calculate area priority for the chosen occasion.

function areaRank(type) {

    const list =

        OCCASION_PRIORITY[
            bookingState.occasion
        ] || [];

    const rank =
        list.indexOf(type);

    return rank < 0

        ? list.length

        : rank;

}


// Rank suitable tables.

function rankTables(tables) {

    return [...tables].sort((a, b) => {

        const rankDifference =

            areaRank(a.area_type) -

            areaRank(b.area_type);

        if (rankDifference !== 0) {

            return rankDifference;

        }


        // Prefer the smallest number of unused seats.

        const unusedA =

            Number(a.capacity) -

            bookingState.partySize;

        const unusedB =

            Number(b.capacity) -

            bookingState.partySize;

        if (unusedA !== unusedB) {

            return unusedA - unusedB;

        }


        // Use table number as a deterministic tie-breaker.

        const numberDifference =

            String(a.table_number).localeCompare(

                String(b.table_number),

                'vi',

                {
                    numeric: true
                }

            );

        return numberDifference ||

            Number(a.id) - Number(b.id);

    });

}


// Sort area cards by availability and occasion.

function renderCurrentAreas() {

    const areas = [...currentAreas].sort(

        (a, b) => {

            const tablesA =
                areaAvailability.get(a.id) || [];

            const tablesB =
                areaAvailability.get(b.id) || [];


            // Available areas appear first.

            const availabilityDifference =

                Number(tablesB.length > 0) -

                Number(tablesA.length > 0);

            if (availabilityDifference !== 0) {

                return availabilityDifference;

            }


            // Apply occasion priority.

            const priorityDifference =

                areaRank(a.area_type) -

                areaRank(b.area_type);

            if (priorityDifference !== 0) {

                return priorityDifference;

            }


            // Compare the best fitting table.

            const bestA =
                rankTables(tablesA)[0];

            const bestB =
                rankTables(tablesB)[0];

            if (bestA && bestB) {

                const capacityDifference =

                    Number(bestA.capacity) -

                    Number(bestB.capacity);

                if (capacityDifference !== 0) {

                    return capacityDifference;

                }

                const tableDifference =

                    String(bestA.table_number)

                        .localeCompare(

                            String(bestB.table_number),

                            'vi',

                            {
                                numeric: true
                            }

                        );

                if (tableDifference !== 0) {

                    return tableDifference;

                }

            }

            return Number(a.id) - Number(b.id);

        }

    );

    renderAreas(areas);

}


// Check branch-wide availability.

async function checkAvailability(
    preserveArea = false
) {

    if (

        !bookingState.branchId ||

        bookingState.currentStep !== 2

    ) {
        return;
    }

    const previousAreaId = preserveArea

        ? bookingState.areaId

        : null;


    // Clear previous availability results.

    invalidateAvailability();


    // Validate input before making requests.

    let criteria;

    try {

        criteria = readBookingCriteria();

    } catch (error) {

        showBookingMessage(
            error.message,
            true
        );

        return;

    }


    const branchId =
        bookingState.branchId;

    const controller =
        new AbortController();

    activeAvailabilityRequest = controller;


    // Determine whether the request is still relevant.

    const isCurrentRequest = () =>

        activeAvailabilityRequest === controller &&

        bookingState.branchId === branchId &&

        bookingState.currentStep === 2;


    checkButton.disabled = true;

    showBookingMessage(
        'Đang kiểm tra bàn phù hợp...'
    );


    try {

        // Retrieve areas and available tables.

        const [areas, tables] =
            await Promise.all([

                TableFlowAPI.get(

                    'customer/areas.php',

                    {
                        branch_id: branchId
                    },

                    {
                        signal: controller.signal
                    }

                ),

                TableFlowAPI.get(

                    'customer/availability.php',

                    {
                        branch_id: branchId,
                        start_at: criteria.start,
                        party_size: criteria.party
                    },

                    {
                        signal: controller.signal
                    }

                )

            ]);


        // Ignore outdated responses.

        if (!isCurrentRequest()) {
            return;
        }


        // Validate API responses.

        if (

            !Array.isArray(areas) ||

            !Array.isArray(tables)

        ) {

            throw new Error(
                'Phản hồi dữ liệu không hợp lệ.'
            );

        }


        // Store the validated booking criteria.

        bookingState.bookingDate =
            criteria.date;

        bookingState.bookingTime =
            criteria.time;

        bookingState.startAt =
            criteria.start;

        bookingState.partySize =
            criteria.party;

        bookingState.occasion =
            occasionInput.value;


        // Store area data.

        currentAreas = areas;

        areaAvailability = new Map(

            areas.map(
                area => [area.id, []]
            )

        );


        // Group suitable tables by area.

        for (const table of tables) {

            const validArea =

                areaAvailability.has(
                    table.area_id
                );

            const validStatus =

                table.display_status ===
                    'available';

            const validCapacity =

                Number(table.capacity) >=
                    criteria.party;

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


        // Restore the previously selected area if valid.

        if (

            previousAreaId &&

            areaAvailability.get(previousAreaId)?.length

        ) {

            bookingState.areaId =
                previousAreaId;

        }


        // Render the area cards.

        renderCurrentAreas();


        // Calculate the number of suitable tables.

        const total =

            [...areaAvailability.values()]

                .reduce(

                    (count, tables) =>
                        count + tables.length,

                    0

                );


        showBookingMessage(

            `${total} bàn phù hợp trong chi nhánh.`

        );


        if (total > 0) {

            showAreaMessage(

                'Chọn khu vực có bàn phù hợp ' +
                'với nhu cầu của bạn.'

            );

        } else {

            showAreaMessage(

                'Không còn bàn phù hợp. ' +
                'Hãy đổi ngày, giờ, số khách ' +
                'hoặc chi nhánh.'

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

        if (

            activeAvailabilityRequest === controller

        ) {

            activeAvailabilityRequest = null;

            checkButton.disabled = false;

        }

    }

}


/* ========================================
   11. AREA DISPLAY CONFIGURATION
   ======================================== */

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


/* ========================================
   12. EXPLORE SPACE - RENDER AREA CARDS
   ======================================== */

function renderAreas(areas) {

    areaList.replaceChildren();

    areas.forEach(area => {

        const config =

            areaTypes[area.area_type] || {

                title: 'Restaurant',

                label: 'Không gian nhà hàng',

                className: 'area-default'

            };


        const suitableTables =

            areaAvailability.get(area.id) || [];


        // Create the area card.

        const card =
            document.createElement('article');

        card.className = 'area-card';


        // Create the visual placeholder.

        const visual =
            document.createElement('div');

        visual.className =

            `area-visual ${config.className}`;


        const visualLabel =
            document.createElement('span');

        visualLabel.textContent =
            config.title;

        visual.appendChild(visualLabel);


        // Create the content section.

        const content =
            document.createElement('div');

        content.className = 'area-content';


        // Area name

        const name =
            document.createElement('h3');

        name.textContent = area.name;


        // Area description

        const description =
            document.createElement('p');

        description.className =
            'area-description';

        description.textContent =

            area.description || config.label;


        // Area statistics

        const statistics =
            document.createElement('div');

        statistics.className =
            'area-statistics';


        const count =
            document.createElement('span');

        count.textContent =

            `${suitableTables.length}/` +

            `${area.table_count} bàn phù hợp`;


        const capacity =
            document.createElement('span');

        capacity.textContent =

            `Tối đa ${area.max_capacity} khách/bàn`;


        statistics.append(
            count,
            capacity
        );


        content.append(

            name,
            description,
            statistics

        );


        // Show the VIP surcharge.

        if (Number(area.vip_rate) > 0) {

            const vip =
                document.createElement('p');

            vip.className = 'vip-notice';

            vip.textContent =

                `Phụ phí VIP: ${area.vip_rate}%`;

            content.appendChild(vip);

        }


        // Select area button

        const button =
            document.createElement('button');

        button.type = 'button';

        button.className =
            'tf-btn area-button';


        button.textContent = suitableTables.length

            ? 'Chọn khu vực'

            : 'Không có bàn phù hợp';


        button.disabled =

            !bookingState.startAt ||

            suitableTables.length === 0;


        button.setAttribute(

            'aria-pressed',

            'false'

        );


        button.addEventListener(

            'click',

            () => {

                selectArea(
                    area,
                    card,
                    button
                );

            }

        );


        content.appendChild(button);

        card.append(visual, content);

        areaList.appendChild(card);


        // Restore the previous selection.

        if (

            bookingState.areaId === area.id &&

            !button.disabled

        ) {

            selectArea(
                area,
                card,
                button
            );

        }

    });

}


/* ========================================
   13. EXPLORE SPACE - SELECT AREA
   ======================================== */

function selectArea(area, card, button) {

    const suitableTables =

        areaAvailability.get(area.id) || [];


    if (

        !bookingState.startAt ||

        suitableTables.length === 0

    ) {
        return;
    }


    // Changing the area invalidates table data.

    if (bookingState.areaId !== area.id) {

        resetSelectedTable();

    }


    // Save the selected area.

    bookingState.areaId = area.id;

    bookingState.area = area;


    // Remove previous selections.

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


    // Highlight the selected area.

    card.classList.add('selected');

    button.textContent = 'Đã chọn';

    button.setAttribute(

        'aria-pressed',

        'true'

    );


    // Update the selected area summary.

    selectedAreaName.textContent =
        area.name;

    selectedAreaDescription.textContent =

        area.description || '';


    selectedAreaCapacity.textContent =

        `${suitableTables.length}/` +

        `${area.table_count} bàn phù hợp — ` +

        `Tối đa ${area.max_capacity} khách/bàn`;


    // Display the VIP surcharge.

    if (Number(area.vip_rate) > 0) {

        selectedAreaVip.textContent =

            `Khu vực VIP áp dụng phụ phí ` +

            `${area.vip_rate}%.`;

        selectedAreaVip.hidden = false;

    } else {

        selectedAreaVip.hidden = true;

        selectedAreaVip.textContent = '';

    }


    selectedAreaSection.hidden = false;

    nextToTable.disabled = false;

}


/* ========================================
   14. TABLE MAP - STATUS CONFIGURATION
   ======================================== */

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

    if (

        Object.hasOwn(
            tableStatusConfig,
            status
        )

    ) {

        return tableStatusConfig[status];

    }

    return {

        label: 'Không xác định',

        className: 'out-of-service'

    };

}


/* ========================================
   15. SMART TABLE - LOAD TABLES
   ======================================== */

async function loadTables() {

    // Validate the current booking state.

    if (

        !bookingState.branchId ||

        !bookingState.areaId ||

        !bookingState.startAt ||

        bookingState.currentStep !== 3

    ) {
        return;
    }


    // Clear previous table data and requests.

    resetSelectedTable();


    const branchId =
        bookingState.branchId;

    const areaId =
        bookingState.areaId;

    const startAt =
        bookingState.startAt;

    const partySize =
        bookingState.partySize;


    const controller =
        new AbortController();

    activeTableRequest = controller;


    showTableMessage(
        'Đang tải sơ đồ và kiểm tra bàn phù hợp...'
    );


    // Determine whether the response is still relevant.

    const isCurrentRequest = () =>

        activeTableRequest === controller &&

        bookingState.branchId === branchId &&

        bookingState.areaId === areaId &&

        bookingState.startAt === startAt &&

        bookingState.partySize === partySize &&

        bookingState.currentStep === 3;


    try {

        // Retrieve the complete table map and availability.

        const [tables, availableTables] =
            await Promise.all([

                TableFlowAPI.get(

                    'customer/tables.php',

                    {

                        branch_id: branchId,

                        area_id: areaId,

                        start_at: startAt

                    },

                    {

                        signal: controller.signal

                    }

                ),

                TableFlowAPI.get(

                    'customer/availability.php',

                    {

                        branch_id: branchId,

                        area_id: areaId,

                        start_at: startAt,

                        party_size: partySize

                    },

                    {

                        signal: controller.signal

                    }

                )

            ]);


        // Ignore outdated responses.

        if (!isCurrentRequest()) {
            return;
        }


        // Validate the responses.

        if (

            !Array.isArray(tables) ||

            !Array.isArray(availableTables)

        ) {

            throw new Error(

                'Dữ liệu bàn không hợp lệ.'

            );

        }


        // Store the complete table map.

        currentTables = tables;


        // Handle empty areas.

        if (tables.length === 0) {

            showTableMessage(

                'Khu vực này chưa có bàn.'

            );

            return;

        }


        // Build a set of IDs returned by Availability API.

        const apiAvailableIds = new Set(

            availableTables.map(

                table => table.id

            )

        );


        // Use the intersection of both API results.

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

            suitableTables.map(

                table => table.id

            )

        );


        // Calculate the table recommendation.

        updateRecommendation(
            suitableTables
        );


        // Render the map.

        renderTableMap(tables);


        // Update the statistics.

        updateTableStatistics(tables);


        // Display availability information.

        if (suitableTables.length > 0) {

            showTableMessage(

                `Tìm thấy ${suitableTables.length}/` +

                `${tables.length} bàn phù hợp.`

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


        // Clear invalid or incomplete table data.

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

        if (

            activeTableRequest === controller

        ) {

            activeTableRequest = null;

        }

    }

}


// Recommend the best suitable table.

function updateRecommendation(tables) {

    const rankedTables =
        rankTables(tables);

    recommendedTable =
        rankedTables[0] || null;


    if (!recommendedTable) {

        recommendation.hidden = true;

        byId('recommendation-text')
            .textContent = '';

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


/* ========================================
   16. TABLE MAP - RENDER TABLES
   ======================================== */

function renderTableMap(tables) {

    tableMap.replaceChildren();


    // Keep table nodes inside the map boundaries.

    const clamp = value =>

        Math.min(
            86,
            Math.max(14, value)
        );


    // Convert database coordinates to map positions.

    const positions = tables.map(table => ({

        x: clamp(
            Number(table.position_x)
        ),

        y: clamp(
            Number(table.position_y)
        )

    }));


    // Validate all table coordinates.

    const validLayout = tables.every(table =>

        table.position_x !== null &&

        table.position_x !== undefined &&

        table.position_y !== null &&

        table.position_y !== undefined &&

        table.position_x !== '' &&

        table.position_y !== '' &&

        Number.isFinite(
            Number(table.position_x)
        ) &&

        Number.isFinite(
            Number(table.position_y)
        ) &&

        Number(table.position_x) >= 0 &&

        Number(table.position_x) <= 100 &&

        Number(table.position_y) >= 0 &&

        Number(table.position_y) <= 100

    );


    // Check spacing between table nodes.

    const sufficientSpacing = positions.every(

        (position, index) =>

            positions.slice(index + 1)

                .every(other =>

                    Math.abs(

                        position.x - other.x

                    ) >= 28 ||

                    Math.abs(

                        position.y - other.y

                    ) >= 28

                )

    );


    // Use a fallback grid when necessary.

    const useCoordinates =

        validLayout && sufficientSpacing;


    tableMap.classList.toggle(

        'fallback-grid',

        !useCoordinates

    );


    // Generate a visual node for every table.

    tables.forEach((table, index) => {

        const status = getTableStatus(

            table.display_status

        );


        const selectable =

            availableIds.has(table.id);


        // Create the table node.

        const node =
            document.createElement('button');

        node.type = 'button';

        node.className =

            `table-node ${status.className}`;

        node.dataset.tableId =
            table.id;


        // Distinguish available but unsuitable tables.

        if (

            !selectable &&

            table.display_status === 'available'

        ) {

            node.classList.add(
                'not-eligible'
            );

        }


        // Highlight the recommended table.

        if (

            recommendedTable?.id === table.id

        ) {

            node.classList.add(
                'recommended-table'
            );

        }


        // Round shape for two-person tables.

        if (Number(table.capacity) === 2) {

            node.classList.add(
                'round-table'
            );

        }


        // Apply actual coordinates.

        if (useCoordinates) {

            node.style.left =

                `${positions[index].x}%`;

            node.style.top =

                `${positions[index].y}%`;

        }


        // Accessibility information.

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


        // Table number

        const number =
            document.createElement('strong');

        number.className =
            'table-number';

        number.textContent =
            table.table_number;


        // Table capacity

        const capacity =
            document.createElement('span');

        capacity.className =
            'table-capacity';

        capacity.textContent =

            `${table.capacity} khách`;


        // Table status

        const statusText =
            document.createElement('span');

        statusText.className =
            'table-status';


        if (selectable) {

            statusText.textContent =
                'Phù hợp';

        } else if (

            table.display_status === 'available'

        ) {

            statusText.textContent =

                Number(table.capacity) <
                    bookingState.partySize

                    ? 'Không đủ chỗ'

                    : 'Không phù hợp';

        } else {

            statusText.textContent =
                status.label;

        }


        // Append the table information.

        node.append(

            number,

            capacity,

            statusText

        );


        // View details and select eligible tables.

        node.addEventListener(

            'click',

            () => {

                showTableDetail(
                    table,
                    node
                );

                selectTable(table);

            }

        );


        tableMap.appendChild(node);

    });


    // Display the completed table map.

    tableMap.hidden = false;

}


/* ========================================
   17. TABLE MAP - STATISTICS
   ======================================== */

function updateTableStatistics(tables) {

    const total =
        tables.length;


    // Count only eligible tables.

    const available = tables.filter(

        table =>
            availableIds.has(table.id)

    ).length;


    const unavailable =
        total - available;


    totalTableCount.textContent =
        total;

    availableTableCount.textContent =
        available;

    unavailableTableCount.textContent =
        unavailable;


    tableStatistics.hidden = false;

}


/* ========================================
   18. TABLE DETAILS AND SELECTION
   ======================================== */

function showTableDetail(table, node) {

    const status = getTableStatus(

        table.display_status

    );


    // Remove previous detail highlights.

    tableMap.querySelectorAll('.table-node')

        .forEach(item => {

            item.classList.remove(
                'highlighted'
            );

        });


    // Highlight the table currently being viewed.

    node.classList.add(
        'highlighted'
    );


    // Display table details.

    detailTableNumber.textContent =

        `Mã bàn: ${table.table_number}`;


    detailTableCapacity.textContent =

        `Sức chứa: ${table.capacity} khách`;


    detailTableStatus.textContent =

        `Trạng thái: ${status.label}`;


    // Explain why a table cannot be selected.

    if (!availableIds.has(table.id)) {

        if (

            Number(table.capacity) <
                bookingState.partySize

        ) {

            detailTableStatus.textContent +=

                ' — Không đủ chỗ cho số khách đã chọn.';

        } else {

            detailTableStatus.textContent +=

                ' — Không thể chọn cho yêu cầu này.';

        }

    }


    // Display the VIP surcharge.

    const vipRate =
        Number(table.vip_rate);


    if (vipRate > 0) {

        detailTableVip.textContent =

            `Phụ phí VIP: ${vipRate}%`;

        detailTableVip.hidden = false;

    } else {

        detailTableVip.textContent = '';

        detailTableVip.hidden = true;

    }


    // Viewing a table does not create a reservation.

    tableDetail.hidden = false;

}


// Select an eligible table.

function selectTable(table) {

    if (

        bookingState.currentStep !== 3 ||

        !availableIds.has(table.id)

    ) {
        return;
    }


    // Save the selected table.

    bookingState.tableId =
        table.id;

    bookingState.table =
        table;


    // Update the selected table appearance.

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


    // Allow the customer to continue.

    nextToConfirm.disabled = false;

}


// Format the current booking information.

function bookingContext() {

    const endTime = formatMinutes(

        minutes(bookingState.bookingTime) +

        DURATION_MINUTES

    );


    return (

        `${bookingState.bookingDate} · ` +

        `${bookingState.bookingTime}–${endTime} · ` +

        `${bookingState.partySize} khách ` +

        '(giờ Việt Nam)'

    );

}


// Render the confirmation preview.

function renderConfirmation() {

    const summary =
        byId('confirmation-summary');

    summary.replaceChildren();


    const items = [

        `Chi nhánh: ${bookingState.branch.name}`,

        `Khu vực: ${bookingState.area.name}`,

        bookingContext(),

        `Bàn: ${bookingState.table.table_number}`,

        `Sức chứa: ${bookingState.table.capacity} khách`,

        `Phụ phí VIP: ${bookingState.table.vip_rate}%`

    ];


    items.forEach(text => {

        const paragraph =
            document.createElement('p');

        paragraph.textContent = text;

        summary.appendChild(paragraph);

    });

}


/* ========================================
   19. EVENT LISTENERS
   ======================================== */


// Change city

citySelect.addEventListener(

    'change',

    event => {

        loadBranches(
            event.target.value
        );

    }

);


// Retry branch request

retryButton.addEventListener(

    'click',

    () => {

        retryBranchAction();

    }

);


// Step 1 -> Step 2

nextToArea.addEventListener(

    'click',

    () => {

        if (!bookingState.branchId) {
            return;
        }

        showStep(2);

        loadAreas();


        // Refresh existing availability when returning.

        if (bookingState.startAt) {

            checkAvailability(true);

        }

    }

);


// Step 2 -> Step 1

backToBranch.addEventListener(

    'click',

    () => {

        if (activeAvailabilityRequest) {

            invalidateAvailability();

        }

        showStep(1);

    }

);


// Submit booking criteria

bookingForm.addEventListener(

    'submit',

    event => {

        event.preventDefault();

        checkAvailability();

    }

);


// Invalidate availability when the criteria change.

for (const input of [

    dateInput,

    timeInput,

    partyInput

]) {

    input.addEventListener(

        'change',

        () => {

            invalidateAvailability();

            if (input === dateInput) {

                updateTimeOptions();

            }

        }

    );

}


// Change occasion without changing availability.

occasionInput.addEventListener(

    'change',

    () => {

        bookingState.occasion =
            occasionInput.value;


        if (bookingState.startAt) {

            renderCurrentAreas();

        }

    }

);


// Retry availability request.

areaRetryButton.addEventListener(

    'click',

    () => {

        checkAvailability();

    }

);


// Step 2 -> Step 3

nextToTable.addEventListener(

    'click',

    () => {

        if (

            !bookingState.branchId ||

            !bookingState.areaId ||

            !bookingState.startAt

        ) {
            return;
        }


        // Do not use expired booking criteria.

        if (

            Date.parse(bookingState.startAt) <=
                Date.now()

        ) {

            invalidateAvailability();

            showBookingMessage(

                'Khung giờ đã qua. ' +

                'Vui lòng chọn giờ mới.',

                true

            );

            updateTimeOptions();

            return;

        }


        // Display the booking context.

        tableBranchName.textContent =
            bookingState.branch.name;

        tableAreaName.textContent =
            bookingState.area.name;

        byId('table-booking-context').textContent =
            bookingContext();


        // Open and load the table map.

        showStep(3);

        loadTables();

    }

);


// Step 3 -> Step 2

backToArea.addEventListener(

    'click',

    () => {

        resetSelectedTable();

        showStep(2);


        // Refresh availability and restore the area if valid.

        checkAvailability(true);

    }

);


// Retry table request.

tableRetryButton.addEventListener(

    'click',

    () => {

        loadTables();

    }

);


// Select the recommended table.

byId('choose-recommended').addEventListener(

    'click',

    () => {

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

    }

);


// Step 3 -> Step 4

nextToConfirm.addEventListener(

    'click',

    () => {

        if (

            !bookingState.table ||

            !availableIds.has(
                bookingState.tableId
            )

        ) {
            return;
        }


        // Validate the booking time again.

        if (

            Date.parse(bookingState.startAt) <=
                Date.now()

        ) {

            showTableMessage(

                'Khung giờ đã qua. ' +

                'Quay lại để chọn giờ mới.',

                true

            );

            nextToConfirm.disabled = true;

            return;

        }


        renderConfirmation();

        showStep(4);

    }

);


// Step 4 -> Step 3

byId('back-to-table').addEventListener(

    'click',

    () => {

        showStep(3);


        // Refresh the map instead of trusting an old snapshot.

        loadTables();

    }

);


/* ========================================
   20. APPLICATION INITIALIZATION
   ======================================== */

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


initialize();
