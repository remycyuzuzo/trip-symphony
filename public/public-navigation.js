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

    const backToTop = document.querySelector('#backToTop');
    if (backToTop) {
        const update = () => { backToTop.hidden = window.scrollY <= 300; };
        update();
        window.addEventListener('scroll', update, { passive: true });
        backToTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    }
});
