/*
 * TableFlow - Customer Cart
 * Shared cart management using sessionStorage.
 */

(() => {

    'use strict';

    const STORAGE_KEY = 'tableflow_customer_cart_v1';
    const CHANGE_EVENT = 'tableflow:cart-changed';

    const MAX_QUANTITY = 99;
    const MAX_ITEMS = 100;

    let memoryCart = [];

    function normalizeItem(item) {

        if (!item || typeof item !== 'object') {
            return null;
        }

        const id = Number(item.id ?? item.menu_item_id);

        const name = String(item.name ?? '').trim();

        const price = Number(item.price);

        const quantity = Number(item.quantity ?? 1);

        if (
            !Number.isSafeInteger(id) ||
            id <= 0 ||
            name.length === 0 ||
            !Number.isSafeInteger(price) ||
            price < 0 ||
            price > 999999999999 ||
            !Number.isSafeInteger(quantity) ||
            quantity < 1 ||
            quantity > MAX_QUANTITY
        ) {
            return null;
        }

        return {

            id,

            name,

            price,

            quantity,

            image_url:
                typeof item.image_url === 'string'
                    ? item.image_url
                    : null

        };

    }

    function read() {

        let stored;

        try {

            stored = sessionStorage.getItem(STORAGE_KEY);

        } catch {

            return memoryCart.map(item => ({ ...item }));

        }

        if (stored === null) {
            return [];
        }

        try {

            const parsed = JSON.parse(stored);

            if (!Array.isArray(parsed)) {
                return [];
            }

            const result = new Map();

            parsed.forEach(raw => {

                const item = normalizeItem(raw);

                if (!item) {
                    return;
                }

                if (result.has(item.id)) {

                    const existing = result.get(item.id);

                    existing.quantity = Math.min(
                        existing.quantity + item.quantity,
                        MAX_QUANTITY
                    );

                } else if (result.size < MAX_ITEMS) {

                    result.set(item.id, item);

                }

            });

            return Array.from(result.values());

        } catch {

            return [];

        }

    }

    function write(items) {

        memoryCart = items.map(item => ({ ...item }));

        let persisted = true;

        try {

            sessionStorage.setItem(
                STORAGE_KEY,
                JSON.stringify(items)
            );

        } catch {

            persisted = false;

        }

        window.dispatchEvent(

            new CustomEvent(CHANGE_EVENT, {

                detail: {

                    items: memoryCart,

                    persisted

                }

            })

        );

        return persisted;

    }

    function getItems() {

        return read();

    }

    function add(item, quantity = 1) {

        const normalized = normalizeItem({

            ...item,

            quantity

        });

        if (!normalized) {

            throw new Error('Thông tin món ăn không hợp lệ.');

        }

        const items = read();

        const index = items.findIndex(

            current => current.id === normalized.id

        );

        if (index >= 0) {

            const newQuantity =
                items[index].quantity + normalized.quantity;

            if (newQuantity > MAX_QUANTITY) {

                throw new Error(
                    `Mỗi món chỉ được chọn tối đa ${MAX_QUANTITY} phần.`
                );

            }

            items[index] = {

                ...normalized,

                quantity: newQuantity

            };

        } else {

            if (items.length >= MAX_ITEMS) {

                throw new Error('Giỏ hàng đã đạt giới hạn.');

            }

            items.push(normalized);

        }

        return write(items);

    }

    function addMany(newItems) {

        if (!Array.isArray(newItems)) {

            throw new Error('Danh sách món không hợp lệ.');

        }

        const items = read();

        const result = new Map(

            items.map(item => [item.id, { ...item }])

        );

        for (const raw of newItems) {

            const item = normalizeItem(raw);

            if (!item) {

                throw new Error('Có món ăn không hợp lệ.');

            }

            const existing = result.get(item.id);

            const quantity =
                (existing?.quantity ?? 0) + item.quantity;

            if (quantity > MAX_QUANTITY) {

                throw new Error(
                    `${item.name}: vượt quá số lượng cho phép.`
                );

            }

            result.set(item.id, {

                ...item,

                quantity

            });

        }

        if (result.size > MAX_ITEMS) {

            throw new Error('Giỏ hàng đã đạt giới hạn.');

        }

        return write(Array.from(result.values()));

    }

    function setQuantity(id, quantity) {

        id = Number(id);
        quantity = Number(quantity);

        if (
            !Number.isSafeInteger(id) ||
            id <= 0 ||
            !Number.isSafeInteger(quantity) ||
            quantity < 0 ||
            quantity > MAX_QUANTITY
        ) {

            throw new Error('Số lượng không hợp lệ.');

        }

        if (quantity === 0) {

            return remove(id);

        }

        const items = read();

        const item = items.find(

            current => current.id === id

        );

        if (!item) {

            return false;

        }

        item.quantity = quantity;

        return write(items);

    }

    function increment(id) {

        const item = read().find(

            current => current.id === Number(id)

        );

        if (!item) {

            return false;

        }

        return setQuantity(

            item.id,

            item.quantity + 1

        );

    }

    function decrement(id) {

        const item = read().find(

            current => current.id === Number(id)

        );

        if (!item) {

            return false;

        }

        return setQuantity(

            item.id,

            item.quantity - 1

        );

    }

    function remove(id) {

        const items = read().filter(

            item => item.id !== Number(id)

        );

        return write(items);

    }

    function clear() {

        return write([]);

    }

    function getCount() {

        return read().reduce(

            (total, item) => total + item.quantity,

            0

        );

    }

    function getSubtotal() {

        return read().reduce(

            (total, item) =>

                total + item.price * item.quantity,

            0

        );

    }

    function getTotals(vipRate = 0) {

        const rate = Number(vipRate);

        if (!Number.isFinite(rate) || rate < 0 || rate > 100) {

            throw new Error('Phụ phí không hợp lệ.');

        }

        const subtotal = getSubtotal();

        const vipFee = Math.round(

            subtotal * rate / 100

        );

        return {

            subtotal,

            vipRate: rate,

            vipFee,

            total: subtotal + vipFee

        };

    }

    function getPayload() {

        return read().map(item => ({

            menu_item_id: item.id,

            quantity: item.quantity

        }));

    }

    function formatMoney(value) {

        return new Intl.NumberFormat('vi-VN', {

            style: 'currency',

            currency: 'VND',

            maximumFractionDigits: 0

        }).format(value);

    }

    function subscribe(callback) {

        if (typeof callback !== 'function') {

            return () => {};

        }

        const handler = event => callback(event.detail);

        window.addEventListener(

            CHANGE_EVENT,

            handler

        );

        return () => {

            window.removeEventListener(

                CHANGE_EVENT,

                handler

            );

        };

    }

    window.TableFlowCart = Object.freeze({

        getItems,

        add,

        addMany,

        setQuantity,

        increment,

        decrement,

        remove,

        clear,

        getCount,

        getSubtotal,

        getTotals,

        getPayload,

        formatMoney,

        subscribe,

        MAX_QUANTITY,

        CHANGE_EVENT

    });

})();