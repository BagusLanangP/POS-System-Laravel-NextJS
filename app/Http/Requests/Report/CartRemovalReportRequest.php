<?php

namespace App\Http\Requests\Report;

/**
 * Rincian barang dihapus: hak akses dan isolasi gerai sama dengan laporan harian.
 */
class CartRemovalReportRequest extends DailyReportRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'cashier_id' => ['nullable', 'integer'],
        ];
    }

    public function cashierId(): ?int
    {
        $id = $this->validated('cashier_id');

        return $id === null ? null : (int) $id;
    }
}
