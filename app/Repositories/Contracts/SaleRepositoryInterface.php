<?php

namespace App\Repositories\Contracts;

use App\Models\Sale;

interface SaleRepositoryInterface
{
    public function findByClientUuid(string $clientUuid): ?Sale;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Sale;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function createItems(Sale $sale, array $rows): void;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function createPayments(Sale $sale, array $rows): void;

    /**
     * @param  array<int, int>  $costByProduct  product_id => unit_cost
     */
    public function setItemCosts(Sale $sale, array $costByProduct): void;
}
