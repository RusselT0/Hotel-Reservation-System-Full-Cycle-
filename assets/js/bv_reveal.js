// Scroll-entry motion: staggered card groups ([data-reveal-group]), single elements ([data-reveal])
// and numbers that count up ([data-count-up]). Content is visible by default; motion is added only
// when IntersectionObserver exists and the visitor has not asked for reduced motion.
(() => {
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const groups = document.querySelectorAll('[data-reveal-group]');
    const singles = document.querySelectorAll('[data-reveal]');
    const counters = document.querySelectorAll('[data-count-up]');
    if (!groups.length && !singles.length && !counters.length) return;
    document.documentElement.classList.add('bv-motion');

    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-visible');
            if (entry.target.hasAttribute('data-count-up')) countUp(entry.target);
            observer.unobserve(entry.target);
        });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });

    groups.forEach(group => {
        [...group.children].forEach((child, index) => {
            if (child.hidden) return;
            child.classList.add('bv-reveal');
            child.style.setProperty('--reveal-index', String(Math.min(index, 6)));
            observer.observe(child);
        });
    });
    singles.forEach(element => { element.classList.add('bv-reveal'); observer.observe(element); });
    counters.forEach(element => observer.observe(element));

    // Counts from zero to the rendered value, keeping its prefix, grouping and decimals.
    function countUp(element) {
        const text = element.textContent.trim();
        const match = text.match(/^(\D*)([\d,]+(?:\.(\d+))?)(.*)$/);
        if (!match) return;
        const [, prefix, number, decimals = '', suffix] = match;
        const target = Number(number.replace(/,/g, ''));
        if (!Number.isFinite(target) || target === 0) return;
        const places = decimals.length;
        const format = value => prefix + value.toLocaleString('en-PH', { minimumFractionDigits: places, maximumFractionDigits: places }) + suffix;
        const duration = 1100;
        const start = performance.now();
        element.setAttribute('aria-label', text);
        function frame(now) {
            const progress = Math.min(1, (now - start) / duration);
            const eased = progress === 1 ? 1 : 1 - Math.pow(2, -10 * progress);
            element.textContent = format(target * eased);
            if (progress < 1) requestAnimationFrame(frame);
            else { element.textContent = text; element.removeAttribute('aria-label'); }
        }
        element.textContent = format(0);
        requestAnimationFrame(frame);
    }
})();
