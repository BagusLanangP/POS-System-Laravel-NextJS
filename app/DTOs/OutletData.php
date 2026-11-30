<?php

namespace App\DTOs;

final readonly class OutletData
{
    public function __construct(
        public string $code,
        public string $name,
        public string $timezone,
        public ?int $yearEstablished = null,
        public ?string $phone = null,
        public ?string $address = null,
        public ?string $description = null,
        public bool $isActive = true,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'timezone' => $this->timezone,
            'year_established' => $this->yearEstablished,
            'phone' => $this->phone,
            'address' => $this->address,
            'description' => $this->description,
            'is_active' => $this->isActive,
        ];
    }
}
