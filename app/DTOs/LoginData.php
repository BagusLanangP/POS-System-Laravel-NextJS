<?php

namespace App\DTOs;

final readonly class LoginData
{
    public function __construct(
        public string $username,
        public string $password,
        public string $deviceName,
    ) {}
}
