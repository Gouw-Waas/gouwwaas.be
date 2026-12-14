@extends('layouts.app')

@section('title', 'Bijwerken vanuit Groepsadmin')

@section('content')
    @php($unchanged = collect($proposal['entries'])->filter(fn ($entry) => $entry['add'] === [] && $entry['remove'] === [])->pluck('title'))

    <section class="page-header">
        <div class="container">
            <h1>Bijwerken vanuit Groepsadmin</h1>
            <p class="lead">
                Dit stelt de Groepsadmin voor. Vink uit wat niet klopt; foto, totem en titel van wie blijft, worden bewaard.
            </p>
        </div>
    </section>

    <section class="container section sync-proposal">
        @if (! $changes)
            <p>Alles is al up-to-date.</p>
        @else
            <form method="POST" action="{{ route('wie-is-wie.sync.apply') }}" class="sync-form">
                @csrf
                <input type="hidden" name="proposal" value="{{ $sealed }}">

                @foreach ($proposal['entries'] as $entry)
                    @continue($entry['add'] === [] && $entry['remove'] === [])

                    <fieldset class="card sync-entry">
                        <legend class="sync-entry-title">{{ $entry['title'] }} <span class="sync-entry-team">team {{ $entry['team'] }}</span></legend>
                        @foreach ($entry['add'] as $index => $person)
                            <label class="checkbox sync-change sync-add">
                                <input type="checkbox" name="add[]" value="{{ $entry['role_id'] }}:{{ $index }}" checked>
                                <span><span class="sync-sign" aria-hidden="true">+</span> {{ $person['first_name'] }} {{ $person['last_name'] }} <span class="visually-hidden">toevoegen</span></span>
                            </label>
                        @endforeach
                        @foreach ($entry['remove'] as $person)
                            <label class="checkbox sync-change sync-remove">
                                <input type="checkbox" name="remove[]" value="{{ $person['id'] }}" checked>
                                <span><span class="sync-sign" aria-hidden="true">−</span> {{ $person['name'] }} <span class="visually-hidden">verwijderen</span></span>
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

        @if ($unchanged->isNotEmpty() && $changes)
            <p class="sync-note"><strong>Geen wijzigingen:</strong> {{ $unchanged->implode(', ') }}</p>
        @endif

        @if ($proposal['skipped'] !== [])
            <div class="sync-note">
                <h2>Overgeslagen</h2>
                <ul>
                    @foreach ($proposal['skipped'] as $skipped)
                        <li>{{ $skipped['title'] }} ({{ $skipped['reason'] }})</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (! $changes)
            <p><a href="{{ route('wie-is-wie') }}" class="button">Terug</a></p>
        @endif
    </section>

    <script nonce="{{ $cspNonce ?? '' }}">
        // This page answers the fetch (a POST). Give it the review route's address, so a reload
        // leads back to wie-is-wie instead of asking to send the form again.
        history.replaceState(null, '', @js(route('wie-is-wie.sync.review')));
    </script>
@endsection
