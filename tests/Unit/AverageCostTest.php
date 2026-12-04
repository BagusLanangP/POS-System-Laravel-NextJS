<?php

use App\Services\StockService;

it('averages cost by weight', fn () => expect(StockService::averageCost(10, 4000, 20, 4600))->toBe(4400));
it('uses the incoming cost when stock is zero', fn () => expect(StockService::averageCost(0, 4000, 5, 5000))->toBe(5000));
it('uses the incoming cost when stock is negative', fn () => expect(StockService::averageCost(-3, 4000, 10, 5000))->toBe(5000));
it('rounds half up to whole rupiah', fn () => expect(StockService::averageCost(1, 1000, 1, 1001))->toBe(1001)); // 1000.5 → 1001
it('replaces an unknown cost (avg 0) with the incoming cost', fn () => expect(StockService::averageCost(100, 0, 10, 5000))->toBe(5000));
