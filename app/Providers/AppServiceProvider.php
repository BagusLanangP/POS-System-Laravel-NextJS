<?php

namespace App\Providers;

use App\Models\StockBalance;
use App\Policies\StockPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // StockBalance bukan nama yang cocok untuk auto-discovery StockPolicy.
        Gate::policy(StockBalance::class, StockPolicy::class);

        // ID di URL harus angka. Tanpa ini, /products/abc dikirim ke PostgreSQL
        // sebagai bigint lalu gagal dengan error 500, bukan 404.
        Route::patterns(array_fill_keys(
            ['outlet', 'user', 'category', 'product', 'barcode', 'receipt', 'opname', 'shift', 'sale', 'promo', 'cashCategory', 'cashMovement', 'supplier'],
            '[0-9]+',
        ));

        // 5 percobaan login per menit untuk kombinasi username + IP.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)->by(
            Str::lower((string) $request->input('username')).'|'.$request->ip()
        ));

        // Login PIN: batas kasar per kode + IP. Penguncian akun setelah 5 PIN salah
        // diatur AuthService (per kode, lintas IP).
        RateLimiter::for('login-pin', fn (Request $request): Limit => Limit::perMinute(10)->by(
            Str::lower((string) $request->input('login_code')).'|'.$request->ip()
        ));

        // Pembersihan log: 5 request per menit per user (lockout PIN diatur AuditPurgeService).
        RateLimiter::for('audit-purge', fn (Request $request): Limit => Limit::perMinute(5)->by(
            (string) ($request->user()?->id ?? $request->ip())
        ));

        // Void: 10 request per menit per user (lockout PIN diatur VoidService).
        RateLimiter::for('void', fn (Request $request): Limit => Limit::perMinute(10)->by(
            (string) ($request->user()?->id ?? $request->ip())
        ));
    }
}
