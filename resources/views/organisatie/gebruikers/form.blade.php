@extends('layouts.app')

@section('title', $user->exists ? 'Gebruiker bewerken' : 'Gebruiker toevoegen')

@section('content')
    <section class="page-header">
        <div class="container">
            <p><a href="{{ route('gebruikers.index') }}" class="back-link">Alle gebruikers</a></p>
            <h1>{{ $user->exists ? 'Gebruiker bewerken' : 'Gebruiker toevoegen' }}</h1>
        </div>
    </section>

    <section class="container section">
        <div class="card form-card form-card-left">
            <form method="POST" action="{{ $user->exists ? route('gebruikers.update', $user) : route('gebruikers.store') }}" class="form">
                @csrf
                @if ($user->exists)
                    @method('PUT')
                @endif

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

                <div class="field">
                    <label for="group_number">Groepsnummer</label>
                    <input id="group_number" type="text" name="group_number" value="{{ old('group_number', $user->group_number) }}" required maxlength="6" autocomplete="off" spellcheck="false" class="input-code" aria-describedby="group_number-hint @error('group_number') group_number-error @enderror" @error('group_number') aria-invalid="true" @enderror>
                    <p class="muted small" id="group_number-hint">De groep of het district in de Groepsadmin waar dit team bij hoort, bv. O3000P voor de gouw.</p>
                    @error('group_number')
                        <p class="error" id="group_number-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- A plain text field (codes separated by spaces); public/js/chip-input.js turns it into chips. --}}
                <div class="field">
                    <label for="functions">Functies</label>
                    <input id="functions" type="text" name="functions" value="{{ old('functions', $user->functionLinks->pluck('function_code')->sort()->implode(' ')) }}" autocomplete="off" spellcheck="false" class="input-code" data-chip-input aria-describedby="functions-hint @error('functions') functions-error @enderror" @error('functions') aria-invalid="true" @enderror>
                    <p class="muted small" id="functions-hint">Wie in deze groep een van deze functies heeft, kan inloggen op dit team. Typ een functiecode, bv. GRL, en druk op Enter.</p>
                    @error('functions')
                        <p class="error" id="functions-error">{{ $message }}</p>
                    @enderror
                </div>

                @can('markAdmin', App\Models\User::class)
                    <div class="field">
                        <label>
                            <input type="checkbox" name="is_admin" value="1" @checked(old('is_admin', $user->is_admin))>
                            Beheerder
                        </label>
                    </div>
                @endcan

                <button type="submit" class="button">{{ $user->exists ? 'Opslaan' : 'Gebruiker aanmaken' }}</button>
            </form>
        </div>
    </section>

    <script src="{{ asset('js/chip-input.js') }}?v={{ filemtime(public_path('js/chip-input.js')) }}"></script>
@endsection
