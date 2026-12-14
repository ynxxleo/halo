@php
    $quickLinks = [
        ['route' => 'home', 'label' => 'Home', 'icon' => 'M3 10.5 12 3l9 7.5M5 9.5V21h5v-7h4v7h5V9.5'],
        ['route' => 'product', 'label' => 'Product', 'icon' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z'],
        ['route' => 'templates', 'label' => 'Templates', 'icon' => 'M8 3h11a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM3 7v12a2 2 0 0 0 2 2h12M10 8h7M10 12h4'],
        ['route' => 'pricing', 'label' => 'Pricing', 'icon' => 'm20 13-7 7a2 2 0 0 1-2.8 0L3 12.8V4a1 1 0 0 1 1-1h8.8l7.2 7.2a2 2 0 0 1 0 2.8ZM7.5 7.5h.01'],
        ['route' => 'contactless', 'label' => 'Contactless card', 'icon' => 'M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM7 10h3M7 14h2M15 9a5 5 0 0 1 0 6M18 8a7 7 0 0 1 0 8'],
        ['route' => 'contact', 'label' => 'Contact us', 'icon' => 'M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l1.5-4A8.5 8.5 0 1 1 21 11.5ZM8 11h.01M12 11h.01M16 11h.01'],
        ['route' => auth()->check() ? 'dashboard' : 'login', 'label' => auth()->check() ? 'My dashboard' : 'Log in', 'icon' => 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21v-2a8 8 0 0 1 16 0v2'],
    ];
@endphp
<nav class="floating-icon-nav" aria-label="Quick navigation">
    <ul class="floating-icon-nav__list">
        @foreach($quickLinks as $quickLink)
            @php($currentQuickLink = request()->routeIs($quickLink['route']))
            <li>
                <a class="floating-icon-nav__link"
                   href="{{ $currentQuickLink && in_array($quickLink['route'], ['home', 'contactless'], true) ? '#page-top' : route($quickLink['route']) }}"
                   aria-label="{{ $quickLink['label'] }}"
                   @if($currentQuickLink) aria-current="page" @endif>
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                        <path d="{{ $quickLink['icon'] }}" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span class="floating-icon-nav__tooltip" aria-hidden="true">{{ $quickLink['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
