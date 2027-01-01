<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GoogleLogin;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private GoogleLogin $google) {}

    /** Cara masuk yang tersedia, dibaca halaman login. */
    public function options(): array
    {
        return ['google_client_id' => $this->google->clientId(), 'password' => $this->google->passwordAllowed()];
    }

    public function google(Request $request): array
    {
        $data = $request->validate(['credential' => ['required', 'string', 'max:4096']]);

        return $this->issue($this->google->user($data['credential']));
    }

    public function login(Request $request): array
    {
        abort_unless($this->google->passwordAllowed(), 403, 'Masuk dengan Google.');
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', $data['email'])->first();
        if (! $user?->is_active || ! Hash::check($data['password'], (string) $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        return $this->issue($user);
    }

    private function issue(User $user): array
    {
        return ['token' => $user->createToken('kasir', expiresAt: now()->addHours(16))->plainTextToken];
    }

    public function me(Request $request): array
    {
        return $request->user()->only(['id', 'name', 'email', 'role']);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
