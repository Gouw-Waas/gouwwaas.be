<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <title>Bewijs van deelname · {{ $registration->name }}</title>
    {{-- The "Bewijs van deelname aan vorming in het jeugdwerk" format. Rendered by dompdf: tables and simple CSS only, no flex or grid. --}}
    <style>
        @page { margin: 15mm 22mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; line-height: 1.25; color: #1d1d1b; }
        table { border-collapse: collapse; width: 100%; }
        .logo { text-align: right; margin-bottom: 6mm; }
        .logo img { width: 30mm; }
        .form td { border: 0.6pt solid #1d1d1b; padding: 1mm 2mm; vertical-align: top; }
        .form td.label { width: 35%; }
        .form tr.title td { background: #76923c; padding: 2mm; }
        .form tr.title .heading { font-size: 15pt; font-weight: bold; }
        .form tr.title .id { font-size: 11pt; font-weight: bold; }
        .form tr.title .id strong { font-size: 14pt; }
        .form tr.section td { background: #76923c; font-weight: bold; }
        .statement { margin: 8mm 0 10mm; }
        .signatures td { width: 50%; vertical-align: top; }
        .signatures img { width: 40mm; margin-top: 4mm; }
    </style>
</head>
<body>
    <div class="logo">
        @if ($logo)
            <img src="{{ $logo }}" alt="">
        @endif
    </div>

    <table class="form">
        <tr class="title">
            <td colspan="2">
                <div class="heading">Bewijs van deelname aan vorming in het jeugdwerk</div>
                <div class="id">Unieke ID: <strong>{{ $id }}</strong></div>
            </td>
        </tr>
        <tr class="section"><td colspan="2">Inrichtende organisatie</td></tr>
        <tr><td class="label">Organisatie</td><td>{{ $issuer['organisation'] }}</td></tr>
        <tr><td class="label">Adres</td><td>{{ $issuer['address'] }}</td></tr>
        <tr class="section"><td colspan="2">Gegevens vorming</td></tr>
        <tr><td class="label">Naam van vormingsevenement</td><td>{{ $activity->title }}</td></tr>
        <tr><td class="label">Verantwoordelijke organisator</td><td>{{ $activity->organiserGroup?->name }}</td></tr>
        <tr><td class="label">Aantal uren vorming</td><td>{{ $hours }}</td></tr>
        <tr><td class="label">Aantal overnachtingen</td><td>{{ $activity->nights() }}</td></tr>
        <tr><td class="label">Vormingsverantwoordelijke</td><td>{{ $activity->trainingLeadLabel() }}</td></tr>
        <tr><td class="label">Datum evenement</td><td>{{ $dates }}</td></tr>
        <tr class="section"><td colspan="2">Deelnemer</td></tr>
        <tr><td class="label">Naam deelnemer</td><td>{{ $registration->name }}</td></tr>
        <tr><td class="label">E-mailadres deelnemer</td><td>{{ $registration->email }}</td></tr>
        <tr><td class="label">Kostprijs betaald door deelnemer</td><td>{{ $registration->amountLabel() }}</td></tr>
    </table>

    <p class="statement">
        De organisatie en de deelnemer bevestigen dat de deelnemer aan bovenstaande vorming heeft deelgenomen en de deelnameprijs betaald heeft.
    </p>

    <table class="signatures">
        <tr>
            <td>
                Stempel organisatie<br>
                @if ($stamp)
                    <img src="{{ $stamp }}" alt="Stempel">
                @endif
            </td>
            <td>Handtekening deelnemer</td>
        </tr>
    </table>
</body>
</html>
