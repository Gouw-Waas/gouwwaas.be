<?php

namespace App\Http\Controllers\Auth;

use App\Auth\MemberSession;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountChoiceController extends Controller
{
    /**
     * The chevron next to the profile button lists a member's other team accounts; picking
     * one lands here.
     */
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
