"use strict";

(() => {

    /* ==========================================================
       1. CONFIGURATION
       ========================================================== */

    const CONFIG = Object.freeze({
        FILTERS_API: "customer/menu-filters.php",
        MENU_API: "customer/menu.php",

        REQUEST_TIMEOUT: 10000,
        SEARCH_DEBOUNCE: 350,

        MIN_BUDGET: 1,
        MAX_BUDGET: 100000000,

        MIN_PARTY_SIZE: 1,
        MAX_PARTY_SIZE: 8,

        VIP_RATE: 5,

        CATEGORY: {
            APPETIZER: "Khai vị",
            MAIN: "Món chính",
            DESSERT: "Tráng miệng",
            DRINK: "Nước uống"
        }
    });


    /* ==========================================================
       2. DOM ELEMENTS
       ========================================================== */

    const $ = (id) => document.getElementById(id);

    const DOM = {

        // Menu filters

        filterForm: $("menu-filter-form"),
        filterFields: $("menu-filter-fields"),

        search: $("menu-search"),
        categoryFilter: $("category-filter"),
        cuisineFilter: $("cuisine-filter"),

        applyFilters: $("apply-menu-filters"),
        resetFilters: $("reset-menu-filters"),
        filterMessage: $("filter-message"),

        // Menu exploration

        resultCount: $("menu-result-count"),
        refreshMenu: $("refresh-menu"),

        menuLoading: $("menu-loading"),
        menuMessage: $("menu-message"),
        menuRetry: $("menu-retry"),

        menuEmpty: $("menu-empty"),
        emptyReset: $("empty-reset-filters"),

        menuGrid: $("menu-grid"),
        menuTemplate: $("menu-item-template"),

        // Smart Menu form

        smartForm: $("smart-menu-form"),
        smartFields: $("smart-menu-fields"),

        budget: $("smart-budget"),
        partySize: $("smart-party-size"),
        smartCuisine: $("smart-cuisine"),
        smartArea: $("smart-area"),

        budgetError: $("smart-budget-error"),
        partyError: $("smart-party-error"),
        areaError: $("smart-area-error"),

        vipNotice: $("smart-vip-notice"),

        generateButton: $("generate-smart-menu"),
        resetSmart: $("reset-smart-menu"),

        smartSpinner: $("smart-spinner"),
        smartSubmitText: $("smart-submit-text"),
        smartMessage: $("smart-message"),

        // Smart Menu result

        smartResult: $("smart-result"),
        smartResultTitle: $("smart-result-title"),

        smartResultDescription:
            $("smart-result-description"),

        budgetStatus: $("smart-budget-status"),

        resultParty: $("smart-result-party"),
        resultCuisine: $("smart-result-cuisine"),
        resultArea: $("smart-result-area"),
        resultBudget: $("smart-result-budget"),

        smartItemsBody: $("smart-items-body"),

        subtotal: $("smart-subtotal"),
        vipLabel: $("smart-vip-label"),
        vipFee: $("smart-vip-fee"),
        total: $("smart-total"),
        perPerson: $("smart-per-person"),
        remaining: $("smart-remaining"),

        usageLabel: $("budget-usage-label"),
        usageProgress: $("budget-usage-progress"),

        recommendationReasons:
            $("smart-recommendation-reasons"),

        editPreferences: $("edit-smart-preferences")
    };


    /* ==========================================================
       3. APPLICATION STATE
       ========================================================== */

    const state = {

        categories: [],
        cuisines: [],

        menuItems: [],

        filtersLoaded: false,
        filtersLoading: false,

        menuLoading: false,
        smartLoading: false,

        menuRequestId: 0,
        smartRequestId: 0,

        searchTimer: null,

        smartResult: null
    };


    /* ==========================================================
       4. GENERAL UTILITIES
       ========================================================== */

    const currencyFormatter = new Intl.NumberFormat(
        "vi-VN",
        {
            style: "currency",
            currency: "VND",
            maximumFractionDigits: 0
        }
    );


    function formatCurrency(value) {

        return currencyFormatter.format(value);
    }


    function setText(element, value) {

        if (!element) {
            return;
        }

        element.textContent =
            value === null || value === undefined
                ? ""
                : String(value);
    }


    function showMessage(element, message, type = "info") {

        element.className = `message ${type}`;

        setText(element, message);

        element.hidden = false;
    }


    function hideMessage(element) {

        element.hidden = true;

        setText(element, "");
    }


    function normalizeText(value) {

        return String(value ?? "")
            .trim()
            .normalize("NFC")
            .toLocaleLowerCase("vi-VN");
    }


    function isPositiveInteger(value) {

        return Number.isSafeInteger(value) && value > 0;
    }


    function getApiErrorMessage(error) {

        if (navigator.onLine === false) {

            return "Không có kết nối mạng. Vui lòng kiểm tra Internet và thử lại.";
        }

        const status = Number(error?.status || 0);

        if (status === 422) {

            return "Thông tin gửi lên không hợp lệ. Vui lòng kiểm tra lại.";
        }

        if (status === 429) {

            return "Bạn đang gửi quá nhiều yêu cầu. Vui lòng thử lại sau.";
        }

        if (status >= 500) {

            return "Máy chủ đang gặp sự cố. Vui lòng thử lại sau.";
        }

        if (
            error?.name === "AbortError" ||
            error?.code === "TIMEOUT" ||
            error?.code === "REQUEST_TIMEOUT"
        ) {

            return "Yêu cầu mất quá nhiều thời gian. Vui lòng thử lại.";
        }

        return "Không thể tải dữ liệu thực đơn. Vui lòng thử lại.";
    }


    /* ==========================================================
       5. API RESPONSE VALIDATION
       ========================================================== */

    function validateFilterList(items) {

        if (!Array.isArray(items)) {

            throw new Error("Invalid filter response.");
        }

        const seenIds = new Set();

        return items.map((item) => {

            if (
                !item ||
                !isPositiveInteger(item.id) ||
                typeof item.name !== "string" ||
                item.name.trim() === "" ||
                item.is_active !== true ||
                seenIds.has(item.id)
            ) {

                throw new Error("Invalid filter item.");
            }

            seenIds.add(item.id);

            return {
                id: item.id,
                name: item.name,
                is_active: true
            };
        });
    }


    function validateFiltersResponse(data) {

        if (
            !data ||
            typeof data !== "object" ||
            Array.isArray(data)
        ) {

            throw new Error("Invalid menu filters response.");
        }

        return {

            categories:
                validateFilterList(data.categories),

            cuisines:
                validateFilterList(data.cuisines)
        };
    }


    function validateMenuItem(item) {

        if (
            !item ||
            typeof item !== "object" ||
            !isPositiveInteger(item.id) ||
            !isPositiveInteger(item.category_id) ||
            !isPositiveInteger(item.cuisine_id) ||
            typeof item.name !== "string" ||
            item.name.trim() === "" ||
            typeof item.category_name !== "string" ||
            typeof item.cuisine_name !== "string" ||
            !Number.isSafeInteger(item.price) ||
            item.price < 0 ||
            item.is_available !== true
        ) {

            throw new Error("Invalid menu item.");
        }

        if (
            item.description !== null &&
            typeof item.description !== "string"
        ) {

            throw new Error("Invalid menu description.");
        }

        if (
            item.image_url !== null &&
            typeof item.image_url !== "string"
        ) {

            throw new Error("Invalid menu image URL.");
        }

        return {

            id: item.id,

            category_id: item.category_id,
            category_name: item.category_name,

            cuisine_id: item.cuisine_id,
            cuisine_name: item.cuisine_name,

            name: item.name,

            description: item.description ?? "",

            price: item.price,

            image_url: item.image_url,

            is_available: true
        };
    }


    function validateMenuResponse(data) {

        if (!Array.isArray(data)) {

            throw new Error("Invalid menu response.");
        }

        const seenIds = new Set();

        return data.map((item) => {

            const validated = validateMenuItem(item);

            if (seenIds.has(validated.id)) {

                throw new Error("Duplicate menu item.");
            }

            seenIds.add(validated.id);

            return validated;
        });
    }


    /* ==========================================================
       6. FORM AND BUTTON CONTROLS
       ========================================================== */

    function updateControls() {

        DOM.filterFields.disabled =
            !state.filtersLoaded ||
            state.filtersLoading;

        DOM.refreshMenu.disabled =
            state.filtersLoading ||
            state.menuLoading;

        DOM.applyFilters.disabled =
            !state.filtersLoaded ||
            state.filtersLoading;

        DOM.smartFields.disabled =
            !state.filtersLoaded ||
            state.smartLoading;

        DOM.generateButton.disabled =
            !state.filtersLoaded ||
            state.smartLoading;

        DOM.resetSmart.disabled =
            state.smartLoading;

        DOM.smartSpinner.hidden =
            !state.smartLoading;

        DOM.smartForm.setAttribute(
            "aria-busy",
            String(state.smartLoading)
        );

        setText(
            DOM.smartSubmitText,
            state.smartLoading
                ? "Đang tạo gợi ý..."
                : "Gợi ý thực đơn"
        );
    }


    function populateSelect(
        select,
        items,
        placeholder,
        preserveValue = true
    ) {

        const previousValue =
            preserveValue ? select.value : "";

        select.replaceChildren();

        const defaultOption =
            document.createElement("option");

        defaultOption.value = "";
        defaultOption.textContent = placeholder;

        select.appendChild(defaultOption);

        items.forEach((item) => {

            const option =
                document.createElement("option");

            option.value = String(item.id);

            option.textContent = item.name;

            select.appendChild(option);
        });

        const stillExists = items.some(
            (item) =>
                String(item.id) === previousValue
        );

        select.value =
            stillExists ? previousValue : "";
    }


    /* ==========================================================
       7. LOAD MENU FILTERS
       ========================================================== */

    async function loadMenuFilters() {

        if (state.filtersLoading) {

            return false;
        }

        state.filtersLoading = true;
        state.filtersLoaded = false;

        updateControls();

        hideMessage(DOM.filterMessage);

        try {

            const response =
                await TableFlowAPI.get(
                    CONFIG.FILTERS_API,
                    {},
                    {
                        timeout: CONFIG.REQUEST_TIMEOUT
                    }
                );

            const data =
                validateFiltersResponse(response);

            state.categories = data.categories;
            state.cuisines = data.cuisines;

            populateSelect(
                DOM.categoryFilter,
                state.categories,
                "Tất cả danh mục"
            );

            populateSelect(
                DOM.cuisineFilter,
                state.cuisines,
                "Tất cả nền ẩm thực"
            );

            populateSelect(
                DOM.smartCuisine,
                state.cuisines,
                "Tất cả nền ẩm thực"
            );

            state.filtersLoaded = true;

            return true;

        } catch (error) {

            state.filtersLoaded = false;

            showMessage(
                DOM.filterMessage,
                getApiErrorMessage(error),
                "error"
            );

            return false;

        } finally {

            state.filtersLoading = false;

            updateControls();
        }
    }


    /* ==========================================================
       8. MENU QUERY PARAMETERS
       ========================================================== */

    function getMenuQuery() {

        const query = {};

        const category =
            DOM.categoryFilter.value;

        const cuisine =
            DOM.cuisineFilter.value;

        const search =
            DOM.search.value.trim();

        if (
            category &&
            state.categories.some(
                (item) =>
                    String(item.id) === category
            )
        ) {

            query.category_id = Number(category);
        }

        if (
            cuisine &&
            state.cuisines.some(
                (item) =>
                    String(item.id) === cuisine
            )
        ) {

            query.cuisine_id = Number(cuisine);
        }

        if (search !== "") {

            query.q = search.slice(0, 150);
        }

        return query;
    }


    /* ==========================================================
       9. MENU LOADING STATE
       ========================================================== */

    function setMenuLoading(isLoading) {

        state.menuLoading = isLoading;

        DOM.menuLoading.hidden = !isLoading;

        DOM.menuGrid.setAttribute(
            "aria-busy",
            String(isLoading)
        );

        if (isLoading) {

            DOM.menuGrid.hidden = true;
            DOM.menuEmpty.hidden = true;
            DOM.menuRetry.hidden = true;

            hideMessage(DOM.menuMessage);

            setText(
                DOM.resultCount,
                "Đang tải thực đơn..."
            );
        }

        updateControls();
    }


    /* ==========================================================
       10. SAFE IMAGE URL RESOLUTION
       ========================================================== */

    function resolveMenuImageUrl(rawUrl) {

        if (
            typeof rawUrl !== "string" ||
            rawUrl.trim() === ""
        ) {

            return null;
        }

        const value = rawUrl.trim();

        try {

            const publicRoot =
                new URL("../", window.location.href);

            const assetRoot =
                new URL("assets/", publicRoot);

            const candidate =
                new URL(value, publicRoot);

            if (
                candidate.protocol !== "http:" &&
                candidate.protocol !== "https:"
            ) {

                return null;
            }

            if (
                candidate.origin !==
                window.location.origin
            ) {

                return null;
            }

            if (
                !candidate.pathname.startsWith(
                    assetRoot.pathname
                )
            ) {

                return null;
            }

            if (
                candidate.username ||
                candidate.password
            ) {

                return null;
            }

            return candidate.href;

        } catch {

            return null;
        }
    }


    function renderMenuImage(image, placeholder, rawUrl) {

        const imageUrl =
            resolveMenuImageUrl(rawUrl);

        image.hidden = true;
        placeholder.hidden = false;

        if (!imageUrl) {

            return;
        }

        image.addEventListener(
            "error",
            () => {

                image.hidden = true;

                placeholder.hidden = false;
            },
            {
                once: true
            }
        );

        // Show the image element for native lazy loading.

        image.hidden = false;

        image.src = imageUrl;

        placeholder.hidden = true;
    }


    /* ==========================================================
       11. MENU ITEM RENDERING
       ========================================================== */

    function createMenuCard(item) {

        const fragment =
            DOM.menuTemplate.content.cloneNode(true);

        const card = fragment.querySelector(
            ".menu-item-card"
        );

        card.dataset.menuItemId =
            String(item.id);

        card.dataset.categoryId =
            String(item.category_id);

        card.dataset.cuisineId =
            String(item.cuisine_id);

        setText(
            card.querySelector(".menu-item-category"),
            item.category_name
        );

        setText(
            card.querySelector(".menu-item-cuisine"),
            item.cuisine_name
        );

        setText(
            card.querySelector(".menu-item-name"),
            item.name
        );

        setText(
            card.querySelector(".menu-item-description"),
            item.description ||
            "Món ăn tại nhà hàng TableFlow."
        );

        setText(
            card.querySelector(".menu-item-price"),
            formatCurrency(item.price)
        );

        setText(
            card.querySelector(".menu-item-availability"),
            "Đang phục vụ"
        );

        const image = card.querySelector(".menu-item-image");
        image.alt = item.name;
        renderMenuImage(image, card.querySelector(".menu-item-placeholder"), item.image_url);

        if (window.TableFlowMenuCart) {
            window.TableFlowMenuCart.attachItemButton(card, item);
        }

        return fragment;
    }


    function renderMenuItems(items) {

        DOM.menuGrid.replaceChildren();

        if (items.length === 0) {

            DOM.menuGrid.hidden = true;

            DOM.menuEmpty.hidden = false;

            setText(
                DOM.resultCount,
                "Tìm thấy 0 món ăn"
            );

            return;
        }

        const fragment =
            document.createDocumentFragment();

        items.forEach((item) => {

            fragment.appendChild(
                createMenuCard(item)
            );
        });

        DOM.menuGrid.appendChild(fragment);

        DOM.menuEmpty.hidden = true;
        DOM.menuGrid.hidden = false;

        setText(
            DOM.resultCount,
            `Tìm thấy ${items.length} món ăn đang phục vụ`
        );
    }


    /* ==========================================================
       12. FETCH MENU ITEMS
       ========================================================== */

    async function loadMenuItems() {

        if (!state.filtersLoaded) {

            return;
        }

        const requestId =
            ++state.menuRequestId;

        const query =
            getMenuQuery();

        setMenuLoading(true);

        try {

            const response =
                await TableFlowAPI.get(
                    CONFIG.MENU_API,
                    query,
                    {
                        timeout: CONFIG.REQUEST_TIMEOUT
                    }
                );

            // Ignore responses from older requests.

            if (
                requestId !== state.menuRequestId
            ) {

                return;
            }

            const items =
                validateMenuResponse(response);

            state.menuItems = items;

            renderMenuItems(items);

        } catch (error) {

            if (
                requestId !== state.menuRequestId
            ) {

                return;
            }

            state.menuItems = [];

            DOM.menuGrid.replaceChildren();

            DOM.menuGrid.hidden = true;
            DOM.menuEmpty.hidden = true;

            DOM.menuRetry.hidden = false;

            setText(
                DOM.resultCount,
                "Không thể tải thực đơn"
            );

            showMessage(
                DOM.menuMessage,
                getApiErrorMessage(error),
                "error"
            );

        } finally {

            if (
                requestId === state.menuRequestId
            ) {

                setMenuLoading(false);
            }
        }
    }


    /* ==========================================================
       13. MENU FILTER EVENTS
       ========================================================== */

    function clearSearchTimer() {

        if (state.searchTimer !== null) {

            clearTimeout(state.searchTimer);

            state.searchTimer = null;
        }
    }


    function invalidateMenuRequest() {

        state.menuRequestId += 1;
    }


    function scheduleMenuSearch() {

        clearSearchTimer();

        // Prevent an old response from rendering
        // while the user is entering new search text.

        invalidateMenuRequest();

        setMenuLoading(true);

        state.searchTimer = setTimeout(
            () => {

                state.searchTimer = null;

                void loadMenuItems();
            },
            CONFIG.SEARCH_DEBOUNCE
        );
    }


    function handleMenuFilterSubmit(event) {

        event.preventDefault();

        clearSearchTimer();

        void loadMenuItems();
    }


    function handleMenuFilterChange() {

        clearSearchTimer();

        void loadMenuItems();
    }


    function resetMenuFilters() {

        clearSearchTimer();

        DOM.filterForm.reset();

        void loadMenuItems();
    }


    /* ==========================================================
       14. REFRESH MENU DATA
       ========================================================== */

    async function refreshMenuData() {

        if (
            state.filtersLoading ||
            state.smartLoading
        ) {

            return;
        }

        clearSearchTimer();

        invalidateMenuRequest();

        clearSmartResult();

        setMenuLoading(true);

        const success =
            await loadMenuFilters();

        if (!success) {

            setMenuLoading(false);

            DOM.menuRetry.hidden = false;

            setText(
                DOM.resultCount,
                "Không thể tải bộ lọc"
            );

            return;
        }

        await loadMenuItems();
    }


    /* ==========================================================
       15. SMART MENU FIELD VALIDATION
       ========================================================== */

    function clearSmartFieldErrors() {

        const fields = [

            {
                input: DOM.budget,
                error: DOM.budgetError
            },

            {
                input: DOM.partySize,
                error: DOM.partyError
            },

            {
                input: DOM.smartArea,
                error: DOM.areaError
            }
        ];

        fields.forEach(({ input, error }) => {

            input.removeAttribute("aria-invalid");

            setText(error, "");
        });
    }


    function setSmartFieldError(
        input,
        errorElement,
        message
    ) {

        input.setAttribute(
            "aria-invalid",
            "true"
        );

        setText(errorElement, message);
    }


    function validateSmartMenuForm() {

        clearSmartFieldErrors();

        hideMessage(DOM.smartMessage);

        let valid = true;
        let firstInvalidField = null;

        const rawBudget =
            DOM.budget.value.trim();

        const budget =
            Number(rawBudget);

        const partySize =
            Number(DOM.partySize.value);

        const cuisineValue =
            DOM.smartCuisine.value;

        const areaType =
            DOM.smartArea.value;

        if (
            rawBudget === "" ||
            !Number.isSafeInteger(budget) ||
            budget < CONFIG.MIN_BUDGET ||
            budget > CONFIG.MAX_BUDGET
        ) {

            setSmartFieldError(
                DOM.budget,
                DOM.budgetError,
                "Vui lòng nhập ngân sách nguyên từ 1 đến 100.000.000 VNĐ."
            );

            firstInvalidField = DOM.budget;

            valid = false;
        }

        if (
            !Number.isSafeInteger(partySize) ||
            partySize < CONFIG.MIN_PARTY_SIZE ||
            partySize > CONFIG.MAX_PARTY_SIZE
        ) {

            setSmartFieldError(
                DOM.partySize,
                DOM.partyError,
                "Số lượng khách phải từ 1 đến 8 người."
            );

            firstInvalidField ??= DOM.partySize;

            valid = false;
        }

        const cuisine = cuisineValue === ""
            ? null
            : state.cuisines.find(
                (item) =>
                    String(item.id) === cuisineValue
            );

        if (
            cuisineValue !== "" &&
            !cuisine
        ) {

            showMessage(
                DOM.smartMessage,
                "Nền ẩm thực không hợp lệ. Vui lòng làm mới thực đơn.",
                "error"
            );

            firstInvalidField ??= DOM.smartCuisine;

            valid = false;
        }

        if (
            areaType !== "normal" &&
            areaType !== "vip"
        ) {

            setSmartFieldError(
                DOM.smartArea,
                DOM.areaError,
                "Vui lòng chọn không gian hợp lệ."
            );

            firstInvalidField ??= DOM.smartArea;

            valid = false;
        }

        if (!valid) {

            firstInvalidField?.focus();

            return null;
        }

        return {

            budget,

            partySize,

            cuisineId:
                cuisine ? cuisine.id : null,

            cuisineName:
                cuisine
                    ? cuisine.name
                    : "Tất cả nền ẩm thực",

            areaType,

            vipRate:
                areaType === "vip"
                    ? CONFIG.VIP_RATE
                    : 0
        };
    }


    /* ==========================================================
       16. SMART MENU LOADING STATE
       ========================================================== */

    function setSmartLoading(isLoading) {

        state.smartLoading = isLoading;

        updateControls();
    }


    function updateVipNotice() {

        DOM.vipNotice.hidden =
            DOM.smartArea.value !== "vip";
    }


    /* ==========================================================
       17. SMART MENU COST CALCULATION
       ========================================================== */

    function calculateVipFee(subtotal, vipRate) {

        // Round to the nearest whole VND.

        return Math.round(
            subtotal * vipRate / 100
        );
    }


    function calculateTotal(subtotal, vipRate) {

        return subtotal +
            calculateVipFee(
                subtotal,
                vipRate
            );
    }


    function isWithinBudget(
        subtotal,
        preferences
    ) {

        return calculateTotal(
            subtotal,
            preferences.vipRate
        ) <= preferences.budget;
    }


    /* ==========================================================
       18. GROUP MENU ITEMS BY CATEGORY
       ========================================================== */

    function sortItemsByPrice(items) {

        return [...items].sort(
            (a, b) =>
                a.price - b.price ||
                a.id - b.id
        );
    }


    function groupMenuItems(items) {

        const categoryName = (item) =>
            normalizeText(item.category_name);

        return {

            appetizers: sortItemsByPrice(

                items.filter(
                    (item) =>
                        categoryName(item) ===
                        normalizeText(
                            CONFIG.CATEGORY.APPETIZER
                        )
                )
            ),

            mains: sortItemsByPrice(

                items.filter(
                    (item) =>
                        categoryName(item) ===
                        normalizeText(
                            CONFIG.CATEGORY.MAIN
                        )
                )
            ),

            desserts: sortItemsByPrice(

                items.filter(
                    (item) =>
                        categoryName(item) ===
                        normalizeText(
                            CONFIG.CATEGORY.DESSERT
                        )
                )
            ),

            drinks: sortItemsByPrice(

                items.filter(
                    (item) =>
                        categoryName(item) ===
                        normalizeText(
                            CONFIG.CATEGORY.DRINK
                        )
                )
            )
        };
    }


    /* ==========================================================
       19. RECOMMENDATION CART
       ========================================================== */

    function createRecommendationCart() {

        return {

            items: new Map(),

            subtotal: 0
        };
    }


    function addCartItem(
        cart,
        item,
        quantity
    ) {

        if (
            !Number.isSafeInteger(quantity) ||
            quantity <= 0
        ) {

            throw new Error(
                "Invalid recommendation quantity."
            );
        }

        const existing =
            cart.items.get(item.id);

        if (existing) {

            existing.quantity += quantity;

        } else {

            cart.items.set(
                item.id,
                {
                    ...item,
                    quantity
                }
            );
        }

        cart.subtotal +=
            item.price * quantity;
    }


    function removeCartItem(
        cart,
        itemId,
        quantity
    ) {

        const item =
            cart.items.get(itemId);

        if (
            !item ||
            quantity <= 0 ||
            quantity > item.quantity
        ) {

            return false;
        }

        item.quantity -= quantity;

        cart.subtotal -=
            item.price * quantity;

        if (item.quantity === 0) {

            cart.items.delete(itemId);
        }

        return true;
    }


    function tryAddCartItem(
        cart,
        item,
        quantity,
        preferences
    ) {

        const nextSubtotal =
            cart.subtotal +
            item.price * quantity;

        if (
            !isWithinBudget(
                nextSubtotal,
                preferences
            )
        ) {

            return false;
        }

        addCartItem(
            cart,
            item,
            quantity
        );

        return true;
    }


    /* ==========================================================
       20. ADD REQUIRED MAIN COURSES

       Reserve enough budget for one main-course item
       per guest before adding optional categories.

       Portion sizes are estimates because the menu
       schema does not contain serving-size metadata.
       ========================================================== */

    function addRequiredMainCourses(
        cart,
        mains,
        preferences
    ) {

        if (mains.length === 0) {

            return false;
        }

        const cheapestMain =
            mains[0];

        return tryAddCartItem(
            cart,
            cheapestMain,
            preferences.partySize,
            preferences
        );
    }


    /* ==========================================================
       21. ADD OPTIONAL CATEGORY

       Try to cover all requested portions.
       If partial coverage is allowed, reduce quantity
       until the recommendation fits the budget.
       ========================================================== */

    function addOptionalCategory(
        cart,
        items,
        targetQuantity,
        preferences,
        allowPartial = false
    ) {

        if (
            items.length === 0 ||
            targetQuantity <= 0
        ) {

            return 0;
        }

        const cheapestItem =
            items[0];

        const minimumQuantity =
            allowPartial ? 1 : targetQuantity;

        for (
            let quantity = targetQuantity;
            quantity >= minimumQuantity;
            quantity -= 1
        ) {

            const added =
                tryAddCartItem(
                    cart,
                    cheapestItem,
                    quantity,
                    preferences
                );

            if (added) {

                return quantity;
            }
        }

        return 0;
    }


    /* ==========================================================
       22. IMPROVE MAIN COURSE VARIETY

       Replace some repeated main courses with different
       main-course items whenever the budget permits.

       The number of main-course portions remains fixed.
       ========================================================== */

    function improveMainCourseVariety(
        cart,
        mains,
        preferences
    ) {

        if (
            mains.length < 2 ||
            preferences.partySize < 2
        ) {

            return;
        }

        const cheapestMain =
            mains[0];

        for (const candidate of mains.slice(1)) {

            const original =
                cart.items.get(
                    cheapestMain.id
                );

            // Preserve at least one cheapest main.

            if (
                !original ||
                original.quantity <= 1
            ) {

                break;
            }

            if (
                cart.items.has(candidate.id)
            ) {

                continue;
            }

            const nextSubtotal =
                cart.subtotal -
                cheapestMain.price +
                candidate.price;

            if (
                !isWithinBudget(
                    nextSubtotal,
                    preferences
                )
            ) {

                continue;
            }

            removeCartItem(
                cart,
                cheapestMain.id,
                1
            );

            addCartItem(
                cart,
                candidate,
                1
            );
        }
    }


    /* ==========================================================
       23. BUILD SMART MENU

       Recommendation priority:

       1. Main courses for all guests
       2. Drinks for all guests, when affordable
       3. Shared appetizers
       4. Desserts
       5. Main-course variety

       The algorithm uses actual menu API data
       and does not create any database records.
       ========================================================== */

    function buildSmartMenu(
        menuItems,
        preferences
    ) {

        const eligibleItems =
            menuItems.filter((item) => {

                if (!item.is_available) {

                    return false;
                }

                if (
                    preferences.cuisineId !== null &&
                    item.cuisine_id !==
                    preferences.cuisineId
                ) {

                    return false;
                }

                return true;
            });

        const groups =
            groupMenuItems(eligibleItems);

        if (groups.mains.length === 0) {

            return {

                success: false,

                reason: "NO_MAIN_COURSE",

                message:
                    "Không có món chính đang phục vụ phù hợp với nền ẩm thực đã chọn."
            };
        }

        const minimumSubtotal =
            groups.mains[0].price *
            preferences.partySize;

        const minimumTotal =
            calculateTotal(
                minimumSubtotal,
                preferences.vipRate
            );

        if (
            minimumTotal >
            preferences.budget
        ) {

            return {

                success: false,

                reason: "INSUFFICIENT_BUDGET",

                minimumTotal,

                message:
                    `Ngân sách chưa đủ để gợi ý một suất món chính cho mỗi khách. Chi phí tối thiểu dự kiến là ${formatCurrency(minimumTotal)}.`
            };
        }

        const cart =
            createRecommendationCart();

        const mainsAdded =
            addRequiredMainCourses(
                cart,
                groups.mains,
                preferences
            );

        if (!mainsAdded) {

            return {

                success: false,

                reason: "INSUFFICIENT_BUDGET",

                message:
                    "Không tìm được thực đơn phù hợp với ngân sách hiện tại."
            };
        }


        /* Drinks: one portion per guest. */

        const drinkQuantity =
            addOptionalCategory(
                cart,
                groups.drinks,
                preferences.partySize,
                preferences,
                false
            );


        /* Appetizers: estimate one portion per two guests. */

        const appetizerTarget =
            Math.ceil(
                preferences.partySize / 2
            );

        const appetizerQuantity =
            addOptionalCategory(
                cart,
                groups.appetizers,
                appetizerTarget,
                preferences,
                true
            );


        /* Desserts: estimate one portion per guest. */

        const dessertQuantity =
            addOptionalCategory(
                cart,
                groups.desserts,
                preferences.partySize,
                preferences,
                true
            );


        /* Improve variety after optional categories. */

        improveMainCourseVariety(
            cart,
            groups.mains,
            preferences
        );


        /* Convert the recommendation cart to result rows. */

        const items =
            Array.from(cart.items.values())
                .map((item) => ({

                    ...item,

                    lineTotal:
                        item.price * item.quantity
                }))
                .sort(
                    (a, b) =>
                        a.category_id - b.category_id ||
                        a.id - b.id
                );

        const subtotal =
            items.reduce(
                (sum, item) =>
                    sum + item.lineTotal,
                0
            );

        const vipFee =
            calculateVipFee(
                subtotal,
                preferences.vipRate
            );

        const total =
            subtotal + vipFee;

        const remaining =
            preferences.budget - total;

        const perPerson =
            Math.round(
                total / preferences.partySize
            );

        const utilization =
            total / preferences.budget * 100;


        /* Final invariant checks. */

        if (
            !Number.isSafeInteger(total) ||
            total < 0 ||
            total > preferences.budget ||
            remaining < 0
        ) {

            throw new Error(
                "Recommendation budget invariant failed."
            );
        }

        const mainQuantity =
            items
                .filter(
                    (item) =>
                        normalizeText(
                            item.category_name
                        ) ===
                        normalizeText(
                            CONFIG.CATEGORY.MAIN
                        )
                )
                .reduce(
                    (sum, item) =>
                        sum + item.quantity,
                    0
                );

        if (
            mainQuantity !==
            preferences.partySize
        ) {

            throw new Error(
                "Recommendation portion invariant failed."
            );
        }

        return {

            success: true,

            preferences,

            items,

            subtotal,
            vipFee,
            total,
            remaining,
            perPerson,
            utilization,

            statistics: {

                mainQuantity,

                drinkQuantity,

                appetizerQuantity,

                dessertQuantity,

                distinctItems:
                    items.length,

                totalQuantity:
                    items.reduce(
                        (sum, item) =>
                            sum + item.quantity,
                        0
                    )
            }
        };
    }


    /* ==========================================================
       24. SMART MENU EXPLANATION
       ========================================================== */

    function buildRecommendationReasons(result) {

        const reasons = [];

        const { preferences, statistics } =
            result;

        reasons.push(
            `Ước tính ${statistics.mainQuantity} suất món chính cho ${preferences.partySize} khách.`
        );

        if (
            preferences.cuisineId !== null
        ) {

            reasons.push(
                `Tất cả món được đề xuất thuộc nền ẩm thực ${preferences.cuisineName}.`
            );

        } else {

            reasons.push(
                "Có thể kết hợp món ăn từ nhiều nền ẩm thực khác nhau."
            );
        }

        if (
            statistics.drinkQuantity > 0
        ) {

            reasons.push(
                `Bổ sung ${statistics.drinkQuantity} phần nước uống cho nhóm khách.`
            );

        } else {

            reasons.push(
                "Không bổ sung nước uống do ngân sách hoặc lựa chọn món hiện tại chưa phù hợp."
            );
        }

        if (
            statistics.appetizerQuantity > 0
        ) {

            reasons.push(
                `Bổ sung ${statistics.appetizerQuantity} phần khai vị để dùng chung.`
            );
        }

        if (
            statistics.dessertQuantity > 0
        ) {

            reasons.push(
                `Bổ sung ${statistics.dessertQuantity} phần tráng miệng.`
            );
        }

        if (
            preferences.vipRate > 0
        ) {

            reasons.push(
                `Đã bao gồm phụ phí VIP ${preferences.vipRate}% trong tổng chi phí dự kiến.`
            );
        }

        reasons.push(
            "Chỉ sử dụng các món đang phục vụ tại thời điểm lấy dữ liệu từ hệ thống."
        );

        reasons.push(
            `Tổng chi phí không vượt ngân sách; còn lại ${formatCurrency(result.remaining)}.`
        );

        return reasons;
    }


    /* ==========================================================
       25. RENDER SMART MENU TABLE
       ========================================================== */

    function createTableCell(
        text,
        className = ""
    ) {

        const cell =
            document.createElement("td");

        cell.textContent =
            String(text);

        if (className) {

            cell.className = className;
        }

        return cell;
    }


    function renderSmartMenuItems(items) {

        const fragment =
            document.createDocumentFragment();

        items.forEach((item) => {

            const row =
                document.createElement("tr");

            const nameCell =
                document.createElement("td");

            const name =
                document.createElement("span");

            name.className =
                "smart-item-name";

            name.textContent =
                item.name;

            const meta =
                document.createElement("span");

            meta.className =
                "smart-item-meta";

            meta.textContent =
                `${item.category_name} · ${item.cuisine_name}`;

            const thumbnail = document.createElement("span");
            thumbnail.className = "smart-item-thumbnail";
            thumbnail.setAttribute("aria-hidden", "true");

            const image = document.createElement("img");
            image.alt = "";
            image.loading = "lazy";

            const placeholder = document.createElement("span");
            placeholder.className = "smart-item-thumbnail-placeholder";
            placeholder.textContent = "—";
            thumbnail.append(image, placeholder);
            renderMenuImage(image, placeholder, item.image_url);

            const details = document.createElement("div");
            details.append(name, meta);

            const display = document.createElement("div");
            display.className = "smart-item-display";
            display.append(thumbnail, details);
            nameCell.append(display);

            row.append(

                nameCell,

                createTableCell(
                    item.quantity
                ),

                createTableCell(
                    formatCurrency(item.price)
                ),

                createTableCell(
                    formatCurrency(item.lineTotal)
                )
            );

            fragment.appendChild(row);
        });

        DOM.smartItemsBody.replaceChildren(
            fragment
        );
    }


    /* ==========================================================
       26. RENDER SMART MENU REASONS
       ========================================================== */

    function renderRecommendationReasons(
        result
    ) {

        const reasons =
            buildRecommendationReasons(
                result
            );

        const fragment =
            document.createDocumentFragment();

        reasons.forEach((reason) => {

            const item =
                document.createElement("li");

            item.textContent = reason;

            fragment.appendChild(item);
        });

        DOM.recommendationReasons
            .replaceChildren(fragment);
    }


    /* ==========================================================
       27. RENDER SMART MENU RESULT
       ========================================================== */

    // 27.1. Smart Menu cart integration

    function attachSmartMenuCartButton(result) {

        document.getElementById("smart-add-to-cart")?.remove();

        const menuCart = window.TableFlowMenuCart;

        if (
            typeof menuCart?.addSmartMenu !== "function" ||
            !result.success ||
            !Array.isArray(result.items) ||
            result.items.length === 0
        ) {
            return;
        }

        const button = document.createElement("button");

        button.id = "smart-add-to-cart";
        button.type = "button";
        button.className = "tf-cart-primary-button";
        button.textContent = "Thêm tất cả vào giỏ hàng";

        button.addEventListener("click", () => {

            if (
                state.smartResult !== result ||
                state.smartLoading ||
                button.disabled
            ) {
                return;
            }

            button.disabled = true;

            const saved = menuCart.addSmartMenu(result.items);

            if (saved) {

                button.textContent = "Đã thêm vào giỏ hàng";

                menuCart.openCart();

            } else {

                button.disabled = false;

            }

        });

        DOM.editPreferences.insertAdjacentElement(
            "afterend",
            button
        );

    }


    function renderSmartMenuResult(result) {

        const { preferences, statistics } =
            result;

        setText(
            DOM.smartResultDescription,
            `Gợi ý ${statistics.distinctItems} món với tổng cộng ${statistics.totalQuantity} phần cho ${preferences.partySize} khách.`
        );

        DOM.budgetStatus.className =
            "budget-status success";

        setText(
            DOM.budgetStatus,
            "Trong ngân sách"
        );


        /* Recommendation context */

        setText(
            DOM.resultParty,
            `${preferences.partySize} khách`
        );

        setText(
            DOM.resultCuisine,
            preferences.cuisineName
        );

        setText(
            DOM.resultArea,
            preferences.areaType === "vip"
                ? "VIP (+5%)"
                : "Khu vực thường"
        );

        setText(
            DOM.resultBudget,
            formatCurrency(
                preferences.budget
            )
        );


        /* Recommended items */

        renderSmartMenuItems(
            result.items
        );


        /* Cost summary */

        setText(
            DOM.subtotal,
            formatCurrency(
                result.subtotal
            )
        );

        setText(
            DOM.vipLabel,
            `Phụ phí VIP (${preferences.vipRate}%)`
        );

        setText(
            DOM.vipFee,
            formatCurrency(
                result.vipFee
            )
        );

        setText(
            DOM.total,
            formatCurrency(
                result.total
            )
        );

        setText(
            DOM.perPerson,
            formatCurrency(
                result.perPerson
            )
        );

        setText(
            DOM.remaining,
            formatCurrency(
                result.remaining
            )
        );


        /* Budget utilization */

        const percentage =
            Math.min(
                100,
                Math.max(
                    0,
                    result.utilization
                )
            );

        const percentageText =
            `${percentage.toFixed(1)}%`;

        setText(
            DOM.usageLabel,
            percentageText
        );

        DOM.usageProgress.value =
            percentage;

        DOM.usageProgress.textContent =
            percentageText;


        /* Recommendation explanation */

        renderRecommendationReasons(
            result
        );

        state.smartResult = result;

        attachSmartMenuCartButton(result);

        DOM.smartResult.hidden = false;

        DOM.smartResult.scrollIntoView({

            behavior: "smooth",

            block: "start"
        });

        DOM.smartResultTitle.focus({

            preventScroll: true
        });
    }


    /* ==========================================================
       28. CLEAR SMART MENU RESULT
       ========================================================== */

    function clearSmartResult() {

        document.getElementById("smart-add-to-cart")?.remove();

        state.smartResult = null;

        DOM.smartResult.hidden = true;

        DOM.smartItemsBody.replaceChildren();

        DOM.recommendationReasons
            .replaceChildren();

        const fields = [

            DOM.smartResultDescription,

            DOM.budgetStatus,

            DOM.resultParty,

            DOM.resultCuisine,

            DOM.resultArea,

            DOM.resultBudget,

            DOM.subtotal,

            DOM.vipFee,

            DOM.total,

            DOM.perPerson,

            DOM.remaining,

            DOM.usageLabel
        ];

        fields.forEach((element) => {

            setText(element, "");
        });

        setText(
            DOM.vipLabel,
            "Phụ phí VIP (0%)"
        );

        DOM.usageProgress.value = 0;

        DOM.usageProgress.textContent =
            "0%";
    }


    /* ==========================================================
       29. FETCH FRESH MENU FOR SMART MENU

       Do not reuse the currently displayed filtered list.

       Smart Menu has its own cuisine preference and must
       request current availability before recommending.
       ========================================================== */

    async function fetchSmartMenuItems(
        preferences
    ) {

        const query = {};

        if (
            preferences.cuisineId !== null
        ) {

            query.cuisine_id =
                preferences.cuisineId;
        }

        const response =
            await TableFlowAPI.get(
                CONFIG.MENU_API,
                query,
                {
                    timeout:
                        CONFIG.REQUEST_TIMEOUT
                }
            );

        return validateMenuResponse(
            response
        );
    }


    /* ==========================================================
       30. GENERATE SMART MENU
       ========================================================== */

    async function handleSmartMenuSubmit(
        event
    ) {

        event.preventDefault();

        if (
            state.smartLoading ||
            !state.filtersLoaded
        ) {

            return;
        }

        clearSmartResult();

        const preferences =
            validateSmartMenuForm();

        if (!preferences) {

            return;
        }

        const requestId =
            ++state.smartRequestId;

        setSmartLoading(true);

        try {

            const items =
                await fetchSmartMenuItems(
                    preferences
                );

            if (
                requestId !==
                state.smartRequestId
            ) {

                return;
            }

            if (items.length === 0) {

                showMessage(
                    DOM.smartMessage,
                    "Không có món ăn đang phục vụ phù hợp với nền ẩm thực đã chọn.",
                    "warning"
                );

                return;
            }

            const result =
                buildSmartMenu(
                    items,
                    preferences
                );

            if (!result.success) {

                showMessage(
                    DOM.smartMessage,
                    result.message,
                    "warning"
                );

                return;
            }

            hideMessage(
                DOM.smartMessage
            );

            renderSmartMenuResult(
                result
            );

        } catch (error) {

            if (
                requestId !==
                state.smartRequestId
            ) {

                return;
            }

            clearSmartResult();

            showMessage(
                DOM.smartMessage,
                getApiErrorMessage(error),
                "error"
            );

        } finally {

            if (
                requestId ===
                state.smartRequestId
            ) {

                setSmartLoading(false);
            }
        }
    }


    /* ==========================================================
       31. SMART MENU PREFERENCE CHANGES
       ========================================================== */

    function handleSmartPreferenceChange() {

        clearSmartResult();

        clearSmartFieldErrors();

        hideMessage(
            DOM.smartMessage
        );

        updateVipNotice();
    }


    function resetSmartMenu() {

        if (state.smartLoading) {

            return;
        }

        state.smartRequestId += 1;

        DOM.smartForm.reset();

        clearSmartResult();

        clearSmartFieldErrors();

        hideMessage(
            DOM.smartMessage
        );

        updateVipNotice();

        DOM.budget.focus();
    }


    function editSmartPreferences() {

        DOM.smartForm.scrollIntoView({

            behavior: "smooth",

            block: "center"
        });

        DOM.budget.focus({

            preventScroll: true
        });
    }


    /* ==========================================================
       32. RETRY HANDLER
       ========================================================== */

    async function retryMenuLoading() {

        if (state.filtersLoading) {

            return;
        }

        clearSearchTimer();

        if (!state.filtersLoaded) {

            await refreshMenuData();

            return;
        }

        await loadMenuItems();
    }


    /* ==========================================================
       33. NETWORK EVENTS
       ========================================================== */

    function handleOffline() {

        showMessage(
            DOM.menuMessage,
            "Thiết bị đang mất kết nối mạng. Dữ liệu thực đơn có thể không còn mới nhất.",
            "warning"
        );

        clearSmartResult();

        showMessage(
            DOM.smartMessage,
            "Cần kết nối mạng để kiểm tra thực đơn trước khi tạo gợi ý.",
            "warning"
        );
    }


    function handleOnline() {

        showMessage(
            DOM.menuMessage,
            "Đã kết nối lại. Nhấn Làm mới thực đơn để cập nhật dữ liệu.",
            "info"
        );

        hideMessage(
            DOM.smartMessage
        );
    }


    /* ==========================================================
       34. REGISTER EVENT LISTENERS
       ========================================================== */

    function registerEvents() {

        DOM.filterForm.addEventListener(

            "submit",

            handleMenuFilterSubmit
        );

        DOM.search.addEventListener(

            "input",

            scheduleMenuSearch
        );

        DOM.categoryFilter.addEventListener(

            "change",

            handleMenuFilterChange
        );

        DOM.cuisineFilter.addEventListener(

            "change",

            handleMenuFilterChange
        );

        DOM.resetFilters.addEventListener(

            "click",

            resetMenuFilters
        );

        DOM.emptyReset.addEventListener(

            "click",

            resetMenuFilters
        );

        DOM.refreshMenu.addEventListener(

            "click",

            () => {

                void refreshMenuData();
            }
        );

        DOM.menuRetry.addEventListener(

            "click",

            () => {

                void retryMenuLoading();
            }
        );

        DOM.smartForm.addEventListener(

            "submit",

            handleSmartMenuSubmit
        );

        DOM.budget.addEventListener(

            "input",

            handleSmartPreferenceChange
        );

        DOM.partySize.addEventListener(

            "change",

            handleSmartPreferenceChange
        );

        DOM.smartCuisine.addEventListener(

            "change",

            handleSmartPreferenceChange
        );

        DOM.smartArea.addEventListener(

            "change",

            handleSmartPreferenceChange
        );

        DOM.resetSmart.addEventListener(

            "click",

            resetSmartMenu
        );

        DOM.editPreferences.addEventListener(

            "click",

            editSmartPreferences
        );

        window.addEventListener(

            "offline",

            handleOffline
        );

        window.addEventListener(

            "online",

            handleOnline
        );
    }


    /* ==========================================================
       35. DOM VALIDATION
       ========================================================== */

    function validateDomElements() {

        const missing =
            Object.entries(DOM)
                .filter(
                    ([, element]) =>
                        !element
                )
                .map(
                    ([name]) => name
                );

        if (missing.length > 0) {

            console.error(
                "TableFlow Menu: Missing DOM elements:",
                missing
            );

            return false;
        }

        return true;
    }


    /* ==========================================================
       36. INITIALIZATION
       ========================================================== */

    async function initialize() {

        if (!validateDomElements()) {

            return;
        }

        if (
            !window.TableFlowAPI ||
            typeof window.TableFlowAPI.get
                !== "function"
        ) {

            DOM.menuLoading.hidden = true;

            setText(
                DOM.resultCount,
                "Không thể khởi tạo thực đơn"
            );

            showMessage(
                DOM.menuMessage,
                "Không thể khởi tạo API Client. Vui lòng tải lại trang.",
                "error"
            );

            return;
        }

        registerEvents();

        updateControls();

        updateVipNotice();

        clearSmartResult();

        setMenuLoading(true);

        const filtersLoaded =
            await loadMenuFilters();

        if (!filtersLoaded) {

            setMenuLoading(false);

            DOM.menuRetry.hidden = false;

            setText(
                DOM.resultCount,
                "Không thể tải bộ lọc thực đơn"
            );

            return;
        }

        await loadMenuItems();
    }


    /* ==========================================================
       37. START APPLICATION
       ========================================================== */

    if (
        document.readyState === "loading"
    ) {

        document.addEventListener(
            "DOMContentLoaded",
            () => {

                void initialize();
            },
            {
                once: true
            }
        );

    } else {

        void initialize();
    }

})();
