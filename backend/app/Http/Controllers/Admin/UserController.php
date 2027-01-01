<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\OrderException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GoogleLogin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const SHOWN = ['id', 'name', 'email', 'role', 'is_active'];

    public function index(): Collection
    {
        return User::orderBy('name')->get(self::SHOWN);
    }

    public function store(Request $request, GoogleLogin $google): JsonResponse
    {
        $user = User::create($request->validate([...$this->rules(), 'password' => [$google->passwordAllowed() ? 'required' : 'nullable', 'string', 'min:8', 'max:72']]));

        return response()->json($user->only(self::SHOWN), 201);
    }

    public function update(Request $request, User $user): array
    {
        $data = $request->validate([...$this->rules($user->id), 'password' => ['nullable', 'string', 'min:8', 'max:72']]);
        if ($user->is($request->user()) && ($data['role'] !== 'owner' || ! $data['is_active'])) {
            throw new OrderException('Kamu tidak bisa menurunkan peran atau menonaktifkan akunmu sendiri.');
        }
        $user->fill(array_filter($data, fn ($v) => $v !== null));
        if ($user->isDirty('email')) {
            $user->google_sub = null; // akun berpindah orang: cocokkan lagi lewat email baru
        }
        $user->save();
        if (! $user->is_active || isset($data['password'])) {
            $user->tokens()->when($user->is($request->user()), fn ($q) => $q->whereKeyNot($request->user()->currentAccessToken()->id))->delete();
        }

        return $user->only(self::SHOWN);
    }

    public function changeOwnPassword(Request $request): Response
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users')->ignore($id)],
            'role' => ['required', Rule::in(['owner', 'cashier'])],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
