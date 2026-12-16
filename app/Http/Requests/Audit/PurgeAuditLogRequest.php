<?php

namespace App\Http\Requests\Audit;

use App\Models\AuditLog;
use App\Services\AuditPurgeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dipakai pratinjau (GET) dan pembersihan (POST, wajib PIN). `before` adalah
 * tanggal menurut zona waktu toko; log sebelum tanggal itu yang dibersihkan,
 * dan tidak boleh lebih baru dari (hari ini − umur minimal).
 */
class PurgeAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('purge', AuditLog::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'before' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->latestAllowedBefore()->toDateString()],
            'pin' => [Rule::requiredIf($this->isMethod('POST')), 'nullable', 'string', 'max:20'],
        ];
    }

    public function before(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->string('before')->toString(), config('audit.timezone'))
            ->startOfDay();
    }

    /**
     * Tanggal batas terbaru yang masih diizinkan (toko, hari ini − umur minimal).
     */
    public function latestAllowedBefore(): CarbonImmutable
    {
        return CarbonImmutable::now(config('audit.timezone'))
            ->subDays(app(AuditPurgeService::class)->minDays())
            ->startOfDay();
    }
}
