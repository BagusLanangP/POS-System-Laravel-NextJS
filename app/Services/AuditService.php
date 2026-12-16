<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Jejak aksi sensitif (BP-12). Pelaku dan IP diambil dari request aktif.
 *
 * Panggil di dalam DB::transaction yang sama dengan perubahan datanya,
 * supaya audit ikut batal kalau perubahan gagal.
 * Jangan pernah memasukkan password, PIN, atau token ke $payload.
 */
class AuditService
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>|null  $payload
     * @param  User|null  $actor  pelaku eksplisit; kosong = user dari request aktif
     */
    public function record(string $action, ?Model $subject = null, ?array $payload = null, ?User $actor = null): AuditLog
    {
        return AuditLog::query()->create([
            'user_id' => ($actor ?? $this->request->user())?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? self::subjectType($subject::class) : null,
            'subject_id' => $subject?->getKey(),
            'payload' => $payload,
            'ip' => $this->request->ip(),
        ]);
    }

    /**
     * Catat banyak entri sekaligus dalam satu INSERT, misalnya untuk
     * perubahan harga massal.
     *
     * @param  class-string<Model>  $subjectClass
     * @param  array<int, array<string, mixed>>  $payloads  subject_id => payload
     */
    public function recordMany(string $action, string $subjectClass, array $payloads): void
    {
        if ($payloads === []) {
            return;
        }

        $now = now();
        $rows = [];

        foreach ($payloads as $subjectId => $payload) {
            $rows[] = [
                'user_id' => $this->request->user()?->getKey(),
                'action' => $action,
                'subject_type' => self::subjectType($subjectClass),
                'subject_id' => $subjectId,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'ip' => $this->request->ip(),
                'created_at' => $now,
            ];
        }

        AuditLog::query()->insert($rows);
    }

    /**
     * Nama pendek yang stabil, misalnya "user" atau "product".
     */
    private static function subjectType(string $class): string
    {
        return Str::snake(class_basename($class));
    }
}
