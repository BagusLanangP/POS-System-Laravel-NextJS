<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Buat user dengan role tertentu lalu login sebagai user tersebut (Sanctum).
 * Role selain admin otomatis terikat ke $outlet (atau gerai baru).
 */
function actingAsRole(Role $role, ?Outlet $outlet = null): User
{
    $user = User::factory()
        ->role($role, $outlet)
        ->create();

    Sanctum::actingAs($user);

    return $user;
}
