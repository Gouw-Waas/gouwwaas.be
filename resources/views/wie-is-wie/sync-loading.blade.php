@extends('layouts.app')

@section('title', 'Bijwerken vanuit Groepsadmin')

@section('content')
    <section class="page-header">
        <div class="container">
            <h1>Bijwerken vanuit Groepsadmin</h1>
        </div>
    </section>

    <section class="container section">
        {{-- Submitted at once by the script below; the answer is the proposal. While the
             request runs, this page with its spinner stays in view. --}}
        <form method="POST" action="{{ route('wie-is-wie.sync.fetch') }}" data-sync-fetch>
            @csrf
            <p class="sync-busy" role="status" data-sync-busy hidden>
                <span class="spinner" aria-hidden="true"></span>
                Bezig met ophalen uit de Groepsadmin. Dit kan tot een halve minuut duren.
            </p>
            <button type="submit" class="button" data-sync-fetch-button>Voorstel ophalen</button>
        </form>
    </section>

    <script nonce="{{ $cspNonce ?? '' }}">
        (() => {
            const form = document.querySelector('[data-sync-fetch]');
            form.querySelector('[data-sync-busy]').hidden = false;
            form.querySelector('[data-sync-fetch-button]').hidden = true;
            form.requestSubmit ? form.requestSubmit() : form.submit();

            // Back here from the proposal: the cached page would spin forever. A reload finds
            // the token used and goes back to wie-is-wie.
            addEventListener('pageshow', (event) => event.persisted && location.reload());
        })();
    </script>
@endsection
