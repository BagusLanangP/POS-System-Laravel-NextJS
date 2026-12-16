<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;

class UserRepository extends BaseRepository implements UserRepositoryInterface
{
    protected function model(): Model
    {
        return new User;
    }

    public function findByUsername(string $username): ?User
    {
        return User::query()->with('outlet')->where('username', $username)->first();
    }

    public function findByLoginCode(string $loginCode): ?User
    {
        return User::query()->with('outlet')->where('login_code', $loginCode)->first();
    }

    public function paginate(int $perPage, ?int $outletId = null): LengthAwarePaginator
    {
        return User::query()
            ->with('outlet')
            ->when($outletId !== null, fn ($query) => $query->where('outlet_id', $outletId))
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function revokeTokens(User $user): void
    {
        $user->tokens()->delete();
    }

    public function revokeTokensForOutlet(int $outletId): void
    {
        PersonalAccessToken::query()
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereIn('tokenable_id', User::query()->select('id')->where('outlet_id', $outletId))
            ->delete();
    }
}
