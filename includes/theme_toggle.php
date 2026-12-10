<?php
// Light/dark theme switch. Behaviour lives in includes/theme_head.php.
$themeToggleClass = $themeToggleClass ?? '';
?>
<button type="button" class="bv-theme-toggle <?= htmlspecialchars($themeToggleClass, ENT_QUOTES, 'UTF-8') ?>" data-theme-toggle aria-pressed="false" aria-label="Switch to dark theme">
    <svg class="bv-theme-icon bv-theme-sun" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6l1.4 1.4M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/></svg>
    <svg class="bv-theme-icon bv-theme-moon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10z"/></svg>
</button>
