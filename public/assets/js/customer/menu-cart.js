/*
 * TableFlow - Menu Cart
 * Customer menu cart interface.
 */

(() => {

    'use strict';

    const cart = window.TableFlowCart;

    if (!cart) {

        console.error('TableFlowCart is not available.');

        return;

    }

    let dialog = null;

    let floatingButton = null;

    let cartCount = null;

    let cartList = null;

    let cartSubtotal = null;

    let bookingButton = null;

    let clearButton = null;

    let notification = null;

    let notificationTimer = null;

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

    function createButton(text, className) {

        const button = createElement(

            'button',

            className,

            text

        );

        button.type = 'button';

        return button;

    }

    function showMessage(message, isError = false) {

        if (!notification) {

            return;

        }

        notification.textContent = message;

        notification.classList.toggle(

            'tf-cart-toast-error',

            isError

        );

        notification.hidden = false;

        clearTimeout(notificationTimer);

        notificationTimer = setTimeout(() => {

            notification.hidden = true;

        }, 3500);

    }

    function openCart() {

        renderCart();

        if (dialog && !dialog.open) {

            dialog.showModal();

        }

    }

    function closeCart() {

        if (dialog?.open) {

            dialog.close();

        }

    }

    function addItem(item, quantity = 1) {

        try {

            const saved = cart.add(item, quantity);

            showMessage(

                saved
                    ? `Đã thêm ${item.name} vào giỏ hàng.`
                    : 'Giỏ hàng chưa thể lưu khi chuyển trang.',

                !saved

            );

            return saved;

        } catch (error) {

            showMessage(error.message, true);

            return false;

        }

    }

    function addSmartMenu(items) {

        try {

            const saved = cart.addMany(items);

            showMessage(

                saved
                    ? 'Đã thêm thực đơn gợi ý vào giỏ hàng.'
                    : 'Không thể lưu giỏ hàng khi chuyển trang.',

                !saved

            );

            return saved;

        } catch (error) {

            showMessage(error.message, true);

            return false;

        }

    }

    /*
     * Attach an Add to Cart button to an existing
     * menu card without replacing its original content.
     */

    function attachItemButton(card, item) {

        if (!(card instanceof HTMLElement)) {

            return;

        }

        if (card.querySelector('.tf-cart-add-button')) {

            return;

        }

        const button = createButton(

            '+ Thêm món',

            'tf-cart-add-button'

        );

        button.addEventListener('click', () => {

            addItem(item);

        });

        card.appendChild(button);

    }

    function makeQuantityButton(symbol, label, handler) {

        const button = createButton(

            symbol,

            'tf-cart-quantity-button'

        );

        button.setAttribute('aria-label', label);

        button.addEventListener('click', () => {

            try {

                handler();

            } catch (error) {

                showMessage(error.message, true);

            }

        });

        return button;

    }

    function createCartRow(item) {

        const row = createElement(

            'article',

            'tf-cart-item'

        );

        const info = createElement(

            'div',

            'tf-cart-item-info'

        );

        const name = createElement(

            'strong',

            'tf-cart-item-name',

            item.name

        );

        const price = createElement(

            'span',

            'tf-cart-item-price',

            `${cart.formatMoney(item.price)} / phần`

        );

        info.append(name, price);

        const controls = createElement(

            'div',

            'tf-cart-quantity-controls'

        );

        const minus = makeQuantityButton(

            '−',

            `Giảm số lượng ${item.name}`,

            () => cart.decrement(item.id)

        );

        const quantity = createElement(

            'span',

            'tf-cart-quantity',

            item.quantity

        );

        const plus = makeQuantityButton(

            '+',

            `Tăng số lượng ${item.name}`,

            () => cart.increment(item.id)

        );

        plus.disabled = item.quantity >= cart.MAX_QUANTITY;

        controls.append(minus, quantity, plus);

        const right = createElement(

            'div',

            'tf-cart-item-total'

        );

        const total = createElement(

            'strong',

            '',

            cart.formatMoney(item.price * item.quantity)

        );

        const remove = createButton(

            'Xóa',

            'tf-cart-remove-button'

        );

        remove.addEventListener('click', () => {

            cart.remove(item.id);

        });

        right.append(total, remove);

        row.append(info, controls, right);

        return row;

    }

    function renderCart() {

        if (!cartList) {

            return;

        }

        const items = cart.getItems();

        const count = cart.getCount();

        cartList.replaceChildren();

        cartCount.textContent = String(count);

        cartSubtotal.textContent = cart.formatMoney(

            cart.getSubtotal()

        );

        if (items.length === 0) {

            cartList.appendChild(

                createElement(

                    'p',

                    'tf-cart-empty',

                    'Giỏ hàng của bạn chưa có món nào.'

                )

            );

        } else {

            const fragment = document.createDocumentFragment();

            items.forEach(item => {

                fragment.appendChild(createCartRow(item));

            });

            cartList.appendChild(fragment);

        }

        clearButton.disabled = items.length === 0;

        bookingButton.disabled = items.length === 0;

    }

    function goToBooking() {

        if (cart.getCount() === 0) {

            showMessage('Vui lòng chọn món trước.', true);

            return;

        }

        /*
         * Verify that the cart is available in storage
         * before navigating to another page.
         */

        try {

            const saved = sessionStorage.getItem(

                'tableflow_customer_cart_v1'

            );

            if (!saved || JSON.parse(saved).length === 0) {

                throw new Error();

            }

        } catch {

            showMessage(

                'Không thể giữ giỏ hàng khi chuyển trang.',

                true

            );

            return;

        }

        window.location.assign('index.php');

    }

    function buildFloatingButton() {

        floatingButton = createButton(

            '',

            'tf-cart-floating'

        );

        floatingButton.setAttribute(

            'aria-label',

            'Mở giỏ món ăn'

        );

        const title = createElement(

            'span',

            '',

            'Giỏ món ăn'

        );

        cartCount = createElement(

            'span',

            'tf-cart-count',

            '0'

        );

        floatingButton.append(title, cartCount);

        floatingButton.addEventListener(

            'click',

            openCart

        );

        document.body.appendChild(floatingButton);

    }

    function buildDialog() {

        dialog = createElement(

            'dialog',

            'tf-cart-dialog'

        );

        dialog.setAttribute(

            'aria-labelledby',

            'tf-cart-dialog-title'

        );

        const header = createElement(

            'div',

            'tf-cart-header'

        );

        const heading = createElement(

            'div',

            ''

        );

        const title = createElement(

            'h2',

            'tf-cart-title',

            'Giỏ món ăn'

        );

        title.id = 'tf-cart-dialog-title';

        const subtitle = createElement(

            'p',

            'tf-cart-subtitle',

            'Chuẩn bị thực đơn cho bữa ăn của bạn.'

        );

        heading.append(title, subtitle);

        const close = createButton(

            '×',

            'tf-cart-close'

        );

        close.setAttribute(

            'aria-label',

            'Đóng giỏ hàng'

        );

        close.addEventListener('click', closeCart);

        header.append(heading, close);

        cartList = createElement(

            'div',

            'tf-cart-list'

        );

        const footer = createElement(

            'div',

            'tf-cart-footer'

        );

        const totalRow = createElement(

            'div',

            'tf-cart-summary-row'

        );

        const label = createElement(

            'span',

            '',

            'Tiền món dự kiến'

        );

        cartSubtotal = createElement(

            'strong',

            'tf-cart-grand-total',

            cart.formatMoney(0)

        );

        totalRow.append(label, cartSubtotal);

        const note = createElement(

            'p',

            'tf-cart-note',

            'Chưa bao gồm phụ phí VIP. Giỏ món hiện là danh sách dự kiến, chưa được gửi đến nhà hàng.'

        );

        bookingButton = createButton(

            'Đặt bàn ngay →',

            'tf-cart-primary-button'

        );

        bookingButton.addEventListener(

            'click',

            goToBooking

        );

        const actions = createElement(

            'div',

            'tf-cart-footer-actions'

        );

        const continueButton = createButton(

            'Tiếp tục chọn món',

            'tf-cart-secondary-button'

        );

        continueButton.addEventListener(

            'click',

            closeCart

        );

        clearButton = createButton(

            'Xóa giỏ hàng',

            'tf-cart-danger-button'

        );

        clearButton.addEventListener('click', () => {

            if (window.confirm('Xóa toàn bộ món đã chọn?')) {

                cart.clear();

            }

        });

        actions.append(

            continueButton,

            clearButton

        );

        footer.append(

            totalRow,

            note,

            bookingButton,

            actions

        );

        dialog.append(

            header,

            cartList,

            footer

        );

        dialog.addEventListener('click', event => {

            if (event.target !== dialog) {

                return;

            }

            const rect = dialog.getBoundingClientRect();

            if (
                event.clientX < rect.left ||
                event.clientX > rect.right ||
                event.clientY < rect.top ||
                event.clientY > rect.bottom
            ) {

                closeCart();

            }

        });

        document.body.appendChild(dialog);

    }

    function initialize() {

        if (dialog) {

            return;

        }

        buildFloatingButton();

        buildDialog();

        notification = createElement(

            'div',

            'tf-cart-toast'

        );

        notification.setAttribute('role', 'status');

        notification.hidden = true;

        document.body.appendChild(notification);

        cart.subscribe(renderCart);

        renderCart();

    }

    window.TableFlowMenuCart = Object.freeze({

        addItem,

        addSmartMenu,

        attachItemButton,

        openCart,

        closeCart,

        renderCart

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