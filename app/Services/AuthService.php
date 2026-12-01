<?php

namespace App\Services;

use App\DTOs\LoginData;
use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\OutletInactiveException;
use App\Exceptions\UserInactiveException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    public function __construct(private readonly UserRepositoryInterface $users) {}

    /**
     * Cek kredensial lalu terbitkan token Sanctum.
     *
     * Status akun dan gerai baru dicek setelah password benar, supaya
     * status akun tidak bisa diintip tanpa tahu password-nya.
     *
     * @return array{token: string, user: User}
     */
    public function login(LoginData $data): array
    {
        $user = $this->users->findByUsername($data->username);

        if ($user === null || ! Hash::check($data->password, $user->password)) {
            throw new InvalidCredentialsException;
        }

        if (! $user->is_active) {
            throw new UserInactiveException;
        }

        if ($user->role->requiresOutlet() && ! $user->outlet?->is_active) {
            throw new OutletInactiveException;
        }

        return [
            'token' => $user->createToken($data->deviceName)->plainTextToken,
            'user' => $user,
        ];
    }

    /**
     * Hapus hanya token yang dipakai di request ini. Perangkat lain tetap login.
     */
    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
