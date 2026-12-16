<?php

namespace App\Repositories\Contracts;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface extends RepositoryInterface
{
    public function findByUsername(string $username): ?User;

    public function findByLoginCode(string $loginCode): ?User;

    public function paginate(int $perPage, ?int $outletId = null): LengthAwarePaginator;

    public function revokeTokens(User $user): void;

    public function revokeTokensForOutlet(int $outletId): void;
}
