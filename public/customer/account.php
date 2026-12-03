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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">

    <title>Tài khoản của tôi | TableFlow</title>

    <!-- 02. Stylesheets -->

    <link rel="stylesheet" href="../assets/css/customer/lookup.css">
    <link rel="stylesheet" href="../assets/css/customer/account.css">
    <link rel="stylesheet" href="../assets/css/customer/customer-nav.css">
    <link rel="stylesheet" href="../assets/css/customer/clay.css">

    <!-- 03. JavaScript dependencies -->

    <script
        defer
        src="../assets/js/api.js"
        data-api-base="../../api/"
    ></script>

    <script defer src="../assets/js/customer/customer-nav.js"></script>
    <script defer src="../assets/js/customer/account.js"></script>
</head>

<body class="account-page">

    <!-- 04. Header -->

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
                <a href="index.php" class="tf-topbar__link">
                    Đặt bàn
                </a>

                <a href="menu.php" class="tf-topbar__link">
                    Thực đơn
                </a>

                <a href="lookup.php" class="tf-topbar__link">
                    Tra cứu đặt bàn
                </a>

                <a href="login.php" class="tf-topbar__link">
                    Đăng nhập
                </a>
            </nav>

        </div>
    </header>

    <!-- 05. Main content -->

    <main class="account-container">

        <!-- 06. Hero section -->

        <section class="account-hero">

            <div>
                <span class="account-eyebrow">
                    MY TABLEFLOW
                </span>

                <h1>Tài khoản của tôi</h1>

                <p>
                    Quản lý thông tin cá nhân và bảo mật
                    tài khoản của bạn tại TableFlow.
                </p>
            </div>

            <a
                href="my-reservations.php"
                class="account-button account-button-primary"
            >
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
                    <rect x="3" y="5" width="18" height="16" rx="2"></rect>
                    <path d="M7 3v4"></path>
                    <path d="M17 3v4"></path>
                    <path d="M3 10h18"></path>
                </svg>

                Lịch sử đặt bàn
            </a>

        </section>

        <!-- 07. Loading state -->

        <section
            id="account-loading"
            class="account-state-card"
            role="status"
            aria-live="polite"
        >
            <span class="account-spinner" aria-hidden="true"></span>

            <h2>Đang tải thông tin tài khoản</h2>

            <p>
                Đang kiểm tra phiên đăng nhập của bạn.
            </p>
        </section>

        <!-- 08. Authentication required -->

        <section
            id="account-auth-required"
            class="account-state-card"
            hidden
        >
            <div class="account-state-icon">
                <svg
                    width="32"
                    height="32"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <rect x="4" y="10" width="16" height="11" rx="2"></rect>
                    <path d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                    <path d="M12 14v3"></path>
                </svg>
            </div>

            <h2>Vui lòng đăng nhập</h2>

            <p>
                Bạn cần đăng nhập để quản lý thông tin
                và mật khẩu tài khoản.
            </p>

            <div class="account-state-actions">

                <a
                    href="login.php"
                    class="account-button account-button-primary"
                >
                    Đăng nhập
                </a>

                <a
                    href="register.php"
                    class="account-button account-button-outline"
                >
                    Đăng ký
                </a>

            </div>
        </section>

        <!-- 09. Error state -->

        <section
            id="account-error"
            class="account-state-card"
            hidden
        >
            <div class="account-state-icon account-error-icon">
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

            <h2>Không thể tải tài khoản</h2>

            <p id="account-error-message" role="alert">
                Vui lòng kiểm tra kết nối và thử lại.
            </p>

            <button
                type="button"
                id="account-retry"
                class="account-button account-button-primary"
            >
                Thử lại
            </button>
        </section>

        <!-- 10. Authenticated account content -->

        <div id="account-content" class="account-content" hidden>

            <!-- 11. Customer overview -->

            <section class="account-overview">

                <div
                    id="account-avatar"
                    class="account-avatar"
                    aria-hidden="true"
                >
                    TF
                </div>

                <div class="account-overview-info">

                    <span class="account-section-label">
                        TABLEFLOW MEMBER
                    </span>

                    <h2 id="account-display-name"></h2>

                    <p id="account-display-email"></p>

                    <span class="account-active-status">
                        Tài khoản đang hoạt động
                    </span>

                </div>

                <div class="account-member-info">

                    <span>Thành viên từ</span>

                    <strong id="account-member-since">
                        —
                    </strong>

                </div>

            </section>

            <!-- 12. Account layout -->

            <div class="account-layout">

                <!-- 13. Account sidebar -->

                <aside class="account-sidebar">

                    <nav aria-label="Quản lý tài khoản">

                        <a
                            href="#personal-information"
                            class="account-sidebar-link is-active"
                            data-account-section="personal-information"
                        >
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
                                <circle cx="12" cy="8" r="4"></circle>
                                <path d="M4 21v-2a8 8 0 0 1 16 0v2"></path>
                            </svg>

                            Thông tin cá nhân
                        </a>

                        <a
                            href="#change-password"
                            class="account-sidebar-link"
                            data-account-section="change-password"
                        >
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
                                <rect x="4" y="10" width="16" height="11" rx="2"></rect>
                                <path d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                            </svg>

                            Đổi mật khẩu
                        </a>

                        <a
                            href="my-reservations.php"
                            class="account-sidebar-link"
                        >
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
                                <rect x="3" y="5" width="18" height="16" rx="2"></rect>
                                <path d="M7 3v4"></path>
                                <path d="M17 3v4"></path>
                                <path d="M3 10h18"></path>
                            </svg>

                            Lịch sử đặt bàn
                        </a>

                    </nav>

                    <div class="account-sidebar-note">
                        <h3>Bảo mật tài khoản</h3>

                        <p>
                            Không chia sẻ mật khẩu
                            hoặc thông tin đăng nhập
                            với người khác.
                        </p>
                    </div>

                </aside>

                <!-- 14. Account forms -->

                <div class="account-main">

                    <!-- 15. Personal information -->

                    <section
                        id="personal-information"
                        class="account-card"
                        aria-labelledby="profile-title"
                    >

                        <div class="account-card-heading">

                            <div class="account-card-icon">
                                <svg
                                    width="24"
                                    height="24"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    aria-hidden="true"
                                >
                                    <circle cx="12" cy="8" r="4"></circle>
                                    <path d="M4 21v-2a8 8 0 0 1 16 0v2"></path>
                                </svg>
                            </div>

                            <div>
                                <h2 id="profile-title">
                                    Thông tin cá nhân
                                </h2>

                                <p>
                                    Cập nhật thông tin liên hệ
                                    sử dụng cho các lượt đặt bàn.
                                </p>
                            </div>

                        </div>

                        <form
                            id="profile-form"
                            method="post"
                            novalidate
                        >
                            <fieldset id="profile-fields" disabled>

                                <!-- 15.1. Full name -->

                                <div class="account-form-group">

                                    <label for="profile-full-name">
                                        Họ và tên
                                        <span class="account-required">*</span>
                                    </label>

                                    <input
                                        type="text"
                                        id="profile-full-name"
                                        name="full_name"
                                        maxlength="120"
                                        autocomplete="name"
                                        placeholder="Nhập họ và tên"
                                        aria-describedby="profile-full-name-error"
                                        required
                                    >

                                    <small
                                        id="profile-full-name-error"
                                        class="account-field-error"
                                    ></small>

                                </div>

                                <!-- 15.2. Email -->

                                <div class="account-form-group">

                                    <label for="profile-email">
                                        Địa chỉ email
                                    </label>

                                    <div class="account-readonly-wrapper">

                                        <input
                                            type="email"
                                            id="profile-email"
                                            autocomplete="email"
                                            readonly
                                            aria-describedby="profile-email-hint"
                                        >

                                        <svg
                                            width="18"
                                            height="18"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.7"
                                            stroke-linecap="round"
                                            aria-hidden="true"
                                        >
                                            <rect x="4" y="10" width="16" height="11" rx="2"></rect>
                                            <path d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                                        </svg>

                                    </div>

                                    <small
                                        id="profile-email-hint"
                                        class="account-field-hint"
                                    >
                                        Email đăng nhập không thể thay đổi.
                                    </small>

                                </div>

                                <!-- 15.3. Phone number -->

                                <div class="account-form-group">

                                    <label for="profile-phone">
                                        Số điện thoại
                                        <span class="account-required">*</span>
                                    </label>

                                    <input
                                        type="tel"
                                        id="profile-phone"
                                        name="phone"
                                        maxlength="30"
                                        autocomplete="tel"
                                        placeholder="Nhập số điện thoại"
                                        aria-describedby="profile-phone-error"
                                        required
                                    >

                                    <small
                                        id="profile-phone-error"
                                        class="account-field-error"
                                    ></small>

                                </div>

                                <!-- 15.4. Profile actions -->

                                <div class="account-form-actions">

                                    <button
                                        type="button"
                                        id="profile-reset"
                                        class="account-button account-button-outline"
                                    >
                                        Khôi phục
                                    </button>

                                    <button
                                        type="submit"
                                        id="profile-submit"
                                        class="account-button account-button-primary"
                                        disabled
                                    >
                                        <span
                                            id="profile-spinner"
                                            class="account-button-spinner"
                                            aria-hidden="true"
                                            hidden
                                        ></span>

                                        <span id="profile-submit-text">
                                            Lưu thay đổi
                                        </span>
                                    </button>

                                </div>

                            </fieldset>
                        </form>

                        <div
                            id="profile-message"
                            class="account-message"
                            role="status"
                            aria-live="polite"
                            tabindex="-1"
                            hidden
                        ></div>

                    </section>

                    <!-- 16. Change password -->

                    <section
                        id="change-password"
                        class="account-card"
                        aria-labelledby="password-title"
                    >

                        <div class="account-card-heading">

                            <div class="account-card-icon">
                                <svg
                                    width="24"
                                    height="24"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6z"></path>
                                    <path d="m9 12 2 2 4-4"></path>
                                </svg>
                            </div>

                            <div>
                                <h2 id="password-title">
                                    Đổi mật khẩu
                                </h2>

                                <p>
                                    Sử dụng mật khẩu mạnh để
                                    bảo vệ tài khoản của bạn.
                                </p>
                            </div>

                        </div>

                        <form
                            id="password-form"
                            method="post"
                            novalidate
                        >
                            <fieldset id="password-fields" disabled>

                                <!-- 16.1. Current password -->

                                <div class="account-form-group">

                                    <label for="current-password">
                                        Mật khẩu hiện tại
                                        <span class="account-required">*</span>
                                    </label>

                                    <div class="account-password-wrapper">

                                        <input
                                            type="password"
                                            id="current-password"
                                            name="current_password"
                                            maxlength="72"
                                            autocomplete="current-password"
                                            placeholder="Nhập mật khẩu hiện tại"
                                            aria-describedby="current-password-error"
                                            required
                                        >

                                        <button
                                            type="button"
                                            class="account-password-toggle"
                                            data-password-target="current-password"
                                            aria-label="Hiện mật khẩu"
                                            aria-controls="current-password"
                                            aria-pressed="false"
                                        >
                                            Hiện
                                        </button>

                                    </div>

                                    <small
                                        id="current-password-error"
                                        class="account-field-error"
                                    ></small>

                                </div>

                                <!-- 16.2. New password -->

                                <div class="account-form-group">

                                    <label for="new-password">
                                        Mật khẩu mới
                                        <span class="account-required">*</span>
                                    </label>

                                    <div class="account-password-wrapper">

                                        <input
                                            type="password"
                                            id="new-password"
                                            name="new_password"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            placeholder="Nhập mật khẩu mới"
                                            aria-describedby="new-password-error"
                                            required
                                        >

                                        <button
                                            type="button"
                                            class="account-password-toggle"
                                            data-password-target="new-password"
                                            aria-label="Hiện mật khẩu"
                                            aria-controls="new-password"
                                            aria-pressed="false"
                                        >
                                            Hiện
                                        </button>

                                    </div>

                                    <small
                                        id="new-password-error"
                                        class="account-field-error"
                                    ></small>

                                </div>

                                <!-- 16.3. Confirm new password -->

                                <div class="account-form-group">

                                    <label for="confirm-password">
                                        Xác nhận mật khẩu mới
                                        <span class="account-required">*</span>
                                    </label>

                                    <div class="account-password-wrapper">

                                        <input
                                            type="password"
                                            id="confirm-password"
                                            name="confirm_password"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            placeholder="Nhập lại mật khẩu mới"
                                            aria-describedby="confirm-password-error"
                                            required
                                        >

                                        <button
                                            type="button"
                                            class="account-password-toggle"
                                            data-password-target="confirm-password"
                                            aria-label="Hiện mật khẩu"
                                            aria-controls="confirm-password"
                                            aria-pressed="false"
                                        >
                                            Hiện
                                        </button>

                                    </div>

                                    <small
                                        id="confirm-password-error"
                                        class="account-field-error"
                                    ></small>

                                </div>

                                <!-- 16.4. Password requirements -->

                                <div class="account-password-rules">

                                    <strong>Yêu cầu mật khẩu mới</strong>

                                    <ul>
                                        <li>Ít nhất 8 ký tự.</li>
                                        <li>Không vượt quá 72 byte.</li>
                                        <li>Khác mật khẩu hiện tại.</li>
                                        <li>Hai mật khẩu mới phải trùng khớp.</li>
                                    </ul>

                                </div>

                                <!-- 16.5. Password actions -->

                                <div class="account-form-actions">

                                    <button
                                        type="button"
                                        id="password-reset"
                                        class="account-button account-button-outline"
                                    >
                                        Xóa nội dung
                                    </button>

                                    <button
                                        type="submit"
                                        id="password-submit"
                                        class="account-button account-button-primary"
                                        disabled
                                    >
                                        <span
                                            id="password-spinner"
                                            class="account-button-spinner"
                                            aria-hidden="true"
                                            hidden
                                        ></span>

                                        <span id="password-submit-text">
                                            Đổi mật khẩu
                                        </span>
                                    </button>

                                </div>

                            </fieldset>
                        </form>

                        <div
                            id="password-message"
                            class="account-message"
                            role="status"
                            aria-live="polite"
                            tabindex="-1"
                            hidden
                        ></div>

                    </section>

                    <!-- 17. Security note -->

                    <section class="account-support">

                        <div class="account-support-icon">
                            <svg
                                width="25"
                                height="25"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                aria-hidden="true"
                            >
                                <circle cx="12" cy="12" r="9"></circle>
                                <path d="M12 11v5"></path>
                                <path d="M12 7h.01"></path>
                            </svg>
                        </div>

                        <div>
                            <h3>Lưu ý về thông tin tài khoản</h3>

                            <p>
                                Thay đổi thông tin cá nhân không làm
                                thay đổi thông tin liên hệ đã được lưu
                                trong các lượt đặt bàn trước đó.
                            </p>
                        </div>

                    </section>

                </div>

            </div>

        </div>

        <!-- 18. JavaScript fallback -->

        <noscript>
            <div class="account-message account-message-error">
                Vui lòng bật JavaScript để sử dụng
                chức năng quản lý tài khoản.
            </div>
        </noscript>

    </main>

    <!-- 19. Toast notification -->

    <div
        id="account-toast"
        class="account-toast"
        role="status"
        aria-live="polite"
        hidden
    ></div>

    <!-- 20. Footer -->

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