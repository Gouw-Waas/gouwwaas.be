@extends('layouts.app')

@section('title', $user->exists ? 'Gebruiker of team bewerken' : 'Gebruiker of team toevoegen')

@section('content')
    <section class="page-header">
        <div class="container">
            <p><a href="{{ route('gebruikers.index') }}" class="back-link">Alle gebruikers &amp; teams</a></p>
            <h1>{{ $user->exists ? 'Gebruiker of team bewerken' : 'Gebruiker of team toevoegen' }}</h1>
        </div>
    </section>

    <section class="container section">
        <div class="card form-wide">
            <form method="POST" action="{{ $user->exists ? route('gebruikers.update', $user) : route('gebruikers.store') }}" class="form">
                @csrf
                @if ($user->exists)
                    @method('PUT')
                @endif

                <div class="form-grid">
                    <div class="field">
                        <label for="name">Naam</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="255" autocomplete="off" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                        @error('name')
                            <p class="error" id="name-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="email">E-mailadres</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="255" autocomplete="off" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                        @error('email')
                            <p class="error" id="email-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                @php($login = old('login', $user->isTeam() ? 'groepsadmin' : 'password'))

                {{-- Either-or: a gebruiker logs in with a password (never admin), a team through the
                     Groepsadmin. public/js/account-form.js hides the team fields for "Wachtwoord". --}}
                <fieldset class="field refund-options" data-login-choice>
                    <legend>Inloggen met</legend>

                    <label class="refund-option">
                        <input type="radio" name="login" value="password" @checked($login === 'password')>
                        <span>
                            <strong>Wachtwoord</strong>
                            <span class="muted">
                                Een gebruiker die inlogt met e-mailadres en wachtwoord; nooit beheerder.
                                @if ($user->isTeam())
                                    Groep, functies en beheerdersrechten vallen weg, en er gaat een e-mail naar {{ $user->email }} om een wachtwoord te kiezen.
                                @elseif (! $user->exists)
                                    Er gaat een e-mail naar het adres hierboven om een wachtwoord te kiezen.
                                @endif
                            </span>
                        </span>
                    </label>

                    <label class="refund-option">
                        <input type="radio" name="login" value="groepsadmin" @checked($login === 'groepsadmin')>
                        <span>
                            <strong>Groepsadmin</strong>
                            <span class="muted">
                                Een team: wie in de groep hieronder een van de functies heeft, logt in via de Groepsadmin.
                                @if ($user->exists && ! $user->isTeam())
                                    Het huidige wachtwoord werkt dan niet meer.
                                @endif
                            </span>
                        </span>
                    </label>
                    @error('login')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div data-team-fields>
                    <div class="form-grid">
                        <div class="field">
                            <label for="group_number">Groepsnummer</label>
                            <input id="group_number" type="text" name="group_number" value="{{ old('group_number', $user->group_number) }}" maxlength="6" autocomplete="off" spellcheck="false" class="input-code" list="group-codes" data-group-code aria-describedby="group_number-hint group_number-warning @error('group_number') group_number-error @enderror" @error('group_number') aria-invalid="true" @enderror>
                            <datalist id="group-codes">
                                @foreach ($groupCodes as $code => $label)
                                    <option value="{{ $code }}">{{ $label }}</option>
                                @endforeach
                            </datalist>
                            <p class="muted small" id="group_number-hint" data-info>De groep of het district in de Groepsadmin waar dit team bij hoort, bv. O3000P voor de gouw. Kies uit de lijst of typ een groepsnummer.</p>
                            {{-- Shown by public/js/group-code-check.js; saving stays possible (groups outside the gouw). --}}
                            <p class="flash flash-warning small" id="group_number-warning" data-group-code-warning aria-live="polite" hidden>Dit groepsnummer hoort niet bij de gouw, een district of een groep op de website. Klopt het?</p>
                            @error('group_number')
                                <p class="error" id="group_number-error">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- A plain text field (names separated by commas); public/js/chip-input.js turns it into chips. --}}
                        <div class="field">
                            <label for="functions">Functies</label>
                            <input id="functions" type="text" name="functions" value="{{ old('functions', $user->functionLinks->pluck('function_name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->implode(', ')) }}" autocomplete="off" spellcheck="false" data-chip-input aria-describedby="functions-hint @error('functions') functions-error @enderror" @error('functions') aria-invalid="true" @enderror>
                            <p class="muted small" id="functions-hint" data-info>Wie in deze groep een van deze functies heeft, kan inloggen op dit team. Typ de naam van de functie zoals in de Groepsadmin, bv. Groepsleiding, en druk op Enter.</p>
                            @error('functions')
                                <p class="error" id="functions-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    @can('markAdmin', App\Models\User::class)
                        <div class="field">
                            <label>
                                <input type="checkbox" name="is_admin" value="1" @checked(old('is_admin', $user->is_admin))>
                                Beheerder
                            </label>
                        </div>
                    @endcan
                </div>

                <button type="submit" class="button">{{ $user->exists ? 'Opslaan' : 'Aanmaken' }}</button>
            </form>
        </div>
    </section>

    <script src="{{ asset('js/chip-input.js') }}?v={{ filemtime(public_path('js/chip-input.js')) }}"></script>
    <script src="{{ asset('js/account-form.js') }}?v={{ filemtime(public_path('js/account-form.js')) }}"></script>
    <script src="{{ asset('js/group-code-check.js') }}?v={{ filemtime(public_path('js/group-code-check.js')) }}"></script>
@endsection
