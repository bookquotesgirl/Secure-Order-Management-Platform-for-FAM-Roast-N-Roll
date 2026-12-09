<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RegisteredUserController extends Controller
{
    /**
     * Register a new customer account.
     */
    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => [
                'required',
                'confirmed',
                Password::min(12)
                    ->mixedCase()
                    ->numbers()
                    ->symbols()
                    // Have I Been Pwned check; skipped in tests because it calls the internet.
                    ->when(! app()->environment('testing'), fn (Password $rule) => $rule->uncompromised()),
            ],
        ]);

        // Never accept a role from the form: new accounts are always customers.
        $customerRole = Role::where('name', 'customer')->firstOrFail();

        $user = new User();
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->password = Hash::make($validated['password']);
        $user->role()->associate($customerRole);
        $user->branch_id = null;
        $user->is_active = true;
        $user->password_changed_at = now();
        $user->save();

        $audit->record('auth.register', 'success', $user->id, 'user', $user->id);

        return redirect('/')
            ->with('status', 'Registration successful. You can now sign in.');
    }
}
