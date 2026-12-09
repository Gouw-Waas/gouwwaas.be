@extends('layouts.app')

@section('title', 'Gebruikers & teams')

{{-- Organisatie → Gebruikers & teams (admins). Fallback admins are managed on the server and not listed. --}}
@section('content')
    <section class="page-header">
        <div class="container page-header-row">
            <h1>Organisatie</h1>
            <a href="{{ route('gebruikers.create') }}" class="button add-in-header">Gebruiker of team toevoegen</a>
        </div>
        @include('organisatie._tabs')
    </section>

    <section class="container section">
        @error('user')
            <p class="flash flash-error" role="alert">{{ $message }}</p>
        @enderror

        <ul class="user-list">
            @foreach ($users as $user)
                <li class="card user-row">
                    <div class="user-info">
                        <p class="user-name">
                            {{ $user->name }}
                            @if ($user->is_admin)
                                <span class="badge">Beheerder</span>
                            @endif
                            @if ($user->isTeam())
                                {{-- One chip for the whole team: its group (by name when the website knows the code) and the function names within it. --}}
                                @php($groupLabel = $groupCodes[strtoupper((string) $user->group_number)] ?? null)
                                <span class="chip chip-static">Team voor {{ $groupLabel ? $groupLabel.' ('.$user->group_number.')' : ($user->group_number ?: '–') }}: {{ $user->functionLinks->pluck('function_name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->implode(', ') ?: '–' }}</span>
                                @unless ($groupLabel)
                                    <span class="code-warning" title="Onbekend groepsnummer" aria-label="Onbekend groepsnummer" role="img">!</span>
                                @endunless
                            @endif
                            @if ($user->is(auth()->user()))
                                <span class="badge badge-muted">Jij</span>
                            @endif
                        </p>
                        <p class="muted">{{ $user->email }}</p>
                    </div>

                    <div class="user-actions">
                        @can('update', $user)
                            <a href="{{ route('gebruikers.edit', $user) }}" class="button button-ghost button-small">Bewerken</a>
                        @endcan

                        @can('resetPassword', $user)
                            <form method="POST" action="{{ route('gebruikers.wachtwoord-reset', $user) }}"
                                  data-confirm="Wachtwoord van {{ $user->name }} resetten?" data-confirm-button="Wachtwoord resetten"
                                  data-confirm-text="Het huidige wachtwoord wordt meteen ongeldig en {{ $user->name }} wordt overal afgemeld. Er gaat een e-mail naar {{ $user->email }} om een nieuw wachtwoord te kiezen.">
                                @csrf
                                <button type="submit" class="button button-ghost button-small">Wachtwoord resetten</button>
                            </form>
                        @endcan

                        @can('delete', $user)
                            <form method="POST" action="{{ route('gebruikers.destroy', $user) }}"
                                  data-confirm="{{ $user->name }} verwijderen?" data-confirm-text="Niemand kan nog op {{ $user->name }} inloggen. Activiteiten van dit account blijven bestaan; beheerders kunnen ze nog beheren.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="button button-danger button-small">Verwijderen</button>
                            </form>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>

        {{-- On small screens the add button sits below the list instead of in the header. --}}
        <div class="section-actions add-below-list">
            <a href="{{ route('gebruikers.create') }}" class="button">Gebruiker of team toevoegen</a>
        </div>
    </section>
@endsection
