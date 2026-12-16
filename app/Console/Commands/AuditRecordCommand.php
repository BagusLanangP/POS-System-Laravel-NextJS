<?php

namespace App\Console\Commands;

use App\Services\AuditService;
use Illuminate\Console\Command;
use stdClass;

/**
 * Pintu bagi proses di luar aplikasi (mis. skrip backup Windows Task
 * Scheduler) untuk mencatat hasilnya ke log aktivitas. Hanya aksi
 * `backup.*` yang diterima; pelaku sistem (user kosong).
 *
 * Contoh: php artisan audit:record backup.completed --payload='{"file":"x.sql.gz","size_bytes":1234,"trigger":"scheduled"}'
 */
class AuditRecordCommand extends Command
{
    /** @var list<string> */
    private const ALLOWED_ACTIONS = ['backup.completed', 'backup.failed'];

    private const SECRET_KEY = '/(password|passwd|secret|token|(^|_)pin($|_))/i';

    protected $signature = 'audit:record
        {action : backup.completed atau backup.failed}
        {--payload= : Detail dalam JSON object, tanpa password/PIN/token}';

    protected $description = 'Catat peristiwa sistem (backup) ke log aktivitas';

    public function handle(AuditService $audit): int
    {
        $action = (string) $this->argument('action');

        if (! in_array($action, self::ALLOWED_ACTIONS, true)) {
            $this->error('Aksi tidak diizinkan. Pilihan: '.implode(', ', self::ALLOWED_ACTIONS).'.');

            return self::FAILURE;
        }

        $payload = $this->parsePayload();

        if ($payload === false) {
            return self::FAILURE;
        }

        $audit->record($action, null, $payload);
        $this->info("Tercatat: {$action}");

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null|false null = tanpa payload, false = tidak valid
     */
    private function parsePayload(): array|null|false
    {
        $raw = $this->option('payload');

        if ($raw === null || $raw === '') {
            return null;
        }

        $decoded = json_decode((string) $raw);

        if (! $decoded instanceof stdClass) {
            $this->error('Payload harus berupa JSON object yang valid.');

            return false;
        }

        $array = json_decode((string) $raw, true);

        if ($this->containsSecretKey($array)) {
            $this->error('Payload tidak boleh memuat password, PIN, atau token.');

            return false;
        }

        return $array;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function containsSecretKey(array $data): bool
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key) === 1) {
                return true;
            }

            if (is_array($value) && $this->containsSecretKey($value)) {
                return true;
            }
        }

        return false;
    }
}
