@extends('layouts.app')

@section('title', 'Organisatie')

{{-- Organisatie → Gegevens: name, address, e-mail, and the logo and stamp on the participation certificates (admins). --}}
@section('content')
    <section class="page-header">
        <div class="container">
            <h1>Organisatie</h1>
        </div>
        @include('organisatie._tabs')
    </section>

    <section class="container section">
        @error('certificate')
            <p class="flash flash-error" role="alert">{{ $message }}</p>
        @enderror
        @foreach ($problems as $problem)
            <p class="flash flash-error" role="alert">{{ $problem }}</p>
        @endforeach

        <form method="POST" action="{{ route('organisatie.update') }}" class="form activity-form" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="card">
                <h2>Gegevens</h2>
                <p class="muted">
                    Staat op de deelnameattesten, onderaan elke pagina en in de privacyverklaring.
                    Antwoorden op een attest-e-mail gaan naar dit e-mailadres.
                </p>

                <div class="form-grid form-grid-3">
                    <div class="field">
                        <span class="label">Groepsnummer</span>
                        <p class="static-value"><span class="input-code">{{ $organisation->code }}</span></p>
                        <p class="muted small" data-info>Het groepsnummer van de organisatie in de Groepsadmin. Het kan niet gewijzigd worden: teams van de gouw horen via dit nummer bij de organisatie.</p>
                    </div>

                    @foreach ([
                        'name' => ['Naam', 'text', 100, 'organization', 'bv. Gouw Waas'],
                        'email' => ['E-mailadres', 'email', 255, 'email', null],
                        'building' => ['Gebouw (optioneel)', 'text', 255, 'off', 'bv. Gouwhuis Karree'],
                        'street' => ['Straat en nummer', 'text', 255, 'street-address', null],
                        'city' => ['Postcode en gemeente', 'text', 255, 'off', 'bv. 9100 Sint-Niklaas'],
                    ] as $field => [$label, $type, $max, $autocomplete, $placeholder])
                        <div class="field">
                            <label for="{{ $field }}">{{ $label }}</label>
                            <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $organisation->{$field}) }}" @if ($field !== 'building') required @endif maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}" @if ($placeholder) placeholder="{{ $placeholder }}" @endif @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                            @error($field)
                                <p class="error" id="{{ $field }}-error">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card">
                <div class="card-heading-row">
                    <h2>Deelnameattest</h2>
                    @unless ($problems)
                        <a href="{{ route('attest.voorbeeld') }}" class="button button-ghost button-small" target="_blank" rel="noopener">Voorbeeld bekijken</a>
                    @endunless
                </div>
                <p class="muted">
                    Activiteiten met vormingsuren geven aanwezige deelnemers een bewijs van deelname aan vorming in het jeugdwerk (PDF), met Scouts en Gidsen Vlaanderen als inrichtende organisatie.
                    De deelnemer ondertekent het attest zelf.
                </p>

                <div class="form-grid">
                    <div class="field">
                        <label for="logo">Logo</label>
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
                        <p class="hint" id="logo-hint" data-info>PNG, maximaal 2 MB, liefst met een doorzichtige achtergrond. Laat leeg om het huidige logo te houden.</p>
                        @error('logo')
                            <p class="error" id="logo-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="stamp">Stempel</label>
                        @if ($stamp)
                            <div class="image-current">
                                <img src="{{ $stamp }}" alt="Huidige stempel" class="stamp-preview">
                            </div>
                        @endif
                        <input id="stamp" type="file" name="stamp" accept="image/png" aria-describedby="stamp-hint @error('stamp') stamp-error @enderror" @error('stamp') aria-invalid="true" @enderror>
                        <p class="hint" id="stamp-hint" data-info>PNG, maximaal 2 MB, liefst met een doorzichtige achtergrond. Laat leeg om de huidige stempel te houden.</p>
                        @error('stamp')
                            <p class="error" id="stamp-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="button">Opslaan</button>
            </div>
        </form>
    </section>
@endsection
