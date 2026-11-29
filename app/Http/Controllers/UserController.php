<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Chain\ChainClient;
use App\Services\Chain\ChainSteps;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Manajemen pengguna & hak akses (khusus Admin). Role disimpan di database; wallet setiap pengguna didaftarkan juga di kontrak. */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query()->orderByDesc('is_active')->orderBy('name');

        if ($request->filled('search')) {
            $s = $request->string('search');
            $query->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('wallet_address', 'like', "%{$s}%"));
        }
        if ($request->filled('role')) {
            $query->where('role', $request->string('role'));
        }
        if ($request->filled('status')) {
            $query->where('is_active', $request->string('status') === 'aktif');
        }

        $users = $query->paginate(10)->withQueryString();

        return view('users.index', [
            'users' => $users,
            'counts' => User::selectRaw('role, COUNT(*) as c')->groupBy('role')->pluck('c', 'role'),
            'total' => User::count(),
            'onchain' => $this->onchainSigners($users->getCollection()),
        ]);
    }

    /** @return array<string,bool|null> wallet => terdaftar sebagai penandatangan di kontrak (null = tidak diketahui). */
    private function onchainSigners($users): array
    {
        if (! ChainClient::isLive()) {
            return [];
        }

        $out = [];
        foreach ($users->filter->wallet_address as $u) {
            $out[$u->wallet_address] = Cache::remember('auditor.'.$u->wallet_address, 30, function () use ($u) {
                try {
                    return app(ChainClient::class)->isAuditor($u->wallet_address);
                } catch (Throwable) {
                    return null;
                }
            });
        }

        return $out;
    }

    private function rules(?User $user = null): array
    {
        // Pada mode live semua aktor login dan menandatangani transaksi dengan wallet.
        $walletRequired = ChainClient::isLive();

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:100'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'wallet_address' => [$walletRequired ? 'required' : 'nullable', 'regex:/^0x[0-9a-fA-F]{40}$/', Rule::unique('users', 'wallet_address')->ignore($user?->id)],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function create()
    {
        return view('users.form', ['user' => new User(['role' => User::ROLE_PETUGAS, 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $user = User::create($data);

        return $this->afterSave($user, 'Pengguna berhasil ditambahkan.');
    }

    public function edit(User $user)
    {
        return view('users.form', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate($this->rules($user));

        if ($user->is($request->user()) && ($data['role'] !== $user->role || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => 'Anda tidak dapat mengubah role atau menonaktifkan akun sendiri.']);
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return $this->afterSave($user, 'Data pengguna berhasil diperbarui.');
    }

    private function afterSave(User $user, string $message)
    {
        $redirect = redirect()->route('users.index')->with('success', $message);

        // Wallet baru perlu didaftarkan di kontrak (addAuditor) oleh wallet yang sudah terdaftar,
        // supaya dapat menandatangani transaksi sesuai perannya.
        if (ChainClient::isLive() && $user->wallet_address) {
            try {
                if (! app(ChainClient::class)->isAuditor($user->wallet_address)) {
                    $redirect->with('autochain', ChainSteps::forAuditor($user->wallet_address));
                }
            } catch (Throwable) {
            }
        }

        return $redirect;
    }
}
