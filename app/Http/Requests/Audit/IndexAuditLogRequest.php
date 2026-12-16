<?php

namespace App\Http\Requests\Audit;

use App\DTOs\AuditLogFilters;
use App\Models\AuditLog;
use App\Support\AuditActions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dipakai index dan export. Tanggal from/to inklusif, menurut zona waktu
 * toko (config audit.timezone). Default: 30 hari terakhir.
 */
class IndexAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', AuditLog::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'action' => ['nullable', 'array', 'max:50'],
            'action.*' => ['string', 'max:100'],
            'group' => ['nullable', 'string', Rule::in(array_unique(array_column(AuditActions::catalog(), 'group')))],
            'subject_type' => ['nullable', 'string', 'max:50'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function toFilters(): AuditLogFilters
    {
        $zone = (string) config('audit.timezone');

        $from = $this->filled('from')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->string('from')->toString(), $zone)->startOfDay()
            : CarbonImmutable::now($zone)->subDays(30)->startOfDay();

        $to = $this->filled('to')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->string('to')->toString(), $zone)->endOfDay()
            : null;

        // Batas dikirim ke database sebagai UTC (sesi DB UTC, lihat config/database.php).
        return new AuditLogFilters(
            from: $from->utc(),
            to: $to?->utc(),
            userId: $this->filled('user_id') ? $this->integer('user_id') : null,
            actions: array_values(array_filter((array) $this->input('action', []), 'is_string')),
            group: $this->filled('group') ? $this->string('group')->toString() : null,
            subjectType: $this->filled('subject_type') ? $this->string('subject_type')->toString() : null,
            subjectId: $this->filled('subject_id') ? $this->integer('subject_id') : null,
            search: $this->filled('q') ? $this->string('q')->toString() : null,
        );
    }
}
