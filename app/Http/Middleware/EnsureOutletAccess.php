<?php

namespace App\Http\Middleware;

use App\Exceptions\OutletAccessDeniedException;
use App\Models\Outlet;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Isolasi data antar-gerai: user non-admin hanya boleh meminta data
 * gerainya sendiri.
 *
 * Gerai target dibaca dari parameter route {outlet}, lalu dari outlet_id
 * di query string atau body. Request tanpa gerai target diteruskan;
 * service yang membatasi query ke gerai user.
 */
class EnsureOutletAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->isAdmin()) {
            return $next($request);
        }

        foreach ($this->requestedOutletIds($request) as $outletId) {
            if (! is_numeric($outletId) || ! $user->canAccessOutlet((int) $outletId)) {
                throw new OutletAccessDeniedException;
            }
        }

        return $next($request);
    }

    /**
     * @return list<mixed>
     */
    private function requestedOutletIds(Request $request): array
    {
        $ids = [];

        $routeOutlet = $request->route('outlet');
        if ($routeOutlet !== null) {
            $ids[] = $routeOutlet instanceof Outlet ? $routeOutlet->getKey() : $routeOutlet;
        }

        // Query string dan body dicek terpisah. input() menggabungkan keduanya
        // dan body menang, sehingga ?outlet_id=<gerai lain> bisa lolos kalau
        // body berisi outlet_id gerai sendiri.
        $body = $request->isJson()
            ? $request->json('outlet_id')
            : $request->request->get('outlet_id');

        foreach ([$request->query('outlet_id'), $body] as $value) {
            if ($value !== null) {
                $ids[] = $value;
            }
        }

        return $ids;
    }
}
