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
