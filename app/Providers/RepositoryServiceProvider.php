<?php

namespace App\Providers;

use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\CartRemovalRepositoryInterface;
use App\Repositories\Contracts\CashCategoryRepositoryInterface;
use App\Repositories\Contracts\CashMovementRepositoryInterface;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\OutletPriceRepositoryInterface;
use App\Repositories\Contracts\OutletRepositoryInterface;
use App\Repositories\Contracts\ProductRepositoryInterface;
use App\Repositories\Contracts\PromoRepositoryInterface;
use App\Repositories\Contracts\ReportRepositoryInterface;
use App\Repositories\Contracts\SaleRepositoryInterface;
use App\Repositories\Contracts\ShiftRepositoryInterface;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Repositories\Contracts\SupplierRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\AuditLogRepository;
use App\Repositories\Eloquent\CartRemovalRepository;
use App\Repositories\Eloquent\CashCategoryRepository;
use App\Repositories\Eloquent\CashMovementRepository;
use App\Repositories\Eloquent\CategoryRepository;
use App\Repositories\Eloquent\OutletPriceRepository;
use App\Repositories\Eloquent\OutletRepository;
use App\Repositories\Eloquent\ProductRepository;
use App\Repositories\Eloquent\PromoRepository;
use App\Repositories\Eloquent\ReportRepository;
use App\Repositories\Eloquent\SaleRepository;
use App\Repositories\Eloquent\ShiftRepository;
use App\Repositories\Eloquent\StockRepository;
use App\Repositories\Eloquent\SupplierRepository;
use App\Repositories\Eloquent\UserRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        AuditLogRepositoryInterface::class => AuditLogRepository::class,
        CartRemovalRepositoryInterface::class => CartRemovalRepository::class,
        CashCategoryRepositoryInterface::class => CashCategoryRepository::class,
        CashMovementRepositoryInterface::class => CashMovementRepository::class,
        CategoryRepositoryInterface::class => CategoryRepository::class,
        OutletPriceRepositoryInterface::class => OutletPriceRepository::class,
        OutletRepositoryInterface::class => OutletRepository::class,
        ProductRepositoryInterface::class => ProductRepository::class,
        PromoRepositoryInterface::class => PromoRepository::class,
        ReportRepositoryInterface::class => ReportRepository::class,
        SaleRepositoryInterface::class => SaleRepository::class,
        ShiftRepositoryInterface::class => ShiftRepository::class,
        StockRepositoryInterface::class => StockRepository::class,
        SupplierRepositoryInterface::class => SupplierRepository::class,
        UserRepositoryInterface::class => UserRepository::class,
    ];
}
