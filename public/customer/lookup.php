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

    <title>Tra cứu đặt bàn | TableFlow</title>

    <link
        rel="stylesheet"
        href="../assets/css/customer/lookup.css"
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
        src="../assets/js/customer/lookup.js"
    ></script>

</head>

<body>

    <!-- ==========================================
         HEADER
         ========================================== -->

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

            </nav>

        </div>

    </header>


    <!-- ==========================================
         MAIN CONTENT
         ========================================== -->

    <main class="lookup-container">

        <!-- INTRODUCTION -->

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


        <!-- ==========================================
             LOOKUP FORM
             ========================================== -->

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

                    <!-- RESERVATION CODE -->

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


                    <!-- PHONE NUMBER -->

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


                    <!-- SUBMIT BUTTON -->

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


            <noscript>

                <p class="message error">
                    Vui lòng bật JavaScript để sử dụng
                    chức năng tra cứu đặt bàn.
                </p>

            </noscript>


            <!-- LOOKUP FEEDBACK -->

            <div
                id="lookup-message"
                class="message"
                role="status"
                aria-live="polite"
                tabindex="-1"
                hidden
            ></div>

        </section>


        <!-- ==========================================
             RESERVATION RESULT
             ========================================== -->

        <section
            id="lookup-result"
            class="result-section"
            aria-labelledby="result-title"
            hidden
        >

            <!-- RESERVATION INFORMATION -->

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


                <!-- RESERVATION CODE -->

                <div class="reservation-code-box">

                    <span>Mã đặt bàn</span>

                    <strong id="result-code"></strong>

                </div>


                <!-- RESERVATION DETAILS -->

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


                <!-- CUSTOMER NOTE -->

                <div
                    id="result-note-container"
                    class="reservation-note"
                    hidden
                >

                    <h3>Ghi chú</h3>

                    <p id="result-note"></p>

                </div>

            </article>


            <!-- ==========================================
                 RESERVATION JOURNEY
                 ========================================== -->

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


                <!-- JOURNEY TIMELINE -->

                <ol
                    id="journey-list"
                    class="journey-list"
                >

                    <!-- Rendered by JavaScript -->

                </ol>


                <!-- JOURNEY STATUS MESSAGE -->

                <div
                    id="journey-message"
                    class="journey-message"
                ></div>


                <!-- LAST UPDATED TIME -->

                <div class="refresh-information">

                    <span>
                        Lần cập nhật gần nhất
                    </span>

                    <strong id="last-updated"></strong>

                </div>


                <!-- REFRESH RESERVATION STATUS -->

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


                <p class="refresh-hint">

                    Trạng thái được cập nhật khi bạn
                    nhấn nút Cập nhật trạng thái.

                </p>

            </article>


            <!-- ==========================================
                 RESULT ACTIONS
                 ========================================== -->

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


        <!-- ==========================================
             SUPPORT INFORMATION
             ========================================== -->

        <section class="support-card">

            <h3>Cần hỗ trợ?</h3>

            <p>
                Nếu không tìm thấy đơn đặt bàn hoặc cần
                thay đổi thông tin, vui lòng liên hệ
                trực tiếp với chi nhánh đã đặt.
            </p>

        </section>

    </main>


    <!-- ==========================================
         FOOTER
         ========================================== -->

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
