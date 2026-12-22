<?php

namespace App\Http\Controllers;

use App\Models\LoginHistory;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The signed-in user's own details and password. */
class ProfileController extends Controller
{
    public function edit()
    {
        $user = Auth::user()->load('branch');

        return view('profile.edit', [
            'user' => $user,
            'logins' => LoginHistory::where('user_id', $user->id)->latest('logged_in_at')->take(5)->get(),
        ]);
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'nullable|string|max:30',
            'email_password' => 'nullable|string',
        ], [
            'email.unique' => 'Another user already signs in with this email.',
        ]);

        // The email is the sign-in name: changing it needs the password
        $emailChanged = $data['email'] !== Str::lower($user->email);
        if ($emailChanged && !Hash::check($data['email_password'] ?? '', $user->password)) {
            return back()->withInput($request->except('email_password'))
                ->withErrors(['email_password' => 'Enter your current password to change the sign-in email.']);
        }

        $user->update([
            'name' => trim($data['name']),
            'email' => $emailChanged ? $data['email'] : $user->email,
            'phone' => $data['phone'] ?? null,
        ]);
        AuditService::log('Profile', 'update', "{$user->name} updated their profile" . ($emailChanged ? ' and sign-in email' : ''), $user);

        return redirect()->route('profile.edit')->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request)
    {
        $user = Auth::user();
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|max:72|confirmed',
        ], [
            'password.min' => 'The new password must have at least 8 characters.',
            'password.confirmed' => 'The two new passwords do not match.',
        ]);

        if (!Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.']);
        }
        if ($data['password'] === $data['current_password']) {
            return back()->withErrors(['password' => 'Choose a password different from the current one.']);
        }

        // New remember token: "keep me signed in" on other devices stops working
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }
        $request->session()->regenerate();
        AuditService::log('Profile', 'password', "{$user->name} changed their password", $user);

        return redirect()->route('profile.edit')->with('success', 'Password changed. Other devices have been signed out.');
    }
}
