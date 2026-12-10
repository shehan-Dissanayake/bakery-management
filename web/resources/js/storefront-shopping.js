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
