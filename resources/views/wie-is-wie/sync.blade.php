@extends('layouts.app')

@section('title', 'Bijwerken vanuit Groepsadmin')

@section('content')
    <section class="page-header">
        <div class="container">
            <h1>Bijwerken vanuit Groepsadmin</h1>
            <p class="lead">
                Dit stelt de Groepsadmin voor. Vink uit wat niet klopt; foto, totem en titel van wie blijft, worden bewaard.
            </p>
        </div>
    </section>

    <section class="container section">
        @if (! $changes)
            <p>Alles is al up-to-date.</p>
        @else
            <form method="POST" action="{{ route('wie-is-wie.sync.apply') }}" class="sync-proposal">
                @csrf
                <input type="hidden" name="proposal" value="{{ $sealed }}">
                @foreach ($proposal['entries'] as $entry)
                    @if ($entry['add'] === [] && $entry['remove'] === [])
                        <p><strong>{{ $entry['title'] }}</strong>: geen wijzigingen</p>
                        @continue
                    @endif

                    <fieldset>
                        <legend><strong>{{ $entry['title'] }}</strong> (team: {{ $entry['team'] }})</legend>
                        @foreach ($entry['add'] as $index => $person)
                            <label class="checkbox">
                                <input type="checkbox" name="add[]" value="{{ $entry['role_id'] }}:{{ $index }}" checked>
                                + {{ $person['first_name'] }} {{ $person['last_name'] }}
                            </label>
                        @endforeach
                        @foreach ($entry['remove'] as $person)
                            <label class="checkbox">
                                <input type="checkbox" name="remove[]" value="{{ $person['id'] }}" checked>
                                − {{ $person['name'] }}
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach

                <div class="form-actions">
                    <button type="submit" class="button">Toepassen</button>
                    <a href="{{ route('wie-is-wie') }}" class="button button-ghost">Annuleren</a>
                </div>
            </form>
        @endif

        @if ($proposal['skipped'] !== [])
            <h2>Overgeslagen</h2>
            <ul>
                @foreach ($proposal['skipped'] as $skipped)
                    <li>{{ $skipped['title'] }} ({{ $skipped['reason'] }})</li>
                @endforeach
            </ul>
        @endif

        @if (! $changes)
            <p><a href="{{ route('wie-is-wie') }}" class="button">Terug</a></p>
        @endif
    </section>

    <script nonce="{{ $cspNonce ?? '' }}">
        // This page is the answer to the Groepsadmin login callback. Give it an address of its
        // own, so a reload leads back to wie-is-wie instead of reusing a spent login code.
        history.replaceState(null, '', @js(route('wie-is-wie.sync.review')));
    </script>
@endsection
