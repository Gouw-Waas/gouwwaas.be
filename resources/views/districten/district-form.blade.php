@extends('layouts.app')

@section('title', 'District '.$district->name().' bewerken')

@section('content')
    <section class="page-header">
        <div class="container">
            <p>
                <a href="{{ route('districten') }}#district-{{ $district->key }}" class="back-link">Terug naar de kaart</a>
            </p>
            <h1>District {{ $district->name() }} bewerken</h1>
        </div>
    </section>

    <section class="container section">
        <form method="POST" action="{{ route('districten.update', $district->key) }}" enctype="multipart/form-data" class="form activity-form">
            @csrf
            @method('PUT')

            @if ($errors->any())
                <p class="flash flash-error" role="alert">Niet alles is correct ingevuld. Bekijk de velden hieronder.</p>
            @endif

            <div class="card">
                <h2>Gegevens</h2>

                <div class="field">
                    <label for="name">Naam</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $district->name) }}" required maxlength="100" autocomplete="off" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')
                        <p class="error" id="name-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="field">
                    <label for="color">Kleur op de kaart</label>
                    <input id="color" type="color" name="color" value="{{ old('color', $district->color) }}" required @error('color') aria-invalid="true" aria-describedby="color-error" @enderror>
                    @error('color')
                        <p class="error" id="color-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="field">
                    <label for="code">Code in de Groepsadmin</label>
                    <input id="code" type="text" name="code" value="{{ old('code', $district->code) }}" required maxlength="6" autocomplete="off" spellcheck="false" class="input-code" aria-describedby="code-hint @error('code') code-error @enderror" @error('code') aria-invalid="true" @enderror>
                    <p class="muted small" id="code-hint">De code van het district in de Groepsadmin, bv. O3100D.</p>
                    @error('code')
                        <p class="error" id="code-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="card">
                <h2>Logo</h2>
                <p class="muted">
                    Verschijnt rechtsboven in de zijbalk van het district op de kaart.
                    De districtsploeg zelf pas je aan op <a href="{{ route('wie-is-wie') }}">wie is wie</a>.
                </p>

                @include('districten._logo-field', ['logoUrl' => $district->logoUrl()])
            </div>

            <div class="form-actions">
                <button type="submit" class="button">Opslaan</button>
                <a href="{{ route('districten') }}#district-{{ $district->key }}" class="button button-ghost">Annuleren</a>
            </div>
        </form>
    </section>
@endsection
