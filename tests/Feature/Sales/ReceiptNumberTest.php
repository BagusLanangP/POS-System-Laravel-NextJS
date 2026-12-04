<?php

use App\Models\Outlet;
use App\Services\ReceiptNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

it('numbers receipts per outlet per day starting at 00001', function () {
    $dps = Outlet::factory()->create(['code' => 'DPS01']);
    $other = Outlet::factory()->create(['code' => 'KTA01']);
    $service = app(ReceiptNumberService::class);
    $day1 = CarbonImmutable::parse('2026-12-04');
    $day2 = CarbonImmutable::parse('2026-12-05');

    expect($service->next($dps, $day1))->toBe('DPS01-20261204-00001')
        ->and($service->next($dps, $day1))->toBe('DPS01-20261204-00002')
        ->and($service->next($other, $day1))->toBe('KTA01-20261204-00001')
        ->and($service->next($dps, $day2))->toBe('DPS01-20261205-00001');
});

it('uses the outlet timezone for business date', function () {
    $outlet = Outlet::factory()->create(['timezone' => 'Asia/Makassar']);

    Carbon::setTestNow('2026-12-04 16:30:00 UTC');
    expect($outlet->businessDate()->toDateString())->toBe('2026-12-05');

    Carbon::setTestNow('2026-12-04 15:59:00 UTC');
    expect($outlet->businessDate()->toDateString())->toBe('2026-12-04');

    expect($outlet->businessDate(Carbon::parse('2026-12-03 23:00:00 UTC'))->toDateString())->toBe('2026-12-04');
});
