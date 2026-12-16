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

    public function __construct(private readonly UserRepositoryInterface $users) {}

    /**
     * Cek kredensial lalu terbitkan token Sanctum.
     *
     * @return array{token: string, user: User}
     */
    public function login(LoginData $data): array
    {
        $user = $this->users->findByUsername($data->username);

        if ($user === null || ! Hash::check($data->password, $user->password)) {
            throw new InvalidCredentialsException;
        }

        return $this->issueToken($user, $data->deviceName);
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
        $key = 'login-pin:'.$data->loginCode;

        if (RateLimiter::tooManyAttempts($key, self::MAX_PIN_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            throw new LoginPinLockedException("Login PIN terkunci. Coba lagi dalam {$minutes} menit.");
        }

        $user = $this->users->findByLoginCode($data->loginCode);

        // Hash::check selalu dijalankan supaya waktu respons tidak membedakan kode.
        $pinMatches = Hash::check($data->pin, $user?->login_pin_hash ?? self::dummyHash());

        if ($user === null || $user->login_pin_hash === null || ! $pinMatches) {
            RateLimiter::hit($key, self::PIN_LOCK_SECONDS);

            throw new InvalidCredentialsException('ID kasir atau PIN salah.');
        }

        RateLimiter::clear($key);

        return $this->issueToken($user, $data->deviceName);
    }

    /**
     * Hapus hanya token yang dipakai di request ini. Perangkat lain tetap login.
     */
    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    /**
     * Kredensial sudah terbukti benar. Baru sekarang status akun dan gerai
     * dicek, supaya statusnya tidak bisa diintip tanpa kredensial.
     *
     * @return array{token: string, user: User}
     */
    private function issueToken(User $user, string $deviceName): array
    {
        if (! $user->is_active) {
            throw new UserInactiveException;
        }

        if ($user->role->requiresOutlet() && ! $user->outlet?->is_active) {
            throw new OutletInactiveException;
        }

        return [
            'token' => $user->createToken($deviceName)->plainTextToken,
            'user' => $user,
        ];
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('login-pin-dummy');
    }
}
