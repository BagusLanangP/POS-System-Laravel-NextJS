<?php

namespace App\Providers;

use App\Repositories\Contracts\OutletRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\OutletRepository;
use App\Repositories\Eloquent\UserRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        OutletRepositoryInterface::class => OutletRepository::class,
        UserRepositoryInterface::class => UserRepository::class,
    ];
}
