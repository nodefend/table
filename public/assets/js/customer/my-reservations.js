(() => {
    'use strict';

    // 01. Configuration

    const CONFIG = Object.freeze({
        HISTORY_API: 'customer/my-reservations.php',
        SESSION_API: 'customer/me.php',
        LOGIN_URL: './login.php',
        BOOKING_URL: './index.php',
        PAGE_SIZE: 10,
        REQUEST_TIMEOUT: 10000,
        TIME_ZONE: 'Asia/Ho_Chi_Minh',
        LOCALE: 'vi-VN',
        TOAST_DURATION: 3000,
        MAX_PAGE: 100000
    });

    const STATUS_LABELS = Object.freeze({
        pending: 'Chờ xác nhận',
        confirmed: 'Đã xác nhận',
        checked_in: 'Đã đến nhà hàng',
        completed: 'Hoàn thành',
        cancelled: 'Đã hủy'
    });

    const VALID_STATUSES = new Set(
        Object.keys(STATUS_LABELS)
    );

    // 02. Application state

    const state = {
        customer: null,
        authenticated: false,
        loading: false,
        items: [],
        filteredItems: [],
        currentPage: 1,
        pageSize: CONFIG.PAGE_SIZE,
        total: 0,
        totalPages: 0,
        search: '',
        statusFilter: 'all',
        selectedReservation: null,
        requestId: 0,
        controller: null,
        toastTimer: null,
        lastUpdated: null,
        lastDialogTrigger: null,
        initialized: false
    };

    // 03. DOM references

    const dom = {};

    function byId(id) {
        return document.getElementById(id);
    }

    function initializeDOM() {
        Object.assign(dom, {
            loading: byId('history-loading'),
            authRequired: byId('history-auth-required'),
            error: byId('history-error'),
            errorMessage: byId('history-error-message'),
            retry: byId('history-retry'),

            content: byId('history-content'),
            customerName: byId('history-customer-name'),
            refresh: byId('history-refresh'),
            refreshText: byId('history-refresh-text'),

            total: byId('history-total'),
            upcoming: byId('history-upcoming'),
            completed: byId('history-completed'),

            listTitle: byId('history-list-title'),
            resultCount: byId('history-result-count'),
            lastUpdated: byId('history-last-updated'),

            search: byId('history-search'),
            statusFilter: byId('history-status-filter'),
            clearFilters: byId('history-clear-filters'),
            resetSearch: byId('history-reset-search'),

            message: byId('history-message'),
            list: byId('history-list'),
            empty: byId('history-empty'),
            noResults: byId('history-no-results'),

            pagination: byId('history-pagination'),
            pageSummary: byId('history-page-summary'),
            prevPage: byId('history-prev-page'),
            nextPage: byId('history-next-page'),
            pageNumbers: byId('history-page-numbers'),

            cardTemplate: byId('history-card-template'),

            dialog: byId('history-details-dialog'),
            dialogTitle: byId('history-dialog-title'),
            closeDialog: byId('history-close-dialog'),

            detailStatus: byId('history-detail-status'),
            detailCode: byId('history-detail-code'),
            detailCopy: byId('history-detail-copy'),

            detailCustomer: byId('history-detail-customer'),
            detailPhone: byId('history-detail-phone'),
            detailBranch: byId('history-detail-branch'),
            detailCity: byId('history-detail-city'),
            detailArea: byId('history-detail-area'),
            detailTable: byId('history-detail-table'),
            detailParty: byId('history-detail-party'),
            detailDate: byId('history-detail-date'),
            detailTime: byId('history-detail-time'),
            detailCreated: byId('history-detail-created'),
            detailUpdated: byId('history-detail-updated'),
            detailNote: byId('history-detail-note'),

            dialogMessage: byId('history-dialog-message'),
            detailClose: byId('history-detail-close'),

            toast: byId('history-toast')
        });

        const missing = Object.entries(dom)
            .filter(([, element]) => !element)
            .map(([name]) => name);

        if (missing.length > 0) {
            console.error(
                'Missing reservation history elements:',
                missing
            );

            return false;
        }

        return true;
    }

    // 04. General DOM utilities

    function createElement(
        tag,
        className = '',
        text = ''
    ) {
        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== '') {
            element.textContent = String(text);
        }

        return element;
    }

    function setText(element, value) {
        if (!element) {
            return;
        }

        element.textContent =
            value === null || value === undefined
                ? ''
                : String(value);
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

    function isPositiveInteger(value) {
        return (
            Number.isSafeInteger(value) &&
            value > 0
        );
    }

    function isNonNegativeInteger(value) {
        return (
            Number.isSafeInteger(value) &&
            value >= 0
        );
    }

    // 05. Date and time formatting

    function parseDate(value) {
        if (!isNonEmptyString(value)) {
            return null;
        }

        const normalized = value.replace(
            /(\.\d{3})\d+(?=Z$|[+-]\d{2}:\d{2}$)/,
            '$1'
        );

        const date = new Date(normalized);

        if (!Number.isFinite(date.getTime())) {
            return null;
        }

        return date;
    }

    function formatDate(value) {
        const date = parseDate(value);

        if (!date) {
            return 'Không xác định';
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

    function formatTime(value) {
        const date = parseDate(value);

        if (!date) {
            return '--:--';
        }

        return new Intl.DateTimeFormat(
            CONFIG.LOCALE,
            {
                timeZone: CONFIG.TIME_ZONE,
                hour: '2-digit',
                minute: '2-digit',
                hourCycle: 'h23'
            }
        ).format(date);
    }

    function formatDateTime(value) {
        const date = parseDate(value);

        if (!date) {
            return 'Không xác định';
        }

        return (
            `${formatTime(value)} · ` +
            `${formatDate(value)}`
        );
    }

    function formatTimeRange(startAt, endAt) {
        const startDate = parseDate(startAt);
        const endDate = parseDate(endAt);

        if (!startDate || !endDate) {
            return 'Không xác định';
        }

        const startDay = formatDate(startAt);
        const endDay = formatDate(endAt);

        const startTime = formatTime(startAt);
        const endTime = formatTime(endAt);

        if (startDay === endDay) {
            return `${startTime}–${endTime}`;
        }

        return (
            `${startTime} (${startDay}) – ` +
            `${endTime} (${endDay})`
        );
    }

    function formatNumber(value) {
        return new Intl.NumberFormat(
            CONFIG.LOCALE
        ).format(value);
    }

    // 06. Reservation status helpers

    function getStatusLabel(status) {
        return VALID_STATUSES.has(status)
            ? STATUS_LABELS[status]
            : 'Không xác định';
    }

    function applyStatus(element, status) {
        if (!element) {
            return;
        }

        const normalizedStatus =
            VALID_STATUSES.has(status)
                ? status
                : 'unknown';

        element.dataset.status = normalizedStatus;

        setText(
            element,
            getStatusLabel(normalizedStatus)
        );
    }

    function isUpcomingReservation(reservation) {
        if (
            reservation.status !== 'pending' &&
            reservation.status !== 'confirmed'
        ) {
            return false;
        }

        const startDate = parseDate(
            reservation.start_at
        );

        return Boolean(
            startDate &&
            startDate.getTime() > Date.now()
        );
    }

    // 07. Validate customer session

    function isValidCustomer(customer) {
        return Boolean(
            customer &&
            typeof customer === 'object' &&
            isPositiveInteger(customer.id) &&
            isNonEmptyString(customer.full_name) &&
            isNonEmptyString(customer.email) &&
            isNonEmptyString(customer.phone) &&
            customer.is_active === true
        );
    }

    function validateSessionResponse(result) {
        if (
            result &&
            result.authenticated === false
        ) {
            return {
                authenticated: false,
                customer: null
            };
        }

        if (
            result &&
            result.authenticated === true &&
            isValidCustomer(result.customer)
        ) {
            return {
                authenticated: true,
                customer: result.customer
            };
        }

        throw new Error(
            'Phản hồi xác thực không hợp lệ.'
        );
    }

    // 08. Validate reservation data

    function validateReservation(item) {
        if (!item || typeof item !== 'object') {
            return false;
        }

        if (
            !isPositiveInteger(item.id) ||
            !isPositiveInteger(item.branch_id) ||
            !isPositiveInteger(item.table_id) ||
            !isPositiveInteger(item.party_size) ||
            item.party_size > 8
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
            'phone',
            'start_at',
            'end_at',
            'status',
            'created_at',
            'updated_at'
        ];

        const validStrings = requiredStrings.every(
            field => isNonEmptyString(item[field])
        );

        if (!validStrings) {
            return false;
        }

        if (
            item.reservation_code.length > 40 ||
            !VALID_STATUSES.has(item.status)
        ) {
            return false;
        }

        if (
            item.note !== null &&
            typeof item.note !== 'string'
        ) {
            return false;
        }

        const startDate = parseDate(item.start_at);
        const endDate = parseDate(item.end_at);
        const createdDate = parseDate(item.created_at);
        const updatedDate = parseDate(item.updated_at);

        if (
            !startDate ||
            !endDate ||
            !createdDate ||
            !updatedDate
        ) {
            return false;
        }

        return (
            endDate.getTime() >
            startDate.getTime()
        );
    }

    // 09. Validate pagination response

    function validateHistoryResponse(
        result,
        requestedPage
    ) {
        if (
            !result ||
            !Array.isArray(result.items) ||
            !result.pagination ||
            typeof result.pagination !== 'object'
        ) {
            throw new Error(
                'Dữ liệu lịch sử đặt bàn không hợp lệ.'
            );
        }

        const pagination = result.pagination;

        if (
            !isPositiveInteger(pagination.page) ||
            !isPositiveInteger(pagination.limit) ||
            !isNonNegativeInteger(pagination.total) ||
            !isNonNegativeInteger(pagination.total_pages)
        ) {
            throw new Error(
                'Thông tin phân trang không hợp lệ.'
            );
        }

        if (
            pagination.page !== requestedPage ||
            pagination.limit !== CONFIG.PAGE_SIZE
        ) {
            throw new Error(
                'Phản hồi phân trang không khớp yêu cầu.'
            );
        }

        const expectedTotalPages = Math.ceil(
            pagination.total / pagination.limit
        );

        if (
            expectedTotalPages !==
            pagination.total_pages
        ) {
            throw new Error(
                'Tổng số trang không hợp lệ.'
            );
        }

        if (
            result.items.length >
            pagination.limit
        ) {
            throw new Error(
                'Số lượng lượt đặt vượt giới hạn trang.'
            );
        }

        const ids = new Set();
        const codes = new Set();

        for (const item of result.items) {
            if (!validateReservation(item)) {
                throw new Error(
                    'Thông tin lượt đặt bàn không hợp lệ.'
                );
            }

            if (
                ids.has(item.id) ||
                codes.has(item.reservation_code)
            ) {
                throw new Error(
                    'Dữ liệu lịch sử chứa lượt đặt trùng lặp.'
                );
            }

            ids.add(item.id);
            codes.add(item.reservation_code);
        }

        return {
            items: result.items,
            pagination
        };
    }

    // 10. Page state management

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
    }

    function showErrorState(message) {
        clearPrivateData();

        hideMainSections();

        setText(
            dom.errorMessage,
            message ||
            'Không thể tải dữ liệu. Vui lòng thử lại.'
        );

        setHidden(dom.error, false);
    }

    // 11. Clear customer information

    function clearPrivateData() {
        closeDetailsDialog(false);
        clearDialogData();

        state.customer = null;
        state.authenticated = false;

        state.items = [];
        state.filteredItems = [];

        state.currentPage = 1;
        state.total = 0;
        state.totalPages = 0;

        state.search = '';
        state.statusFilter = 'all';
        state.lastUpdated = null;

        dom.search.value = '';
        dom.statusFilter.value = 'all';

        setText(dom.customerName, '');
        setText(dom.total, '—');
        setText(dom.upcoming, '—');
        setText(dom.completed, '—');
        setText(dom.resultCount, '');
        setText(dom.lastUpdated, '—');
        setText(dom.pageSummary, '');

        dom.list.replaceChildren();
        dom.pageNumbers.replaceChildren();

        setHidden(dom.empty, true);
        setHidden(dom.noResults, true);
        setHidden(dom.pagination, true);

        hideMessage();
        hideToast();
    }

    // 12. Loading control

    function setLoading(loading) {
        state.loading = Boolean(loading);

        dom.content.setAttribute(
            'aria-busy',
            String(state.loading)
        );

        dom.refresh.disabled = state.loading;
        dom.retry.disabled = state.loading;
        dom.search.disabled = state.loading;
        dom.statusFilter.disabled = state.loading;
        dom.clearFilters.disabled = state.loading;
        dom.resetSearch.disabled = state.loading;

        dom.refresh.classList.toggle(
            'is-loading',
            state.loading
        );

        dom.refresh.setAttribute(
            'aria-busy',
            String(state.loading)
        );

        setText(
            dom.refreshText,
            state.loading
                ? 'Đang cập nhật...'
                : 'Cập nhật'
        );

        updatePaginationControls();
    }

    // 13. Feedback messages

    function showMessage(
        message,
        type = 'info'
    ) {
        dom.message.className =
            `history-message history-message-${type}`;

        setText(dom.message, message);

        setHidden(dom.message, false);
    }

    function hideMessage() {
        setText(dom.message, '');

        dom.message.className = 'history-message';

        setHidden(dom.message, true);
    }

    // 14. Toast notification

    function showToast(
        message,
        type = 'success'
    ) {
        if (state.toastTimer !== null) {
            window.clearTimeout(
                state.toastTimer
            );
        }

        dom.toast.className =
            `history-toast is-${type}`;

        setText(dom.toast, message);

        setHidden(dom.toast, false);

        state.toastTimer = window.setTimeout(
            () => {
                hideToast();
            },
            CONFIG.TOAST_DURATION
        );
    }

    function hideToast() {
        if (state.toastTimer !== null) {
            window.clearTimeout(
                state.toastTimer
            );

            state.toastTimer = null;
        }

        setText(dom.toast, '');

        setHidden(dom.toast, true);
    }

    // 15. Retrieve customer session

    async function getCustomerSession(signal) {
        const result =
            await window.TableFlowAPI.request(
                CONFIG.SESSION_API,
                {
                    method: 'GET',
                    cache: 'no-store',
                    timeout: CONFIG.REQUEST_TIMEOUT,
                    signal
                }
            );

        return validateSessionResponse(result);
    }

    // 16. Retrieve reservation history

    async function getReservationHistory(
        page,
        signal
    ) {
        const result =
            await window.TableFlowAPI.request(
                CONFIG.HISTORY_API,
                {
                    method: 'GET',
                    query: {
                        page,
                        limit: CONFIG.PAGE_SIZE
                    },
                    cache: 'no-store',
                    timeout: CONFIG.REQUEST_TIMEOUT,
                    signal
                }
            );

        return validateHistoryResponse(
            result,
            page
        );
    }

    // 17. Request lifecycle management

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

    // 18. API error handling

    function getErrorMessage(error) {
        const status = Number(
            error?.status || 0
        );

        const code = error?.code || '';

        if (
            status === 401 ||
            code === 'UNAUTHENTICATED'
        ) {
            return (
                'Phiên đăng nhập đã hết hạn. ' +
                'Vui lòng đăng nhập lại.'
            );
        }

        if (status === 403) {
            return (
                'Bạn không có quyền truy cập ' +
                'lịch sử đặt bàn.'
            );
        }

        if (status === 429) {
            return (
                'Có quá nhiều yêu cầu. ' +
                'Vui lòng thử lại sau.'
            );
        }

        if (status === 422) {
            return (
                'Thông tin yêu cầu không hợp lệ. ' +
                'Vui lòng tải lại trang.'
            );
        }

        if (status >= 500) {
            return (
                'Máy chủ đang gặp sự cố. ' +
                'Vui lòng thử lại sau.'
            );
        }

        if (
            code === 'TIMEOUT' ||
            code === 'NETWORK_ERROR' ||
            error?.name === 'AbortError'
        ) {
            return (
                'Không thể kết nối với máy chủ. ' +
                'Vui lòng kiểm tra kết nối và thử lại.'
            );
        }

        return (
            'Không thể tải lịch sử đặt bàn. ' +
            'Vui lòng thử lại.'
        );
    }

    function handleRequestError(error) {
        const status = Number(
            error?.status || 0
        );

        const code = error?.code || '';

        if (
            status === 401 ||
            code === 'UNAUTHENTICATED'
        ) {
            showAuthRequiredState();

            return;
        }

        console.error(
            'Reservation history request failed:',
            code || error?.name || 'UNKNOWN_ERROR'
        );

        showErrorState(
            getErrorMessage(error)
        );
    }

    // 19. Load reservation history

    async function loadHistory(
        requestedPage = 1
    ) {
        if (
            !isPositiveInteger(requestedPage) ||
            requestedPage > CONFIG.MAX_PAGE
        ) {
            return;
        }

        const previousCustomerId =
            state.customer?.id ?? null;

        const previousPage =
            state.currentPage;

        const context = createRequestContext();

        setLoading(true);
        showLoadingState();

        closeDetailsDialog(false);
        clearDialogData();
        hideToast();
        hideMessage();

        dom.list.replaceChildren();
        dom.pageNumbers.replaceChildren();

        state.items = [];
        state.filteredItems = [];

        try {
            const session =
                await getCustomerSession(
                    context.signal
                );

            if (!isCurrentRequest(context)) {
                return;
            }

            if (!session.authenticated) {
                showAuthRequiredState();

                return;
            }

            const customerChanged =
                previousCustomerId !== null &&
                previousCustomerId !== session.customer.id;

            if (customerChanged) {
                clearPrivateData();

                requestedPage = 1;
            }

            state.customer = session.customer;
            state.authenticated = true;

            let result =
                await getReservationHistory(
                    requestedPage,
                    context.signal
                );

            if (!isCurrentRequest(context)) {
                return;
            }

            const availablePages =
                result.pagination.total_pages;

            // Recover when the requested page no longer exists.

            if (
                availablePages > 0 &&
                requestedPage > availablePages
            ) {
                requestedPage = availablePages;

                result =
                    await getReservationHistory(
                        requestedPage,
                        context.signal
                    );

                if (!isCurrentRequest(context)) {
                    return;
                }
            }

            // Recheck the session before displaying private data.

            const verifiedSession =
                await getCustomerSession(
                    context.signal
                );

            if (!isCurrentRequest(context)) {
                return;
            }

            if (!verifiedSession.authenticated) {
                showAuthRequiredState();

                return;
            }

            if (
                verifiedSession.customer.id !==
                session.customer.id
            ) {
                clearPrivateData();

                showErrorState(
                    'Tài khoản đã thay đổi trong lúc tải dữ liệu. ' +
                    'Vui lòng thử lại.'
                );

                return;
            }

            state.customer = verifiedSession.customer;

            state.authenticated = true;
            state.items = result.items;

            state.total = result.pagination.total;

            state.totalPages =
                result.pagination.total_pages;

            state.currentPage =
                state.totalPages === 0
                    ? 1
                    : result.pagination.page;

            state.pageSize =
                result.pagination.limit;

            state.lastUpdated =
                new Date().toISOString();

            if (
                customerChanged ||
                previousPage !== state.currentPage
            ) {
                resetFilterValues();
            }

            renderCustomerInformation();
            renderStatistics();
            renderLastUpdated();

            applyFilters();
            renderPagination();

            showContentState();

        } catch (error) {
            if (!isCurrentRequest(context)) {
                return;
            }

            handleRequestError(error);

        } finally {
            if (isCurrentRequest(context)) {
                state.controller = null;

                setLoading(false);
            }
        }
    }

    // 20. Render customer information

    function renderCustomerInformation() {
        if (!state.customer) {
            return;
        }

        setText(
            dom.customerName,
            state.customer.full_name
        );
    }

    // 21. Render reservation statistics

    function renderStatistics() {
        const upcoming = state.items.filter(
            isUpcomingReservation
        ).length;

        const completed = state.items.filter(
            item => item.status === 'completed'
        ).length;

        setText(
            dom.total,
            formatNumber(state.total)
        );

        setText(
            dom.upcoming,
            formatNumber(upcoming)
        );

        setText(
            dom.completed,
            formatNumber(completed)
        );
    }

    // 22. Render last updated time

    function renderLastUpdated() {
        if (!state.lastUpdated) {
            setText(dom.lastUpdated, '—');

            return;
        }

        setText(
            dom.lastUpdated,
            formatDateTime(state.lastUpdated)
        );
    }

    // 23. Create reservation card

    function createReservationCard(reservation) {
        const fragment =
            dom.cardTemplate.content.cloneNode(true);

        const card = fragment.querySelector(
            '.history-card'
        );

        if (!card) {
            throw new Error(
                'Reservation card template is invalid.'
            );
        }

        const code = card.querySelector(
            '.history-card-code'
        );

        const status = card.querySelector(
            '.history-card-status'
        );

        const branchName = card.querySelector(
            '.history-card-branch-name'
        );

        const city = card.querySelector(
            '.history-card-city'
        );

        const date = card.querySelector(
            '.history-card-date'
        );

        const time = card.querySelector(
            '.history-card-time'
        );

        const area = card.querySelector(
            '.history-card-area'
        );

        const table = card.querySelector(
            '.history-card-table'
        );

        const party = card.querySelector(
            '.history-card-party'
        );

        const copyButton = card.querySelector(
            '.history-card-copy'
        );

        const detailsButton = card.querySelector(
            '.history-card-details'
        );

        card.dataset.reservationId =
            String(reservation.id);

        setText(
            code,
            reservation.reservation_code
        );

        applyStatus(
            status,
            reservation.status
        );

        setText(
            branchName,
            reservation.branch_name
        );

        setText(
            city,
            reservation.city
        );

        setText(
            date,
            formatDate(reservation.start_at)
        );

        setText(
            time,
            formatTimeRange(
                reservation.start_at,
                reservation.end_at
            )
        );

        setText(
            area,
            reservation.area_name
        );

        setText(
            table,
            reservation.table_number
        );

        setText(
            party,
            `${reservation.party_size} khách`
        );

        if (copyButton) {
            copyButton.setAttribute(
                'aria-label',
                `Sao chép mã ${reservation.reservation_code}`
            );

            copyButton.addEventListener(
                'click',
                async () => {
                    const current =
                        findReservation(reservation.id);

                    if (!current) {
                        return;
                    }

                    await handleCopyCode(
                        current.reservation_code,
                        false
                    );
                }
            );
        }

        if (detailsButton) {
            detailsButton.setAttribute(
                'aria-label',
                `Xem chi tiết lượt đặt ${reservation.reservation_code}`
            );

            detailsButton.addEventListener(
                'click',
                () => {
                    openDetailsDialog(
                        reservation.id,
                        detailsButton
                    );
                }
            );
        }

        return card;
    }

    // 24. Find a reservation in the current page

    function findReservation(reservationId) {
        if (
            !state.authenticated ||
            state.loading ||
            document.visibilityState !== 'visible'
        ) {
            return null;
        }

        return state.items.find(
            item => item.id === reservationId
        ) || null;
    }

    // 25. Render reservation list

    function renderReservationList() {
        dom.list.replaceChildren();

        setHidden(dom.empty, true);
        setHidden(dom.noResults, true);

        if (state.total === 0) {
            setHidden(dom.empty, false);

            return;
        }

        if (state.filteredItems.length === 0) {
            setHidden(dom.noResults, false);

            return;
        }

        const fragment =
            document.createDocumentFragment();

        state.filteredItems.forEach(
            reservation => {
                fragment.appendChild(
                    createReservationCard(reservation)
                );
            }
        );

        dom.list.appendChild(fragment);
    }

    // 26. Search and filter logic

    function normalizeSearch(value) {
        return String(value || '')
            .trim()
            .toUpperCase();
    }

    function matchesSearch(reservation) {
        if (!state.search) {
            return true;
        }

        return normalizeSearch(
            reservation.reservation_code
        ).includes(state.search);
    }

    function matchesStatus(reservation) {
        if (state.statusFilter === 'all') {
            return true;
        }

        return (
            reservation.status ===
            state.statusFilter
        );
    }

    function applyFilters() {
        state.filteredItems =
            state.items.filter(
                reservation =>
                    matchesSearch(reservation) &&
                    matchesStatus(reservation)
            );

        renderReservationList();
        renderResultCount();
    }

    // 27. Render search result count

    function renderResultCount() {
        if (state.total === 0) {
            setText(
                dom.resultCount,
                'Bạn chưa có lượt đặt bàn nào.'
            );

            return;
        }

        const currentCount =
            state.items.length;

        const filteredCount =
            state.filteredItems.length;

        const hasFilters =
            state.search !== '' ||
            state.statusFilter !== 'all';

        if (hasFilters) {
            setText(
                dom.resultCount,
                `Tìm thấy ${filteredCount}/${currentCount} ` +
                'lượt đặt trong trang hiện tại.'
            );

            return;
        }

        const start = currentCount > 0
            ? (state.currentPage - 1) *
                state.pageSize + 1
            : 0;

        const end = currentCount > 0
            ? start + currentCount - 1
            : 0;

        setText(
            dom.resultCount,
            `Hiển thị ${start}–${end} ` +
            `trong ${formatNumber(state.total)} lượt đặt bàn.`
        );
    }

    // 28. Reset search and status filters

    function resetFilterValues() {
        state.search = '';
        state.statusFilter = 'all';

        dom.search.value = '';
        dom.statusFilter.value = 'all';
    }

    function resetFilters() {
        if (
            state.loading ||
            !state.authenticated
        ) {
            return;
        }

        resetFilterValues();

        hideMessage();

        applyFilters();
    }

    // 29. Generate pagination numbers

    function getVisiblePageNumbers() {
        const totalPages =
            state.totalPages;

        const currentPage =
            state.currentPage;

        if (totalPages <= 7) {
            return Array.from(
                { length: totalPages },
                (_, index) => index + 1
            );
        }

        if (currentPage <= 4) {
            return [
                1,
                2,
                3,
                4,
                5,
                'ellipsis',
                totalPages
            ];
        }

        if (currentPage >= totalPages - 3) {
            return [
                1,
                'ellipsis',
                totalPages - 4,
                totalPages - 3,
                totalPages - 2,
                totalPages - 1,
                totalPages
            ];
        }

        return [
            1,
            'ellipsis',
            currentPage - 1,
            currentPage,
            currentPage + 1,
            'ellipsis',
            totalPages
        ];
    }

    // 30. Render pagination

    function renderPagination() {
        dom.pageNumbers.replaceChildren();

        if (state.totalPages === 0) {
            setHidden(dom.pagination, true);

            return;
        }

        setHidden(dom.pagination, false);

        setText(
            dom.pageSummary,
            `Trang ${state.currentPage} / ` +
            `${state.totalPages} · ` +
            `${formatNumber(state.total)} lượt đặt`
        );

        const pageNumbers =
            getVisiblePageNumbers();

        const fragment =
            document.createDocumentFragment();

        pageNumbers.forEach(page => {
            if (page === 'ellipsis') {
                const ellipsis = createElement(
                    'span',
                    'history-page-ellipsis',
                    '…'
                );

                ellipsis.setAttribute(
                    'aria-hidden',
                    'true'
                );

                fragment.appendChild(ellipsis);

                return;
            }

            const button = createElement(
                'button',
                'history-page-button',
                page
            );

            button.type = 'button';

            button.dataset.page =
                String(page);

            button.setAttribute(
                'aria-label',
                `Trang ${page}`
            );

            if (page === state.currentPage) {
                button.classList.add(
                    'is-active'
                );

                button.setAttribute(
                    'aria-current',
                    'page'
                );

                button.disabled = true;
            }

            button.addEventListener(
                'click',
                () => {
                    goToPage(page);
                }
            );

            fragment.appendChild(button);
        });

        dom.pageNumbers.appendChild(fragment);

        updatePaginationControls();
    }

    // 31. Update pagination controls

    function updatePaginationControls() {
        dom.prevPage.disabled =
            state.loading ||
            state.currentPage <= 1 ||
            state.totalPages === 0;

        dom.nextPage.disabled =
            state.loading ||
            state.currentPage >= state.totalPages ||
            state.totalPages === 0 ||
            state.currentPage >= CONFIG.MAX_PAGE;

        const buttons =
            dom.pageNumbers.querySelectorAll(
                'button[data-page]'
            );

        buttons.forEach(button => {
            const page = Number(
                button.dataset.page
            );

            button.disabled =
                state.loading ||
                page === state.currentPage ||
                page > CONFIG.MAX_PAGE;
        });
    }

    // 32. Navigate to another page

    async function goToPage(page) {
        if (
            state.loading ||
            !state.authenticated ||
            !isPositiveInteger(page) ||
            page > state.totalPages ||
            page > CONFIG.MAX_PAGE ||
            page === state.currentPage
        ) {
            return;
        }

        await loadHistory(page);

        if (
            state.authenticated &&
            !state.loading &&
            !dom.content.hidden
        ) {
            dom.listTitle.scrollIntoView({
                behavior: 'auto',
                block: 'start'
            });
        }
    }

    // 33. Render reservation details

    function renderReservationDetails(reservation) {
        applyStatus(
            dom.detailStatus,
            reservation.status
        );

        setText(
            dom.detailCode,
            reservation.reservation_code
        );

        setText(
            dom.detailCustomer,
            reservation.customer_name
        );

        setText(
            dom.detailPhone,
            reservation.phone
        );

        setText(
            dom.detailBranch,
            reservation.branch_name
        );

        setText(
            dom.detailCity,
            reservation.city
        );

        setText(
            dom.detailArea,
            reservation.area_name
        );

        setText(
            dom.detailTable,
            reservation.table_number
        );

        setText(
            dom.detailParty,
            `${reservation.party_size} khách`
        );

        setText(
            dom.detailDate,
            formatDate(reservation.start_at)
        );

        setText(
            dom.detailTime,
            formatTimeRange(
                reservation.start_at,
                reservation.end_at
            )
        );

        setText(
            dom.detailCreated,
            formatDateTime(reservation.created_at)
        );

        setText(
            dom.detailUpdated,
            formatDateTime(reservation.updated_at)
        );

        const note =
            isNonEmptyString(reservation.note)
                ? reservation.note
                : 'Không có ghi chú.';

        setText(
            dom.detailNote,
            note
        );
    }

    // 34. Open reservation details dialog

    function openDetailsDialog(
        reservationId,
        trigger = null
    ) {
        const reservation =
            findReservation(reservationId);

        if (!reservation) {
            showToast(
                'Không tìm thấy thông tin lượt đặt.',
                'error'
            );

            return;
        }

        if (
            typeof dom.dialog.showModal !==
            'function'
        ) {
            showMessage(
                'Trình duyệt chưa hỗ trợ cửa sổ chi tiết.',
                'warning'
            );

            return;
        }

        state.selectedReservation =
            reservation.id;

        state.lastDialogTrigger =
            trigger;

        hideDialogMessage();

        renderReservationDetails(reservation);

        if (!dom.dialog.open) {
            dom.dialog.showModal();
        }

        dom.closeDialog.focus();
    }

    // 35. Clear reservation details

    function clearDialogData() {
        state.selectedReservation = null;

        const detailElements = [
            dom.detailStatus,
            dom.detailCode,
            dom.detailCustomer,
            dom.detailPhone,
            dom.detailBranch,
            dom.detailCity,
            dom.detailArea,
            dom.detailTable,
            dom.detailParty,
            dom.detailDate,
            dom.detailTime,
            dom.detailCreated,
            dom.detailUpdated,
            dom.detailNote
        ];

        detailElements.forEach(element => {
            setText(element, '');
        });

        delete dom.detailStatus.dataset.status;

        hideDialogMessage();
    }

    // 36. Close reservation details dialog

    function closeDetailsDialog(
        restoreFocus = true
    ) {
        if (!dom.dialog) {
            return;
        }

        if (!restoreFocus) {
            state.lastDialogTrigger = null;
        }

        if (dom.dialog.open) {
            dom.dialog.close();
        }

        clearDialogData();

        if (
            restoreFocus &&
            state.lastDialogTrigger &&
            state.lastDialogTrigger.isConnected &&
            !dom.content.hidden
        ) {
            state.lastDialogTrigger.focus();
        }

        state.lastDialogTrigger = null;
    }

    // 37. Dialog feedback messages

    function showDialogMessage(
        message,
        type = 'success'
    ) {
        dom.dialogMessage.className =
            `history-dialog-message is-${type}`;

        setText(
            dom.dialogMessage,
            message
        );

        setHidden(
            dom.dialogMessage,
            false
        );
    }

    function hideDialogMessage() {
        setText(
            dom.dialogMessage,
            ''
        );

        dom.dialogMessage.className =
            'history-dialog-message';

        setHidden(
            dom.dialogMessage,
            true
        );
    }

    // 38. Clipboard fallback

    function copyUsingFallback(text) {
        const activeElement =
            document.activeElement;

        const textarea =
            document.createElement('textarea');

        textarea.value = text;

        textarea.setAttribute(
            'readonly',
            ''
        );

        textarea.style.position = 'fixed';
        textarea.style.left = '-9999px';
        textarea.style.top = '0';
        textarea.style.opacity = '0';

        const container = dom.dialog.open
            ? dom.dialog
            : document.body;

        container.appendChild(textarea);

        textarea.focus();
        textarea.select();

        let copied = false;

        try {
            copied =
                document.execCommand('copy');

        } finally {
            textarea.remove();

            if (
                activeElement &&
                activeElement.isConnected
            ) {
                activeElement.focus();
            }
        }

        return copied;
    }

    // 39. Copy reservation code

    async function copyReservationCode(code) {
        if (!isNonEmptyString(code)) {
            throw new Error(
                'Reservation code is empty.'
            );
        }

        if (
            navigator.clipboard &&
            window.isSecureContext
        ) {
            try {
                await navigator.clipboard.writeText(
                    code
                );

                return true;

            } catch {
                // Try the fallback clipboard method.
            }
        }

        if (copyUsingFallback(code)) {
            return true;
        }

        throw new Error(
            'Clipboard is unavailable.'
        );
    }

    // 40. Handle copy action

    async function handleCopyCode(
        code,
        insideDialog = false
    ) {
        if (
            !state.authenticated ||
            state.loading
        ) {
            return;
        }

        const requestId =
            state.requestId;

        const customerId =
            state.customer?.id;

        try {
            await copyReservationCode(code);

            if (
                requestId !== state.requestId ||
                customerId !== state.customer?.id ||
                !state.authenticated
            ) {
                return;
            }

            if (
                insideDialog &&
                dom.dialog.open
            ) {
                showDialogMessage(
                    'Đã sao chép mã đặt bàn.',
                    'success'
                );
            } else {
                showToast(
                    'Đã sao chép mã đặt bàn.',
                    'success'
                );
            }

        } catch {
            if (
                requestId !== state.requestId ||
                customerId !== state.customer?.id ||
                !state.authenticated
            ) {
                return;
            }

            const message =
                'Không thể sao chép tự động. ' +
                'Vui lòng chọn và sao chép mã thủ công.';

            if (
                insideDialog &&
                dom.dialog.open
            ) {
                showDialogMessage(
                    message,
                    'error'
                );
            } else {
                showToast(
                    message,
                    'error'
                );
            }
        }
    }

    // 41. Refresh reservation history

    async function refreshHistory() {
        if (state.loading) {
            return;
        }

        const page = state.currentPage;

        await loadHistory(page);

        if (
            state.authenticated &&
            !state.loading &&
            !dom.content.hidden
        ) {
            showToast(
                'Đã cập nhật lịch sử đặt bàn.',
                'success'
            );
        }
    }

    // 42. Search event listeners

    function bindSearchEvents() {
        dom.search.addEventListener(
            'input',
            () => {
                if (
                    state.loading ||
                    !state.authenticated
                ) {
                    return;
                }

                state.search = normalizeSearch(
                    dom.search.value
                );

                applyFilters();
            }
        );

        dom.statusFilter.addEventListener(
            'change',
            () => {
                if (
                    state.loading ||
                    !state.authenticated
                ) {
                    return;
                }

                const value =
                    dom.statusFilter.value;

                state.statusFilter =
                    VALID_STATUSES.has(value)
                        ? value
                        : 'all';

                applyFilters();
            }
        );

        dom.clearFilters.addEventListener(
            'click',
            resetFilters
        );

        dom.resetSearch.addEventListener(
            'click',
            () => {
                resetFilters();

                dom.search.focus();
            }
        );
    }

    // 43. Pagination event listeners

    function bindPaginationEvents() {
        dom.prevPage.addEventListener(
            'click',
            () => {
                goToPage(
                    state.currentPage - 1
                );
            }
        );

        dom.nextPage.addEventListener(
            'click',
            () => {
                goToPage(
                    state.currentPage + 1
                );
            }
        );
    }

    // 44. Dialog event listeners

    function bindDialogEvents() {
        dom.closeDialog.addEventListener(
            'click',
            () => {
                closeDetailsDialog();
            }
        );

        dom.detailClose.addEventListener(
            'click',
            () => {
                closeDetailsDialog();
            }
        );

        dom.detailCopy.addEventListener(
            'click',
            async () => {
                const reservation =
                    findReservation(
                        state.selectedReservation
                    );

                if (!reservation) {
                    showDialogMessage(
                        'Thông tin lượt đặt không còn khả dụng.',
                        'error'
                    );

                    return;
                }

                await handleCopyCode(
                    reservation.reservation_code,
                    true
                );
            }
        );

        dom.dialog.addEventListener(
            'cancel',
            event => {
                event.preventDefault();

                closeDetailsDialog();
            }
        );

        dom.dialog.addEventListener(
            'click',
            event => {
                if (event.target !== dom.dialog) {
                    return;
                }

                const rect =
                    dom.dialog.getBoundingClientRect();

                const clickedOutside =
                    event.clientX < rect.left ||
                    event.clientX > rect.right ||
                    event.clientY < rect.top ||
                    event.clientY > rect.bottom;

                if (clickedOutside) {
                    closeDetailsDialog();
                }
            }
        );

        dom.dialog.addEventListener(
            'close',
            () => {
                if (!dom.dialog.open) {
                    clearDialogData();
                }
            }
        );
    }

    // 45. Refresh and retry event listeners

    function bindRefreshEvents() {
        dom.refresh.addEventListener(
            'click',
            refreshHistory
        );

        dom.retry.addEventListener(
            'click',
            () => {
                loadHistory(1);
            }
        );
    }

    // 46. Hide private data when leaving the page

    function suspendHistoryPage() {
        ++state.requestId;

        cancelActiveRequest();

        closeDetailsDialog(false);
        clearDialogData();
        hideToast();

        setHidden(dom.content, true);

        state.items = [];
        state.filteredItems = [];

        dom.list.replaceChildren();
        dom.pageNumbers.replaceChildren();

        setText(dom.customerName, '');
        setText(dom.total, '—');
        setText(dom.upcoming, '—');
        setText(dom.completed, '—');
        setText(dom.resultCount, '');
        setText(dom.lastUpdated, '—');

        setLoading(false);
    }

    // 47. Browser lifecycle events

    function bindBrowserEvents() {
        document.addEventListener(
            'visibilitychange',
            () => {
                if (
                    document.visibilityState ===
                    'hidden'
                ) {
                    suspendHistoryPage();

                    return;
                }

                if (
                    document.visibilityState ===
                    'visible' &&
                    !state.loading
                ) {
                    loadHistory(
                        state.currentPage
                    );
                }
            }
        );

        window.addEventListener(
            'pagehide',
            () => {
                suspendHistoryPage();
            }
        );

        window.addEventListener(
            'pageshow',
            event => {
                if (
                    event.persisted &&
                    document.visibilityState === 'visible'
                ) {
                    loadHistory(
                        state.currentPage
                    );
                }
            }
        );
    }

    // 48. Register application events

    function bindEvents() {
        bindSearchEvents();
        bindPaginationEvents();
        bindDialogEvents();
        bindRefreshEvents();
        bindBrowserEvents();
    }

    // 49. Initialize reservation history

    function initialize() {
        if (state.initialized) {
            return;
        }

        if (!initializeDOM()) {
            const loading =
                byId('history-loading');

            const error =
                byId('history-error');

            const errorMessage =
                byId('history-error-message');

            if (loading) {
                loading.hidden = true;
            }

            if (errorMessage) {
                errorMessage.textContent =
                    'Cấu trúc giao diện không hợp lệ. ' +
                    'Vui lòng kiểm tra lại file PHP.';
            }

            if (error) {
                error.hidden = false;
            }

            const retry = byId('history-retry');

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

        loadHistory(1);
    }

    // 50. Start application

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