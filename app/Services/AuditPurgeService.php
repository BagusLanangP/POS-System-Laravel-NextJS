<?php

namespace App\Services;

use App\Exceptions\AuditPurgeLockedException;
use App\Exceptions\AuditPurgePinFailedException;
use App\Exceptions\AuditPurgeTooRecentException;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditCsvWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Pembersihan log oleh owner (ADR-0009): PIN → arsip CSV → hapus lewat
 * fungsi database purge_audit_logs (lantai umur ditegakkan di sana) →
 * catat audit.purged. Tidak ada jalan menghapus satu baris tertentu.
 */
class AuditPurgeService
{
    public const MAX_PIN_ATTEMPTS = 5;

    public const PIN_LOCK_SECONDS = 900;

    public const HARD_FLOOR_DAYS = 30;

    public function __construct(private readonly AuditService $audit) {}

    /**
     * Umur minimal log (hari): konfigurasi hanya boleh menaikkan lantai 30.
     */
    public function minDays(): int
    {
        return max(self::HARD_FLOOR_DAYS, (int) config('audit.min_purge_age_days', self::HARD_FLOOR_DAYS));
    }

    /**
     * @return array{count: int, oldest_at: ?string, newest_at: ?string}
     */
    public function preview(CarbonImmutable $before): array
    {
        $before = $before->utc();
        $query = AuditLog::query()->where('created_at', '<', $before);

        return [
            'count' => $query->count(),
            'oldest_at' => self::iso($query->min('created_at')),
            'newest_at' => self::iso($query->max('created_at')),
        ];
    }

    /**
     * @return array{deleted: int, archive_file: string, archive_sha256: string}
     */
    public function purge(User $owner, CarbonImmutable $before, string $pin): array
    {
        $before = $before->utc();
        $this->assertPin($owner, $pin);

        if ($before->greaterThan(CarbonImmutable::now()->subDays($this->minDays()))) {
            throw new AuditPurgeTooRecentException;
        }

        $relativePath = trim((string) config('audit.archive_directory'), '/').'/audit-'
            .$before->format('Ymd').'-'.now()->format('YmdHis').'.csv';

        [$archived, $sha256] = $this->writeArchive($before, $relativePath);

        try {
            $deleted = DB::transaction(function () use ($owner, $before, $archived, $relativePath, $sha256): int {
                $deleted = (int) DB::selectOne(
                    'select purge_audit_logs(?, ?) as deleted',
                    [$before->utc()->toDateTimeString(), $this->minDays()],
                )->deleted;

                if ($deleted !== $archived) {
                    throw new RuntimeException("Jumlah arsip ({$archived}) berbeda dari jumlah terhapus ({$deleted}).");
                }

                $this->audit->record('audit.purged', null, [
                    'before' => $before->toIso8601String(),
                    'deleted_count' => $deleted,
                    'archive_file' => $relativePath,
                    'archive_sha256' => $sha256,
                ], $owner);

                return $deleted;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($relativePath);

            throw $e;
        }

        return ['deleted' => $deleted, 'archive_file' => $relativePath, 'archive_sha256' => $sha256];
    }

    /**
     * Tulis semua baris yang akan dihapus ke arsip CSV.
     *
     * @return array{0: int, 1: string} jumlah baris dan SHA-256 file
     */
    protected function writeArchive(CarbonImmutable $before, string $relativePath): array
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname($relativePath));
        $path = $disk->path($relativePath);

        $stream = fopen($path, 'w');
        $count = 0;

        try {
            AuditCsvWriter::writeHeader($stream);

            foreach (AuditLog::query()->with('user')->where('created_at', '<', $before)->orderBy('id')->cursor() as $log) {
                AuditCsvWriter::writeRow($stream, $log);
                $count++;
            }
        } finally {
            fclose($stream);
        }

        return [$count, hash_file('sha256', $path)];
    }

    /**
     * PIN milik owner yang sedang login. Pola sama dengan VoidService:
     * Hash::check selalu dijalankan, kegagalan dicatat tanpa PIN.
     */
    private function assertPin(User $owner, string $pin): void
    {
        $key = 'audit-purge-pin:'.$owner->getKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_PIN_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw new AuditPurgeLockedException("PIN terkunci. Coba lagi dalam {$minutes} menit.");
        }

        $matches = Hash::check($pin, $owner->pin_hash ?? self::dummyHash());

        if ($owner->pin_hash === null || ! $matches) {
            RateLimiter::hit($key, self::PIN_LOCK_SECONDS);
            $this->audit->record('audit.purge_pin_failed', null, null, $owner);

            throw new AuditPurgePinFailedException;
        }

        RateLimiter::clear($key);
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('audit-purge-dummy');
    }

    private static function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toIso8601String();
    }
}
