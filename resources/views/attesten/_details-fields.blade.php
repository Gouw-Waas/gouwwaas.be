{{-- The training lead and (optional) responsible group printed on a certificate. $groups: ScoutGroup::byDistrict();
     $required: the training lead is required in the browser too; $withHours: only shown (and the lead
     only required) once training hours are filled in, by the activity form's script. --}}
<div class="field" @if ($withHours ?? false) data-training-detail @endif>
    <label for="training_lead">Vormingsverantwoordelijke</label>
    <select id="training_lead" name="training_lead" @if ($required ?? false) required @endif @error('training_lead') aria-invalid="true" aria-describedby="training_lead-error" @enderror>
        <option value="">Kies de gouw of een district</option>
        @foreach (\App\Models\Activity::trainingLeads() as $key => $label)
            <option value="{{ $key }}" @selected($selectedLead === $key)>{{ $label }}</option>
        @endforeach
    </select>
    @error('training_lead')
        <p class="error" id="training_lead-error">{{ $message }}</p>
    @enderror
</div>

<div class="field" @if ($withHours ?? false) data-training-detail @endif>
    <label for="organiser_group_id">Verantwoordelijke groep</label>
    <select id="organiser_group_id" name="organiser_group_id" aria-describedby="organiser_group_id-hint @error('organiser_group_id') organiser_group_id-error @enderror" @error('organiser_group_id') aria-invalid="true" @enderror>
        <option value="">Geen: de vormingsverantwoordelijke organiseert zelf</option>
        @foreach ($groups as $district => $districtGroups)
            <optgroup label="District {{ $district }}">
                @foreach ($districtGroups as $group)
                    <option value="{{ $group->id }}" @selected((string) $selectedGroup === (string) $group->id)>{{ $group->name }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <p class="hint" id="organiser_group_id-hint" data-info>Leeg = de vormingsverantwoordelijke staat ook als organisator op het attest.</p>
    @error('organiser_group_id')
        <p class="error" id="organiser_group_id-error">{{ $message }}</p>
    @enderror
</div>
