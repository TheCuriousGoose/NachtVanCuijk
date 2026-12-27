<?php

namespace App\Http\Controllers\Panel\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\System\DeleteUserRequest;
use App\Http\Requests\Panel\System\UserPasswordRequest;
use App\Http\Requests\Panel\System\UserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function edit(User $user): View
    {
        return view('panel.system.settings.password', ['user' => $user]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = DB::transaction(function () use ($request): User {
            // Locking every user serialises adds and deletes, so the name is checked again.
            User::query()->lockForUpdate()->get(['id']);

            if (User::query()->where('username', $request->string('username')->toString())->exists()) {
                throw ValidationException::withMessages(['username' => 'Er bestaat al een gebruiker met deze gebruikersnaam.']);
            }

            return User::query()->create($request->only('name', 'username', 'password'));
        });

        return to_route('panel.settings.index')->with('success', "Gebruiker {$user->username} is toegevoegd.");
    }

    public function password(UserPasswordRequest $request, User $user): RedirectResponse
    {
        // AuthenticateSession keeps the hash of the logged in instance, so that one must change.
        $own = $user->is($request->user());
        ($own ? $request->user() : $user)->update(['password' => $request->string('password')->toString()]);

        if ($own) {
            $request->session()->regenerate();
        }

        return to_route('panel.settings.index')->with('success', $own
            ? 'Je wachtwoord is gewijzigd. Je blijft hier ingelogd; op andere apparaten ben je afgemeld.'
            : "Wachtwoord van {$user->username} is gewijzigd. Die gebruiker moet opnieuw inloggen.");
    }

    public function destroy(DeleteUserRequest $request, User $user): RedirectResponse
    {
        $result = DB::transaction(function () use ($request, $user): string {
            $users = User::query()->lockForUpdate()->orderBy('id')->get(['id']);

            if ($user->is($request->user())) {
                return 'self';
            }

            if ($users->count() <= 1) {
                return 'last';
            }

            $target = $users->firstWhere('id', $user->getKey());

            if ($target === null) {
                return 'gone';
            }

            $target->delete();

            return 'deleted';
        });

        return match ($result) {
            'self' => to_route('panel.settings.index')->with('error', 'Je kunt je eigen account niet verwijderen.'),
            'last' => to_route('panel.settings.index')->with('error', 'De laatste gebruiker kan niet worden verwijderd.'),
            'gone' => to_route('panel.settings.index')->with('error', 'Deze gebruiker bestaat niet meer.'),
            default => to_route('panel.settings.index')->with('success', "Gebruiker {$user->username} is verwijderd."),
        };
    }
}
