const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const revealElements = document.querySelectorAll('.store-page .reveal');

if (!reducedMotion && 'IntersectionObserver' in window) {
    document.documentElement.classList.add('has-motion');

    const revealObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, {
        rootMargin: '0px 0px -6% 0px',
        threshold: 0.08,
    });

    revealElements.forEach((element) => revealObserver.observe(element));
}

const mobileNavigation = document.querySelector('.mobile-nav');

if (mobileNavigation) {
    mobileNavigation.addEventListener('click', (event) => {
        if (event.target.closest('a')) {
            mobileNavigation.open = false;
        }
    });

    mobileNavigation.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobileNavigation.open) {
            mobileNavigation.open = false;
            mobileNavigation.querySelector('summary').focus();
        }
    });
}

const cartForms = document.querySelectorAll('[data-add-to-cart]');

const packagingCheckout = document.querySelector('[data-packaging-checkout]');

if (packagingCheckout) {
    const rows = [...packagingCheckout.querySelectorAll('[data-packaging-line]')];
    const packagingTotal = document.querySelector('[data-packaging-total]');
    const productSubtotal = document.querySelector('[data-product-subtotal]');
    const grandTotal = document.querySelector('[data-order-grand-total]');
    const deliveryCharge = document.querySelector('[data-summary-delivery]');
    const fulfilmentSummary = document.querySelector('[data-summary-fulfilment]');
    const deliveryFields = packagingCheckout.querySelector('[data-delivery-fields]');
    const outlet = packagingCheckout.elements.outlet_id;
    const requestedDate = packagingCheckout.elements.requested_fulfilment_date;
    const applyPackaging = packagingCheckout.querySelector('[data-apply-packaging]');
    const format = new Intl.NumberFormat('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const money = (minor) => 'Rs. ' + format.format(minor / 100);

    function recalculate() {
        let charges = 0;
        let products = 0;
        const tokens = [];
        for (const row of rows) {
            const option = row.querySelector('[data-option]:checked');
            tokens.push(option.value);
            const quantityInput = row.querySelector('[data-checkout-quantity]');
            const quantity = quantityInput.validity.valid ? Number(quantityInput.value) : 0;
            const lineTotal = Math.round(Number(row.dataset.unitPrice) * 100) * quantity;
            const boxes = Math.ceil(quantity / Number(option.dataset.capacity));
            const charge = boxes * Number(option.dataset.price);
            const lineCharge = row.querySelector('[data-packaging-charge]');
            const freeStandard = option.dataset.kind === 'STANDARD';
            const chargeText = boxes + (boxes === 1 ? ' box · ' : ' boxes · ') + money(charge);
            lineCharge.hidden = freeStandard;
            lineCharge.textContent = freeStandard ? '' : chargeText;
            document.querySelector('[data-summary-packaging="' + row.dataset.variant + '"]').textContent =
                option.dataset.name + ' · ' + (freeStandard ? 'Free' : chargeText);
            row.querySelector('[data-quantity-step="-1"]').disabled = quantity <= Number(quantityInput.min);
            row.querySelector('[data-quantity-step="1"]').disabled = quantity >= Number(quantityInput.max);
            document.querySelector('[data-summary-product="' + row.dataset.variant + '"]').textContent = money(lineTotal);
            document.querySelector('[data-summary-quantity="' + row.dataset.variant + '"]').textContent = quantity;
            charges += charge;
            products += lineTotal;
        }
        packagingCheckout.elements.packaging_preview.value = tokens.join('|');
        productSubtotal.textContent = money(products);
        packagingTotal.textContent = money(charges);
        const fulfilment = packagingCheckout.querySelector('[name="fulfilment_method"]:checked')?.value;
        const isDelivery = fulfilment === 'DELIVERY';
        if (deliveryFields) {
            deliveryFields.hidden = !isDelivery;
            deliveryFields.disabled = !isDelivery;
            for (const field of deliveryFields.querySelectorAll('[data-delivery-required]')) {
                field.required = isDelivery;
            }
        }
        const delivery = isDelivery ? packagingCheckout.querySelector('[name="delivery_choice"]:checked') : null;
        const deliveryPreview = packagingCheckout.elements.delivery_preview;
        if (deliveryPreview) deliveryPreview.value = delivery?.value ?? '';
        const fee = Number(delivery?.dataset.deliveryPrice ?? 0);
        deliveryCharge.textContent = isDelivery && !delivery ? 'Choose a delivery method' : money(fee);
        const fulfilmentParts = [
            isDelivery ? 'Delivery' : 'Outlet pickup',
            outlet.value ? outlet.selectedOptions[0].textContent.trim() : '',
            requestedDate.value,
            delivery?.dataset.deliveryName,
        ];
        fulfilmentSummary.textContent = fulfilment ? fulfilmentParts.filter(Boolean).join(' · ') : 'Choose pickup or delivery';
        packagingCheckout.querySelector('[data-outlet-label]').textContent = isDelivery ? 'Dispatch outlet' : 'Pickup outlet';
        grandTotal.textContent = money(products + charges + fee);
        const type = packagingCheckout.querySelector('[name="order_type"]:checked');
        document.querySelector('[data-summary-type]').textContent = type
            ? type.value[0] + type.value.slice(1).toLowerCase() + ' order'
            : 'Choose an order type';
    }


    applyPackaging.querySelector('select').addEventListener('change', (event) => {
        const id = event.target.value;
        if (id === '') return;
        for (const row of rows) {
            const match = [...row.querySelectorAll('[data-option]')].find((option) => option.dataset.option === id);
            if (match) match.checked = true;
        }
        event.target.value = '';
        recalculate();
    });
    packagingCheckout.addEventListener('change', recalculate);
    packagingCheckout.addEventListener('input', recalculate);
    for (const button of packagingCheckout.querySelectorAll('[data-quantity-step]')) {
        button.hidden = false;
        button.addEventListener('click', () => {
            const input = button.closest('[data-packaging-line]').querySelector('[data-checkout-quantity]');
            if (button.dataset.quantityStep === '1') input.stepUp();
            else input.stepDown();
            recalculate();
        });
    }
    applyPackaging.hidden = false;
    document.querySelector('[data-place-order]').hidden = false;
    recalculate();
}

if (cartForms.length && 'fetch' in window) {
    let cartQueue = Promise.resolve();
    let pendingAdds = 0;

    for (const form of cartForms) {
        const button = form.querySelector('button[type="submit"]');
        const feedback = form.querySelector('[data-cart-feedback]');

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (button.disabled) return;

            const body = new FormData(form);
            button.disabled = true;
            feedback.removeAttribute('data-error');
            feedback.textContent = 'Adding to cart…';
            pendingAdds++;

            // Each request reads and writes the same session cart.
            cartQueue = cartQueue.then(async () => {
                const fallback = 'Could not confirm this addition. Check your cart before trying again.';
                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json' },
                        body,
                    });
                    const result = await response.json();

                    if (!response.ok || !Number.isInteger(result.cart_count)) {
                        feedback.setAttribute('data-error', '');
                        feedback.textContent = response.status === 422 ? result.message || fallback : fallback;
                        return;
                    }

                    for (const count of document.querySelectorAll('[data-cart-link] :is(.cart-count, .mobile-cart-count)')) {
                        count.textContent = result.cart_count;
                        if (count.hasAttribute('aria-label')) {
                            count.setAttribute('aria-label', result.cart_count + ' items in cart');
                        }
                    }
                    feedback.textContent = result.message;
                } catch {
                    feedback.setAttribute('data-error', '');
                    feedback.textContent = fallback;
                } finally {
                    pendingAdds--;
                    button.disabled = false;
                }
            });
        });
    }

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-cart-link]');
        if (!link || !pendingAdds || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        const openCart = async () => {
            while (pendingAdds) await cartQueue;
            window.location.assign(link.href);
        };
        void openCart();
    });
}
