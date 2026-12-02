<?php

declare(strict_types=1);

?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Đặt bàn | TableFlow</title>

    <link rel="stylesheet" href="../assets/css/common.css">
    <link rel="stylesheet" href="../assets/css/customer/booking.css">
    <link rel="stylesheet" href="../assets/css/customer/cart.css">
    <link rel="stylesheet" href="../assets/css/customer/customer-nav.css">
    <link rel="stylesheet" href="../assets/css/customer/clay.css">
</head>

<body>

    <!-- HEADER -->

    <header class="customer-header">

        <div class="tf-container header-content">

            <a href="./index.php" class="brand">
                TableFlow.
            </a>

            <nav class="customer-nav">

                <a href="./index.php" class="active">
                    Đặt bàn
                </a>

                <a href="./menu.php">
                    Thực đơn
                </a>

                <a href="./lookup.php">
                    Tra cứu đặt bàn
                </a>

                <!-- CUSTOMER LOGIN -->

                <a href="./login.php">
                    Đăng nhập
                </a>

            </nav>

        </div>

    </header>


    <main class="tf-container booking-container">

        <!-- PAGE INTRODUCTION -->

        <section class="booking-intro">

            <p class="eyebrow">
                TABLEFLOW RESTAURANT
            </p>

            <h1>Đặt bàn tại nhà hàng</h1>

            <p>
                Lựa chọn không gian phù hợp cho những khoảnh khắc đáng nhớ.
            </p>

        </section>


        <!-- BOOKING PROGRESS -->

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

        <div id="booking-step-1" class="booking-panel">

            <section class="tf-card">

                <h2>1. Chọn chi nhánh</h2>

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

                <p id="branch-message"
                   role="status"
                   aria-live="polite"></p>

                <button id="retry-button"
                        class="tf-btn tf-btn--outline"
                        type="button"
                        hidden>
                    Thử lại
                </button>

                <div id="branch-list"
                     class="branch-grid"></div>

            </section>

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

                <div class="branch-context">

                    <p class="muted">
                        Chi nhánh hiện tại
                    </p>

                    <h3 id="area-branch-name"></h3>
                    <p id="area-branch-city"></p>

                </div>

                <form id="booking-form"
                      class="booking-form">

                    <h3>Thông tin đặt bàn</h3>

                    <p id="booking-hours"
                       class="muted"></p>

                    <div class="booking-fields">

                        <div>

                            <label for="booking-date">
                                Ngày đặt bàn
                            </label>

                            <input id="booking-date"
                                   class="tf-input"
                                   type="date"
                                   required>

                        </div>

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

                                <?php for ($i = 1; $i <= 8; $i++): ?>

                                    <option value="<?= $i ?>">
                                        <?= $i ?> khách
                                    </option>

                                <?php endfor; ?>

                            </select>

                        </div>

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
                       aria-live="polite"></p>

                </form>

                <p>
                    Chọn khu vực sau khi kiểm tra
                    ngày giờ và số khách.
                </p>

                <p id="area-message"
                   role="status"
                   aria-live="polite"></p>

                <button id="area-retry-button"
                        class="tf-btn tf-btn--outline"
                        type="button"
                        hidden>
                    Thử lại
                </button>

                <div id="area-list"
                     class="area-grid"></div>


                <!-- SMART BRANCH ALTERNATIVES -->

                <section id="smart-alternatives"
                         class="smart-alternatives"
                         hidden>

                    <h3>Gợi ý đặt bàn thay thế</h3>

                    <p class="muted">
                        Chọn chi nhánh khác cùng thành phố
                        hoặc khung giờ khác trong ngày.
                        Bàn chưa được giữ chỗ.
                    </p>

                    <p id="alternatives-message"
                       role="status"
                       aria-live="polite"></p>

                    <div id="alternatives-list"
                         class="alternatives-grid"></div>

                    <button id="alternatives-retry"
                            class="tf-btn tf-btn--outline"
                            type="button"
                            hidden>
                        Thử lại
                    </button>

                </section>

            </section>

            <section id="selected-area"
                     class="tf-card selected-branch"
                     aria-live="polite"
                     hidden>

                <h2>Khu vực đã chọn</h2>

                <p id="selected-area-name"
                   class="selected-area-name"></p>

                <p id="selected-area-description"></p>

                <p id="selected-area-capacity"></p>

                <p id="selected-area-vip"
                   class="vip-notice"
                   hidden></p>

            </section>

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

                <div class="branch-context">

                    <p class="muted">
                        Chi nhánh và khu vực hiện tại
                    </p>

                    <h3 id="table-branch-name"></h3>

                    <p id="table-area-name"></p>

                    <p id="table-booking-context"></p>

                </div>

                <div class="table-map-intro">

                    <h3>Sơ đồ bàn nhà hàng</h3>

                    <p class="muted">
                        Khám phá vị trí, sức chứa và
                        trạng thái theo khung giờ đã chọn
                        của từng bàn.
                    </p>

                </div>


                <!-- TABLE STATUS LEGEND -->

                <div class="table-legend">

                    <div class="legend-item">

                        <span class="legend-dot available"
                              aria-hidden="true"></span>

                        Bàn trống

                    </div>

                    <div class="legend-item">

                        <span class="legend-dot reserved"
                              aria-hidden="true"></span>

                        Đã đặt

                    </div>

                    <div class="legend-item">

                        <span class="legend-dot occupied"
                              aria-hidden="true"></span>

                        Đang sử dụng

                    </div>

                    <div class="legend-item">

                        <span class="legend-dot cleaning"
                              aria-hidden="true"></span>

                        Đang dọn dẹp

                    </div>

                    <div class="legend-item">

                        <span class="legend-dot out-of-service"
                              aria-hidden="true"></span>

                        Ngừng phục vụ

                    </div>

                </div>


                <!-- SMART TABLE -->

                <div id="recommendation"
                     class="recommendation"
                     hidden>

                    <h3>Bàn được gợi ý</h3>

                    <p id="recommendation-text"></p>

                    <button id="choose-recommended"
                            class="tf-btn tf-btn--outline"
                            type="button">
                        Chọn bàn gợi ý
                    </button>

                </div>

                <p class="muted">
                    Bàn không đủ chỗ hoặc không còn khả dụng
                    có thể xem thông tin, nhưng không thể chọn.
                </p>

                <p id="table-message"
                   role="status"
                   aria-live="polite"></p>

                <button id="table-retry-button"
                        class="tf-btn tf-btn--outline"
                        type="button"
                        hidden>
                    Thử lại
                </button>

                <div id="table-map"
                     class="table-map"
                     aria-label="Sơ đồ bàn nhà hàng"
                     hidden></div>


                <!-- TABLE STATISTICS -->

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


                <!-- TABLE DETAILS -->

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
                       hidden></p>

                </div>

                <div id="selected-table-summary"
                     class="selected-branch table-detail"
                     aria-live="polite"
                     hidden></div>

                <p class="muted table-map-note">

                    Trạng thái trên sơ đồ chỉ mang tính
                    tham khảo tại thời điểm kiểm tra.

                    Bàn chưa được giữ chỗ.

                    Hệ thống phải kiểm tra lại
                    khi xác nhận đặt bàn.

                </p>

            </section>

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
             STEP 4: RESERVATION CONFIRMATION
             RB11 - CUSTOMER INFORMATION
             RB12 - AJAX SUBMISSION
             ===================================== -->

        <div id="booking-step-4"
             class="booking-panel"
             hidden>

            <div id="reservation-confirmation">

                <section class="tf-card">

                    <h2>4. Xác nhận đặt bàn</h2>

                    <div id="confirmation-summary"
                         class="branch-context confirmation-summary"
                         aria-live="polite"></div>

                    <form id="reservation-form"
                          class="reservation-form">

                        <h3>Thông tin liên hệ</h3>

                        <p class="muted">
                            Vui lòng cung cấp thông tin chính xác
                            để nhà hàng xác nhận yêu cầu đặt bàn.
                        </p>

                        <fieldset id="reservation-fields"
                                  class="reservation-fields">


                            <!-- CUSTOMER NAME -->

                            <div class="reservation-field">

                                <label for="customer-name">

                                    Họ và tên

                                    <span class="required-mark">
                                        *
                                    </span>

                                </label>

                                <input id="customer-name"
                                       name="customer_name"
                                       class="tf-input"
                                       type="text"
                                       autocomplete="name"
                                       maxlength="120"
                                       placeholder="Nhập họ và tên"
                                       aria-describedby="customer-name-error"
                                       required>

                                <p id="customer-name-error"
                                   class="field-error"
                                   hidden></p>

                            </div>


                            <!-- CUSTOMER PHONE -->

                            <div class="reservation-field">

                                <label for="customer-phone">

                                    Số điện thoại

                                    <span class="required-mark">
                                        *
                                    </span>

                                </label>

                                <input id="customer-phone"
                                       name="phone"
                                       class="tf-input"
                                       type="tel"
                                       inputmode="tel"
                                       autocomplete="tel"
                                       maxlength="30"
                                       placeholder="Nhập số điện thoại"
                                       aria-describedby="customer-phone-error"
                                       required>

                                <p id="customer-phone-error"
                                   class="field-error"
                                   hidden></p>

                            </div>


                            <!-- CUSTOMER NOTE -->

                            <div class="reservation-field full-width">

                                <label for="customer-note">

                                    Ghi chú

                                    <span class="optional-label">
                                        (Không bắt buộc)
                                    </span>

                                </label>

                                <textarea id="customer-note"
                                          name="note"
                                          class="tf-input"
                                          rows="4"
                                          maxlength="500"
                                          placeholder="Yêu cầu đặc biệt của bạn..."
                                          aria-describedby="customer-note-count customer-note-error"></textarea>

                                <div class="character-counter">

                                    <span id="customer-note-count">
                                        0/500
                                    </span>

                                </div>

                                <p id="customer-note-error"
                                   class="field-error"
                                   hidden></p>

                            </div>

                        </fieldset>


                        <!-- RESERVATION NOTICE -->

                        <div class="reservation-notice">

                            <strong>Lưu ý khi đặt bàn</strong>

                            <p>
                                Bàn chỉ được đặt khi hệ thống
                                tiếp nhận yêu cầu thành công.
                            </p>

                            <p>
                                Yêu cầu mới sẽ có trạng thái
                                chờ xác nhận từ nhà hàng.
                            </p>

                        </div>

                        <p id="reservation-message"
                           class="reservation-message"
                           role="status"
                           aria-live="polite"
                           tabindex="-1"
                           hidden></p>

                        <div class="step-actions">

                            <button id="back-to-table"
                                    class="tf-btn tf-btn--outline"
                                    type="button">
                                ← Quay lại chọn bàn
                            </button>

                            <button id="submit-reservation"
                                    class="tf-btn next-button reservation-submit"
                                    type="submit">

                                <span id="reservation-spinner"
                                      class="reservation-spinner"
                                      aria-hidden="true"
                                      hidden></span>

                                <span id="reservation-submit-text">
                                    Xác nhận đặt bàn
                                </span>

                            </button>

                        </div>

                    </form>

                </section>

            </div>


            <!-- =================================
                 RB13: BOOKING SUCCESS
                 ================================= -->

            <section id="reservation-success"
                     class="tf-card reservation-success"
                     aria-live="polite"
                     tabindex="-1"
                     hidden>

                <div class="success-icon"
                     aria-hidden="true">

                    ✓

                </div>

                <h2>Đã tiếp nhận yêu cầu đặt bàn!</h2>

                <p class="success-description">
                    Nhà hàng đã nhận được yêu cầu của bạn.
                    Vui lòng lưu mã đặt bàn bên dưới.
                </p>

                <div class="reservation-code-card">

                    <p class="reservation-code-label">
                        MÃ ĐẶT BÀN
                    </p>

                    <strong id="reservation-code"
                            class="reservation-code"></strong>

                    <button id="copy-reservation-code"
                            class="tf-btn tf-btn--outline"
                            type="button">
                        Sao chép mã đặt bàn
                    </button>

                    <p id="copy-message"
                       class="muted"
                       aria-live="polite"></p>

                    <span id="reservation-status"
                          class="reservation-status pending">

                        Chờ xác nhận

                    </span>

                </div>

                <div id="success-booking-details"
                     class="success-booking-details"></div>

                <p class="reservation-success-notice">

                    Yêu cầu của bạn chưa phải là xác nhận cuối cùng.

                    Hãy giữ mã đặt bàn và số điện thoại đã sử dụng
                    để đối chiếu với nhà hàng.

                </p>

                <button id="new-reservation"
                        class="tf-btn"
                        type="button">

                    Đặt bàn mới

                </button>

                <a href="./lookup.php"
                   class="tf-btn tf-btn--outline">

                    Theo dõi đặt bàn

                </a>

            </section>

        </div>

    </main>


    <!-- FOOTER -->

    <footer class="customer-footer">

        TableFlow — Restaurant Reservation System

    </footer>


    <!-- Shared API client -->

    <script src="../assets/js/api.js"
        data-api-base="../../api/"></script>

    <!-- 02. Customer cart -->

    <script src="../assets/js/customer/cart.js"></script>
    <script src="../assets/js/customer/booking-cart.js"></script>


    <!-- 03. Customer booking logic -->

    <script src="../assets/js/customer/booking.js"></script>


    <!-- 04. Customer account navigation -->

    <script src="../assets/js/customer/customer-nav.js"></script>

</body>

</html>

</body>

</html>