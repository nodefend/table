<?php

declare(strict_types=1);

// 01. Security headers

header('Cache-Control: no-store, private');
header('Pragma: no-cache');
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

    <meta name="referrer" content="no-referrer">

    <title>Lịch sử đặt bàn | TableFlow</title>

    <!-- 02. Shared and history styles -->

    <link
        rel="stylesheet"
        href="../assets/css/customer/lookup.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/customer/my-reservations.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/customer/customer-nav.css"
    >
    <link rel="stylesheet" href="../assets/css/customer/clay.css">

    <!-- 03. Shared API client -->

    <script
        defer
        src="../assets/js/api.js"
        data-api-base="../../api/"
    ></script>

    <!-- 04. Customer account navigation -->

    <script
        defer
        src="../assets/js/customer/customer-nav.js"
    ></script>

    <!-- 05. Reservation history logic -->

    <script
        defer
        src="../assets/js/customer/my-reservations.js"
    ></script>
</head>

<body class="history-page">

    <!-- 06. Header -->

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
                    class="tf-topbar__link"
                >
                    Thực đơn
                </a>

                <a
                    href="lookup.php"
                    class="tf-topbar__link"
                >
                    Tra cứu đặt bàn
                </a>

                <a
                    href="login.php"
                    class="tf-topbar__link"
                >
                    Đăng nhập
                </a>
            </nav>

        </div>
    </header>

    <!-- 07. Main content -->

    <main class="history-container">

        <!-- 08. Introduction -->

        <section class="history-hero">

            <div class="history-hero-content">

                <span class="history-eyebrow">
                    YOUR RESERVATIONS
                </span>

                <h1>Lịch sử đặt bàn</h1>

                <p>
                    Theo dõi các lượt đặt bàn,
                    kiểm tra trạng thái và xem lại
                    những trải nghiệm của bạn tại TableFlow.
                </p>

            </div>

            <a
                href="index.php"
                class="history-button history-button-primary"
            >
                <svg
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    aria-hidden="true"
                >
                    <path d="M12 5v14"></path>
                    <path d="M5 12h14"></path>
                </svg>

                Đặt bàn mới
            </a>

        </section>

        <!-- 09. Initial loading state -->

        <section
            id="history-loading"
            class="history-state-card"
            role="status"
            aria-live="polite"
        >
            <span
                class="history-spinner"
                aria-hidden="true"
            ></span>

            <h2>Đang tải lịch sử đặt bàn</h2>

            <p>
                Đang kiểm tra tài khoản và truy xuất dữ liệu.
            </p>
        </section>

        <!-- 10. Authentication required -->

        <section
            id="history-auth-required"
            class="history-state-card"
            aria-labelledby="history-auth-title"
            hidden
        >
            <div class="history-state-icon">

                <svg
                    width="32"
                    height="32"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <rect
                        x="4"
                        y="10"
                        width="16"
                        height="11"
                        rx="2"
                    ></rect>

                    <path d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                    <path d="M12 14v3"></path>
                </svg>

            </div>

            <h2 id="history-auth-title">
                Vui lòng đăng nhập
            </h2>

            <p>
                Bạn cần đăng nhập để xem lịch sử
                đặt bàn thuộc tài khoản của mình.
            </p>

            <div class="history-state-actions">

                <a
                    href="login.php"
                    class="history-button history-button-primary"
                >
                    Đăng nhập
                </a>

                <a
                    href="register.php"
                    class="history-button history-button-outline"
                >
                    Đăng ký tài khoản
                </a>

            </div>

            <a
                href="lookup.php"
                class="history-text-link"
            >
                Tra cứu bằng mã đặt bàn
            </a>

        </section>

        <!-- 11. Error state -->

        <section
            id="history-error"
            class="history-state-card"
            aria-labelledby="history-error-title"
            hidden
        >
            <div
                class="history-state-icon history-error-icon"
            >
                <svg
                    width="32"
                    height="32"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    aria-hidden="true"
                >
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M12 7v6"></path>
                    <path d="M12 17h.01"></path>
                </svg>
            </div>

            <h2 id="history-error-title">
                Không thể tải lịch sử
            </h2>

            <p
                id="history-error-message"
                role="alert"
            >
                Vui lòng kiểm tra kết nối và thử lại.
            </p>

            <button
                type="button"
                id="history-retry"
                class="history-button history-button-primary"
            >
                Thử lại
            </button>

        </section>

        <!-- 12. Authenticated history content -->

        <section
            id="history-content"
            class="history-content"
            aria-labelledby="history-list-title"
            aria-busy="false"
            hidden
        >

            <!-- 12.1. Customer overview -->

            <div class="history-welcome">

                <div>
                    <span class="history-section-label">
                        MY TABLEFLOW
                    </span>

                    <h2>
                        Xin chào,
                        <span id="history-customer-name"></span>
                    </h2>

                    <p>
                        Đây là các lượt đặt bàn
                        được liên kết với tài khoản của bạn.
                    </p>
                </div>

                <button
                    type="button"
                    id="history-refresh"
                    class="history-button history-button-outline"
                >
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.7"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path
                            d="M20 11a8 8 0 1 0-2.3 6"
                        ></path>

                        <path d="M20 5v6h-6"></path>
                    </svg>

                    <span id="history-refresh-text">
                        Cập nhật
                    </span>
                </button>

            </div>

            <!-- 12.2. Reservation statistics -->

            <div class="history-stats">

                <article class="history-stat-card">

                    <div class="history-stat-icon">

                        <svg
                            width="25"
                            height="25"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <rect
                                x="3"
                                y="5"
                                width="18"
                                height="16"
                                rx="2"
                            ></rect>

                            <path d="M7 3v4"></path>
                            <path d="M17 3v4"></path>
                            <path d="M3 10h18"></path>
                        </svg>

                    </div>

                    <div class="history-stat-info">

                        <span>Tổng lượt đặt</span>

                        <strong id="history-total">
                            —
                        </strong>

                        <small>Toàn bộ lịch sử</small>

                    </div>

                </article>

                <article class="history-stat-card">

                    <div
                        class="history-stat-icon history-stat-upcoming"
                    >
                        <svg
                            width="25"
                            height="25"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <circle
                                cx="12"
                                cy="12"
                                r="9"
                            ></circle>

                            <path d="M12 7v5l3 2"></path>
                        </svg>
                    </div>

                    <div class="history-stat-info">

                        <span>Lượt đặt sắp tới</span>

                        <strong id="history-upcoming">
                            —
                        </strong>

                        <small>Trong trang hiện tại</small>

                    </div>

                </article>

                <article class="history-stat-card">

                    <div
                        class="history-stat-icon history-stat-completed"
                    >
                        <svg
                            width="25"
                            height="25"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <circle
                                cx="12"
                                cy="12"
                                r="9"
                            ></circle>

                            <path d="m8 12 3 3 5-6"></path>
                        </svg>
                    </div>

                    <div class="history-stat-info">

                        <span>Đã hoàn thành</span>

                        <strong id="history-completed">
                            —
                        </strong>

                        <small>Trong trang hiện tại</small>

                    </div>

                </article>

            </div>

            <!-- 13. Reservation list heading -->

            <div class="history-list-heading">

                <div>

                    <h2 id="history-list-title">
                        Danh sách đặt bàn
                    </h2>

                    <p id="history-result-count">
                        Đang tải dữ liệu...
                    </p>

                </div>

                <div class="history-update-info">

                    <span>Cập nhật gần nhất</span>

                    <strong id="history-last-updated">
                        —
                    </strong>

                </div>

            </div>

            <!-- 14. Search and filters -->

            <div class="history-toolbar">

                <!-- 14.1. Search reservation code -->

                <div class="history-filter-group">

                    <label for="history-search">
                        Tìm kiếm mã đặt bàn
                    </label>

                    <div class="history-search-wrapper">

                        <svg
                            width="20"
                            height="20"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <circle
                                cx="10.5"
                                cy="10.5"
                                r="6.5"
                            ></circle>

                            <path d="m16 16 4 4"></path>
                        </svg>

                        <input
                            type="search"
                            id="history-search"
                            maxlength="40"
                            placeholder="Nhập mã đặt bàn TF-..."
                            autocomplete="off"
                            spellcheck="false"
                        >

                    </div>

                </div>

                <!-- 14.2. Filter reservation status -->

                <div class="history-filter-group">

                    <label for="history-status-filter">
                        Trạng thái
                    </label>

                    <select id="history-status-filter">

                        <option value="all">
                            Tất cả trạng thái
                        </option>

                        <option value="pending">
                            Chờ xác nhận
                        </option>

                        <option value="confirmed">
                            Đã xác nhận
                        </option>

                        <option value="checked_in">
                            Đã đến nhà hàng
                        </option>

                        <option value="completed">
                            Hoàn thành
                        </option>

                        <option value="cancelled">
                            Đã hủy
                        </option>

                    </select>

                </div>

                <!-- 14.3. Reset filters -->

                <button
                    type="button"
                    id="history-clear-filters"
                    class="history-button history-button-outline"
                >
                    Xóa bộ lọc
                </button>

            </div>

            <p class="history-filter-hint">
                Tìm kiếm và lọc trên các lượt đặt
                của trang hiện tại.
            </p>

            <!-- 15. Feedback message -->

            <div
                id="history-message"
                class="history-message"
                role="status"
                aria-live="polite"
                tabindex="-1"
                hidden
            ></div>

            <!-- 16. Reservation cards -->

            <div
                id="history-list"
                class="history-list"
                aria-label="Các lượt đặt bàn"
            >
                <!-- Reservation cards rendered by JavaScript -->
            </div>

            <!-- 17. Empty reservation history -->

            <div
                id="history-empty"
                class="history-state-card history-empty-state"
                hidden
            >
                <div class="history-state-icon">

                    <svg
                        width="36"
                        height="36"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <rect
                            x="3"
                            y="5"
                            width="18"
                            height="16"
                            rx="2"
                        ></rect>

                        <path d="M7 3v4"></path>
                        <path d="M17 3v4"></path>
                        <path d="M3 10h18"></path>
                        <path d="M9 15h6"></path>
                    </svg>

                </div>

                <h3>Bạn chưa có lượt đặt bàn nào</h3>

                <p>
                    Hãy khám phá các không gian ẩm thực
                    và đặt bàn cho trải nghiệm tiếp theo.
                </p>

                <a
                    href="index.php"
                    class="history-button history-button-primary"
                >
                    Đặt bàn ngay
                </a>

            </div>

            <!-- 18. Empty filtered result -->

            <div
                id="history-no-results"
                class="history-state-card history-empty-state"
                hidden
            >
                <div class="history-state-icon">

                    <svg
                        width="32"
                        height="32"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.7"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <circle
                            cx="10"
                            cy="10"
                            r="6"
                        ></circle>

                        <path d="m15 15 5 5"></path>
                        <path d="m8 8 4 4"></path>
                        <path d="m12 8-4 4"></path>
                    </svg>

                </div>

                <h3>Không tìm thấy lượt đặt phù hợp</h3>

                <p>
                    Thử thay đổi mã đặt bàn hoặc bộ lọc
                    trạng thái trên trang hiện tại.
                </p>

                <button
                    type="button"
                    id="history-reset-search"
                    class="history-button history-button-outline"
                >
                    Xóa bộ lọc
                </button>

            </div>

            <!-- 19. Pagination -->

            <nav
                id="history-pagination"
                class="history-pagination"
                aria-label="Phân trang lịch sử đặt bàn"
                hidden
            >

                <span
                    id="history-page-summary"
                    class="history-page-summary"
                ></span>

                <div class="history-page-controls">

                    <button
                        type="button"
                        id="history-prev-page"
                        class="history-page-button"
                        aria-label="Trang trước"
                        disabled
                    >
                        <svg
                            width="18"
                            height="18"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="m15 6-6 6 6 6"></path>
                        </svg>
                    </button>

                    <div
                        id="history-page-numbers"
                        class="history-page-numbers"
                    >
                        <!-- Page numbers rendered by JavaScript -->
                    </div>

                    <button
                        type="button"
                        id="history-next-page"
                        class="history-page-button"
                        aria-label="Trang tiếp theo"
                        disabled
                    >
                        <svg
                            width="18"
                            height="18"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="m9 6 6 6-6 6"></path>
                        </svg>
                    </button>

                </div>

            </nav>

        </section>

        <!-- 20. Support information -->

        <section class="history-support">

            <div class="history-support-icon">

                <svg
                    width="26"
                    height="26"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <circle cx="12" cy="12" r="9"></circle>

                    <path
                        d="M9 9a3 3 0 1 1 5 2.3c-1.5.8-2 1.2-2 2.7"
                    ></path>

                    <path d="M12 17h.01"></path>
                </svg>

            </div>

            <div>

                <h3>Không tìm thấy lượt đặt bàn?</h3>

                <p>
                    Những lượt đặt bàn được thực hiện
                    khi chưa đăng nhập sẽ không tự động
                    xuất hiện trong lịch sử tài khoản.
                    Bạn có thể tra cứu bằng mã đặt bàn
                    và số điện thoại đã sử dụng.
                </p>

            </div>

            <a
                href="lookup.php"
                class="history-button history-button-outline"
            >
                Tra cứu đặt bàn
            </a>

        </section>

        <!-- 21. JavaScript required -->

        <noscript>

            <div class="history-message history-message-error">

                Vui lòng bật JavaScript để sử dụng
                chức năng lịch sử đặt bàn.

            </div>

        </noscript>

    </main>

    <!-- 22. Reservation details dialog -->

    <dialog
        id="history-details-dialog"
        class="history-details-dialog"
        aria-labelledby="history-dialog-title"
    >

        <div class="history-dialog-inner">

            <!-- 22.1. Dialog header -->

            <div class="history-dialog-header">

                <div>

                    <span class="history-section-label">
                        RESERVATION DETAILS
                    </span>

                    <h2 id="history-dialog-title">
                        Chi tiết đặt bàn
                    </h2>

                </div>

                <button
                    type="button"
                    id="history-close-dialog"
                    class="history-dialog-close"
                    aria-label="Đóng chi tiết đặt bàn"
                >
                    <svg
                        width="22"
                        height="22"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <path d="m6 6 12 12"></path>
                        <path d="M18 6 6 18"></path>
                    </svg>
                </button>

            </div>

            <!-- 22.2. Reservation status -->

            <span
                id="history-detail-status"
                class="history-status"
            ></span>

            <!-- 22.3. Reservation code -->

            <div class="history-detail-code-box">

                <span>Mã đặt bàn</span>

                <strong id="history-detail-code"></strong>

                <button
                    type="button"
                    id="history-detail-copy"
                    class="history-button history-button-outline"
                >
                    Sao chép mã
                </button>

            </div>

            <!-- 22.4. Reservation information -->

            <dl class="history-detail-grid">

                <div class="history-detail-item">
                    <dt>Khách hàng</dt>
                    <dd id="history-detail-customer"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Số điện thoại</dt>
                    <dd id="history-detail-phone"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Chi nhánh</dt>
                    <dd id="history-detail-branch"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Thành phố</dt>
                    <dd id="history-detail-city"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Không gian</dt>
                    <dd id="history-detail-area"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Mã bàn</dt>
                    <dd id="history-detail-table"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Số lượng khách</dt>
                    <dd id="history-detail-party"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Ngày đặt bàn</dt>
                    <dd id="history-detail-date"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Khung giờ</dt>
                    <dd id="history-detail-time"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Thời điểm tạo</dt>
                    <dd id="history-detail-created"></dd>
                </div>

                <div class="history-detail-item">
                    <dt>Cập nhật trạng thái</dt>
                    <dd id="history-detail-updated"></dd>
                </div>

            </dl>

            <!-- 22.5. Reservation note -->

            <div class="history-detail-note">

                <h3>Ghi chú</h3>

                <p id="history-detail-note"></p>

            </div>

            <!-- 22.6. Dialog feedback -->

            <p
                id="history-dialog-message"
                class="history-dialog-message"
                role="status"
                aria-live="polite"
                hidden
            ></p>

            <!-- 22.7. Dialog footer -->

            <div class="history-dialog-footer">

                <button
                    type="button"
                    id="history-detail-close"
                    class="history-button history-button-primary"
                >
                    Đóng
                </button>

            </div>

        </div>

    </dialog>

    <!-- 23. Reservation card template -->

    <template id="history-card-template">

        <article class="history-card">

            <!-- 23.1. Card heading -->

            <div class="history-card-header">

                <div class="history-card-code-group">

                    <span>Mã đặt bàn</span>

                    <strong class="history-card-code"></strong>

                </div>

                <span class="history-card-status history-status">
                </span>

            </div>

            <!-- 23.2. Branch information -->

            <div class="history-card-branch">

                <h3 class="history-card-branch-name"></h3>

                <p class="history-card-city"></p>

            </div>

            <!-- 23.3. Booking information -->

            <dl class="history-card-info">

                <div class="history-card-info-item">

                    <dt>
                        <svg
                            width="19"
                            height="19"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <rect
                                x="3"
                                y="5"
                                width="18"
                                height="16"
                                rx="2"
                            ></rect>

                            <path d="M7 3v4"></path>
                            <path d="M17 3v4"></path>
                            <path d="M3 10h18"></path>
                        </svg>

                        Ngày đặt bàn
                    </dt>

                    <dd class="history-card-date"></dd>

                </div>

                <div class="history-card-info-item">

                    <dt>
                        <svg
                            width="19"
                            height="19"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <circle
                                cx="12"
                                cy="12"
                                r="9"
                            ></circle>

                            <path d="M12 7v5l3 2"></path>
                        </svg>

                        Khung giờ
                    </dt>

                    <dd class="history-card-time"></dd>

                </div>

                <div class="history-card-info-item">

                    <dt>
                        <svg
                            width="19"
                            height="19"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path
                                d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"
                            ></path>

                            <circle
                                cx="12"
                                cy="10"
                                r="2.5"
                            ></circle>
                        </svg>

                        Không gian
                    </dt>

                    <dd class="history-card-area"></dd>

                </div>

                <div class="history-card-info-item">

                    <dt>
                        <svg
                            width="19"
                            height="19"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M3 8h18v4H3z"></path>
                            <path d="M6 12v8"></path>
                            <path d="M18 12v8"></path>
                        </svg>

                        Mã bàn
                    </dt>

                    <dd class="history-card-table"></dd>

                </div>

                <div class="history-card-info-item">

                    <dt>
                        <svg
                            width="19"
                            height="19"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <circle
                                cx="9"
                                cy="7"
                                r="3"
                            ></circle>

                            <path
                                d="M3 20v-2a6 6 0 0 1 12 0v2"
                            ></path>

                            <path
                                d="M16 4a3 3 0 0 1 0 6"
                            ></path>

                            <path
                                d="M17 14a5 5 0 0 1 4 5v1"
                            ></path>
                        </svg>

                        Số lượng khách
                    </dt>

                    <dd class="history-card-party"></dd>

                </div>

            </dl>

            <!-- 23.4. Card actions -->

            <div class="history-card-footer">

                <button
                    type="button"
                    class="history-button history-button-outline history-card-copy"
                >
                    <svg
                        width="17"
                        height="17"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.7"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <rect
                            x="8"
                            y="8"
                            width="12"
                            height="12"
                            rx="2"
                        ></rect>

                        <path
                            d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"
                        ></path>
                    </svg>

                    Sao chép mã
                </button>

                <button
                    type="button"
                    class="history-button history-button-primary history-card-details"
                >
                    Xem chi tiết
                </button>

            </div>

        </article>

    </template>

    <!-- 24. Global notification -->

    <div
        id="history-toast"
        class="history-toast"
        role="status"
        aria-live="polite"
        hidden
    ></div>

    <!-- 25. Footer -->

    <footer class="lookup-footer">

        <strong>TableFlow</strong>

        <p>Taste Across Asia</p>

        <small>
            &copy; <?= date('Y') ?> TableFlow.
            All rights reserved.
        </small>

    </footer>

</body>

</html>