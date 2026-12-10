<?php
// Include only after the Admin guard succeeds.
if (!isset($user, $adminSection) || $user['role'] !== 'Admin') {
    http_response_code(404);
    exit;
}

require_once __DIR__.'/admin_navigation.php';
require_once __DIR__.'/admin_icons.php';
?>
<script>
/* Apply the saved sidebar state before first paint to avoid a layout jump. */
try { if (localStorage.getItem('bv-admin-sidebar') === 'collapsed') document.documentElement.classList.add('admin-sidebar-collapsed'); } catch (e) {}
document.documentElement.classList.add('admin-shell-js');
</script>
<script src="../assets/js/admin_shell.js?v=1" defer></script>
<script src="../assets/js/bv_reveal.js?v=4" defer></script>
<div class="admin-scrim" data-admin-nav-close hidden></div>
<aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin sidebar">
    <div class="admin-sidebar-head">
        <a class="admin-brand" href="dashboard.php">
            <img src="../assets/images/logo-removebg.png" alt="Bella Vista Hotel logo">
            <span class="admin-label">Bella Vista Hotel<small>&amp; Events Place</small></span>
        </a>
        <button type="button" class="admin-drawer-close" data-admin-nav-close aria-label="Close navigation"><?= adminIcon('close') ?></button>
    </div>
    <div class="admin-sidebar-label"><span class="admin-label">Management</span></div>
    <nav class="admin-menu" aria-label="Admin navigation">
        <a class="admin-menu-item<?= $adminSection === 'overview' ? ' is-active' : '' ?>" href="dashboard.php" data-tip="Overview" <?= $adminSection === 'overview' ? 'aria-current="page"' : '' ?>>
            <?= adminIcon('overview') ?><span class="admin-label">Overview</span>
        </a>
        <?php foreach ($adminModules as $module): ?>
            <?php if (!empty($module['children'])): ?>
                <details class="admin-menu-group" <?= adminModuleContains($module,$adminSection)?'open':'' ?>>
                    <summary class="admin-menu-item<?= adminModuleContains($module,$adminSection)?' is-active':'' ?>" data-tip="<?= authEscape($module['label']) ?>"><?= adminIcon($module['id']) ?><span class="admin-label"><?= authEscape($module['label']) ?></span><span class="admin-menu-chevron" aria-hidden="true"></span></summary>
                    <div class="admin-menu-children">
                        <div class="admin-menu-children-inner">
                        <?php foreach ($module['children'] as $child): ?>
                            <?php if ($child['href']): ?>
                                <a class="admin-menu-item<?= $adminSection===$child['id']?' is-active':'' ?>" href="<?= authEscape($child['href']) ?>" <?= $adminSection===$child['id']?'aria-current="page"':'' ?>><span><?= authEscape($child['label']) ?></span></a>
                            <?php else: ?><span class="admin-menu-item is-planned"><span><?= authEscape($child['label']) ?></span><small>Planned</small></span><?php endif; ?>
                        <?php endforeach; ?>
                        </div>
                    </div>
                </details>
            <?php elseif ($module['href']): ?>
                <a class="admin-menu-item<?= $adminSection === $module['id'] ? ' is-active' : '' ?>" href="<?= authEscape($module['href']) ?>" data-tip="<?= authEscape($module['label']) ?>" <?= $adminSection === $module['id'] ? 'aria-current="page"' : '' ?>>
                    <?= adminIcon($module['id']) ?><span class="admin-label"><?= authEscape($module['label']) ?></span>
                </a>
            <?php else: ?>
                <span class="admin-menu-item is-planned" aria-disabled="true"><?= adminIcon($module['id']) ?><span class="admin-label"><?= authEscape($module['label']) ?></span><small>Planned</small></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <div class="admin-sidebar-bottom">
        <button type="button" class="admin-collapse" data-admin-collapse aria-controls="admin-sidebar" aria-expanded="true" data-tip="Expand sidebar">
            <?= adminIcon('collapse') ?><span class="admin-label">Collapse sidebar</span>
        </button>
    </div>
</aside>
