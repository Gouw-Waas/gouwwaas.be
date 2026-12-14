@extends('layouts.app')

@section('title', 'Inloggen')

@section('content')
    <section class="container section">
        <div class="card form-card">
            <h1>Inloggen</h1>

            @error('scouts')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror

            <form method="POST" action="{{ route('login') }}" class="form">
                @csrf

                <div class="field">
                    <label for="email">E-mailadres</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username webauthn" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')
                        <p class="error" id="email-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="field">
                    <label for="password">Wachtwoord</label>
                    <input id="password" type="password" name="password" required autocomplete="current-password" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                    @error('password')
                        <p class="error" id="password-error">{{ $message }}</p>
                    @enderror
                </div>

                <label class="checkbox">
                    <input type="checkbox" name="remember"> Ingelogd blijven
                </label>

                <button type="submit" class="button button-block">Inloggen</button>
            </form>

            <div data-passkeys>
                <p class="form-note">
                    <a href="{{ route('password.request') }}">Wachtwoord vergeten?</a>
                    ·
                    <button type="button" class="link-button link-button-plain" data-passkey-login
                            data-options-url="{{ route('login.passkey.options') }}"
                            data-url="{{ route('login.passkey') }}"
                            data-csrf="{{ csrf_token() }}">Gebruik passkey</button>
                </p>
                <p class="error" role="alert" data-passkey-error hidden></p>
            </div>

            <p class="divider"><span>of</span></p>

            <a href="{{ route('login.scouts') }}" class="button button-block"><img src="{{ asset('images/groepsadmin-logo.jpg') }}" alt="" width="24" height="24" class="button-logo">Inloggen via de Groepsadmin</a>
        </div>
    </section>

    <script src="{{ asset('js/passkeys.js') }}?v={{ filemtime(public_path('js/passkeys.js')) }}" defer></script>
@endsection
