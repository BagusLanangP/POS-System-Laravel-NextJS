<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Umur minimal log sebelum boleh dibersihkan (hari)
    |--------------------------------------------------------------------------
    |
    | Hanya boleh menaikkan. Lantai 30 hari ditegakkan database
    | (purge_audit_logs), nilai di bawah 30 diperlakukan sebagai 30.
    |
    */
    'min_purge_age_days' => (int) env('AUDIT_MIN_PURGE_AGE_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Zona waktu batas tanggal filter log
    |--------------------------------------------------------------------------
    |
    | Tanggal "dari/sampai" di halaman log diartikan menurut zona waktu toko,
    | bukan UTC (zona waktu aplikasi).
    |
    */
    'timezone' => env('AUDIT_TIMEZONE', 'Asia/Makassar'),

    /*
    |--------------------------------------------------------------------------
    | Batas baris per unduhan CSV
    |--------------------------------------------------------------------------
    */
    'export_max_rows' => (int) env('AUDIT_EXPORT_MAX_ROWS', 100000),

    /*
    |--------------------------------------------------------------------------
    | Lokasi arsip hasil pembersihan (disk "local")
    |--------------------------------------------------------------------------
    */
    'archive_directory' => 'audit-archives',

];
