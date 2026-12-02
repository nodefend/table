<?php

declare(strict_types=1);

header('Cache-Control: no-store, private');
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

    <title>Đăng ký | TableFlow</title>


    <!-- SHARED STYLESHEET -->

    <link
        rel="stylesheet"
        href="../assets/css/common.css"
    >


    <!-- BOOKING HEADER STYLE -->

    <link
        rel="stylesheet"
        href="../assets/css/customer/booking.css"
    >


    <!-- AUTHENTICATION STYLE -->

    <link
        rel="stylesheet"
        href="../assets/css/customer/auth.css"
    >
    <link rel="stylesheet" href="../assets/css/customer/clay.css">


    <!-- SHARED API CLIENT -->

    <script
        defer
        src="../assets/js/api.js"
        data-api-base="../../api/"
    ></script>


    <!-- CUSTOMER AUTHENTICATION -->

    <script
        defer
        src="../assets/js/customer/auth.js"
    ></script>

</head>

<body data-auth-page="register">

    <!-- =========================================
         HEADER
         ========================================= -->

    <header class="customer-header">

        <div class="tf-container header-content">

            <a
                href="./index.php"
                class="brand"
            >
                TableFlow.
            </a>

            <nav
                class="customer-nav"
                aria-label="Điều hướng khách hàng"
            >

                <a href="./index.php">
                    Đặt bàn
                </a>

                <a href="./menu.php">
                    Thực đơn
                </a>

                <a href="./lookup.php">
                    Tra cứu đặt bàn
                </a>

                <a
                    href="./register.php"
                    class="active"
                    aria-current="page"
                >
                    Đăng ký
                </a>

            </nav>

        </div>

    </header>


    <!-- =========================================
         MAIN CONTENT
         ========================================= -->

    <main class="auth-container">

        <section class="auth-card">


            <!-- AUTHENTICATION HEADING -->

            <div class="auth-heading">

                <div
                    class="auth-icon"
                    aria-hidden="true"
                >

                    <svg
                        width="32"
                        height="32"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.6"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >

                        <circle
                            cx="9"
                            cy="7"
                            r="4"
                        />

                        <path
                            d="M2 21v-2a7 7 0 0 1 14 0v2"
                        />

                        <path d="M19 8v6"/>

                        <path d="M16 11h6"/>

                    </svg>

                </div>

                <span class="auth-eyebrow">

                    TABLEFLOW MEMBERSHIP

                </span>

                <h1>Tạo tài khoản</h1>

                <p>

                    Trở thành thành viên TableFlow và
                    lưu giữ những trải nghiệm ẩm thực
                    của bạn.

                </p>

            </div>


            <!-- =========================================
                 AUTHENTICATION TABS
                 ========================================= -->

            <div class="auth-tabs">

                <a
                    href="./login.php"
                    class="auth-tab"
                >
                    Đăng nhập
                </a>

                <a
                    href="./register.php"
                    class="auth-tab is-active"
                    aria-current="page"
                >
                    Đăng ký
                </a>

            </div>


            <!-- =========================================
                 STATUS MESSAGE
                 ========================================= -->

            <div
                id="auth-message"
                class="auth-message"
                role="status"
                aria-live="polite"
                hidden
            ></div>


            <!-- =========================================
                 REGISTER FORM
                 ========================================= -->

            <form
                id="auth-form"
                class="auth-form"
                method="post"
                novalidate
            >

                <fieldset id="auth-fields">


                    <!-- FULL NAME FIELD -->

                    <div class="auth-field">

                        <label for="full_name">

                            Họ và tên

                        </label>

                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            placeholder="Nhập họ và tên"
                            autocomplete="name"
                            maxlength="120"
                            required
                            aria-describedby="full_name-error"
                        >

                        <span
                            id="full_name-error"
                            class="auth-field-error"
                        ></span>

                    </div>


                    <!-- EMAIL FIELD -->

                    <div class="auth-field">

                        <label for="email">

                            Địa chỉ email

                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Nhập địa chỉ email"
                            autocomplete="email"
                            maxlength="254"
                            required
                            aria-describedby="email-error"
                        >

                        <span
                            id="email-error"
                            class="auth-field-error"
                        ></span>

                    </div>


                    <!-- PHONE FIELD -->

                    <div class="auth-field">

                        <label for="phone">

                            Số điện thoại

                        </label>

                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            placeholder="Nhập số điện thoại"
                            autocomplete="tel"
                            maxlength="30"
                            required
                            aria-describedby="phone-error"
                        >

                        <span
                            id="phone-error"
                            class="auth-field-error"
                        ></span>

                    </div>


                    <!-- PASSWORD FIELD -->

                    <div class="auth-field">

                        <label for="password">

                            Mật khẩu

                        </label>

                        <div class="auth-password-wrapper">

                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Tạo mật khẩu"
                                autocomplete="new-password"
                                maxlength="72"
                                required
                                aria-describedby="password-hint password-error"
                            >

                            <button
                                type="button"
                                class="auth-password-toggle"
                                data-password-target="password"
                                aria-label="Hiện mật khẩu"
                                aria-pressed="false"
                            >

                                <svg
                                    width="20"
                                    height="20"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >

                                    <path
                                        d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"
                                    />

                                    <circle
                                        cx="12"
                                        cy="12"
                                        r="3"
                                    />

                                    <path
                                        class="auth-eye-slash"
                                        d="M3 3l18 18"
                                    />

                                </svg>

                            </button>

                        </div>

                        <p
                            id="password-hint"
                            class="auth-field-hint"
                        >

                            Mật khẩu tối thiểu 8 ký tự.

                        </p>

                        <span
                            id="password-error"
                            class="auth-field-error"
                        ></span>

                    </div>


                    <!-- CONFIRM PASSWORD FIELD -->

                    <div class="auth-field">

                        <label for="confirm_password">

                            Xác nhận mật khẩu

                        </label>

                        <div class="auth-password-wrapper">

                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                placeholder="Nhập lại mật khẩu"
                                autocomplete="new-password"
                                maxlength="72"
                                required
                                aria-describedby="confirm_password-error"
                            >

                            <button
                                type="button"
                                class="auth-password-toggle"
                                data-password-target="confirm_password"
                                aria-label="Hiện mật khẩu xác nhận"
                                aria-pressed="false"
                            >

                                <svg
                                    width="20"
                                    height="20"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >

                                    <path
                                        d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"
                                    />

                                    <circle
                                        cx="12"
                                        cy="12"
                                        r="3"
                                    />

                                    <path
                                        class="auth-eye-slash"
                                        d="M3 3l18 18"
                                    />

                                </svg>

                            </button>

                        </div>

                        <span
                            id="confirm_password-error"
                            class="auth-field-error"
                        ></span>

                    </div>


                    <!-- REGISTER SUBMIT BUTTON -->

                    <button
                        type="submit"
                        id="auth-submit"
                        class="auth-submit-button"
                        disabled
                    >

                        <span
                            id="auth-spinner"
                            class="auth-spinner"
                            hidden
                        ></span>

                        <span id="auth-submit-text">

                            Đăng ký tài khoản

                        </span>

                    </button>

                </fieldset>

            </form>


            <!-- JAVASCRIPT REQUIRED -->

            <noscript>

                <p class="auth-noscript">

                    Vui lòng bật JavaScript để đăng ký.

                </p>

            </noscript>


            <!-- =========================================
                 LOGIN LINK
                 ========================================= -->

            <p class="auth-switch">

                Bạn đã có tài khoản?

                <a href="./login.php">

                    Đăng nhập ngay

                </a>

            </p>


            <!-- DIVIDER -->

            <div class="auth-divider">

                <span>Hoặc</span>

            </div>


            <!-- GUEST ACCESS -->

            <a
                href="./index.php"
                class="auth-guest-button"
            >

                Tiếp tục với tư cách khách vãng lai

            </a>

        </section>


        <!-- FOOTER -->

        <p class="auth-footer">

            TABLEFLOW &mdash; TASTE ACROSS ASIA

        </p>

    </main>

</body>

</html>