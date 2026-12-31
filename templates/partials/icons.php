<?php

declare(strict_types=1);

if (!function_exists('rd_icon')) {
    /**
     * Render a crisp Phosphor-inspired inline SVG icon (1.75px rounded stroke).
     */
    function rd_icon(string $name, int $size = 20, string $extraClass = ''): string
    {
        $paths = [
            'calculator' => '<rect x="4" y="2.5" width="16" height="19" rx="2"/><rect x="7.5" y="6" width="9" height="4" rx="0.75"/><circle cx="8.5" cy="13.5" r="0.75" fill="currentColor" stroke="none"/><circle cx="12" cy="13.5" r="0.75" fill="currentColor" stroke="none"/><circle cx="15.5" cy="13.5" r="0.75" fill="currentColor" stroke="none"/><circle cx="8.5" cy="17" r="0.75" fill="currentColor" stroke="none"/><circle cx="12" cy="17" r="0.75" fill="currentColor" stroke="none"/><circle cx="15.5" cy="17" r="0.75" fill="currentColor" stroke="none"/>',
            'ledger' => '<rect x="4" y="3" width="16" height="18" rx="2"/><line x1="8" y1="3" x2="8" y2="21"/><line x1="11.5" y1="8" x2="16.5" y2="8"/><line x1="11.5" y1="12" x2="16.5" y2="12"/><line x1="11.5" y1="16" x2="14.5" y2="16"/>',
            'chart' => '<polyline points="3 17 9 11 13 15 21 7"/><polyline points="15 7 21 7 21 13"/><line x1="3" y1="20" x2="21" y2="20"/>',
            'shield-check' => '<path d="M12 3l7.5 3v5.5c0 4.5-3 8.2-7.5 9.5-4.5-1.3-7.5-5-7.5-9.5V6L12 3z"/><polyline points="8.75 12 11 14.25 15.5 9.75"/>',
            'database' => '<ellipse cx="12" cy="6" rx="7.5" ry="3"/><path d="M4.5 6v6c0 1.66 3.36 3 7.5 3s7.5-1.34 7.5-3V6"/><path d="M4.5 12v6c0 1.66 3.36 3 7.5 3s7.5-1.34 7.5-3v-6"/>',
            'swap' => '<polyline points="16 4 20 8 16 12"/><line x1="4" y1="8" x2="20" y2="8"/><polyline points="8 20 4 16 8 12"/><line x1="20" y1="16" x2="4" y2="16"/>',
            'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><line x1="8" y1="3" x2="8" y2="7"/><line x1="16" y1="3" x2="16" y2="7"/><line x1="3.5" y1="10" x2="20.5" y2="10"/>',
            'warning' => '<circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12.5"/><circle cx="12" cy="16" r="0.85" fill="currentColor" stroke="none"/>',
            'check-circle' => '<circle cx="12" cy="12" r="9"/><polyline points="8.5 12.25 10.75 14.5 15.5 9.75"/>',
            'x-circle' => '<circle cx="12" cy="12" r="9"/><line x1="9" y1="9" x2="15" y2="15"/><line x1="15" y1="9" x2="9" y2="15"/>',
            'trend-up' => '<polyline points="3.5 16.5 9.5 10.5 13.5 14.5 20.5 7.5"/><polyline points="15 7.5 20.5 7.5 20.5 13"/>',
            'trend-down' => '<polyline points="3.5 7.5 9.5 13.5 13.5 9.5 20.5 16.5"/><polyline points="15 16.5 20.5 16.5 20.5 11"/>',
            'download' => '<path d="M12 4v11"/><polyline points="7.5 11 12 15.5 16.5 11"/><path d="M4.5 16.5v2a1.5 1.5 0 0 0 1.5 1.5h12a1.5 1.5 0 0 0 1.5-1.5v-2"/>',
            'link' => '<path d="M10 14a4.5 4.5 0 0 0 6.36 0l2.12-2.12a4.5 4.5 0 0 0-6.36-6.36L10.8 6.84"/><path d="M14 10a4.5 4.5 0 0 0-6.36 0L5.52 12.12a4.5 4.5 0 0 0 6.36 6.36l1.32-1.32"/>',
            'copy' => '<rect x="8.5" y="8.5" width="11" height="11" rx="2"/><path d="M15.5 8.5V6a1.5 1.5 0 0 0-1.5-1.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/>',
            'printer' => '<path d="M7 8.5V4h10v4.5"/><rect x="3.5" y="8.5" width="17" height="7.5" rx="2"/><rect x="7" y="13.5" width="10" height="6.5" rx="1"/>',
            'bell' => '<path d="M18 16v-5a6 6 0 1 0-12 0v5l-2 2.5h16L18 16z"/><path d="M9.8 18.5a2.2 2.2 0 0 0 4.4 0"/>',
            'refresh' => '<path d="M20 11a8 8 0 0 0-14.3-4.9L4 8"/><polyline points="4 3.5 4 8 8.5 8"/><path d="M4 13a8 8 0 0 0 14.3 4.9L20 16"/><polyline points="20 20.5 20 16 15.5 16"/>',
            'plus' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
            'arrow-right' => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="13 6 19 12 13 18"/>',
            'arrow-left' => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="11 6 5 12 11 18"/>',
            'trash' => '<polyline points="4.5 7 19.5 7"/><path d="M9 7V4.5h6V7"/><path d="M6.5 7l1 12.5a1.5 1.5 0 0 0 1.5 1.5h6a1.5 1.5 0 0 0 1.5-1.5L17.5 7"/><line x1="10.25" y1="11" x2="10.5" y2="16.5"/><line x1="13.75" y1="11" x2="13.5" y2="16.5"/>',
            'edit' => '<path d="M4 20h4l10.2-10.2a1.8 1.8 0 0 0 0-2.55l-1.45-1.45a1.8 1.8 0 0 0-2.55 0L4 16v4z"/><line x1="12.5" y1="7.5" x2="16.5" y2="11.5"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.09a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h.09a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.09a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
            'user' => '<circle cx="12" cy="8.5" r="3.75"/><path d="M5 19.5c0-3.3 3.13-5.5 7-5.5s7 2.2 7 5.5"/>',
            'lock' => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8.5 10.5V7.5a3.5 3.5 0 0 1 7 0v3"/>',
            'external' => '<path d="M14 4h6v6"/><line x1="10" y1="14" x2="20" y2="4"/><path d="M18 13v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5"/>',
            'close' => '<line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/>',
            'info' => '<circle cx="12" cy="12" r="9"/><line x1="12" y1="11" x2="12" y2="16"/><circle cx="12" cy="8" r="0.85" fill="currentColor" stroke="none"/>',
            'receipt' => '<path d="M5 3.5v17l2.3-1.5 2.35 1.5L12 19l2.35 1.5 2.35-1.5L19 20.5v-17l-2.3 1.5L14.35 3.5 12 5 9.65 3.5 7.3 5 5 3.5z"/><line x1="8.5" y1="9.5" x2="15.5" y2="9.5"/><line x1="8.5" y1="13" x2="15.5" y2="13"/>',
        ];

        $inner = $paths[$name] ?? $paths['info'];
        $cls = 'rd-icon' . ($extraClass !== '' ? ' ' . htmlspecialchars($extraClass, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '');
        $safeSize = max(12, min(64, $size));

        return sprintf(
            '<svg class="%s" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>',
            $cls,
            $safeSize,
            $safeSize,
            $inner
        );
    }
}
