@php
    $workspaceIconPaths = [
        'home' => 'M3 10.5 12 3l9 7.5M5 9.5V21h5v-7h4v7h5V9.5',
        'links' => 'm10 13 4-4M8 16l-1 1a4 4 0 0 1-6-6l4-4a4 4 0 0 1 6 0m2 1 1-1a4 4 0 0 1 6 6l-4 4a4 4 0 0 1-6 0',
        'analytics' => 'M4 20h17M7 16v-5m5 5V7m5 9V3',
        'appearance' => 'm12 3 8 8-9 9a5 5 0 0 1-7-7l8-10ZM7 8l9 9M19 17c0 2 2 3 2 5h-4c0-2 2-3 2-5Z',
        'audience' => 'M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM6 21v-3a6 6 0 0 1 12 0v3M18 4a3 3 0 0 1 0 6M3 21v-3a6 6 0 0 1 3-5m12 0a6 6 0 0 1 3 5v3',
        'commerce' => 'M3 8h18l-2-5H5L3 8Zm1 0v13h16V8M9 21v-7h6v7M3 8v2a3 3 0 0 0 6 0V8m0 0v2a3 3 0 0 0 6 0V8m0 0v2a3 3 0 0 0 6 0V8',
        'withdrawals' => 'M3 6h16v4M3 6V4h13M3 6v14h18V10H3m13 4h5m-5 3h.01',
        'calendar' => 'M7 3v4m10-4v4M3 10h18M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm3 9h2m4 0h2m-8 4h2',
        'card' => 'M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM7 10h3M7 14h2M15 9a5 5 0 0 1 0 6M18 8a7 7 0 0 1 0 8',
        'settings' => 'M9 3h6l1 3 3 1 2 5-2 5-3 1-1 3H9l-1-3-3-1-2-5 2-5 3-1 1-3Zm6 9a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'ai' => 'm12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3ZM20 2v4m-2-2h4',
        'arrow' => 'M5 12h14m-6-6 6 6-6 6',
        'external' => 'M7 17 19 5M7 5h12v12',
        'copy' => 'M9 8h11v13H9zM5 16H3V3h13v2',
        'help' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM9.5 9a2.5 2.5 0 1 1 4 2c-1 .7-1.5 1-1.5 3m0 3h.01',
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'close' => 'm6 6 12 12M6 18 18 6',
        'chevron' => 'm6 9 6 6 6-6',
        'logout' => 'M9 4H4v16h5m7-13 5 5-5 5M8 12h13',
        'views' => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Zm13 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'clicks' => 'm5 3 4 17 4-5 6-2L5 3Zm8 12 5 6',
    ];
@endphp
<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="{{ $workspaceIconPaths[$icon] }}" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
