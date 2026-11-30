<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Pelanggaran aturan bisnis. Setiap turunan membawa kode error domain
 * (misalnya SHIFT_NOT_OPEN) dan HTTP status-nya sendiri.
 *
 * Laravel memanggil render() sebelum render callback di bootstrap/app.php,
 * jadi format error domain ditentukan di sini.
 */
abstract class DomainException extends RuntimeException
{
    abstract public function errorCode(): string;

    abstract public function status(): int;

    public function render(): JsonResponse
    {
        return response()->json([
            'data' => null,
            'meta' => null,
            'message' => $this->getMessage(),
            'error' => [
                'code' => $this->errorCode(),
            ],
        ], $this->status());
    }
}
