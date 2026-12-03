<?php
/**
 * includes/report_ui.php
 * Display helpers shared by the four report pages: summary cards with icons
 * and small colored badges. Display only; nothing here reads or changes data.
 */

// Simple line icons (24 x 24), drawn with the card's text color
function reportIcon($name)
{
    $icons = [
        'users'      => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user-check' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>',
        'user-x'     => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m17 8 5 5"/><path d="m22 8-5 5"/>',
        'shield'     => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        'building'   => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/>',
        'clock'      => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'file'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h8"/>',
        'trending'   => '<path d="m22 7-8.5 8.5-5-5L2 17"/><path d="M16 7h6v6"/>',
        'minus'      => '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/>',
        'wallet'     => '<rect x="2" y="5" width="20" height="15" rx="2"/><path d="M2 10h20"/><path d="M16 15h2"/>',
        'receipt'    => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'bag'        => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'tag'        => '<path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1.5"/>',
        'cash'       => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
         . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . ($icons[$name] ?? '') . '</svg>';
}

/**
 * One summary card.
 * $variant: '' (maroon), 'gold', 'green' or 'plum'.
 */
function statCard($label, $value, $icon, $variant = '', $note = '')
{
    $h = function ($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    };
    return '<div class="card stat-card' . ($variant !== '' ? ' is-' . $h($variant) : '') . '">'
         . '<span class="stat-icon">' . reportIcon($icon) . '</span>'
         . '<div class="stat-text">'
         . '<p class="stat-label">' . $h($label) . '</p>'
         . '<p class="stat-value">' . $h($value) . '</p>'
         . ($note !== '' ? '<p class="stat-note">' . $h($note) . '</p>' : '')
         . '</div></div>';
}

/**
 * A small colored label. $variants maps a value to a color
 * (maroon, rose, gold, green, blue, plum, teal, grey); other values are grey.
 * Empty values show "—", like the rest of the report.
 */
function badge($text, array $variants)
{
    if ($text === null || $text === '') {
        return '—';
    }
    $color = $variants[$text] ?? 'grey';
    return '<span class="badge badge-' . $color . '">'
         . htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8') . '</span>';
}
