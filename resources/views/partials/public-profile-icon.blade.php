@php
    $profileGlyphs = [
        'person' => 'M20 21v-2a7 7 0 0 0-14 0v2M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z',
        'links' => 'm10 13 4-4M8 16l-1 1a4 4 0 0 1-6-6l4-4a4 4 0 0 1 6 0m2 1 1-1a4 4 0 0 1 6 6l-4 4a4 4 0 0 1-6 0',
        'shop' => 'M4 8h16l-1 13H5L4 8Zm4 0V6a4 4 0 0 1 8 0v2',
        'connect' => 'M21 11a9 9 0 0 1-9 9H4l-3 2 2-7a9 9 0 1 1 18-4ZM8 11h.01M12 11h.01M16 11h.01',
        'share' => 'M12 16V3m-4 4 4-4 4 4M5 12v8h14v-8',
        'search' => 'M21 21l-5-5M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z',
        'mail' => 'M3 5h18v14H3V5Zm0 1 9 7 9-7',
        'phone' => 'M21 16v3a2 2 0 0 1-2 2A18 18 0 0 1 3 5a2 2 0 0 1 2-2h3l2 5-3 2a14 14 0 0 0 7 7l2-3 5 2Z',
        'views' => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Zm13 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'spark' => 'm12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3Z',
        'instagram' => 'M7 3h10a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V7a4 4 0 0 1 4-4Zm9 9a4 4 0 1 1-8 0 4 4 0 0 1 8 0Zm1-5h.01',
        'x' => 'M4 3h4l12 18h-4L4 3Zm16 0L4 21',
        'tiktok' => 'M15 3v12a5 5 0 1 1-5-5v4a1 1 0 1 0 1 1V3h4Zm0 0c0 4 3 6 6 6V5c-2 0-3-1-3-2',
        'linkedin' => 'M4 9v12M4 4v.01M10 21V9h4v2c3-4 7-2 7 2v8M14 11v10',
        'youtube' => 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm6 3 6 4-6 4V8Z',
        'facebook' => 'M15 21V13h3l1-4h-4V7c0-2 1-3 4-3V1h-3c-4 0-6 2-6 6v2H7v4h3v8',
    ];
@endphp
<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="{{ $profileGlyphs[$icon] ?? $profileGlyphs['links'] }}" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
