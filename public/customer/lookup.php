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

    <meta name="referrer" content="no-referrer">

    <title>Tra cứu đặt bàn | TableFlow</title>


    <!-- 01. Lookup styles -->

    <link
        rel="stylesheet"
        href="../assets/css/customer/lookup.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/customer/customer-nav.css"
    >
    <link rel="stylesheet" href="../assets/css/customer/clay.css">


    <!-- 02. Shared API client -->

    <script
        defer
        src="../assets/js/api.js"
        data-api-base="../../api/"
    ></script>


    <!-- 03. Reservation lookup logic -->

    <script
        defer
        src="../assets/js/customer/lookup.js"
    ></script>


    <!-- 04. Customer account navigation -->

    <script
        defer
        src="../assets/js/customer/customer-nav.js"
    ></script>

</head>

<body>

    <!-- 05. Header -->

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
                    class="tf-topbar__link is-active"
                    aria-current="page"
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


    <!-- 06. Main content -->

    <main class="lookup-container">


        <!-- 07. Introduction -->

        <section class="lookup-hero">

            <span class="hero-label">
                RESERVATION JOURNEY
            </span>

            <h1>Tra cứu đặt bàn</h1>

            <p>
                Theo dõi trạng thái và hành trình đặt bàn
                của bạn tại TableFlow.
            </p>

        </section>


        <!-- 08. Lookup form -->

        <section
            class="lookup-card"
            aria-labelledby="lookup-title"
        >

            <div class="section-heading">

                <h2 id="lookup-title">
                    Thông tin tra cứu
                </h2>

                <p>
                    Nhập mã đặt bàn và số điện thoại
                    đã sử dụng khi đặt bàn.
                </p>

            </div>

            <form
                id="lookup-form"
                method="post"
                novalidate
            >

                <fieldset id="lookup-fields">


                    <!-- 08.1. Reservation code -->

                    <div class="form-group">

                        <label for="reservation-code">

                            Mã đặt bàn

                            <span class="required">*</span>

                        </label>

                        <input
                            type="text"
                            id="reservation-code"
                            name="reservation_code"
                            maxlength="40"
                            placeholder="Nhập mã đặt bàn TF-..."
                            autocomplete="off"
                            spellcheck="false"
                            aria-describedby="code-error"
                            required
                        >

                        <small
                            id="code-error"
                            class="field-error"
                        ></small>

                    </div>


                    <!-- 08.2. Phone number -->

                    <div class="form-group">

                        <label for="reservation-phone">

                            Số điện thoại

                            <span class="required">*</span>

                        </label>

                        <input
                            type="tel"
                            id="reservation-phone"
                            name="phone"
                            maxlength="40"
                            placeholder="Nhập số điện thoại đặt bàn"
                            autocomplete="tel"
                            aria-describedby="phone-error"
                            required
                        >

                        <small
                            id="phone-error"
                            class="field-error"
                        ></small>

                    </div>


                    <!-- 08.3. Submit button -->

                    <button
                        type="submit"
                        id="lookup-submit"
                        class="lookup-button primary-button"
                        disabled
                    >

                        <span
                            id="lookup-spinner"
                            class="spinner"
                            aria-hidden="true"
                            hidden
                        ></span>

                        <span id="lookup-submit-text">
                            Tra cứu đặt bàn
                        </span>

                    </button>

                </fieldset>

            </form>


            <!-- 08.4. JavaScript required -->

            <noscript>

                <p class="message error">

                    Vui lòng bật JavaScript để sử dụng
                    chức năng tra cứu đặt bàn.

                </p>

            </noscript>


            <!-- 08.5. Lookup feedback -->

            <div
                id="lookup-message"
                class="message"
                role="status"
                aria-live="polite"
                tabindex="-1"
                hidden
            ></div>

        </section>


        <!-- 09. Reservation result -->

        <section
            id="lookup-result"
            class="result-section"
            aria-labelledby="result-title"
            hidden
        >


            <!-- 09.1. Reservation information -->

            <article class="lookup-card">

                <div class="result-heading">

                    <div>

                        <span class="section-label">
                            RESERVATION DETAILS
                        </span>

                        <h2
                            id="result-title"
                            tabindex="-1"
                        >
                            Thông tin đặt bàn
                        </h2>

                    </div>

                    <span
                        id="result-status"
                        class="status-badge"
                    ></span>

                </div>


                <!-- 09.2. Reservation code -->

                <div class="reservation-code-box">

                    <span>Mã đặt bàn</span>

                    <strong id="result-code"></strong>

                </div>


                <!-- 09.3. Reservation details -->

                <dl class="details-grid">

                    <div class="detail-item">

                        <dt>Khách hàng</dt>

                        <dd id="result-customer"></dd>

                    </div>

                    <div class="detail-item">

                        <dt>Chi nhánh</dt>

                        <dd id="result-branch"></dd>

                    </div>

                    <div class="detail-item">

                        <dt>Thành phố</dt>

                        <dd id="result-city"></dd>

                    </div>

                    <div class="detail-item">

                        <dt>Số lượng khách</dt>

                        <dd id="result-party"></dd>

                    </div>

                    <div class="detail-item">

                        <dt>Ngày đặt bàn</dt>

                        <dd id="result-date"></dd>

                    </div>

                    <div class="detail-item">

                        <dt>Khung giờ</dt>

                        <dd id="result-time"></dd>

                    </div>

                    <div class="detail-item">

                        <dt>Khu vực</dt>

                        <dd id="result-area"></dd>

                    </div>

                    <div class="detail-item">

                        <dt>Mã bàn</dt>

                        <dd id="result-table"></dd>

                    </div>

                </dl>


                <!-- 09.4. Customer note -->

                <div
                    id="result-note-container"
                    class="reservation-note"
                    hidden
                >

                    <h3>Ghi chú</h3>

                    <p id="result-note"></p>

                </div>

            </article>


            <!-- 10. Reservation Journey -->

            <article class="lookup-card journey-card">

                <div class="section-heading">

                    <span class="section-label">
                        YOUR JOURNEY
                    </span>

                    <h2>Hành trình đặt bàn</h2>

                    <p>
                        Theo dõi tiến trình phục vụ
                        của nhà hàng.
                    </p>

                </div>


                <!-- 10.1. Journey timeline -->

                <ol
                    id="journey-list"
                    class="journey-list"
                >

                    <!-- Rendered by JavaScript -->

                </ol>


                <!-- 10.2. Journey status message -->

                <div
                    id="journey-message"
                    class="journey-message"
                ></div>


                <!-- 10.3. Last updated time -->

                <div class="refresh-information">

                    <span>
                        Lần cập nhật gần nhất
                    </span>

                    <strong id="last-updated"></strong>

                </div>


                <!-- 10.4. Refresh reservation status -->

                <button
                    type="button"
                    id="refresh-reservation"
                    class="lookup-button outline-button"
                >

                    <span
                        id="refresh-spinner"
                        class="spinner"
                        aria-hidden="true"
                        hidden
                    ></span>

                    <span id="refresh-button-text">
                        Cập nhật trạng thái
                    </span>

                </button>


                <!-- 10.5. Refresh hint -->

                <p class="refresh-hint">

                    Trạng thái được cập nhật khi bạn
                    nhấn nút Cập nhật trạng thái.

                </p>

            </article>


            <!-- 11. Result actions -->

            <div class="result-actions">

                <button
                    type="button"
                    id="new-lookup"
                    class="lookup-button secondary-button"
                >

                    Tra cứu đơn khác

                </button>

                <a
                    href="index.php"
                    class="lookup-button primary-button"
                >

                    Đặt bàn mới

                </a>

            </div>

        </section>


        <!-- 12. Support information -->

        <section class="support-card">

            <h3>Cần hỗ trợ?</h3>

            <p>
                Nếu không tìm thấy đơn đặt bàn hoặc cần
                thay đổi thông tin, vui lòng liên hệ
                trực tiếp với chi nhánh đã đặt.
            </p>

        </section>

    </main>


    <!-- 13. Footer -->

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