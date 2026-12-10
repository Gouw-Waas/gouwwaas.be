{{-- The tabs of Organisatie (admins): details (with logo and stamp), users and external certificates. --}}
<nav class="container subtabs" aria-label="Organisatie">
    @foreach ([
        ['Gegevens', route('organisatie.edit'), ['organisatie.*', 'attest.voorbeeld']],
        ['Gebruikers & teams', route('gebruikers.index'), ['gebruikers.*']],
        ['Extern attest', route('attest.extern'), ['attest.extern*']],
    ] as [$label, $url, $patterns])
        @php($active = request()->routeIs(...$patterns))
        <a href="{{ $url }}" @class(['tab', 'active' => $active]) @if ($active) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
