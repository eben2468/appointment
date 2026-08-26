<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Inline stroke-icon set in the Lucide idiom.
 *
 * Icons are inlined rather than loaded from a font or sprite sheet so that they
 * inherit currentColor, need no network request, and render identically offline.
 * One family, one stroke weight, one grid — no mixing of icon styles.
 */
final class Icons
{
    private const ICONS = [
        // Navigation & layout
        'dashboard'      => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'menu'           => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'close'          => '<path d="M18 6 6 18M6 6l12 12"/>',
        'home'           => '<path d="m3 10 9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/><path d="M9 21V13h6v8"/>',
        'chevron-down'   => '<path d="m6 9 6 6 6-6"/>',
        'chevron-up'     => '<path d="m18 15-6-6-6 6"/>',
        'chevron-left'   => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right'  => '<path d="m9 18 6-6-6-6"/>',
        'chevrons-left'  => '<path d="m11 17-5-5 5-5M18 17l-5-5 5-5"/>',
        'chevrons-right' => '<path d="m13 17 5-5-5-5M6 17l5-5-5-5"/>',
        'arrow-right'    => '<path d="M5 12h14M13 5l7 7-7 7"/>',
        'arrow-left'     => '<path d="M19 12H5M11 19l-7-7 7-7"/>',
        'arrow-up-right' => '<path d="M7 17 17 7M8 7h9v9"/>',
        'more'           => '<circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/><circle cx="5" cy="12" r="1.2"/>',
        'external'       => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14 21 3"/>',
        'sidebar'        => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/>',

        // Calendar & time
        'calendar'       => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'calendar-check' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 15.5 2 2 4-4"/>',
        'calendar-x'     => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m14 14.5-4 4M10 14.5l4 4"/>',
        'calendar-plus'  => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M12 14v5M9.5 16.5h5"/>',
        'calendar-clock' => '<path d="M21 9.5V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h4"/><path d="M16 2v4M8 2v4M3 10h7"/><circle cx="16.5" cy="16.5" r="5"/><path d="M16.5 14.2v2.5l1.7 1"/>',
        'clock'          => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3.2 2"/>',
        'history'        => '<path d="M3.5 12a8.5 8.5 0 1 0 8.5-8.5A8.5 8.5 0 0 0 5.6 6.4L3.5 8.5"/><path d="M3.5 3.5v5h5"/><path d="M12 8.5V12l2.8 1.8"/>',
        'timer'          => '<circle cx="12" cy="13" r="8"/><path d="M12 9.5V13h2.5M9 2h6"/>',
        'hourglass'      => '<path d="M7 3h10M7 21h10"/><path d="M17 3v3.5c0 2-5 3.5-5 5.5s-5 3.5-5 5.5V21"/><path d="M7 3v3.5c0 2 5 3.5 5 5.5s5 3.5 5 5.5V21"/>',

        // People
        'user'           => '<path d="M19 21v-1.5A4.5 4.5 0 0 0 14.5 15h-5A4.5 4.5 0 0 0 5 19.5V21"/><circle cx="12" cy="7.5" r="4"/>',
        'users'          => '<path d="M16 21v-1.5A4.5 4.5 0 0 0 11.5 15h-4A4.5 4.5 0 0 0 3 19.5V21"/><circle cx="9.5" cy="7.5" r="3.8"/><path d="M21 21v-1.5a4.5 4.5 0 0 0-3.4-4.36M16.2 3.9a3.8 3.8 0 0 1 0 7.2"/>',
        'user-plus'      => '<path d="M15 21v-1.5A4.5 4.5 0 0 0 10.5 15h-4A4.5 4.5 0 0 0 2 19.5V21"/><circle cx="8.5" cy="7.5" r="3.8"/><path d="M19 8v6M22 11h-6"/>',
        'user-check'     => '<path d="M15 21v-1.5A4.5 4.5 0 0 0 10.5 15h-4A4.5 4.5 0 0 0 2 19.5V21"/><circle cx="8.5" cy="7.5" r="3.8"/><path d="m16.5 11 2 2 3.5-3.5"/>',
        'user-x'         => '<path d="M15 21v-1.5A4.5 4.5 0 0 0 10.5 15h-4A4.5 4.5 0 0 0 2 19.5V21"/><circle cx="8.5" cy="7.5" r="3.8"/><path d="m17 9 4 4M21 9l-4 4"/>',
        'briefcase'      => '<rect x="2.5" y="7" width="19" height="13.5" rx="2"/><path d="M16 20.5V5.5A2 2 0 0 0 14 3.5h-4a2 2 0 0 0-2 2v15"/><path d="M2.5 12h19"/>',
        'graduation'     => '<path d="M22 9.5 12 5.5 2 9.5l10 4 10-4Z"/><path d="M6 11.5V16c0 1.6 2.7 3 6 3s6-1.4 6-3v-4.5"/>',

        // Places & rooms
        'building'       => '<rect x="4" y="2.5" width="16" height="19" rx="2"/><path d="M9.5 21.5V17h5v4.5"/><path d="M8.5 6.5h.01M12 6.5h.01M15.5 6.5h.01M8.5 10h.01M12 10h.01M15.5 10h.01M8.5 13.5h.01M12 13.5h.01M15.5 13.5h.01"/>',
        'landmark'       => '<path d="M3 21.5h18M5 21.5V10M19 21.5V10M9 21.5V10M15 21.5V10M12 21.5V10M2.5 10 12 3.5 21.5 10Z"/>',
        'door'           => '<path d="M13 3.5h3.5a1.5 1.5 0 0 1 1.5 1.5v16.5M2.5 21.5h19M13 21.5V3.5L6.5 5v16.5"/><path d="M10 12.5v.01"/>',
        'map-pin'        => '<path d="M20 10.5c0 5.5-8 11-8 11s-8-5.5-8-11a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10.2" r="2.8"/>',
        'globe'          => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18Z"/>',

        // Contact & communication
        'mail'           => '<rect x="2.5" y="4.5" width="19" height="15" rx="2"/><path d="m3 7 9 5.5L21 7"/>',
        'mail-open'      => '<path d="M2.5 9.5 12 3l9.5 6.5V19a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2Z"/><path d="m2.5 9.5 9.5 6 9.5-6"/>',
        'phone'          => '<path d="M21.5 16.9v2.6a2 2 0 0 1-2.2 2 19.3 19.3 0 0 1-8.4-3 19 19 0 0 1-5.8-5.8 19.3 19.3 0 0 1-3-8.5 2 2 0 0 1 2-2.2h2.6a2 2 0 0 1 2 1.7c.1.9.3 1.8.7 2.7a2 2 0 0 1-.5 2.1L7.8 9.7a15.5 15.5 0 0 0 5.9 5.9l1.2-1.2a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.8 2.3Z"/>',
        'video'          => '<path d="m22 8.5-5.5 3.5 5.5 3.5v-7Z"/><rect x="2" y="6" width="14.5" height="12" rx="2"/>',
        'message'        => '<path d="M21 14.5a2 2 0 0 1-2 2H8l-5 4V5.5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z"/>',
        'send'           => '<path d="M21.5 2.5 2.5 10l7.5 3.5L13.5 21Z"/><path d="M21.5 2.5 10 13.5"/>',
        'bell'           => '<path d="M18 8.5a6 6 0 0 0-12 0c0 6.5-2.5 8.5-2.5 8.5h17S18 15 18 8.5"/><path d="M13.7 20.5a2 2 0 0 1-3.4 0"/>',
        'bell-off'       => '<path d="M18 8.5a6 6 0 0 0-9.3-5M5.5 6.5A6 6 0 0 0 6 8.5c0 6.5-2.5 8.5-2.5 8.5h13"/><path d="M13.7 20.5a2 2 0 0 1-3.4 0M2 2l20 20"/>',
        'at-sign'        => '<circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-3.9 7.9"/>',

        // Actions
        'plus'           => '<path d="M12 5.5v13M5.5 12h13"/>',
        'minus'          => '<path d="M5.5 12h13"/>',
        'check'          => '<path d="M20 6.5 9 17.5l-5-5"/>',
        'check-circle'   => '<circle cx="12" cy="12" r="9"/><path d="m8.2 12.3 2.6 2.6 5-5"/>',
        'check-square'   => '<rect x="3.5" y="3.5" width="17" height="17" rx="2.5"/><path d="m8 12.3 2.6 2.6L16.5 9"/>',
        'square'         => '<rect x="3.5" y="3.5" width="17" height="17" rx="2.5"/>',
        'circle'         => '<circle cx="12" cy="12" r="8.5"/>',
        'x-circle'       => '<circle cx="12" cy="12" r="9"/><path d="m15 9-6 6M9 9l6 6"/>',
        'edit'           => '<path d="M16.8 3.2a2.8 2.8 0 0 1 4 4L7.6 20.4 2 22l1.6-5.6Z"/><path d="m14.8 5.2 4 4"/>',
        'trash'          => '<path d="M3.5 6.5h17M8.5 6.5V4.8a1.3 1.3 0 0 1 1.3-1.3h4.4a1.3 1.3 0 0 1 1.3 1.3v1.7"/><path d="M18.5 6.5 17.6 20a2 2 0 0 1-2 1.9H8.4a2 2 0 0 1-2-1.9L5.5 6.5"/><path d="M10 11v6M14 11v6"/>',
        'copy'           => '<rect x="9" y="9" width="12.5" height="12.5" rx="2"/><path d="M5.5 15h-1a2 2 0 0 1-2-2V4.5a2 2 0 0 1 2-2H13a2 2 0 0 1 2 2v1"/>',
        'download'       => '<path d="M21 15.5V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-3.5"/><path d="m7.5 11 4.5 4.5L16.5 11M12 15.5V3"/>',
        'upload'         => '<path d="M21 15.5V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-3.5"/><path d="m7.5 8 4.5-4.5L16.5 8M12 3.5V16"/>',
        'printer'        => '<path d="M6.5 9V3h11v6"/><path d="M6.5 18h-2a2 2 0 0 1-2-2v-4.5a2 2 0 0 1 2-2h15a2 2 0 0 1 2 2V16a2 2 0 0 1-2 2h-2"/><rect x="6.5" y="14" width="11" height="7.5" rx="1.5"/>',
        'refresh'        => '<path d="M21 12a9 9 0 0 1-15.4 6.4L3 16"/><path d="M3 12a9 9 0 0 1 15.4-6.4L21 8"/><path d="M21 3.5V8h-4.5M3 20.5V16h4.5"/>',
        'search'         => '<circle cx="10.8" cy="10.8" r="7.3"/><path d="m20.5 20.5-4.4-4.4"/>',
        'filter'         => '<path d="M21.5 3.5h-19l7.6 9v6.4l3.8 1.9V12.5Z"/>',
        'sliders'        => '<path d="M4 21v-6M4 11V3M12 21v-9M12 8V3M20 21v-4M20 13V3"/><path d="M1.5 15h5M9.5 8h5M17.5 17h5"/>',
        'settings'       => '<circle cx="12" cy="12" r="3"/><path d="M19.2 14.7a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 0 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-1.8-.3 1.6 1.6 0 0 0-1 1.5V21a2 2 0 0 1-4 0v-.2a1.6 1.6 0 0 0-1-1.4 1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 0 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0 .3-1.8 1.6 1.6 0 0 0-1.5-1H3a2 2 0 0 1 0-4h.2a1.6 1.6 0 0 0 1.4-1 1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 0 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H9a1.6 1.6 0 0 0 1-1.5V3a2 2 0 0 1 4 0v.2a1.6 1.6 0 0 0 1 1.4 1.6 1.6 0 0 0 1.8-.3l.1-.1a2 2 0 0 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V9a1.6 1.6 0 0 0 1.5 1H21a2 2 0 0 1 0 4h-.2a1.6 1.6 0 0 0-1.4 1Z"/>',
        'scan'           => '<path d="M3.5 8V5.5a2 2 0 0 1 2-2H8M16 3.5h2.5a2 2 0 0 1 2 2V8M20.5 16v2.5a2 2 0 0 1-2 2H16M8 20.5H5.5a2 2 0 0 1-2-2V16"/><path d="M3.5 12h17"/>',
        'qr'             => '<rect x="3.5" y="3.5" width="6.5" height="6.5" rx="1"/><rect x="14" y="3.5" width="6.5" height="6.5" rx="1"/><rect x="3.5" y="14" width="6.5" height="6.5" rx="1"/><path d="M14 14h3v3h-3zM20.5 14h-1M14 20.5h.01M17.5 20.5h3v-3"/>',
        'log-out'        => '<path d="M9.5 21H5.5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16.5 16.5 5-4.5-5-4.5M21.5 12H9.5"/>',
        'log-in'        => '<path d="M14.5 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m8 16.5-5-4.5 5-4.5M3 12h11.5"/>',

        // Status & feedback
        'alert-circle'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5M12 16.2h.01"/>',
        'alert-triangle' => '<path d="M10.3 3.9 2 18.2a2 2 0 0 0 1.7 3h16.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4.2M12 17h.01"/>',
        'info'           => '<circle cx="12" cy="12" r="9"/><path d="M12 16.5v-5M12 8h.01"/>',
        'help'           => '<circle cx="12" cy="12" r="9"/><path d="M9.6 9.5a2.5 2.5 0 1 1 3.7 2.2c-.8.5-1.3 1-1.3 1.8v.3M12 17.2h.01"/>',
        'ban'            => '<circle cx="12" cy="12" r="9"/><path d="m5.7 5.7 12.6 12.6"/>',
        'loader'         => '<path d="M12 3v3.5M12 17.5V21M4.9 4.9l2.5 2.5M16.6 16.6l2.5 2.5M3 12h3.5M17.5 12H21M4.9 19.1l2.5-2.5M16.6 7.4l2.5-2.5"/>',
        'star'           => '<path d="m12 3.5 2.7 5.5 6 .9-4.3 4.2 1 6-5.4-2.8-5.4 2.8 1-6L3.3 9.9l6-.9Z"/>',
        'flag'           => '<path d="M4.5 15s1-.9 3.8-.9 4.7 1.9 7.5 1.9 3.7-.9 3.7-.9V3.6s-.9.9-3.7.9-4.7-1.9-7.5-1.9-3.8.9-3.8.9Z"/><path d="M4.5 21.5V15"/>',
        'shield'         => '<path d="M12 21.5s7.5-3.8 7.5-9.5V5.2L12 2.5 4.5 5.2v6.8c0 5.7 7.5 9.5 7.5 9.5Z"/>',
        'shield-check'   => '<path d="M12 21.5s7.5-3.8 7.5-9.5V5.2L12 2.5 4.5 5.2v6.8c0 5.7 7.5 9.5 7.5 9.5Z"/><path d="m9 11.8 2.2 2.2 4-4"/>',
        'lock'           => '<rect x="4" y="10.5" width="16" height="11" rx="2"/><path d="M7.8 10.5V7a4.2 4.2 0 0 1 8.4 0v3.5"/>',
        'unlock'         => '<rect x="4" y="10.5" width="16" height="11" rx="2"/><path d="M7.8 10.5V7a4.2 4.2 0 0 1 8-1.7"/>',
        'key'            => '<circle cx="7.8" cy="15.6" r="4.3"/><path d="m10.9 12.5 8.3-8.3 2.3 2.3-2 2 2 2-2.9 2.9-2-2-2 2"/>',
        'eye'            => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'        => '<path d="M10.6 10.6a3 3 0 0 0 4.2 4.2"/><path d="M17.9 17.8A10.2 10.2 0 0 1 12 18.5C6 18.5 2.5 12 2.5 12a17 17 0 0 1 4-4.9"/><path d="M9.8 5.7A9.9 9.9 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-2.2 3.1"/><path d="m2.5 2.5 19 19"/>',
        'activity'       => '<path d="M3 12h4l2.5-7 4 14 2.5-7h5"/>',

        // Documents & data
        'file'           => '<path d="M14 2.5H7a2 2 0 0 0-2 2v15a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7.5Z"/><path d="M14 2.5v5h5"/>',
        'file-text'      => '<path d="M14 2.5H7a2 2 0 0 0-2 2v15a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7.5Z"/><path d="M14 2.5v5h5M8.5 13h7M8.5 17h4.5"/>',
        'image'          => '<rect x="3" y="3.5" width="18" height="17" rx="2"/><circle cx="8.6" cy="9.4" r="1.6"/><path d="m21 15.5-4.7-4.6L5 20.5"/>',
        'clipboard'      => '<rect x="8.5" y="2.5" width="7" height="3.6" rx="1.2"/><path d="M15.5 4.3H17a2 2 0 0 1 2 2V19.5a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.3a2 2 0 0 1 2-2h1.5"/><path d="M8.8 11h.01M8.8 15h.01M12 11h4M12 15h4"/>',
        'clipboard-check'=> '<rect x="8.5" y="2.5" width="7" height="3.6" rx="1.2"/><path d="M15.5 4.3H17a2 2 0 0 1 2 2V19.5a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.3a2 2 0 0 1 2-2h1.5"/><path d="m9 13.8 2.2 2.2 4-4"/>',
        'paperclip'      => '<path d="M21 11.2 12.1 20a5.3 5.3 0 0 1-7.5-7.5l8.2-8.2a3.5 3.5 0 1 1 5 5l-8.2 8.2a1.75 1.75 0 1 1-2.5-2.5l7.5-7.5"/>',
        'list'           => '<path d="M8.5 6.5h12M8.5 12h12M8.5 17.5h12M3.5 6.5h.01M3.5 12h.01M3.5 17.5h.01"/>',
        'inbox'          => '<path d="M21.5 12h-5.5l-2 3h-4l-2-3H2.5"/><path d="M6 4.5h12l3.5 7.5V19a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2v-7Z"/>',
        'database'       => '<ellipse cx="12" cy="5.5" rx="7.8" ry="3"/><path d="M4.2 5.5v6c0 1.7 3.5 3 7.8 3s7.8-1.3 7.8-3v-6"/><path d="M4.2 11.5v6c0 1.7 3.5 3 7.8 3s7.8-1.3 7.8-3v-6"/>',
        'bar-chart'      => '<path d="M3 21h18"/><rect x="5" y="11" width="3.6" height="7" rx="1"/><rect x="10.2" y="6" width="3.6" height="12" rx="1"/><rect x="15.4" y="14" width="3.6" height="4" rx="1"/>',
        'pie-chart'      => '<path d="M21.2 15.9A10 10 0 1 1 8.1 2.8"/><path d="M22 12A10 10 0 0 0 12 2v10Z"/>',
        'trending-up'    => '<path d="m3 17.5 6-6 4 4 8-8"/><path d="M15 7.5h6v6"/>',
        'table'          => '<rect x="3" y="4.5" width="18" height="15" rx="2"/><path d="M3 10h18M3 15h18M9 4.5v15"/>',
    ];

    /** Render an icon. Decorative by default; pass a $label for meaningful ones. */
    public static function render(string $name, string $classes = 'icon', ?string $label = null, float $stroke = 1.75): string
    {
        $body = self::ICONS[$name] ?? self::ICONS['circle'];

        $accessibility = $label === null
            ? 'aria-hidden="true" focusable="false"'
            : 'role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '"';

        return sprintf(
            '<svg class="%s" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="%s" '
            . 'stroke-linecap="round" stroke-linejoin="round" %s>%s</svg>',
            htmlspecialchars($classes, ENT_QUOTES),
            $stroke,
            $accessibility,
            $body
        );
    }

    public static function exists(string $name): bool
    {
        return isset(self::ICONS[$name]);
    }

    /** @return string[] */
    public static function names(): array
    {
        return array_keys(self::ICONS);
    }
}
