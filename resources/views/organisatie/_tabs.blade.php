{{-- The tabs of Organisatie (admins): details (with logo and stamp) and users. --}}
<nav class="container subtabs" aria-label="Organisatie">
    @foreach ([
        ['Gegevens', route('organisatie.edit'), ['organisatie.*', 'attest.voorbeeld']],
        ['Gebruikers & teams', route('gebruikers.index'), ['gebruikers.*']],
    ] as [$label, $url, $patterns])
        @php($active = request()->routeIs(...$patterns))
        <a href="{{ $url }}" @class(['tab', 'active' => $active]) @if ($active) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
