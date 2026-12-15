@extends('layouts.app')

@section('title', 'Profiel')

@section('content')
    <section class="page-header">
        <div class="container">
            <h1>Profiel</h1>
        </div>
    </section>

    <section class="container section">
        <div class="stack">
            <div class="card">
                <h2>Je gegevens</h2>
                @php($member = \App\Auth\MemberSession::isMember(session()->driver()))
                <dl class="details">
                    <div>
                        <dt>Naam</dt>
                        <dd>{{ $member ? \App\Auth\MemberSession::name(session()->driver()) : $user->name }}</dd>
                    </div>
                    @if ($member)
                        <div>
                            <dt>Account</dt>
                            <dd>{{ $user->name }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt>E-mailadres</dt>
                        <dd>{{ $user->email }}</dd>
                    </div>
                </dl>
                {{-- Not for members (Groepsadmin) nor the root admin: there is no one above them to ask. --}}
                @unless ($member || $user->isLocal())
                    <p class="muted small">Klopt je naam of e-mailadres niet? Vraag een beheerder om het aan te passen.</p>
                @endunless
            </div>

            @if ($user->usesPassword())
            <div class="card">
                <h2>Wachtwoord wijzigen</h2>

                <form method="POST" action="{{ route('profiel.wachtwoord') }}" class="form">
                    @csrf
                    @method('PUT')

                    <div class="field">
                        <label for="current_password">Huidig wachtwoord</label>
                        <input id="current_password" type="password" name="current_password" required autocomplete="current-password" @error('current_password', 'password') aria-invalid="true" aria-describedby="current-password-error" @enderror>
                        @error('current_password', 'password')
                            <p class="error" id="current-password-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="password">Nieuw wachtwoord</label>
                        <input id="password" type="password" name="password" required autocomplete="new-password" minlength="8" aria-describedby="password-hint @error('password', 'password') password-error @enderror" @error('password', 'password') aria-invalid="true" @enderror>
                        <p class="hint" id="password-hint">Minstens 8 tekens.</p>
                        @error('password', 'password')
                            <p class="error" id="password-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="password_confirmation">Herhaal nieuw wachtwoord</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                    </div>

                    <button type="submit" class="button">Wachtwoord wijzigen</button>
                    <p class="muted small form-note">Je blijft hier ingelogd; op andere toestellen word je uitgelogd.</p>
                </form>
            </div>
            @endif

            @if ($user->canUsePasskeys())
            <div class="card" id="passkeys" data-passkeys>
                <h2>Passkeys</h2>
                <p class="muted small">Log in met je vingerafdruk, gezicht, pincode of beveiligingssleutel in plaats van een wachtwoord. Zodra je een passkey hebt, werkt je wachtwoord niet meer.</p>

                @error('passkeys')
                    <p class="error" role="alert">{{ $message }}</p>
                @enderror

                @if ($passkeys->isNotEmpty())
                    <ul class="passkey-list">
                        @foreach ($passkeys as $passkey)
                            <li>
                                <div>
                                    <strong>{{ $passkey->name }}</strong>
                                    <span class="muted small">
                                        Toegevoegd op {{ $passkey->created_at->translatedFormat('j F Y') }}{{ $passkey->authenticator ? ' · '.$passkey->authenticator : '' }}{{ $passkey->last_used_at ? ' · laatst gebruikt op '.$passkey->last_used_at->translatedFormat('j F Y') : '' }}
                                    </span>
                                </div>
                                @if ($confirmed && $passkeys->count() > 1)
                                    <form method="POST" action="{{ route('passkeys.destroy', $passkey) }}" data-confirm="Passkey &ldquo;{{ $passkey->name }}&rdquo; verwijderen?" data-confirm-text="Met deze passkey kan je daarna niet meer inloggen.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="button button-small button-danger">Verwijderen</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($passkeys->count() === 1)
                        <p class="muted small">Voeg een tweede passkey toe als reserve, bijvoorbeeld een beveiligingssleutel of je telefoon. Je laatste passkey kan je niet verwijderen.</p>
                    @endif
                @endif

                @if ($confirmed)
                    <form method="POST" action="{{ route('passkeys.store') }}" class="form" data-passkey-add data-options-url="{{ route('passkeys.options') }}">
                        @csrf
                        <div class="field">
                            <label for="passkey-name">Naam van de nieuwe passkey</label>
                            <input id="passkey-name" type="text" name="name" required maxlength="100" placeholder="bv. Google Password Manager" aria-describedby="passkey-name-hint">
                            <p class="hint" id="passkey-name-hint">Zodat je later weet welke passkey het is.</p>
                        </div>
                        <button type="submit" class="button">Passkey toevoegen</button>
                    </form>
                @elseif ($passkeys->isNotEmpty())
                    <p>Bevestig eerst dat jij het bent om passkeys toe te voegen of te verwijderen.</p>
                    <button type="button" class="button" data-passkey-confirm
                            data-options-url="{{ route('passkeys.confirm.options') }}"
                            data-url="{{ route('passkeys.confirm') }}"
                            data-csrf="{{ csrf_token() }}">Bevestigen met passkey</button>
                @else
                    <p>Log opnieuw in om een passkey toe te voegen: dat moet binnen een kwartier na het inloggen.</p>
                @endif

                <p class="error" role="alert" data-passkey-error hidden></p>
            </div>
            @endif
        </div>
    </section>

    @if ($user->canUsePasskeys())
        <script src="{{ asset('js/passkeys.js') }}?v={{ filemtime(public_path('js/passkeys.js')) }}" defer></script>
    @endif
@endsection
