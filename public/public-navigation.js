document.addEventListener('DOMContentLoaded', () => {
    const nav = document.querySelector('#main-top-nav');
    const toggle = document.querySelector('.navbar-toggler');
    if (nav && toggle) {
        toggle.addEventListener('click', () => {
            const open = nav.classList.toggle('show');
            toggle.setAttribute('aria-expanded', String(open));
        });
    }

    document.querySelectorAll('.legacy-header .dropdown-toggle').forEach((button) => {
        button.addEventListener('click', () => {
            const item = button.closest('.dropdown');
            const open = !item.classList.contains('show');
            document.querySelectorAll('.legacy-header .dropdown.show').forEach((other) => {
                other.classList.remove('show');
                other.querySelector('.dropdown-toggle')?.setAttribute('aria-expanded', 'false');
            });
            item.classList.toggle('show', open);
            button.setAttribute('aria-expanded', String(open));
        });
    });

    const slider = document.querySelector('.hero-slider');
    if (slider) {
        const slides = [...slider.querySelectorAll('.slide')];
        const dots = [...slider.querySelectorAll('.dot')];
        let index = 0;
        const show = (next) => {
            index = next;
            slides.forEach((slide, position) => slide.classList.toggle('active', position === index));
            dots.forEach((dot, position) => dot.classList.toggle('active', position === index));
        };
        let timer = window.setInterval(() => show((index + 1) % slides.length), 5000);
        dots.forEach((dot, position) => dot.addEventListener('click', () => {
            show(position);
            window.clearInterval(timer);
            timer = window.setInterval(() => show((index + 1) % slides.length), 5000);
        }));
        let startX = 0;
        slider.addEventListener('touchstart', (event) => { startX = event.touches[0].clientX; }, { passive: true });
        slider.addEventListener('touchend', (event) => {
            const distance = startX - event.changedTouches[0].clientX;
            if (Math.abs(distance) > 50) show((index + (distance > 0 ? 1 : -1) + slides.length) % slides.length);
        }, { passive: true });
    }

    // Page header images scroll at a slower rate than the page. They only move
    // once their top edge is out of view, so no gap shows above them.
    const layers = [...document.querySelectorAll('[data-parallax]')];
    if (layers.length) {
        const speed = 0.4;
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const siteHeader = document.querySelector('.legacy-header');
        let navBottom = 0;
        let queued = false;
        const move = () => {
            queued = false;
            if (siteHeader && !nav?.classList.contains('show')) navBottom = Math.max(siteHeader.getBoundingClientRect().bottom, 0);
            layers.forEach((layer) => {
                const frame = layer.parentElement.getBoundingClientRect();
                const passed = Math.min(Math.max(navBottom - frame.top, 0), frame.height);
                layer.style.transform = reducedMotion.matches || !passed ? '' : `translate3d(0, ${(passed * speed).toFixed(1)}px, 0)`;
            });
        };
        const queueMove = () => {
            if (queued) return;
            queued = true;
            window.requestAnimationFrame(move);
        };
        move();
        window.addEventListener('scroll', queueMove, { passive: true });
        window.addEventListener('resize', queueMove, { passive: true });
        reducedMotion.addEventListener('change', queueMove);
    }

    const backToTop = document.querySelector('#backToTop');
    if (backToTop) {
        const update = () => { backToTop.hidden = window.scrollY <= 300; };
        update();
        window.addEventListener('scroll', update, { passive: true });
        backToTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    }
});
