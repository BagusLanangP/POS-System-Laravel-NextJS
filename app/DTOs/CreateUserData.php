<?php

namespace App\DTOs;

use App\Enums\Role;

final readonly class CreateUserData
{
    public function __construct(
        public string $name,
        public string $username,
        public string $password,
        public Role $role,
        public ?int $outletId = null,
        public ?string $pin = null,
        public ?string $loginCode = null,
        public ?string $loginPin = null,
        public bool $isActive = true,
    ) {}
}
