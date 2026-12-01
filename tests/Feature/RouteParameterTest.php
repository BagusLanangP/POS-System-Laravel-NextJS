<?php

use App\Enums\Role;

it('returns not found instead of a server error for non-numeric ids', function (string $uri) {
    actingAsRole(Role::Admin);

    $this->getJson($uri)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');
})->with([
    '/api/v1/outlets/abc',
    '/api/v1/users/abc',
    '/api/v1/categories/abc',
    '/api/v1/products/abc',
    '/api/v1/outlets/abc/prices',
]);
