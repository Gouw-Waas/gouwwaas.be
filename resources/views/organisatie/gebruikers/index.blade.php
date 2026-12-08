@extends('layouts.app')

@section('title', 'Gebruikers & teams')

{{-- Organisatie → Gebruikers & teams (admins). Fallback admins are managed on the server and not listed. --}}
@section('content')
    <section class="page-header">
        <div class="container">
            <h1>Organisatie</h1>
        </div>
        @include('organisatie._tabs')
    </section>

    <section class="container section">
        <div class="section-actions">
            <a href="{{ route('gebruikers.create') }}" class="button">Gebruiker toevoegen</a>
        </div>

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
                            @if ($user->is(auth()->user()))
                                <span class="badge badge-muted">Jij</span>
                            @endif
                        </p>
                        <p class="muted">{{ $user->email }}</p>
                        <p class="muted small">
                            @if ($user->group_number)
                                {{ $user->group_number }}:
                                @forelse ($user->functionLinks->sortBy('function_code') as $link)
                                    <span class="chip chip-static">{{ $link->function_code }}</span>
                                @empty
                                    geen functies gekoppeld.
                                @endforelse
                            @else
                                Nog geen groep gekoppeld: niemand kan op dit team inloggen.
                            @endif
                        </p>
                    </div>

                    <div class="user-actions">
                        @can('update', $user)
                            <a href="{{ route('gebruikers.edit', $user) }}" class="button button-ghost button-small">Bewerken</a>
                        @endcan

                        @can('delete', $user)
                            <form method="POST" action="{{ route('gebruikers.destroy', $user) }}"
                                  data-confirm="{{ $user->name }} verwijderen?" data-confirm-text="{{ $user->name }} kan niet meer inloggen. Activiteiten van deze gebruiker blijven bestaan; beheerders kunnen ze nog beheren.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="button button-danger button-small">Verwijderen</button>
                            </form>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endsection
