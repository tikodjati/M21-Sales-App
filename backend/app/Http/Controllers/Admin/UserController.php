<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $role = (string) $request->query('role', 'all');

        $query = User::withCount(['stores', 'orders'])->orderBy('role')->orderBy('name');

        if (in_array($role, ['sales', 'admin'], true)) {
            $query->where('role', $role);
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(username) LIKE ?', [$pattern]);
            });
        }

        $users = $query->paginate(15)->withQueryString();

        return view('admin.users.index', compact('users', 'search', 'role'));
    }

    public function create()
    {
        return view('admin.users.form', [
            'account' => new User(['role' => 'sales', 'status' => 'active']),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['username' => trim((string) $request->input('username', ''))]);

        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'username' => [
                'required',
                'string',
                'alpha_dash',
                'max:60',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $exists = User::whereRaw('LOWER(username) = ?', [mb_strtolower((string) $value)])->exists();
                    if ($exists) {
                        $fail('Username sudah terdaftar (tidak membedakan huruf besar/kecil).');
                    }
                },
            ],
            'role' => 'required|in:sales,admin',
            'status' => 'required|in:active,inactive',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'username.alpha_dash' => 'Username hanya boleh huruf, angka, tanda hubung, atau garis bawah.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        User::create($validated);

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Akun "' . $validated['name'] . '" (@' . $validated['username'] . ') berhasil dibuat.');
    }

    public function edit(User $user)
    {
        return view('admin.users.form', [
            'account' => $user,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $request->merge(['username' => trim((string) $request->input('username', ''))]);

        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'username' => [
                'required',
                'string',
                'alpha_dash',
                'max:60',
                function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                    $exists = User::whereRaw('LOWER(username) = ?', [mb_strtolower((string) $value)])
                        ->where('id', '!=', $user->id)
                        ->exists();
                    if ($exists) {
                        $fail('Username sudah terdaftar (tidak membedakan huruf besar/kecil).');
                    }
                },
            ],
            'role' => 'required|in:sales,admin',
            'status' => 'required|in:active,inactive',
            'password' => 'nullable|string|min:8|confirmed',
        ], [
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        if ((int) Auth::id() === (int) $user->id && ($validated['status'] !== 'active' || $validated['role'] !== 'admin')) {
            return back()->withInput()->with('error', 'Anda tidak dapat menonaktifkan atau mengubah peran akun Admin yang sedang digunakan.');
        }

        $oldStatus = $user->status;
        $oldRole = $user->role;

        $updateData = [
            'name' => $validated['name'],
            'username' => $validated['username'],
            'role' => $validated['role'],
            'status' => $validated['status'],
        ];

        $passwordChanged = !empty($validated['password']);
        if ($passwordChanged) {
            $updateData['password'] = $validated['password'];
        }

        $user->update($updateData);

        // Cabut seluruh token API aktif bila akun dinonaktifkan, peran berubah, atau password diganti
        $tokensRevoked = false;
        if ($validated['status'] !== 'active' || $passwordChanged || $validated['role'] !== $oldRole || ($oldStatus !== 'active' && $validated['status'] !== 'active')) {
            $user->tokens()->delete();
            $tokensRevoked = true;
        }

        $message = 'Data akun "' . $user->name . '" berhasil diperbarui.';
        if ($tokensRevoked) {
            $message .= ' Sesi login aplikasi sales sebelumnya telah dicabut.';
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', $message);
    }
}
