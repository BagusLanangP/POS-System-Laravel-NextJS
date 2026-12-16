<?php

namespace App\Support;

use App\Models\AuditLog;

/**
 * Format CSV log aktivitas, dipakai ekspor dan arsip pembersihan.
 * Kolom: waktu (ISO8601), pelaku, aksi_kode, aksi_label, objek, ip, payload (JSON).
 */
final class AuditCsvWriter
{
    /** @var list<string> */
    public const HEADER = ['waktu', 'pelaku', 'aksi_kode', 'aksi_label', 'objek', 'ip', 'payload'];

    /**
     * @param  resource  $stream
     */
    public static function writeHeader($stream): void
    {
        fputcsv($stream, self::HEADER, ',', '"', '');
    }

    /**
     * @param  resource  $stream
     */
    public static function writeRow($stream, AuditLog $log): void
    {
        fputcsv($stream, array_map(self::safe(...), [
            $log->created_at->toIso8601String(),
            $log->user?->username ?? 'sistem',
            $log->action,
            AuditActions::label($log->action),
            $log->subject_type !== null ? $log->subject_type.'#'.$log->subject_id : '',
            $log->ip ?? '',
            $log->payload !== null ? json_encode($log->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
        ]), ',', '"', '');
    }

    /**
     * Cegah formula injection: sel yang diawali = + - @ (atau tab/CR) dibaca
     * Excel sebagai rumus. Sebagian isi log dikendalikan pihak lain (mis.
     * username yang dicoba saat login gagal), jadi diberi awalan apostrof.
     */
    private static function safe(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
