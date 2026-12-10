<?php
// Applies the saved or system colour theme before first paint and wires every [data-theme-toggle].
// Light is the default without JavaScript. Presentation only; no server state.
?>
<meta name="color-scheme" content="light dark">
<script>
(function () {
    var root = document.documentElement, key = 'bv-theme', query = window.matchMedia('(prefers-color-scheme: dark)');
    function saved() { try { return localStorage.getItem(key); } catch (e) { return null; } }
    function apply(theme) {
        root.dataset.theme = theme;
        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            var dark = theme === 'dark';
            button.setAttribute('aria-pressed', String(dark));
            button.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
            button.title = dark ? 'Light theme' : 'Dark theme';
        });
    }
    var stored = saved();
    apply(stored === 'dark' || (stored !== 'light' && query.matches) ? 'dark' : 'light');
    query.addEventListener('change', function (event) { if (!saved()) apply(event.matches ? 'dark' : 'light'); });
    document.addEventListener('DOMContentLoaded', function () { apply(root.dataset.theme); });
    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('[data-theme-toggle]');
        if (!button) return;
        var next = root.dataset.theme === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem(key, next); } catch (e) {}
        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (document.startViewTransition && !reduced) {
            // The new theme spreads out in a circle from the toggle.
            var box = button.getBoundingClientRect(), x = box.left + box.width / 2, y = box.top + box.height / 2;
            root.style.setProperty('--theme-x', x + 'px');
            root.style.setProperty('--theme-y', y + 'px');
            root.style.setProperty('--theme-r', Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y)) + 'px');
            root.classList.add('bv-theme-reveal');
            document.startViewTransition(function () { apply(next); }).finished.finally(function () { root.classList.remove('bv-theme-reveal'); });
            return;
        }
        root.classList.add('bv-theme-switching');
        apply(next);
        window.setTimeout(function () { root.classList.remove('bv-theme-switching'); }, 420);
    });
})();
</script>
