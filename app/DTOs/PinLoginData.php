<?php

namespace App\DTOs;

final readonly class PinLoginData
{
    public function __construct(
        public string $loginCode,
        public string $pin,
        public string $deviceName,
    ) {}
}
