<?php

namespace App\Http\Resources\Concerns;

use App\Models\Outlet;
use App\Models\StockBalance;
use Illuminate\Http\Request;

/**
 * Apakah user boleh melihat modal (StockPolicy::viewCost) di gerai data ini.
 * Gerai diambil dari parameter route {outlet} bila cocok; selain itu dimuat.
 */
trait ChecksCostVisibility
{
    protected function canViewCost(Request $request, int $outletId): bool
    {
        $outlet = $request->route('outlet');
        if (! $outlet instanceof Outlet || $outlet->id !== $outletId) {
            $outlet = Outlet::query()->findOrFail($outletId);
        }

        return (bool) $request->user()?->can('viewCost', [StockBalance::class, $outlet]);
    }
}
