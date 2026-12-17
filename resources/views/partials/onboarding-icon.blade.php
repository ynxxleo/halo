@php
    $setupIcons = [
        'arrow'=>'M5 12h14m-6-6 6 6-6 6', 'back'=>'M19 12H5m6-6-6 6 6 6',
        'check'=>'m5 12 4 4L19 6', 'plus'=>'M12 5v14M5 12h14',
        'link'=>'m10 13 4-4M8 16l-1 1a4 4 0 0 1-6-6l4-4a4 4 0 0 1 6 0m2 1 1-1a4 4 0 0 1 6 6l-4 4a4 4 0 0 1-6 0',
        'store'=>'M3 8h18l-2-5H5L3 8Zm1 0v13h16V8M9 21v-7h6v7M3 8v2a3 3 0 0 0 6 0V8m0 0v2a3 3 0 0 0 6 0V8m0 0v2a3 3 0 0 0 6 0V8',
        'calendar'=>'M4 5h16v16H4zM8 3v4m8-4v4M4 10h16m-12 4h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01',
        'spark'=>'m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3ZM20 2v4m-2-2h4',
        'shield'=>'m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6l8-3Zm-4 9 3 3 5-6',
        'help'=>'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM9.5 9a2.5 2.5 0 1 1 4 2c-1 .7-1.5 1-1.5 3m0 3h.01',
        'image'=>'M3 4h18v16H3zM3 16l6-6 6 6 3-3 3 3M16 8h.01',
        'clock'=>'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v5l3 2',
        'card'=>'M3 5h18v14H3zM3 10h18M7 15h3',
        'support'=>'M4 14v-3a8 8 0 0 1 16 0v3M4 12h3v7H4a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2Zm16 0h-3v7h3a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2ZM17 19v2h-5',
        'phone'=>'M6 3h12v18H6zM10 17h4', 'external'=>'M7 17 19 5M7 5h12v12',
    ];
@endphp
<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="{{ $setupIcons[$icon] ?? $setupIcons['spark'] }}" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
