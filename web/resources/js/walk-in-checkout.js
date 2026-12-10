const form = document.querySelector('[data-walk-in-sale]');

if (form) {
    const cards = [...form.querySelectorAll('[data-sale-product]')];
    const search = form.querySelector('[data-product-search]');
    const total = form.querySelector('[data-sale-total]');
    const currency = new Intl.NumberFormat('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function updateTotal() {
        let minorUnits = 0;

        for (const card of cards) {
            const quantity = Number(card.querySelector('[data-sale-quantity]')?.value || 0);
            minorUnits += Number(card.dataset.unitPrice) * quantity;
        }

        if (total) total.value = 'Rs. ' + currency.format(minorUnits / 100);
    }

    search?.addEventListener('input', () => {
        const terms = search.value.trim().toLocaleLowerCase().split(/\s+/);

        for (const card of cards) {
            const keywords = card.dataset.keywords.toLocaleLowerCase();
            card.hidden = !terms.every((term) => keywords.includes(term));
        }

        form.querySelector('[data-no-products]').hidden = cards.some((card) => !card.hidden);
    });

    form.addEventListener('input', updateTotal);
    form.addEventListener('formdata', ({ formData }) => {
        for (const card of cards) {
            const quantity = card.querySelector('[data-sale-quantity]');
            if (quantity && Number(quantity.value) <= 0) {
                formData.delete(quantity.name);
                formData.delete(card.querySelector('input[type="hidden"]').name);
            }
        }
    });
    updateTotal();

    const controls = form.querySelector('[data-dine-in-controls]');

    if (controls) {
        const guests = form.elements.party_size;
        const tables = form.elements.dining_table_id;
        const options = [...tables.options].filter((option) => option.value);
        const seatNow = controls.querySelector('[data-seat-now]');

        function updateDineIn() {
            const dineIn = form.elements.order_type.value === 'DINE_IN';
            controls.hidden = !dineIn;
            guests.disabled = !dineIn;
            tables.disabled = !dineIn;

            for (const option of options) {
                option.disabled = Number(option.dataset.seats) < Number(guests.value);
            }

            if (tables.selectedOptions[0]?.disabled) tables.value = '';
            controls.querySelector('[data-no-table]').hidden = options.some((option) => !option.disabled);
            seatNow.disabled = !tables.value || !guests.value;
        }

        form.addEventListener('input', updateDineIn);
        updateDineIn();
    }
}
