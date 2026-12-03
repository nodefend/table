/*
 * TableFlow - Booking Cart
 * Display selected menu items at reservation confirmation.
 */

(() => {

    'use strict';

    const cart = window.TableFlowCart;

    if (!cart) {

        console.error('TableFlowCart is not available.');

        return;

    }

    let panel = null;

    let itemsContainer = null;

    let subtotalValue = null;

    let vipLabel = null;

    let vipValue = null;

    let totalValue = null;

    let countValue = null;

    let vipRate = 0;

    function createElement(tag, className, text) {

        const element = document.createElement(tag);

        if (className) {

            element.className = className;

        }

        if (text !== undefined) {

            element.textContent = text;

        }

        return element;

    }

    function createButton(text, className, handler) {

        const button = createElement(

            'button',

            className,

            text

        );

        button.type = 'button';

        button.addEventListener(

            'click',

            handler

        );

        return button;

    }

    function createSummaryRow(label, className = '') {

        const row = createElement(

            'div',

            `tf-cart-summary-row ${className}`

        );

        const labelElement = createElement(

            'span',

            '',

            label

        );

        const valueElement = createElement(

            'strong',

            '',

            cart.formatMoney(0)

        );

        row.append(

            labelElement,

            valueElement

        );

        return {

            row,

            label: labelElement,

            value: valueElement

        };

    }

    function createItemRow(item) {

        const row = createElement(

            'div',

            'tf-cart-booking-item'

        );

        const information = createElement(

            'div',

            'tf-cart-booking-item-info'

        );

        const name = createElement(

            'strong',

            '',

            item.name

        );

        const unitPrice = createElement(

            'small',

            '',

            `${cart.formatMoney(item.price)} / phần`

        );

        information.append(

            name,

            unitPrice

        );

        const controls = createElement(

            'div',

            'tf-cart-quantity-controls'

        );

        const minus = createButton(

            '−',

            'tf-cart-quantity-button',

            () => {

                cart.decrement(item.id);

            }

        );

        minus.setAttribute(

            'aria-label',

            `Giảm số lượng ${item.name}`

        );

        const quantity = createElement(

            'span',

            'tf-cart-quantity',

            item.quantity

        );

        const plus = createButton(

            '+',

            'tf-cart-quantity-button',

            () => {

                if (item.quantity < cart.MAX_QUANTITY) {

                    cart.increment(item.id);

                }

            }

        );

        plus.setAttribute(

            'aria-label',

            `Tăng số lượng ${item.name}`

        );

        plus.disabled = item.quantity >= cart.MAX_QUANTITY;

        controls.append(

            minus,

            quantity,

            plus

        );

        const right = createElement(

            'div',

            'tf-cart-item-total'

        );

        const amount = createElement(

            'strong',

            '',

            cart.formatMoney(

                item.price * item.quantity

            )

        );

        const remove = createButton(

            'Xóa',

            'tf-cart-remove-button',

            () => cart.remove(item.id)

        );

        right.append(

            amount,

            remove

        );

        row.append(

            information,

            controls,

            right

        );

        return row;

    }

    function render() {

        if (!panel) {

            return;

        }

        const items = cart.getItems();

        const totals = cart.getTotals(vipRate);

        itemsContainer.replaceChildren();

        countValue.textContent =

            `${cart.getCount()} phần`;

        if (items.length === 0) {

            itemsContainer.appendChild(

                createElement(

                    'p',

                    'tf-cart-empty',

                    'Bạn chưa chọn món. Vẫn có thể đặt bàn như bình thường.'

                )

            );

        } else {

            const fragment = document.createDocumentFragment();

            items.forEach(item => {

                fragment.appendChild(

                    createItemRow(item)

                );

            });

            itemsContainer.appendChild(fragment);

        }

        subtotalValue.textContent = cart.formatMoney(

            totals.subtotal

        );

        vipLabel.textContent =

            `Phụ phí VIP (${totals.vipRate}%)`;

        vipValue.textContent = cart.formatMoney(

            totals.vipFee

        );

        totalValue.textContent = cart.formatMoney(

            totals.total

        );

    }

    /*
     * Called by the existing booking flow when
     * the selected restaurant area changes.
     */

    function setArea(area) {

        vipRate = area?.area_type === 'vip'

            ? 5

            : 0;

        render();

    }

    function setVipRate(rate) {

        const value = Number(rate);

        if (!Number.isFinite(value) || value < 0 || value > 100) {

            return;

        }

        vipRate = value;

        render();

    }

    function initialize() {

        if (panel) {

            return;

        }

        const stepFour = document.getElementById(

            'booking-step-4'

        );

        const reservationForm = document.getElementById(

            'reservation-form'

        );

        if (
            !stepFour ||
            !reservationForm ||
            !stepFour.contains(reservationForm)
        ) {

            console.warn(

                'Booking cart: confirmation section not found.'

            );

            return;

        }

        panel = createElement(

            'section',

            'tf-cart-booking-panel'

        );

        panel.id = 'tf-booking-cart';

        const header = createElement(

            'div',

            'tf-cart-booking-header'

        );

        const heading = createElement(

            'div',

            ''

        );

        const title = createElement(

            'h3',

            'tf-cart-booking-title',

            'Danh sách món đã chọn'

        );

        const description = createElement(

            'p',

            'tf-cart-subtitle',

            'Đặt món trước là tùy chọn.'

        );

        heading.append(

            title,

            description

        );

        countValue = createElement(

            'span',

            'tf-cart-booking-count',

            '0 phần'

        );

        header.append(

            heading,

            countValue

        );

        itemsContainer = createElement(

            'div',

            'tf-cart-booking-list'

        );

        const summary = createElement(

            'div',

            'tf-cart-booking-summary'

        );

        const subtotal = createSummaryRow(

            'Tiền món'

        );

        const vip = createSummaryRow(

            'Phụ phí VIP (0%)'

        );

        const total = createSummaryRow(

            'Tổng tiền dự kiến',

            'tf-cart-booking-total'

        );

        subtotalValue = subtotal.value;

        vipLabel = vip.label;

        vipValue = vip.value;

        totalValue = total.value;

        summary.append(

            subtotal.row,

            vip.row,

            total.row

        );

        const note = createElement(

            'p',

            'tf-cart-note',

            'Danh sách món hiện chỉ được lưu tạm trên trình duyệt, chưa được gửi đến nhà hàng khi xác nhận đặt bàn.'

        );

        const actions = createElement(

            'div',

            'tf-cart-booking-actions'

        );

        const menuLink = createElement(

            'a',

            'tf-cart-secondary-button',

            'Chọn thêm món'

        );

        menuLink.href = 'menu.php';

        menuLink.target = '_self';

        menuLink.addEventListener('click', event => {

            const accepted = window.confirm(

                'Quay về thực đơn có thể làm mất thông tin bàn đang chọn. Giỏ món vẫn được giữ lại. Tiếp tục?'

            );

            if (!accepted) {

                event.preventDefault();

            }

        });

        const clearButton = createButton(

            'Bỏ toàn bộ món',

            'tf-cart-danger-button',

            () => {

                if (

                    cart.getCount() > 0 &&

                    window.confirm('Bỏ toàn bộ món đã chọn?')

                ) {

                    cart.clear();

                }

            }

        );

        actions.append(

            menuLink,

            clearButton

        );

        panel.append(

            header,

            itemsContainer,

            summary,

            note,

            actions

        );

        reservationForm.parentNode.insertBefore(

            panel,

            reservationForm

        );

        cart.subscribe(render);

        render();

    }

    window.TableFlowBookingCart = Object.freeze({

        setArea,

        setVipRate,

        render,

        getPayload: () => cart.getPayload()

    });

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