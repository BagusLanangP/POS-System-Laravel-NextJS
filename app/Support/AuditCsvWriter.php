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
        fputcsv($stream, [
            $log->created_at->toIso8601String(),
            $log->user?->username ?? 'sistem',
            $log->action,
            AuditActions::label($log->action),
            $log->subject_type !== null ? $log->subject_type.'#'.$log->subject_id : '',
            $log->ip ?? '',
            $log->payload !== null ? json_encode($log->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
        ], ',', '"', '');
    }
}
