<?php

declare(strict_types=1);

?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Đặt bàn | TableFlow</title>

    <link rel="stylesheet"
          href="../assets/css/common.css">

    <link rel="stylesheet"
          href="../assets/css/customer/booking.css">
</head>

<body>

    <!-- =====================================
         HEADER AND NAVIGATION
         ===================================== -->

    <header class="customer-header">
        <div class="tf-container header-content">

            <a href="./index.php" class="brand">
                TableFlow.
            </a>

            <nav class="customer-nav">
                <a href="./index.php" class="active">
                    Đặt bàn
                </a>
            </nav>

        </div>
    </header>


    <!-- =====================================
         MAIN BOOKING CONTAINER
         ===================================== -->

    <main class="tf-container booking-container">

        <!-- Page introduction -->

        <section class="booking-intro">

            <p class="eyebrow">
                TABLEFLOW RESTAURANT
            </p>

            <h1>Đặt bàn tại nhà hàng</h1>

            <p>
                Lựa chọn không gian phù hợp
                cho những khoảnh khắc đáng nhớ.
            </p>

        </section>


        <!-- Booking progress -->

        <section class="booking-progress"
                 aria-label="Tiến trình đặt bàn">

            <div class="step active"
                 data-step="1"
                 aria-current="step">
                <span>1</span>
                Chi nhánh
            </div>

            <div class="step" data-step="2">
                <span>2</span>
                Không gian
            </div>

            <div class="step" data-step="3">
                <span>3</span>
                Chọn bàn
            </div>

            <div class="step" data-step="4">
                <span>4</span>
                Xác nhận
            </div>

        </section>


        <!-- =====================================
             STEP 1: BRANCH SELECTION
             ===================================== -->

        <div id="booking-step-1"
             class="booking-panel">

            <section class="tf-card">

                <h2>1. Chọn chi nhánh</h2>

                <!-- City filter -->

                <div class="branch-filter">

                    <label for="city-select">
                        Địa phương
                    </label>

                    <select id="city-select"
                            class="tf-input"
                            disabled>

                        <option value="">
                            Đang tải dữ liệu...
                        </option>

                    </select>

                </div>

                <!-- Loading and error messages -->

                <p id="branch-message"
                   role="status"
                   aria-live="polite">
                </p>

                <button id="retry-button"
                        class="tf-btn tf-btn--outline"
                        type="button"
                        hidden>
                    Thử lại
                </button>

                <!-- Dynamic branch cards -->

                <div id="branch-list"
                     class="branch-grid">
                </div>

            </section>


            <!-- Selected branch summary -->

            <section id="selected-branch"
                     class="tf-card selected-branch"
                     aria-live="polite"
                     hidden>

                <h2>Chi nhánh đã chọn</h2>

                <p id="selected-branch-name"></p>

                <p id="selected-branch-city"></p>

                <p class="muted">
                    Tiếp tục để khám phá không gian
                    tại chi nhánh này.
                </p>

            </section>


            <!-- Step 1 navigation -->

            <div class="step-actions">

                <button id="next-to-area"
                        class="tf-btn next-button"
                        type="button"
                        disabled>

                    Tiếp tục chọn không gian →

                </button>

            </div>

        </div>


        <!-- =====================================
             STEP 2: BOOKING FORM & EXPLORE SPACE
             ===================================== -->

        <div id="booking-step-2"
             class="booking-panel"
             hidden>

            <section class="tf-card">

                <h2>2. Khám phá không gian</h2>

                <!-- Current branch information -->

                <div class="branch-context">

                    <p class="muted">
                        Chi nhánh hiện tại
                    </p>

                    <h3 id="area-branch-name"></h3>

                    <p id="area-branch-city"></p>

                </div>


                <!-- =================================
                     BOOKING FORM
                     ================================= -->

                <form id="booking-form"
                      class="booking-form">

                    <h3>Thông tin đặt bàn</h3>

                    <p id="booking-hours"
                       class="muted">
                    </p>

                    <div class="booking-fields">

                        <!-- Booking date -->

                        <div>

                            <label for="booking-date">
                                Ngày đặt bàn
                            </label>

                            <input id="booking-date"
                                   class="tf-input"
                                   type="date"
                                   required>

                        </div>


                        <!-- Arrival time -->

                        <div>

                            <label for="booking-time">
                                Giờ đến (giờ Việt Nam)
                            </label>

                            <select id="booking-time"
                                    class="tf-input"
                                    required>

                                <option value="">
                                    Chọn giờ
                                </option>

                            </select>

                        </div>


                        <!-- Party size -->

                        <div>

                            <label for="party-size">
                                Số lượng khách
                            </label>

                            <select id="party-size"
                                    class="tf-input"
                                    required>

                                <option value="">
                                    Chọn số khách
                                </option>

                                <option value="1">1 khách</option>
                                <option value="2">2 khách</option>
                                <option value="3">3 khách</option>
                                <option value="4">4 khách</option>
                                <option value="5">5 khách</option>
                                <option value="6">6 khách</option>
                                <option value="7">7 khách</option>
                                <option value="8">8 khách</option>

                            </select>

                        </div>


                        <!-- Occasion Mode -->

                        <div>

                            <label for="booking-occasion">
                                Dịp sử dụng (tùy chọn)
                            </label>

                            <select id="booking-occasion"
                                    class="tf-input">

                                <option value="normal">
                                    Thông thường
                                </option>

                                <option value="date">
                                    Hẹn hò
                                </option>

                                <option value="business">
                                    Gặp đối tác
                                </option>

                                <option value="family">
                                    Gia đình
                                </option>

                                <option value="birthday">
                                    Sinh nhật
                                </option>

                            </select>

                        </div>

                    </div>

                    <p class="muted">
                        Thời lượng dự kiến: 90 phút.
                        Không hỗ trợ ghép bàn.
                    </p>

                    <button id="check-availability"
                            class="tf-btn"
                            type="submit">

                        Kiểm tra và khám phá không gian

                    </button>

                    <p id="booking-message"
                       role="status"
                       aria-live="polite">
                    </p>

                </form>


                <!-- Area introduction -->

                <p>
                    Chọn khu vực sau khi kiểm tra
                    ngày giờ và số khách.
                </p>


                <!-- Area loading and error messages -->

                <p id="area-message"
                   role="status"
                   aria-live="polite">
                </p>

                <button id="area-retry-button"
                        class="tf-btn tf-btn--outline"
                        type="button"
                        hidden>

                    Thử lại

                </button>


                <!-- Dynamic area cards -->

                <div id="area-list"
                     class="area-grid">
                </div>

            </section>


            <!-- Selected area summary -->

            <section id="selected-area"
                     class="tf-card selected-branch"
                     aria-live="polite"
                     hidden>

                <h2>Khu vực đã chọn</h2>

                <p id="selected-area-name"
                   class="selected-area-name">
                </p>

                <p id="selected-area-description"></p>

                <p id="selected-area-capacity"></p>

                <p id="selected-area-vip"
                   class="vip-notice"
                   hidden>
                </p>

            </section>


            <!-- Step 2 navigation -->

            <div class="step-actions">

                <button id="back-to-branch"
                        class="tf-btn tf-btn--outline"
                        type="button">

                    ← Quay lại

                </button>

                <button id="next-to-table"
                        class="tf-btn next-button"
                        type="button"
                        disabled>

                    Tiếp tục chọn bàn →

                </button>

            </div>

        </div>


        <!-- =====================================
             STEP 3: SMART TABLE AND TABLE MAP
             ===================================== -->

        <div id="booking-step-3"
             class="booking-panel"
             hidden>

            <section class="tf-card">

                <h2>3. Chọn bàn</h2>


                <!-- Current booking information -->

                <div class="branch-context">

                    <p class="muted">
                        Chi nhánh và khu vực hiện tại
                    </p>

                    <h3 id="table-branch-name"></h3>

                    <p id="table-area-name"></p>

                    <p id="table-booking-context"></p>

                </div>


                <!-- Table map introduction -->

                <div class="table-map-intro">

                    <h3>Sơ đồ bàn nhà hàng</h3>

                    <p class="muted">

                        Khám phá vị trí, sức chứa và
                        trạng thái theo khung giờ đã chọn
                        của từng bàn.

                    </p>

                </div>


                <!-- =================================
                     TABLE STATUS LEGEND
                     ================================= -->

                <div class="table-legend">

                    <div class="legend-item">

                        <span class="legend-dot available"
                              aria-hidden="true">
                        </span>

                        Bàn trống

                    </div>

                    <div class="legend-item">

                        <span class="legend-dot reserved"
                              aria-hidden="true">
                        </span>

                        Đã đặt

                    </div>

                    <div class="legend-item">

                        <span class="legend-dot occupied"
                              aria-hidden="true">
                        </span>

                        Đang sử dụng

                    </div>

                    <div class="legend-item">

                        <span class="legend-dot cleaning"
                              aria-hidden="true">
                        </span>

                        Đang dọn dẹp

                    </div>

                    <div class="legend-item">

                        <span class="legend-dot out-of-service"
                              aria-hidden="true">
                        </span>

                        Ngừng phục vụ

                    </div>

                </div>


                <!-- =================================
                     SMART TABLE RECOMMENDATION
                     ================================= -->

                <div id="recommendation"
                     class="recommendation"
                     hidden>

                    <h3>Bàn được gợi ý</h3>

                    <p id="recommendation-text"></p>

                    <button id="choose-recommended"
                            type="button"
                            class="tf-btn tf-btn--outline">

                        Chọn bàn gợi ý

                    </button>

                </div>

                <p class="muted">

                    Bàn không đủ chỗ hoặc không còn khả dụng
                    có thể xem thông tin, nhưng không thể chọn.

                </p>


                <!-- Table loading and error messages -->

                <p id="table-message"
                   role="status"
                   aria-live="polite">
                </p>

                <button id="table-retry-button"
                        class="tf-btn tf-btn--outline"
                        type="button"
                        hidden>

                    Thử lại

                </button>


                <!-- =================================
                     DYNAMIC TABLE MAP
                     ================================= -->

                <div id="table-map"
                     class="table-map"
                     aria-label="Sơ đồ bàn nhà hàng"
                     hidden>

                    <!--
                        Table nodes are dynamically
                        generated by booking.js.

                        Data sources:
                        GET /api/customer/tables.php
                        GET /api/customer/availability.php
                    -->

                </div>


                <!-- =================================
                     TABLE STATISTICS
                     ================================= -->

                <div id="table-statistics"
                     class="table-statistics"
                     hidden>

                    <div class="table-stat-card">

                        <strong id="total-table-count">
                            0
                        </strong>

                        <span>Tổng số bàn</span>

                    </div>

                    <div class="table-stat-card available-stat">

                        <strong id="available-table-count">
                            0
                        </strong>

                        <span>Phù hợp yêu cầu</span>

                    </div>

                    <div class="table-stat-card unavailable-stat">

                        <strong id="unavailable-table-count">
                            0
                        </strong>

                        <span>Không khả dụng</span>

                    </div>

                </div>


                <!-- =================================
                     TABLE DETAIL INFORMATION
                     ================================= -->

                <div id="table-detail"
                     class="table-detail"
                     aria-live="polite"
                     hidden>

                    <h3>Thông tin bàn</h3>

                    <p id="detail-table-number"></p>

                    <p id="detail-table-capacity"></p>

                    <p id="detail-table-status"></p>

                    <p id="detail-table-vip"
                       class="vip-notice"
                       hidden>
                    </p>

                </div>


                <!-- Selected table summary -->

                <div id="selected-table-summary"
                     class="selected-branch table-detail"
                     aria-live="polite"
                     hidden>
                </div>


                <!-- Availability notice -->

                <p class="muted table-map-note">

                    Trạng thái trên sơ đồ chỉ mang tính
                    tham khảo tại thời điểm kiểm tra.

                    Bàn chưa được giữ chỗ.
                    Hệ thống phải kiểm tra lại
                    khi xác nhận đặt bàn.

                </p>

            </section>


            <!-- Step 3 navigation -->

            <div class="step-actions">

                <button id="back-to-area"
                        class="tf-btn tf-btn--outline"
                        type="button">

                    ← Quay lại chọn không gian

                </button>

                <button id="next-to-confirm"
                        class="tf-btn next-button"
                        type="button"
                        disabled>

                    Tiếp tục xác nhận →

                </button>

            </div>

        </div>


        <!-- =====================================
             STEP 4: BOOKING CONFIRMATION PREVIEW
             ===================================== -->

        <div id="booking-step-4"
             class="booking-panel"
             hidden>

            <section class="tf-card">

                <h2>4. Xác nhận thông tin</h2>

                <div id="confirmation-summary"
                     class="branch-context"
                     aria-live="polite">
                </div>

                <p class="development-notice">

                    Chưa tạo đặt bàn.

                    Chức năng gửi thông tin liên hệ
                    và xác nhận reservation sẽ được
                    tích hợp ở giai đoạn Reservation Booking.

                </p>

            </section>

            <div class="step-actions">

                <button id="back-to-table"
                        class="tf-btn tf-btn--outline"
                        type="button">

                    ← Quay lại chọn bàn

                </button>

            </div>

        </div>

    </main>


    <!-- =====================================
         CUSTOMER FOOTER
         ===================================== -->

    <footer class="customer-footer">
        TableFlow — Restaurant Reservation System
    </footer>


    <!-- =====================================
         JAVASCRIPT FILES
         ===================================== -->

    <!-- Shared API client -->

    <script src="../assets/js/api.js"
            data-api-base="../../api/">
    </script>

    <!-- Customer booking logic -->

    <script src="../assets/js/customer/booking.js">
    </script>

</body>

</html>
