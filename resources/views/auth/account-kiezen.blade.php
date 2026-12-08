@extends('layouts.app')

@section('title', 'Account kiezen')

@section('content')
    <section class="container section">
        <div class="card form-card">
            <h1>Account kiezen</h1>
            <p>Hallo {{ $name }}, je hebt toegang tot meerdere accounts. Met welk account wil je verder?</p>

            <form method="POST" action="{{ route('account.switch') }}" class="form">
                @csrf

                @foreach ($accounts as $account)
                    <button type="submit" name="account" value="{{ $account->id }}" class="button button-block">{{ $account->name }}</button>
                @endforeach
            </form>
        </div>
    </section>
@endsection
