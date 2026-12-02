<?php

declare(strict_types=1);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

?>
<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <meta
        name="referrer"
        content="no-referrer"
    >

    <title>Thực đơn | TableFlow</title>

    <link
        rel="stylesheet"
        href="../assets/css/customer/menu.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/customer/clay.css"
    >

    <script
        defer
        src="../assets/js/api.js"
        data-api-base="../../api/"
    ></script>

    <script
        defer
        src="../assets/js/customer/menu.js"
    ></script>

</head>

<body>

    <!-- ==================================================
         1. HEADER
         ================================================== -->

    <header class="tf-topbar">

        <div class="tf-topbar__inner">

            <a
                href="index.php"
                class="tf-brand"
                aria-label="TableFlow - Trang đặt bàn"
            >
                TableFlow.
            </a>

            <nav
                class="tf-topbar__nav"
                aria-label="Điều hướng khách hàng"
            >

                <a
                    href="index.php"
                    class="tf-topbar__link"
                >
                    Đặt bàn
                </a>

                <a
                    href="menu.php"
                    class="tf-topbar__link is-active"
                    aria-current="page"
                >
                    Thực đơn
                </a>

                <a
                    href="lookup.php"
                    class="tf-topbar__link"
                >
                    Tra cứu đặt bàn
                </a>

            </nav>

        </div>

    </header>


    <!-- ==================================================
         2. MAIN CONTENT
         ================================================== -->

    <main class="menu-container">

        <!-- MENU HERO -->

        <section class="menu-hero">

            <span class="hero-label">
                TASTE ACROSS ASIA
            </span>

            <h1>Khám phá thực đơn</h1>

            <p>
                Trải nghiệm hương vị đa dạng từ Việt Nam,
                Ấn Độ, Thái Lan và ẩm thực quốc tế.
            </p>

            <div class="hero-actions">

                <a
                    href="#menu-exploration"
                    class="menu-button primary-button"
                >
                    Khám phá món ăn
                </a>

                <a
                    href="#smart-menu"
                    class="menu-button outline-button"
                >
                    Gợi ý thực đơn
                </a>

            </div>

        </section>


        <!-- ==================================================
             3. MENU EXPLORATION
             ================================================== -->

        <section
            id="menu-exploration"
            class="menu-exploration"
            aria-labelledby="menu-exploration-title"
        >

            <div class="section-heading">

                <span class="section-label">
                    MENU EXPLORATION
                </span>

                <h2 id="menu-exploration-title">
                    Thực đơn nhà hàng
                </h2>

                <p>
                    Tìm kiếm và lựa chọn món ăn theo
                    sở thích ẩm thực của bạn.
                </p>

            </div>


            <!-- ==============================================
                 3.1 MENU FILTERS
                 ============================================== -->

            <section
                class="menu-card filter-card"
                aria-label="Bộ lọc thực đơn"
            >

                <form
                    id="menu-filter-form"
                    novalidate
                >

                    <fieldset id="menu-filter-fields" disabled>

                        <div class="filter-grid">

                            <!-- SEARCH -->

                            <div class="form-group search-group">

                                <label for="menu-search">
                                    Tìm kiếm món ăn
                                </label>

                                <input
                                    type="search"
                                    id="menu-search"
                                    name="q"
                                    maxlength="150"
                                    placeholder="Ví dụ: Phở bò, Pad Thai..."
                                    autocomplete="off"
                                >

                            </div>


                            <!-- CATEGORY FILTER -->

                            <div class="form-group">

                                <label for="category-filter">
                                    Danh mục
                                </label>

                                <select
                                    id="category-filter"
                                    name="category_id"
                                >

                                    <option value="">
                                        Tất cả danh mục
                                    </option>

                                    <!-- Loaded by JavaScript -->

                                </select>

                            </div>


                            <!-- CUISINE FILTER -->

                            <div class="form-group">

                                <label for="cuisine-filter">
                                    Nền ẩm thực
                                </label>

                                <select
                                    id="cuisine-filter"
                                    name="cuisine_id"
                                >

                                    <option value="">
                                        Tất cả nền ẩm thực
                                    </option>

                                    <!-- Loaded by JavaScript -->

                                </select>

                            </div>

                        </div>


                        <!-- FILTER ACTIONS -->

                        <div class="filter-actions">

                            <button
                                type="submit"
                                id="apply-menu-filters"
                                class="menu-button primary-button"
                            >
                                Tìm kiếm
                            </button>

                            <button
                                type="button"
                                id="reset-menu-filters"
                                class="menu-button secondary-button"
                            >
                                Xóa bộ lọc
                            </button>

                        </div>

                    </fieldset>

                </form>

                <noscript>

                    <p class="message error">
                        Vui lòng bật JavaScript để sử dụng
                        chức năng khám phá và gợi ý thực đơn.
                    </p>

                </noscript>

                <div
                    id="filter-message"
                    class="message"
                    role="status"
                    aria-live="polite"
                    hidden
                ></div>

            </section>


            <!-- ==============================================
                 3.2 MENU RESULT TOOLBAR
                 ============================================== -->

            <div class="menu-result-toolbar">

                <div>

                    <h3>Danh sách món ăn</h3>

                    <p
                        id="menu-result-count"
                        class="muted"
                        role="status"
                        aria-live="polite"
                    >
                        Đang tải thực đơn...
                    </p>

                </div>

                <button
                    type="button"
                    id="refresh-menu"
                    class="menu-button outline-button"
                    disabled
                >
                    Làm mới thực đơn
                </button>

            </div>


            <!-- ==============================================
                 3.3 LOADING STATE
                 ============================================== -->

            <div
                id="menu-loading"
                class="menu-loading"
                role="status"
                aria-live="polite"
            >

                <span
                    class="spinner"
                    aria-hidden="true"
                ></span>

                <p>Đang tải danh sách món ăn...</p>

            </div>


            <!-- ==============================================
                 3.4 ERROR STATE
                 ============================================== -->

            <div
                id="menu-message"
                class="message"
                role="status"
                aria-live="polite"
                tabindex="-1"
                hidden
            ></div>

            <button
                type="button"
                id="menu-retry"
                class="menu-button outline-button"
                hidden
            >
                Thử lại
            </button>


            <!-- ==============================================
                 3.5 EMPTY STATE
                 ============================================== -->

            <div
                id="menu-empty"
                class="empty-state"
                hidden
            >

                <div
                    class="empty-icon"
                    aria-hidden="true"
                >
                    &#8981;
                </div>

                <h3>Không tìm thấy món ăn</h3>

                <p>
                    Không có món đang phục vụ phù hợp
                    với bộ lọc hiện tại.
                </p>

                <button
                    type="button"
                    id="empty-reset-filters"
                    class="menu-button outline-button"
                >
                    Xem toàn bộ thực đơn
                </button>

            </div>


            <!-- ==============================================
                 3.6 MENU GRID
                 ============================================== -->

            <div
                id="menu-grid"
                class="menu-grid"
                aria-label="Danh sách món ăn"
                aria-busy="true"
                hidden
            >

                <!-- Menu cards rendered by JavaScript -->

            </div>

        </section>


        <!-- ==================================================
             4. SMART MENU
             ================================================== -->

        <section
            id="smart-menu"
            class="smart-menu-section"
            aria-labelledby="smart-menu-title"
        >

            <div class="section-heading">

                <span class="section-label">
                    SMART RECOMMENDATION
                </span>

                <h2 id="smart-menu-title">
                    Smart Menu
                </h2>

                <p>
                    Khám phá tổ hợp món ăn phù hợp với
                    số lượng khách, ngân sách và sở thích
                    ẩm thực của bạn.
                </p>

            </div>


            <!-- ==============================================
                 4.1 SMART MENU INTRODUCTION
                 ============================================== -->

            <div class="smart-introduction">

                <div class="smart-feature">

                    <span class="feature-number">01</span>

                    <h3>Ngân sách phù hợp</h3>

                    <p>
                        Tổng chi phí gợi ý không vượt quá
                        ngân sách đã nhập.
                    </p>

                </div>

                <div class="smart-feature">

                    <span class="feature-number">02</span>

                    <h3>Khẩu vị yêu thích</h3>

                    <p>
                        Lựa chọn món ăn theo nền ẩm thực
                        mà bạn mong muốn.
                    </p>

                </div>

                <div class="smart-feature">

                    <span class="feature-number">03</span>

                    <h3>Chi phí minh bạch</h3>

                    <p>
                        Hiển thị tiền món ăn, phụ phí VIP
                        và tổng chi phí dự kiến.
                    </p>

                </div>

            </div>


            <!-- ==============================================
                 4.2 SMART MENU FORM
                 ============================================== -->

            <section
                class="menu-card smart-form-card"
                aria-labelledby="smart-form-title"
            >

                <div class="card-heading">

                    <h3 id="smart-form-title">
                        Thiết lập thực đơn
                    </h3>

                    <p>
                        Nhập thông tin để nhận gợi ý
                        phù hợp với nhóm của bạn.
                    </p>

                </div>

                <form
                    id="smart-menu-form"
                    novalidate
                >

                    <fieldset id="smart-menu-fields" disabled>

                        <div class="smart-form-grid">

                            <!-- BUDGET -->

                            <div class="form-group">

                                <label for="smart-budget">

                                    Tổng ngân sách

                                    <span class="required">
                                        *
                                    </span>

                                </label>

                                <div class="input-with-unit">

                                    <input
                                        type="number"
                                        id="smart-budget"
                                        name="budget"
                                        min="1"
                                        max="100000000"
                                        step="1"
                                        inputmode="numeric"
                                        placeholder="500000"
                                        aria-describedby="smart-budget-hint smart-budget-error"
                                        required
                                    >

                                    <span class="input-unit">
                                        VNĐ
                                    </span>

                                </div>

                                <small
                                    id="smart-budget-hint"
                                    class="field-hint"
                                >
                                    Ngân sách cho toàn bộ nhóm khách.
                                </small>

                                <small
                                    id="smart-budget-error"
                                    class="field-error"
                                ></small>

                            </div>


                            <!-- PARTY SIZE -->

                            <div class="form-group">

                                <label for="smart-party-size">

                                    Số lượng khách

                                    <span class="required">
                                        *
                                    </span>

                                </label>

                                <select
                                    id="smart-party-size"
                                    name="party_size"
                                    aria-describedby="smart-party-error"
                                    required
                                >

                                    <option value="">
                                        Chọn số lượng khách
                                    </option>

                                    <?php for ($i = 1; $i <= 8; $i++): ?>

                                        <option
                                            value="<?= $i ?>"
                                            <?= $i === 2 ? 'selected' : '' ?>
                                        >
                                            <?= $i ?> khách
                                        </option>

                                    <?php endfor; ?>

                                </select>

                                <small
                                    id="smart-party-error"
                                    class="field-error"
                                ></small>

                            </div>


                            <!-- CUISINE PREFERENCE -->

                            <div class="form-group">

                                <label for="smart-cuisine">
                                    Nền ẩm thực yêu thích
                                </label>

                                <select
                                    id="smart-cuisine"
                                    name="cuisine_id"
                                >

                                    <option value="">
                                        Tất cả nền ẩm thực
                                    </option>

                                    <!-- Loaded by JavaScript -->

                                </select>

                                <small class="field-hint">
                                    Chọn nền ẩm thực để giới hạn món gợi ý.
                                </small>

                            </div>


                            <!-- AREA TYPE -->

                            <div class="form-group">

                                <label for="smart-area">
                                    Không gian sử dụng
                                </label>

                                <select
                                    id="smart-area"
                                    name="area_type"
                                    aria-describedby="smart-area-error"
                                >

                                    <option value="normal">
                                        Khu vực thường
                                    </option>

                                    <option value="vip">
                                        Khu vực VIP (+5%)
                                    </option>

                                </select>

                                <small
                                    id="smart-area-error"
                                    class="field-error"
                                ></small>

                            </div>

                        </div>


                        <!-- VIP NOTICE -->

                        <div
                            id="smart-vip-notice"
                            class="vip-notice"
                            role="status"
                            aria-live="polite"
                            hidden
                        >

                            <strong>
                                Phụ phí khu vực VIP: 5%
                            </strong>

                            <p>
                                Phụ phí được tính trên tổng
                                giá trị món ăn và nước uống.
                            </p>

                        </div>


                        <!-- RECOMMENDATION RULES -->

                        <div class="smart-rules">

                            <h4>
                                Nguyên tắc gợi ý
                            </h4>

                            <ul>

                                <li>
                                    Chỉ sử dụng món đang phục vụ.
                                </li>

                                <li>
                                    Ưu tiên món chính theo số khách.
                                </li>

                                <li>
                                    Bổ sung khai vị, nước uống
                                    và tráng miệng nếu ngân sách cho phép.
                                </li>

                                <li>
                                    Không vượt tổng ngân sách,
                                    kể cả phụ phí VIP.
                                </li>

                            </ul>

                        </div>


                        <!-- SMART MENU ACTIONS -->

                        <div class="smart-form-actions">

                            <button
                                type="submit"
                                id="generate-smart-menu"
                                class="menu-button primary-button"
                                disabled
                            >

                                <span
                                    id="smart-spinner"
                                    class="spinner"
                                    aria-hidden="true"
                                    hidden
                                ></span>

                                <span id="smart-submit-text">
                                    Gợi ý thực đơn
                                </span>

                            </button>

                            <button
                                type="button"
                                id="reset-smart-menu"
                                class="menu-button secondary-button"
                            >
                                Đặt lại
                            </button>

                        </div>

                    </fieldset>

                </form>


                <!-- SMART MENU MESSAGE -->

                <div
                    id="smart-message"
                    class="message"
                    role="status"
                    aria-live="polite"
                    tabindex="-1"
                    hidden
                ></div>

            </section>


            <!-- ==============================================
                 4.3 SMART MENU RESULT
                 ============================================== -->

            <section
                id="smart-result"
                class="menu-card smart-result-card"
                aria-labelledby="smart-result-title"
                hidden
            >

                <div class="smart-result-heading">

                    <div>

                        <span class="section-label">
                            YOUR SMART MENU
                        </span>

                        <h3
                            id="smart-result-title"
                            tabindex="-1"
                        >
                            Thực đơn được đề xuất
                        </h3>

                        <p id="smart-result-description"></p>

                    </div>

                    <span
                        id="smart-budget-status"
                        class="budget-status"
                    ></span>

                </div>


                <!-- ==========================================
                     4.4 RECOMMENDATION CONTEXT
                     ========================================== -->

                <dl class="smart-context-grid">

                    <div class="smart-context-item">

                        <dt>Số lượng khách</dt>

                        <dd id="smart-result-party"></dd>

                    </div>

                    <div class="smart-context-item">

                        <dt>Nền ẩm thực</dt>

                        <dd id="smart-result-cuisine"></dd>

                    </div>

                    <div class="smart-context-item">

                        <dt>Không gian</dt>

                        <dd id="smart-result-area"></dd>

                    </div>

                    <div class="smart-context-item">

                        <dt>Ngân sách</dt>

                        <dd id="smart-result-budget"></dd>

                    </div>

                </dl>


                <!-- ==========================================
                     4.5 RECOMMENDED MENU ITEMS
                     ========================================== -->

                <div class="recommended-menu">

                    <h4>Danh sách món được gợi ý</h4>

                    <div class="smart-table-wrapper">

                        <table class="smart-table">

                            <thead>

                                <tr>

                                    <th scope="col">
                                        Món ăn
                                    </th>

                                    <th scope="col">
                                        SL
                                    </th>

                                    <th scope="col">
                                        Đơn giá
                                    </th>

                                    <th scope="col">
                                        Thành tiền
                                    </th>

                                </tr>

                            </thead>

                            <tbody id="smart-items-body">

                                <!-- Rendered by JavaScript -->

                            </tbody>

                        </table>

                    </div>

                </div>


                <!-- ==========================================
                     4.6 COST SUMMARY
                     ========================================== -->

                <div class="cost-summary">

                    <h4>Chi phí dự kiến</h4>

                    <dl class="cost-list">

                        <div class="cost-row">

                            <dt>Tổng tiền món ăn</dt>

                            <dd id="smart-subtotal"></dd>

                        </div>

                        <div class="cost-row">

                            <dt id="smart-vip-label">
                                Phụ phí VIP (0%)
                            </dt>

                            <dd id="smart-vip-fee"></dd>

                        </div>

                        <div class="cost-row total-row">

                            <dt>Tổng chi phí dự kiến</dt>

                            <dd id="smart-total"></dd>

                        </div>

                        <div class="cost-row">

                            <dt>Chi phí trung bình/người</dt>

                            <dd id="smart-per-person"></dd>

                        </div>

                        <div class="cost-row remaining-row">

                            <dt>Ngân sách còn lại</dt>

                            <dd id="smart-remaining"></dd>

                        </div>

                    </dl>

                </div>


                <!-- ==========================================
                     4.7 BUDGET UTILIZATION
                     ========================================== -->

                <div class="budget-utilization">

                    <div class="budget-utilization-heading">

                        <strong>
                            Mức sử dụng ngân sách
                        </strong>

                        <span id="budget-usage-label"></span>

                    </div>

                    <progress
                        id="budget-usage-progress"
                        class="budget-progress"
                        value="0"
                        max="100"
                        aria-label="Tỷ lệ sử dụng ngân sách"
                    >
                        0%
                    </progress>

                </div>


                <!-- ==========================================
                     4.8 RECOMMENDATION EXPLANATION
                     ========================================== -->

                <div class="recommendation-explanation">

                    <h4>
                        Tại sao thực đơn này được đề xuất?
                    </h4>

                    <ul id="smart-recommendation-reasons">

                        <!-- Rendered by JavaScript -->

                    </ul>

                </div>


                <!-- ==========================================
                     4.9 DISCLAIMER
                     ========================================== -->

                <div class="smart-disclaimer">

                    <strong>Lưu ý</strong>

                    <p>
                        Smart Menu chỉ cung cấp gợi ý món ăn
                        và chi phí tham khảo.
                    </p>

                    <p>
                        Số lượng món là ước tính và có thể
                        điều chỉnh theo nhu cầu thực tế.
                    </p>

                    <p>
                        Chức năng này không tạo đơn gọi món,
                        không giữ món và không thực hiện
                        thanh toán. Giá và tình trạng phục vụ
                        có thể thay đổi.
                    </p>

                </div>


                <!-- ==========================================
                     4.10 RESULT ACTIONS
                     ========================================== -->

                <div class="smart-result-actions">

                    <button
                        type="button"
                        id="edit-smart-preferences"
                        class="menu-button outline-button"
                    >
                        Thay đổi yêu cầu
                    </button>

                    <a
                        href="index.php"
                        class="menu-button primary-button"
                    >
                        Đặt bàn ngay
                    </a>

                </div>

            </section>

        </section>


        <!-- ==================================================
             5. BOOKING CALL TO ACTION
             ================================================== -->

        <section class="booking-cta">

            <span class="section-label">
                YOUR TABLE IS WAITING
            </span>

            <h2>
                Sẵn sàng cho trải nghiệm ẩm thực?
            </h2>

            <p>
                Lựa chọn chi nhánh, khám phá không gian
                và đặt bàn phù hợp với nhu cầu của bạn.
            </p>

            <a
                href="index.php"
                class="menu-button primary-button"
            >
                Đặt bàn tại TableFlow
            </a>

        </section>

    </main>


    <!-- ==================================================
         6. MENU ITEM TEMPLATE
         ================================================== -->

    <template id="menu-item-template">

        <article class="menu-item-card">

            <div class="menu-item-image-wrapper">

                <img
                    class="menu-item-image"
                    alt=""
                    loading="lazy"
                    decoding="async"
                    hidden
                >

                <div
                    class="menu-item-placeholder"
                    aria-hidden="true"
                >

                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        width="48"
                        height="48"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >

                        <path d="M3 2v7c0 1.1.9 2 2 2h2c1.1 0 2-.9 2-2V2"/>
                        <path d="M6 2v20"/>
                        <path d="M18 2c-2 2-3 5-3 9h5"/>
                        <path d="M20 2v20"/>

                    </svg>

                    <span>TableFlow Menu</span>

                </div>

                <span class="menu-item-category"></span>

            </div>

            <div class="menu-item-content">

                <span class="menu-item-cuisine"></span>

                <h3 class="menu-item-name"></h3>

                <p class="menu-item-description"></p>

                <div class="menu-item-footer">

                    <strong class="menu-item-price"></strong>

                    <span class="menu-item-availability">
                        Đang phục vụ
                    </span>

                </div>

            </div>

        </article>

    </template>


    <!-- ==================================================
         7. FOOTER
         ================================================== -->

    <footer class="menu-footer">

        <strong>TableFlow</strong>

        <p>Taste Across Asia</p>

        <small>
            &copy; <?= date('Y') ?> TableFlow.
            All rights reserved.
        </small>

    </footer>

</body>

</html>
