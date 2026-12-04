<?php

namespace App\Http\Requests\Sale;

use App\DTOs\PaymentInput;
use App\DTOs\SaleItemInput;
use App\Enums\PaymentMethod;
use App\Exceptions\SellingNotAllowedException;
use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Client hanya mengirim client_uuid, product_id + qty, dan pembayaran.
 * Field harga/total dari client diabaikan (tidak ada di rules).
 */
class StoreSaleRequest extends FormRequest
{
    public const MAX_ITEMS = 200;

    public const MAX_QTY = 9999;

    public const MAX_PAYMENTS = 3;

    public const MAX_AMOUNT = 999_999_999_999;

    public function authorize(): bool
    {
        return $this->user()->can('create', Sale::class);
    }

    protected function failedAuthorization(): never
    {
        throw new SellingNotAllowedException;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QTY],
            'items.*.barcode' => ['nullable', 'string', 'max:50'],
            'payments' => ['required', 'array', 'min:1', 'max:'.self::MAX_PAYMENTS],
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            'payments.*.amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'payments.*.reference_no' => ['nullable', 'required_unless:payments.*.method,cash', 'string', 'max:100'],
        ];
    }

    public function clientUuid(): string
    {
        return strtolower((string) $this->validated('client_uuid'));
    }

    /**
     * @return list<SaleItemInput>
     */
    public function items(): array
    {
        return array_map(fn (array $row): SaleItemInput => new SaleItemInput(
            (int) $row['product_id'],
            (int) $row['qty'],
            $row['barcode'] ?? null,
        ), array_values($this->validated('items')));
    }

    /**
     * @return list<PaymentInput>
     */
    public function payments(): array
    {
        return array_map(fn (array $row): PaymentInput => new PaymentInput(
            PaymentMethod::from($row['method']),
            (int) $row['amount'],
            $row['reference_no'] ?? null,
        ), array_values($this->validated('payments')));
    }
}
