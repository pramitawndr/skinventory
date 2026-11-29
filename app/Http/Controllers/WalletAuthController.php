<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Chain\ChainClient;
use App\Services\Chain\ChainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Login dengan MetaMask: pesan bergaya EIP-4361 (Sign-In with Ethereum) ditandatangani,
 * lalu server memulihkan alamat penanda tangan dan mencocokkannya dengan akun terdaftar.
 */
class WalletAuthController extends Controller
{
    public function nonce(Request $request): JsonResponse
    {
        if (! ChainClient::isLive()) {
            return response()->json(['message' => 'Login wallet hanya aktif pada mode "live".'], 422);
        }

        $data = $request->validate(['address' => ['required', 'regex:/^0x[0-9a-fA-F]{40}$/']]);
        $address = strtolower($data['address']);

        $user = User::where('wallet_address', $address)->where('is_active', true)->first();
        if (! $user) {
            return response()->json(['message' => 'Wallet ini belum terdaftar. Minta Admin mendaftarkannya di Manajemen Pengguna.'], 404);
        }

        $message = implode("\n", [
            $request->getHost().' wants you to sign in with your Ethereum account:',
            $address,
            '',
            'Masuk ke SKINVENTORY. Tanda tangan ini tidak mengirim transaksi dan tidak memakai gas.',
            '',
            'URI: '.$request->getSchemeAndHttpHost(),
            'Version: 1',
            'Chain ID: '.config('skinventory.network.chain_id'),
            'Nonce: '.Str::random(16),
            'Issued At: '.now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);

        $request->session()->put('wallet_login', ['address' => $address, 'message' => $message, 'expires' => now()->addMinutes(5)->timestamp]);

        return response()->json(['message' => $message]);
    }

    public function verify(Request $request, ChainClient $chain): JsonResponse
    {
        $data = $request->validate([
            'address' => ['required', 'regex:/^0x[0-9a-fA-F]{40}$/'],
            'signature' => ['required', 'string', 'max:200'],
        ]);

        // Nonce sekali pakai: langsung dibuang agar tidak bisa diputar ulang.
        $pending = $request->session()->pull('wallet_login');
        $address = strtolower($data['address']);

        if (! $pending || $pending['address'] !== $address || $pending['expires'] < now()->timestamp) {
            return response()->json(['message' => 'Sesi tanda tangan kedaluwarsa. Coba hubungkan lagi.'], 422);
        }

        try {
            $signer = $chain->recoverSigner($pending['message'], $data['signature']);
        } catch (ChainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if ($signer !== $address) {
            return response()->json(['message' => 'Tanda tangan tidak cocok dengan wallet.'], 422);
        }

        $user = User::where('wallet_address', $address)->where('is_active', true)->first();
        if (! $user) {
            return response()->json(['message' => 'Wallet belum terdaftar.'], 404);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['redirect' => route('dashboard')]);
    }
}
