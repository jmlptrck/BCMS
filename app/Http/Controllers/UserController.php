<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index()
    {
        abort_unless(Auth::user()?->canAccess('manage_users'), 403);

        $users = User::query()
            ->whereIn('role', array_keys(config('barangay.roles', [])))
            ->orderBy('name')
            ->paginate(12);

        return view('users.index', compact('users'));
    }

    public function create(): View
    {
        abort_unless(Auth::user()?->canAccess('manage_users'), 403);

        return view('users.create', ['assignableRoles' => Auth::user()->assignableRoles()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()?->canAccess('manage_users'), 403);

        if ($request->exists('can_manage_certificates') && ! Auth::user()?->hasRole('Administrator')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role' => ['required', 'in:'.implode(',', array_keys(config('barangay.roles')))],
            'status' => ['nullable', 'in:Active,Inactive'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'can_manage_certificates' => ['sometimes', 'boolean'],
        ]);

        abort_unless(in_array($validated['role'], Auth::user()->assignableRoles(), true), 403);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'status' => $validated['status'] ?? 'Active',
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'can_manage_certificates' => Auth::user()?->hasRole('Administrator')
                && ($validated['can_manage_certificates'] ?? false),
        ]);

        return redirect()->route('users.index')->with('success', 'User account created successfully.');
    }

    public function toggleCertificateAuthorization(Request $request, User $user): RedirectResponse
    {
        abort_unless(Auth::user()?->hasRole('Administrator'), 403);

        $validated = $request->validate([
            'can_manage_certificates' => ['required', 'boolean'],
        ]);

        $user->update([
            'can_manage_certificates' => $validated['can_manage_certificates'],
        ]);

        return redirect()->route('users.index')->with('success', 'CFA authorization updated for '.$user->name.'.');
    }

    public function profile()
    {
        return view('profile.show', ['user' => Auth::user()]);
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user->update($validated);

        return redirect()->route('profile')->with('success', 'Profile updated successfully.');
    }

    public function changePasswordForm()
    {
        return view('profile.password');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);

        $user = Auth::user();
        $user->password = Hash::make($request->password);
        $user->save();

        return redirect()->route('profile')->with('success', 'Password changed successfully.');
    }
}
