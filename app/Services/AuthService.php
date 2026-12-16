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
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly AuditService $audit,
    ) {}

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
            $this->recordFailure($data->username, 'wrong_credentials');

            throw new InvalidCredentialsException;
        }

        if (! $user->is_active) {
            $this->recordFailure($data->username, 'inactive');

            throw new UserInactiveException;
        }

        if ($user->role->requiresOutlet() && ! $user->outlet?->is_active) {
            $this->recordFailure($data->username, 'outlet_inactive');

            throw new OutletInactiveException;
        }

        $result = [
            'token' => $user->createToken($data->deviceName)->plainTextToken,
            'user' => $user,
        ];

        $this->audit->record('auth.login', $user, ['device_name' => $data->deviceName], $user);

        return $result;
    }

    /**
     * Hapus hanya token yang dipakai di request ini. Perangkat lain tetap login.
     */
    public function logout(User $user): void
    {
        $this->audit->record('auth.logout', $user, null, $user);

        $user->currentAccessToken()?->delete();
    }

    /**
     * Percobaan gagal dicatat tanpa pelaku. Username dipotong 50 karakter;
     * password tidak pernah dicatat.
     */
    private function recordFailure(string $username, string $reason): void
    {
        $this->audit->record('auth.login_failed', null, [
            'username' => mb_substr($username, 0, 50),
            'reason' => $reason,
        ]);
    }
}
