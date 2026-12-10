const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
const reducedMotion = motionPreference.matches;
const revealElements = document.querySelectorAll('.reveal');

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
        rootMargin: '0px 0px -8% 0px',
        threshold: 0.08,
    });

    revealElements.forEach((element) => revealObserver.observe(element));
}

const hero = document.querySelector('[data-hero]');

if (hero) {
    const stage = hero.querySelector('.hero-stage');
    const collage = hero.querySelector('.hero-collage');
    const copy = hero.querySelector('.hero-copy');
    const compact = window.matchMedia('(max-width: 760px)');
    const clamp = (value) => Math.min(1, Math.max(0, value));
    const phase = (progress, start, end) => clamp((progress - start) / (end - start));
    let frame = null;
    let lastProgress;

    function renderHero() {
        frame = null;
        const travel = stage.offsetHeight - collage.offsetHeight;
        const start = compact.matches ? copy.offsetHeight * 0.22 : 0;
        const progress = clamp((-stage.getBoundingClientRect().top - start) / Math.max(1, travel - start));

        if (progress === lastProgress) {
            return;
        }

        lastProgress = progress;
        hero.style.setProperty('--left-shift', phase(progress, 0, 0.86));
        hero.style.setProperty('--right-shift', phase(progress, 0, 0.72));
        hero.style.setProperty('--baker-reveal', phase(progress, 0.37, 0.73));
        hero.style.setProperty('--baker-gray', phase(progress, 0.69, 0.93));
    }

    function scheduleHero() {
        if (frame === null) {
            frame = window.requestAnimationFrame(renderHero);
        }
    }

    function updateHeroPreference() {
        hero.toggleAttribute('data-motion', !motionPreference.matches);

        if (motionPreference.matches) {
            window.removeEventListener('scroll', scheduleHero);
            window.removeEventListener('resize', scheduleHero);
            if (frame !== null) {
                window.cancelAnimationFrame(frame);
                frame = null;
            }
            return;
        }

        lastProgress = undefined;
        renderHero();
        window.addEventListener('scroll', scheduleHero, { passive: true });
        window.addEventListener('resize', scheduleHero);
    }

    updateHeroPreference();
    motionPreference.addEventListener('change', updateHeroPreference);
}

const slideshow = document.querySelector('[data-hero-slideshow]');

if (slideshow && 'IntersectionObserver' in window && 'animate' in Element.prototype) {
    const slides = [...slideshow.querySelectorAll('[data-showcase-slide]')];
    let active = 0;
    let visible = false;
    let rotating = false;
    let timer;
    let animations = [];

    function canRotate() {
        return visible && !motionPreference.matches && !document.hidden;
    }

    function schedulePhoto() {
        window.clearTimeout(timer);
        if (canRotate() && !rotating) {
            slides[(active + 1) % slides.length].querySelector('img').loading = 'eager';
            timer = window.setTimeout(advancePhoto, 2000);
        }
    }

    async function advancePhoto() {
        rotating = true;
        const next = (active + 1) % slides.length;
        const outgoing = slides[active];
        const incoming = slides[next];

        try {
            await incoming.querySelector('img').decode();
            if (!canRotate()) {
                return;
            }

            incoming.setAttribute('aria-hidden', 'true');
            incoming.hidden = false;
            const timing = { duration: 420, easing: 'ease-in-out', fill: 'both' };
            animations = [
                outgoing.animate([{ transform: 'translateX(0)' }, { transform: 'translateX(-100%)' }], timing),
                incoming.animate([{ transform: 'translateX(100%)' }, { transform: 'translateX(0)' }], timing),
            ];
            await Promise.all(animations.map((animation) => animation.finished));
            outgoing.hidden = true;
            incoming.removeAttribute('aria-hidden');
            animations.forEach((animation) => animation.cancel());
            animations = [];
            active = next;
        } catch (error) {
            if (error.name !== 'EncodingError') {
                throw error;
            }
        } finally {
            rotating = false;
            schedulePhoto();
        }
    }

    const photoObserver = new IntersectionObserver(([entry]) => {
        visible = entry.intersectionRatio >= 0.45;
        schedulePhoto();
    }, { threshold: 0.45 });

    photoObserver.observe(slideshow);
    motionPreference.addEventListener('change', () => {
        if (motionPreference.matches) {
            animations.forEach((animation) => animation.finish());
        }
        schedulePhoto();
    });
    document.addEventListener('visibilitychange', schedulePhoto);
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
