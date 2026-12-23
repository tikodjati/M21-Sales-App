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
        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'username' => 'required|string|alpha_dash|max:60|unique:users,username',
            'role' => 'required|in:sales,admin',
            'status' => 'required|in:active,inactive',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'username.unique' => 'Username sudah terdaftar.',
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
        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'username' => 'required|string|alpha_dash|max:60|unique:users,username,' . $user->id,
            'role' => 'required|in:sales,admin',
            'status' => 'required|in:active,inactive',
            'password' => 'nullable|string|min:8|confirmed',
        ], [
            'username.unique' => 'Username sudah terdaftar.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        if ((int) Auth::id() === (int) $user->id && ($validated['status'] !== 'active' || $validated['role'] !== 'admin')) {
            return back()->withInput()->with('error', 'Anda tidak dapat menonaktifkan atau mengubah peran akun Admin yang sedang digunakan.');
        }

        $updateData = [
            'name' => $validated['name'],
            'username' => $validated['username'],
            'role' => $validated['role'],
            'status' => $validated['status'],
        ];

        if (!empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
        }

        $user->update($updateData);

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Data akun "' . $user->name . '" berhasil diperbarui.');
    }
}
