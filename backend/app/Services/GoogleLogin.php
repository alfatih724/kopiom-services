<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Masuk dengan Google untuk akun yang sudah didaftarkan pemilik. Tidak pernah membuat akun baru.
 *
 * Login pertama dicocokkan lewat email, lalu akun dikunci ke ID Google (`sub`) orang itu. Jadi
 * email yang kelak berpindah tangan tidak ikut membawa akses admin.
 */
class GoogleLogin
{
    private const CERTS = 'https://www.googleapis.com/oauth2/v3/certs';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public function clientId(): ?string
    {
        return config('kopiom.google.client_id') ?: null;
    }

    /** Kata sandi otomatis dimatikan begitu login Google dipasang, kecuali diminta tetap menyala. */
    public function passwordAllowed(): bool
    {
        return $this->clientId() === null || config('kopiom.google.keep_password');
    }

    public function user(string $credential): User
    {
        $claims = $this->verify($credential);
        $user = User::firstWhere('google_sub', $claims['sub'])
            ?? User::whereNull('google_sub')->whereRaw('lower(email) = ?', [mb_strtolower($claims['email'])])->first();

        if (! $user?->is_active) {
            Log::notice('Login Google ditolak: akun tidak terdaftar atau nonaktif');
            $this->fail('Akun Google ini belum punya akses. Minta pemilik mendaftarkan emailnya di halaman Akun.');
        }
        if ($user->google_sub === null) {
            $user->update(['google_sub' => $claims['sub']]);
        }

        return $user;
    }

    /** @return array{sub: string, email: string} */
    private function verify(string $credential): array
    {
        abort_if($this->clientId() === null, 404);
        try {
            $claims = (array) JWT::decode($credential, JWK::parseKeySet($this->keys($credential), 'RS256'));
        } catch (Throwable $e) {
            Log::notice('Token Google tidak sah', ['error' => $e->getMessage()]);
            $this->fail('Login Google tidak berhasil. Coba lagi.');
        }

        if (($claims['aud'] ?? null) !== $this->clientId() || ! in_array($claims['iss'] ?? null, self::ISSUERS, true) || empty($claims['sub'])) {
            $this->fail('Login Google tidak berhasil. Coba lagi.');
        }
        // Google hanya menjamin kepemilikan email untuk Gmail dan akun Google Workspace.
        $email = (string) ($claims['email'] ?? '');
        $owned = str_ends_with(mb_strtolower($email), '@gmail.com') || ! empty($claims['hd']);
        if (($claims['email_verified'] ?? false) !== true || ! $owned) {
            $this->fail('Pakai akun Gmail atau Google Workspace.');
        }

        return ['sub' => (string) $claims['sub'], 'email' => $email];
    }

    /** Kunci publik Google disimpan; diambil ulang kalau tokennya memakai kunci yang belum dikenal. */
    private function keys(string $credential): array
    {
        $header = json_decode((string) base64_decode(strtr(explode('.', $credential)[0], '-_', '+/')), true);
        $keys = Cache::get('google-certs');
        if (! in_array($header['kid'] ?? null, array_column($keys['keys'] ?? [], 'kid'), true)) {
            $keys = Http::connectTimeout(5)->timeout(8)->retry(2, 300)->get(self::CERTS)->throw()->json();
            Cache::put('google-certs', $keys, now()->addHours(6));
        }

        return $keys;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['credential' => $message]);
    }
}
