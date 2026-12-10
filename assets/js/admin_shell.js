// Admin shell: collapsible desktop sidebar, mobile drawer and the account menu.
(() => {
    const root = document.documentElement;
    const sidebar = document.getElementById('admin-sidebar');
    if (!sidebar) return;
    const collapseButton = sidebar.querySelector('[data-admin-collapse]');
    const openButton = document.querySelector('[data-admin-nav-open]');
    const scrim = document.querySelector('.admin-scrim');
    const drawerQuery = window.matchMedia('(max-width: 900px)');
    const storageKey = 'bv-admin-sidebar';

    const save = value => { try { localStorage.setItem(storageKey, value); } catch (e) {} };

    function syncCollapse() {
        const collapsed = root.classList.contains('admin-sidebar-collapsed') && !drawerQuery.matches;
        collapseButton?.setAttribute('aria-expanded', String(!collapsed));
        const label = collapseButton?.querySelector('.admin-label');
        if (label) label.textContent = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
        collapseButton?.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    }

    function setCollapsed(collapsed) {
        root.classList.add('admin-shell-animating');
        root.classList.toggle('admin-sidebar-collapsed', collapsed);
        save(collapsed ? 'collapsed' : 'expanded');
        syncCollapse();
        window.setTimeout(() => root.classList.remove('admin-shell-animating'), 320);
    }

    collapseButton?.addEventListener('click', () => setCollapsed(!root.classList.contains('admin-sidebar-collapsed')));

    // In the collapsed rail a group has no room for its links: expand, then open the group.
    sidebar.querySelectorAll('.admin-menu-group > summary').forEach(summary => {
        summary.addEventListener('click', event => {
            if (!root.classList.contains('admin-sidebar-collapsed') || drawerQuery.matches) return;
            event.preventDefault();
            setCollapsed(false);
            summary.parentElement.open = true;
        });
    });

    // Mobile drawer.
    let lastFocus = null;
    function openDrawer() {
        lastFocus = document.activeElement;
        root.classList.add('admin-drawer-open');
        if (scrim) scrim.hidden = false;
        openButton?.setAttribute('aria-expanded', 'true');
        sidebar.querySelector('a, button, summary')?.focus();
    }
    function closeDrawer() {
        if (!root.classList.contains('admin-drawer-open')) return;
        root.classList.remove('admin-drawer-open');
        if (scrim) scrim.hidden = true;
        openButton?.setAttribute('aria-expanded', 'false');
        (lastFocus || openButton)?.focus();
    }
    openButton?.addEventListener('click', openDrawer);
    document.querySelectorAll('[data-admin-nav-close]').forEach(el => el.addEventListener('click', closeDrawer));
    sidebar.addEventListener('keydown', event => {
        if (!root.classList.contains('admin-drawer-open')) return;
        if (event.key === 'Escape') { closeDrawer(); return; }
        if (event.key !== 'Tab') return;
        const items = [...sidebar.querySelectorAll('a[href], button, summary')].filter(el => el.offsetParent !== null);
        const first = items[0], last = items[items.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    drawerQuery.addEventListener('change', () => { closeDrawer(); syncCollapse(); });

    // Account menu: close on outside click and Escape, return focus to its trigger.
    document.querySelectorAll('.admin-account').forEach(menu => {
        const trigger = menu.querySelector('summary');
        document.addEventListener('click', event => { if (menu.open && !menu.contains(event.target)) menu.open = false; });
        menu.addEventListener('keydown', event => {
            if (event.key === 'Escape' && menu.open) { menu.open = false; trigger.focus(); }
        });
    });

    syncCollapse();
})();
