@extends('layouts.app')

@section('title', 'Inloggen')

@section('content')
    <section class="container section">
        <div class="card form-card">
            <h1>Inloggen</h1>

            @error('scouts')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror

            <a href="{{ route('login.scouts') }}" class="button button-block"><img src="{{ asset('images/groepsadmin-logo.jpg') }}" alt="" width="24" height="24" class="button-logo">Groepsadmin login</a>

            <h2 class="form-heading">Beheerder zonder scoutsaccount</h2>

            <form method="POST" action="{{ route('login') }}" class="form">
                @csrf

                <div class="field">
                    <label for="email">E-mailadres</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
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

            <p class="form-note"><a href="{{ route('password.request') }}">Wachtwoord vergeten?</a></p>
        </div>
    </section>
@endsection
