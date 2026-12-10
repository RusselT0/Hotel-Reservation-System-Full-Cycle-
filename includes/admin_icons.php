<?php
// Decorative inline icons for the Admin shell. One stroke weight, 24px grid.
function adminIcon(string $name): string {
    static $paths = [
        'overview' => '<rect x="3.5" y="3.5" width="7" height="8" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="5" rx="1.5"/><rect x="13.5" y="11.5" width="7" height="9" rx="1.5"/><rect x="3.5" y="14.5" width="7" height="6" rx="1.5"/>',
        'reservations' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4M8 14h3M8 17h6"/>',
        'rooms' => '<path d="M3 19.5V7M3 15h18v4.5M21 15v-3a3 3 0 0 0-3-3h-7v6"/><circle cx="7" cy="11.5" r="2"/>',
        'housekeeping' => '<path d="M14.5 3.5 10 13M7.5 12.5l6 2.6-1.6 5.4H4.6z"/><path d="M8 20.5l1-3M17.5 9l.6 1.4 1.4.6-1.4.6-.6 1.4-.6-1.4-1.4-.6 1.4-.6zM19 3.5l.4.9.9.4-.9.4-.4.9-.4-.9-.9-.4.9-.4z"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>',
        'reports' => '<path d="M3.5 3.5v17h17"/><path d="M8 16v-4M12 16V8M16 16v-6"/>',
        'collapse' => '<rect x="3.5" y="4" width="17" height="16" rx="2"/><path d="M9.5 4v16M15.5 10l-2 2 2 2"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'account' => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
        'website' => '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.5 2.6 2.5 14.4 0 17M12 3.5c-2.5 2.6-2.5 14.4 0 17"/>',
        'signout' => '<path d="M14 4.5H6.5a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2H14M10 12h10M17 8.5l3.5 3.5-3.5 3.5"/>',
    ];
    $path = $paths[$name] ?? $paths['overview'];
    return '<svg class="admin-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$path.'</svg>';
}
