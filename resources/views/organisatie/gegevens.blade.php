@extends('layouts.app')

@section('title', 'Organisatie')

{{-- Organisatie → Gegevens: name, address and e-mail of the organisation (admins). --}}
@section('content')
    <section class="page-header">
        <div class="container">
            <h1>Organisatie</h1>
        </div>
        @include('organisatie._tabs')
    </section>

    <section class="container section">
        <form method="POST" action="{{ route('organisatie.update') }}" class="card form-card form-card-left form" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <p class="muted">
                Staat op de deelnameattesten, onderaan elke pagina en in de privacyverklaring.
                Antwoorden op een attest-e-mail gaan naar dit e-mailadres.
            </p>

            <div class="field">
                <span class="label">Groepsnummer</span>
                <p><span class="input-code">{{ $organisation->code }}</span></p>
                <p class="muted small">Het groepsnummer van de organisatie in de Groepsadmin. Het kan niet gewijzigd worden: teams van de gouw horen via dit nummer bij de organisatie.</p>
            </div>

            @foreach ([
                'name' => ['Naam', 'text', 100, 'organization', 'bv. Gouw Waas'],
                'building' => ['Gebouw (optioneel)', 'text', 255, 'off', 'bv. Gouwhuis Karree'],
                'street' => ['Straat en nummer', 'text', 255, 'street-address', null],
                'city' => ['Postcode en gemeente', 'text', 255, 'off', 'bv. 9100 Sint-Niklaas'],
                'email' => ['E-mailadres', 'email', 255, 'email', null],
            ] as $field => [$label, $type, $max, $autocomplete, $placeholder])
                <div class="field">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $organisation->{$field}) }}" @if ($field !== 'building') required @endif maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}" @if ($placeholder) placeholder="{{ $placeholder }}" @endif @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                    @error($field)
                        <p class="error" id="{{ $field }}-error">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach

            <div class="field">
                <label for="logo">Logo op de attesten</label>
                @if ($logo)
                    <div class="image-current">
                        <img src="{{ $logo }}" alt="Huidig logo" class="logo-preview">
                        @if ($logoUploaded)
                            <label class="checkbox">
                                <input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo'))>
                                Standaardlogo terugzetten
                            </label>
                        @endif
                    </div>
                @endif
                <input id="logo" type="file" name="logo" accept="image/png" aria-describedby="logo-hint @error('logo') logo-error @enderror" @error('logo') aria-invalid="true" @enderror>
                <p class="hint" id="logo-hint">PNG, maximaal 2 MB, liefst met een doorzichtige achtergrond. Laat leeg om het huidige logo te houden.</p>
                @error('logo')
                    <p class="error" id="logo-error">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="button">Opslaan</button>
        </form>
    </section>
@endsection
