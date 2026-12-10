<?php

namespace App\Http\Controllers\Auth;

use App\Auth\MemberSession;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AccountChoiceController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $session = $request->session();

        // A guest has no accounts to choose from.
        if (! MemberSession::isMember($session) || MemberSession::isGuest($session)) {
            return redirect()->route('home');
        }

        // Too old to trust: log in again, which re-checks the functions.
        if (MemberSession::isStale($session)) {
            return redirect()->route('login.scouts');
        }

        return view('auth.account-kiezen', [
            'accounts' => User::whereIn('id', MemberSession::accountIds($session))->orderBy('name')->get(),
            'name' => MemberSession::name($session),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $session = $request->session();

        // A guest has no accounts to choose from.
        if (! MemberSession::isMember($session) || MemberSession::isGuest($session)) {
            return redirect()->route('home');
        }

        // Too old to trust: log in again, which re-checks the functions.
        if (MemberSession::isStale($session)) {
            return redirect()->route('login.scouts');
        }

        $id = (int) $request->input('account');
        abort_unless(in_array($id, MemberSession::accountIds($session), true), 403);

        Auth::login(User::findOrFail($id));
        $session->regenerate();

        return redirect()->route('home');
    }
}
