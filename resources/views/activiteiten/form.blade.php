@extends('layouts.app')

@section('title', $activity->exists ? 'Activiteit bewerken' : 'Nieuwe activiteit')

@php
    $inputDate = fn ($value) => $value ? $value->format('Y-m-d\TH:i') : '';

    // After a validation error, show what was submitted; otherwise the stored fields.
    $fields = old('fields', $activity->fields->map(fn ($field) => [
        'id' => $field->id,
        'label' => $field->label,
        'type' => $field->type,
        'required' => $field->required,
        'options' => implode("\n", $field->options ?? []),
    ])->all());
@endphp

@section('content')
    <section class="page-header">
        <div class="container">
            <p>
                <a href="{{ $activity->exists ? route('activiteiten.show', $activity) : route('activiteiten.index') }}" class="back-link">
                    {{ $activity->exists ? 'Terug naar de activiteit' : 'Alle activiteiten' }}
                </a>
            </p>
            <h1>{{ $activity->exists ? 'Activiteit bewerken' : 'Nieuwe activiteit' }}</h1>
        </div>
    </section>

    <section class="container section">
        <form method="POST" action="{{ $activity->exists ? route('activiteiten.update', $activity) : route('activiteiten.store') }}" class="form activity-form" enctype="multipart/form-data">
            @csrf
            @if ($activity->exists)
                @method('PUT')
            @endif

            @if ($errors->any())
                <p class="flash flash-error" role="alert">Niet alles is correct ingevuld. Bekijk de velden hieronder.</p>
            @endif

            <div class="card">
                <h2>Over de activiteit</h2>

                <div class="form-grid">
                    <div class="field">
                        <label for="title">Titel</label>
                        <input id="title" type="text" name="title" value="{{ old('title', $activity->title) }}" required maxlength="255" @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
                        @error('title')
                            <p class="error" id="title-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="location">Locatie</label>
                        <input id="location" type="text" name="location" value="{{ old('location', $activity->location) }}" required maxlength="255" placeholder="bv. {{ \App\Models\Organisation::current()->address() }}" @error('location') aria-invalid="true" aria-describedby="location-error" @enderror>
                        @error('location')
                            <p class="error" id="location-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="description">Beschrijving</label>
                        <textarea id="description" name="description" rows="8" required maxlength="10000" aria-describedby="description-hint @error('description') description-error @enderror" @error('description') aria-invalid="true" @enderror>{{ old('description', $activity->description) }}</textarea>
                        <p class="hint" id="description-hint">Laat een lege regel tussen alinea's.</p>
                        @error('description')
                            <p class="error" id="description-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="image">Achtergrondafbeelding</label>
                        @if ($activity->imageUrl())
                            <div class="image-current">
                                <img src="{{ $activity->imageUrl() }}" alt="Huidige achtergrondafbeelding" class="image-preview" data-image-preview>
                                <label class="checkbox">
                                    <input type="checkbox" name="remove_image" value="1" @checked(old('remove_image'))>
                                    <span>Afbeelding verwijderen</span>
                                </label>
                            </div>
                        @else
                            <img src="" alt="Gekozen achtergrondafbeelding" class="image-preview" data-image-preview hidden>
                        @endif
                        <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp" data-image-input aria-describedby="image-hint @error('image') image-error @enderror" @error('image') aria-invalid="true" @enderror>
                        <p class="hint" id="image-hint" data-info>
                            Komt achter de titel bovenaan de pagina en verschijnt als voorbeeld wanneer iemand de link deelt
                            (WhatsApp, Facebook…). Kies een liggende foto, liefst minstens 1200 pixels breed.
                        </p>
                        @error('image')
                            <p class="error" id="image-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="form-grid form-grid-3">
                    <div class="field">
                        <label for="starts_at">Begin</label>
                        <input id="starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at', $inputDate($activity->starts_at)) }}" required @error('starts_at') aria-invalid="true" aria-describedby="starts-at-error" @enderror>
                        @error('starts_at')
                            <p class="error" id="starts-at-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="ends_at">Einde</label>
                        <input id="ends_at" type="datetime-local" name="ends_at" value="{{ old('ends_at', $inputDate($activity->ends_at)) }}" @error('ends_at') aria-invalid="true" aria-describedby="ends-at-error" @enderror>
                        @error('ends_at')
                            <p class="error" id="ends-at-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="registration_deadline">Inschrijven kan tot</label>
                        <input id="registration_deadline" type="datetime-local" name="registration_deadline" value="{{ old('registration_deadline', $inputDate($activity->registration_deadline)) }}" required @error('registration_deadline') aria-invalid="true" aria-describedby="deadline-error" @enderror>
                        @error('registration_deadline')
                            <p class="error" id="deadline-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="price">Prijs</label>
                        <div class="input-prefix">
                            <span aria-hidden="true">€</span>
                            <input id="price" type="text" name="price" inputmode="decimal" value="{{ old('price', $activity->exists && ! $activity->isFree() ? number_format($activity->price_cents / 100, 2, ',', '') : '') }}" placeholder="0,00" aria-describedby="price-hint @error('price') price-error @enderror" @error('price') aria-invalid="true" @enderror>
                        </div>
                        <p class="hint" id="price-hint">Leeg laten of 0 = gratis.</p>
                        @error('price')
                            <p class="error" id="price-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="field">
                        <label for="capacity">Maximum aantal deelnemers</label>
                        <input id="capacity" type="number" name="capacity" min="1" max="10000" step="1" inputmode="numeric" value="{{ old('capacity', $activity->capacity) }}" aria-describedby="capacity-hint @error('capacity') capacity-error @enderror" @error('capacity') aria-invalid="true" @enderror>
                        <p class="hint" id="capacity-hint" data-info>Leeg laten = geen maximum. Is de activiteit volzet, dan kan niemand zich nog inschrijven.</p>
                        @error('capacity')
                            <p class="error" id="capacity-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="card">
                <h2>Vorming</h2>

                <div class="form-grid form-grid-3">
                    <div class="field">
                        <label for="training_hours">Vormingsuren</label>
                        <input id="training_hours" type="text" name="training_hours" inputmode="decimal" maxlength="4" placeholder="bv. 7,5" value="{{ old('training_hours', $activity->trainingHoursLabel()) }}" aria-describedby="training_hours-hint @error('training_hours') training_hours-error @enderror" @error('training_hours') aria-invalid="true" @enderror>
                        <p class="hint" id="training_hours-hint" data-info>Alleen nodig als deelnemers een deelnameattest krijgen. Leeg = geen attesten.</p>
                        @error('training_hours')
                            <p class="error" id="training_hours-error">{{ $message }}</p>
                        @enderror
                    </div>

                    @include('attesten._details-fields', ['withHours' => true, 'selectedGroup' => old('organiser_group_id', $activity->organiser_group_id), 'selectedLead' => old('training_lead', $activity->training_lead)])
                </div>
            </div>

            <div class="card">
                <h2>Inschrijvingsformulier</h2>
                <p class="muted">
                    Iedereen vult altijd zijn <strong>naam</strong> en <strong>e-mailadres</strong> in.
                    Voeg hier de extra vragen toe die deelnemers moeten beantwoorden.
                </p>

                @if (($activity->registrations_count ?? 0) > 0)
                    <p class="flash flash-warning">
                        Er zijn al {{ $activity->registrations_count }} inschrijvingen. Bestaande antwoorden blijven bewaard,
                        ook als je een vraag aanpast of verwijdert.
                    </p>
                @endif

                @error('fields')
                    <p class="error">{{ $message }}</p>
                @enderror

                <ol class="field-builder" data-field-list>
                    @foreach ($fields as $key => $field)
                        @include('activiteiten._field-row', ['key' => $key, 'field' => $field])
                    @endforeach
                </ol>

                <p class="muted small" data-field-empty @if (count($fields) > 0) hidden @endif>Nog geen extra vragen.</p>

                <button type="button" class="button button-ghost" data-add-field>+ Vraag toevoegen</button>

                <template data-field-template>
                    @include('activiteiten._field-row', ['key' => '__KEY__', 'field' => []])
                </template>
            </div>

            <div class="form-actions">
                <button type="submit" class="button">{{ $activity->exists ? 'Opslaan' : 'Activiteit aanmaken' }}</button>
                <a href="{{ $activity->exists ? route('activiteiten.show', $activity) : route('activiteiten.index') }}" class="button button-ghost">Annuleren</a>
            </div>
        </form>

        @if ($activity->exists)
            @php
                // Only Mollie payments are refunded automatically; manual ones are settled by hand.
                $paid = $activity->registrations()->where('payment_status', 'paid')->where('paid_manually', false)->whereNotNull('mollie_payment_id');
                $paidManually = $activity->registrations()->where('paid_manually', true)->count();
                $paidCount = $paid->count();
                $paidTotal = $paid->sum('amount_cents');
                $confirmedCount = $activity->registrations()->confirmed()->count();
            @endphp
            @error('cancel')
                <p class="flash flash-error" role="alert">{{ $message }}</p>
            @enderror
            <template id="verwijder-activiteit">
                @if ($paidManually)
                    <div class="confirm-warning">
                        <strong class="confirm-warning-title">{{ $paidManually }} {{ $paidManually === 1 ? 'deelnemer betaalde' : 'deelnemers betaalden' }} buiten de website om.</strong>
                        <p>Die betalingen liepen niet via Mollie: regel die terugbetalingen zelf.</p>
                    </div>
                @endif
                @if ($paidCount)
                    <div class="confirm-warning">
                        <strong class="confirm-warning-title">ALLE betaalde inschrijvingen worden volledig terugbetaald.</strong>
                        <p>{{ $paidCount }} {{ $paidCount === 1 ? 'deelnemer krijgt' : 'deelnemers krijgen' }} samen € {{ number_format($paidTotal / 100, 2, ',', '.') }} teruggestort via Mollie, zonder administratiekosten.</p>
                    </div>
                @endif
                @if ($confirmedCount)
                    <p>{{ $paidCount ? 'Alle' : 'Ben je zeker? Alle' }} {{ $confirmedCount }} {{ $confirmedCount === 1 ? 'deelnemer krijgt' : 'deelnemers krijgen' }} een e-mail dat de activiteit niet doorgaat{{ $paidCount ? ' en dat het geld binnen enkele werkdagen teruggestort wordt' : '' }}. Daarna verdwijnt de activiteit definitief.</p>
                @else
                    <p>Ben je zeker? Er zijn geen inschrijvingen, de activiteit verdwijnt definitief.</p>
                @endif
            </template>
            <form method="POST" action="{{ route('activiteiten.destroy', $activity) }}" class="danger-zone"
                  data-confirm="&quot;{{ $activity->title }}&quot; verwijderen?" data-confirm-details="verwijder-activiteit"
                  data-confirm-button="{{ $paidCount ? 'Verwijderen en terugbetalen' : 'Activiteit verwijderen' }}" data-confirm-cancel="Terug">
                @csrf
                @method('DELETE')
                <button type="submit" class="button button-danger">Activiteit verwijderen</button>
            </form>
        @endif
    </section>

    <script nonce="{{ $cspNonce ?? '' }}">
        // Lead and responsible group only matter for a certificate: show them once training hours
        // (more than 0) are filled in, and then the lead is required. Hidden fields are disabled,
        // so they are not sent. Without JavaScript both are always shown.
        (() => {
            const hours = document.getElementById('training_hours');
            const details = document.querySelectorAll('[data-training-detail]');
            const lead = document.getElementById('training_lead');
            if (! hours || ! details.length) return;

            const update = () => {
                const show = parseFloat(hours.value.replace(',', '.')) > 0;
                details.forEach((field) => {
                    field.hidden = ! show;
                    field.querySelectorAll('select').forEach((select) => { select.disabled = ! show; });
                });
                lead.required = show;
            };

            hours.addEventListener('input', update);
            update();
        })();

        // Background image: phone photos are large, so make them at most 1920 pixels wide (JPEG)
        // before uploading, and show a preview. Without JavaScript the original is uploaded.
        (() => {
            const input = document.querySelector('[data-image-input]');
            const preview = document.querySelector('[data-image-preview]');
            if (! input || ! window.DataTransfer) return;
            const MAX = 1920;

            input.addEventListener('change', async () => {
                const file = input.files[0];
                if (! file || ! file.type.startsWith('image/')) return;

                try {
                    const bitmap = await createImageBitmap(file);
                    const scale = Math.min(1, MAX / Math.max(bitmap.width, bitmap.height));

                    if (scale < 1 || file.size > 1500000) {
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.round(bitmap.width * scale);
                        canvas.height = Math.round(bitmap.height * scale);
                        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

                        if (blob) {
                            const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
                            const transfer = new DataTransfer();
                            transfer.items.add(new File([blob], name, { type: 'image/jpeg' }));
                            input.files = transfer.files;
                        }
                    }
                } catch (e) {
                    // The browser can't read it: upload the original, the server checks it.
                }

                if (preview) {
                    preview.src = URL.createObjectURL(input.files[0]);
                    preview.hidden = false;
                }
            });
        })();

        (() => {
            const list = document.querySelector('[data-field-list]');
            const template = document.querySelector('[data-field-template]');
            const empty = document.querySelector('[data-field-empty]');
            let counter = Date.now();

            const refresh = () => { empty.hidden = list.children.length > 0; };

            const toggleOptions = (row) => {
                const isSelect = row.querySelector('[data-field-type]').value === 'select';
                row.querySelector('[data-field-options]').hidden = ! isSelect;
            };

            document.querySelector('[data-add-field]').addEventListener('click', () => {
                const html = template.innerHTML.replaceAll('__KEY__', 'n' + (counter++));
                list.insertAdjacentHTML('beforeend', html);
                list.lastElementChild.querySelector('input[type=text]').focus();
                refresh();
            });

            list.addEventListener('change', (event) => {
                if (event.target.matches('[data-field-type]')) {
                    toggleOptions(event.target.closest('[data-field-row]'));
                }
            });

            list.addEventListener('click', (event) => {
                const row = event.target.closest('[data-field-row]');
                if (! row) return;

                if (event.target.matches('[data-remove]')) {
                    row.remove();
                    refresh();
                } else if (event.target.matches('[data-move="up"]') && row.previousElementSibling) {
                    row.previousElementSibling.before(row);
                    event.target.focus();
                } else if (event.target.matches('[data-move="down"]') && row.nextElementSibling) {
                    row.nextElementSibling.after(row);
                    event.target.focus();
                }
            });
        })();
    </script>
@endsection
