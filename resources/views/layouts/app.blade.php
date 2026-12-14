<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#23290a">
    <meta name="description" content="@yield('description', 'Gouw Waas verenigt de scoutsgroepen van de districten Klaas, Lelie, Durme en Land van Aymon in het Waasland.')">
    <title>@yield('title', 'Home') · {{ config('app.name') }}</title>
    {{-- Link previews (WhatsApp, Facebook, LinkedIn…). Pages can set og_image (an absolute URL). --}}
    @php($ogImage = trim($__env->yieldContent('og_image')))
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="nl_BE">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="@yield('title', 'Home') · {{ config('app.name') }}">
    <meta property="og:description" content="@yield('description', 'Gouw Waas verenigt de scoutsgroepen van de districten Klaas, Lelie, Durme en Land van Aymon in het Waasland.')">
    <meta property="og:image" content="{{ $ogImage !== '' ? $ogImage : asset('images/logo-600.png') }}">
    <meta name="twitter:card" content="{{ $ogImage !== '' ? 'summary_large_image' : 'summary' }}">
    <link rel="icon" href="{{ asset('images/icon-192.png') }}" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('images/icon-192.png') }}">
    <link rel="preload" href="{{ asset('fonts/nunito-sans-variable.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    @stack('head')
</head>
@php($minimal = $minimal ?? false)
<body @class(['is-minimal' => $minimal])>
    <a href="#content" class="skip-link">Naar de inhoud</a>

    @if ($minimal)
        {{-- An activity without the site around it (activiteiten.minimal): only who organises it. --}}
        @include('activiteiten._organiser-bar')
    @else
    <header class="site-header" data-site-header>
        <div class="container header-inner">
            <a href="{{ route('home') }}" class="brand">
                <img src="{{ asset('images/logo-200.webp') }}" alt="Gouw Waas – Scouts en Gidsen Vlaanderen" class="brand-logo" width="200" height="144">
            </a>

            @include('layouts._tabs')

            <div class="account">
                @if (auth()->check())
                    <div class="account-actions">
                        <div @class(['account-split', 'has-switch' => $otherAccounts->isNotEmpty()])>
                            <a href="{{ route('profiel') }}" @class(['button', 'button-ghost', 'button-small', 'account-profile', 'is-active' => request()->routeIs('profiel')]) title="Profiel">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg>
                                <span class="visually-hidden">Profiel van </span><span class="account-name">@include('layouts._account-label')</span>
                            </a>
                            @if ($otherAccounts->isNotEmpty())
                                <details class="account-switch" data-account-switch>
                                    <summary class="button button-ghost button-small account-switch-toggle" title="Ander account">
                                        <span class="visually-hidden">Ander account</span>
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                    </summary>
                                    <form method="POST" action="{{ route('account.switch') }}" class="account-switch-menu">
                                        @csrf
                                        <p class="account-switch-title">Wisselen naar</p>
                                        @foreach ($otherAccounts as $other)
                                            <button type="submit" name="account" value="{{ $other->id }}" class="account-switch-option">{{ $other->name }}</button>
                                        @endforeach
                                    </form>
                                </details>
                            @endif
                        </div>
                        @can('admin')
                            <a href="{{ route('organisatie.edit') }}" @class(['button', 'button-ghost', 'button-small', 'is-active' => request()->routeIs('organisatie.*', 'gebruikers.*', 'attest.voorbeeld')])>Organisatie</a>
                        @endcan
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="button button-ghost button-small">Uitloggen</button>
                        </form>
                    </div>
                @elseif (\App\Auth\MemberSession::isGuest(session()->driver()))
                    <div class="account-actions">
                        <span class="account-name account-guest">@include('layouts._guest-label')</span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="button button-ghost button-small">Uitloggen</button>
                        </form>
                    </div>
                @else
                    <div class="account-actions">
                        <div class="account-split has-switch">
                            <a href="{{ route('login.scouts') }}" class="button button-ghost button-small">Inloggen</a>
                            <details class="account-switch" data-account-switch>
                                <summary class="button button-ghost button-small account-switch-toggle" title="Andere manieren om in te loggen">
                                    <span class="visually-hidden">Andere manieren om in te loggen</span>
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                </summary>
                                <div class="account-switch-menu">
                                    <a href="{{ route('login') }}" class="account-switch-option">Naar inlogscherm</a>
                                </div>
                            </details>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </header>
    @include('layouts._sidenav', ['account' => true])
    {{-- Right after the header, so a phone never shows the tabs before the burger. --}}
    <script src="{{ asset('js/nav.js') }}?v={{ filemtime(public_path('js/nav.js')) }}"></script>
    @endif

    {{-- Floats above the page and fades out after 3 seconds (CSS only); hovering pauses it. --}}
    @if (session('status'))
        {{-- Long messages (e.g. about refunds) stay longer, so there's time to read them. --}}
        <div @class(['toast', 'toast-long' => mb_strlen(session('status')) > 90]) role="status">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
            <span>{{ session('status') }}</span>
            <button type="button" class="toast-close" aria-label="Melding sluiten" data-toast-close>×</button>
        </div>
    @endif

    <main id="content">
        @yield('content')
    </main>

    {{-- Confirmation dialog for forms with data-confirm (public/js/confirm.js). --}}
    <dialog class="confirm-dialog" data-confirm-dialog aria-labelledby="confirm-title">
        <form method="dialog">
            <h2 id="confirm-title" data-confirm-title></h2>
            <div class="confirm-body" data-confirm-body></div>
            <div class="confirm-actions">
                <button type="submit" value="cancel" class="button button-ghost" autofocus>Annuleren</button>
                <button type="submit" value="ok" class="button button-danger-solid" data-confirm-ok>Verwijderen</button>
            </div>
        </form>
    </dialog>
    <script src="{{ asset('js/confirm.js') }}?v={{ filemtime(public_path('js/confirm.js')) }}"></script>
    <script src="{{ asset('js/site.js') }}?v={{ filemtime(public_path('js/site.js')) }}"></script>

    @php($organisation = \App\Models\Organisation::current())
    @if ($minimal)
    <footer class="site-footer minimal-footer">
        <div class="container footer-bottom-inner">
            <span>Inschrijven via <a href="{{ route('home') }}" target="_blank" rel="noopener">{{ $organisation->name }}</a></span>
            <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacyverklaring</a>
        </div>
    </footer>
    @else
    <footer class="site-footer">
        <div class="container footer-inner">
            <div class="footer-about">
                <img src="{{ asset('images/logo-200.webp') }}" alt="Gouw Waas" class="footer-logo" width="200" height="144" loading="lazy">
                <div>
                    <address class="footer-address">
                        <strong>{{ $organisation->building ?: $organisation->name }}</strong><br>
                        {{ $organisation->street }}<br>
                        {{ $organisation->city }}
                    </address>
                    <ul class="footer-links">
                        <li>
                            <a href="mailto:{{ $organisation->email }}">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
                                {{ $organisation->email }}
                            </a>
                        </li>
                        <li>
                            <a href="https://www.instagram.com/gouw.waas/" rel="noopener">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".5" fill="currentColor"/></svg>
                                @gouw.waas
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="footer-federation">
                <a href="https://www.scoutsengidsenvlaanderen.be/" rel="noopener" class="federation-link">
                    <img src="{{ asset('images/scouts-en-gidsen-vlaanderen-wit.svg') }}" alt="Scouts en Gidsen Vlaanderen" width="92" height="140" loading="lazy">
                </a>
            </div>
        </div>
        <div class="footer-bottom">
            <div class="container footer-bottom-inner">
                <span>© {{ date('Y') }} {{ $organisation->name }}</span>
                <a href="{{ route('privacy') }}">Privacyverklaring</a>
            </div>
        </div>
    </footer>
    @endif
</body>
</html>
