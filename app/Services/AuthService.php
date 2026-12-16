<?php

namespace App\Services;

use App\DTOs\LoginData;
use App\DTOs\PinLoginData;
use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\LoginPinLockedException;
use App\Exceptions\OutletInactiveException;
use App\Exceptions\UserInactiveException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthService
{
    public const MAX_PIN_ATTEMPTS = 5;

    public const PIN_LOCK_SECONDS = 900;

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly AuditService $audit,
    ) {}

    /**
     * Cek kredensial lalu terbitkan token Sanctum.
     *
     * @return array{token: string, user: User}
     */
    public function login(LoginData $data): array
    {
        $identity = ['username' => $data->username];
        $user = $this->users->findByUsername($data->username);

        if ($user === null || ! Hash::check($data->password, $user->password)) {
            $this->recordFailure($identity, 'wrong_credentials');

            throw new InvalidCredentialsException;
        }

        return $this->issueToken($user, $data->deviceName, $identity);
    }

    /**
     * Login cepat kasir dengan kode kasir + PIN 6 angka.
     *
     * PIN jauh lebih mudah ditebak daripada password, jadi percobaan gagal
     * dihitung per kode (bukan per IP) dan akun terkunci setelah
     * MAX_PIN_ATTEMPTS kali. Kode yang tidak ada dihitung sama, supaya kode
     * yang valid tidak bisa dibedakan dari yang fiktif.
     *
     * @return array{token: string, user: User}
     */
    public function loginWithPin(PinLoginData $data): array
    {
        $identity = ['login_code' => $data->loginCode];
        $key = 'login-pin:'.$data->loginCode;

        if (RateLimiter::tooManyAttempts($key, self::MAX_PIN_ATTEMPTS)) {
            $this->recordFailure($identity, 'locked');
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw new LoginPinLockedException("Login PIN terkunci. Coba lagi dalam {$minutes} menit.");
        }

        $user = $this->users->findByLoginCode($data->loginCode);

        // Hash::check selalu dijalankan supaya waktu respons tidak membedakan kode.
        $pinMatches = Hash::check($data->pin, $user?->login_pin_hash ?? self::dummyHash());

        if ($user === null || $user->login_pin_hash === null || ! $pinMatches) {
            RateLimiter::hit($key, self::PIN_LOCK_SECONDS);
            $this->recordFailure($identity, 'wrong_credentials');

            throw new InvalidCredentialsException('ID kasir atau PIN salah.');
        }

        RateLimiter::clear($key);

        return $this->issueToken($user, $data->deviceName, $identity);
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
     * Kredensial sudah terbukti benar. Baru sekarang status akun dan gerai
     * dicek, supaya statusnya tidak bisa diintip tanpa kredensial.
     *
     * @param  array<string, string>  $identity  Yang dicatat kalau gagal: username atau login_code.
     * @return array{token: string, user: User}
     */
    private function issueToken(User $user, string $deviceName, array $identity): array
    {
        if (! $user->is_active) {
            $this->recordFailure($identity, 'inactive');

            throw new UserInactiveException;
        }

        if ($user->role->requiresOutlet() && ! $user->outlet?->is_active) {
            $this->recordFailure($identity, 'outlet_inactive');

            throw new OutletInactiveException;
        }

        $result = [
            'token' => $user->createToken($deviceName)->plainTextToken,
            'user' => $user,
        ];

        $this->audit->record('auth.login', $user, ['device_name' => $deviceName], $user);

        return $result;
    }

    /**
     * Percobaan gagal dicatat tanpa pelaku. Identitas dipotong 50 karakter;
     * password dan PIN tidak pernah dicatat.
     *
     * @param  array<string, string>  $identity
     */
    private function recordFailure(array $identity, string $reason): void
    {
        $this->audit->record('auth.login_failed', null, [
            ...array_map(fn (string $value): string => mb_substr($value, 0, 50), $identity),
            'reason' => $reason,
        ]);
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('login-pin-dummy');
    }
}
