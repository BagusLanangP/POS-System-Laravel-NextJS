<?php

namespace App\DTOs;

use App\Enums\Role;

/**
 * Update parsial: hanya field yang ada di $provided yang diubah.
 * Ini membedakan "tidak dikirim" dari "dikirim null" (misalnya outlet_id).
 */
final readonly class UpdateUserData
{
    /**
     * @param  list<string>  $provided  Nama field yang dikirim client.
     */
    public function __construct(
        public array $provided,
        public ?string $name = null,
        public ?string $username = null,
        public ?string $password = null,
        public ?Role $role = null,
        public ?int $outletId = null,
        public ?string $pin = null,
        public ?string $loginCode = null,
        public ?string $loginPin = null,
        public ?bool $isActive = null,
    ) {}

    public function has(string $field): bool
    {
        return in_array($field, $this->provided, true);
    }
}
