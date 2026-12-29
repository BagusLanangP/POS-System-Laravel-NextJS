<?php

/*
 * Angka penentu status stok. Penjelasan aturannya di docs/features/stock.md.
 */
return [
    // Kritis bila stok hanya cukup untuk sekian hari (3 hari menunggu barang + 4 hari cadangan).
    'critical_days' => 7,

    // Hari sejak mutasi pertama sebelum penjualan dianggap cukup untuk menghitung laju.
    // Sebelum itu, status kritis memakai batas kategori.
    'min_history_days' => 14,

    // Jendela penjualan untuk menghitung laju per hari.
    'sales_window_days' => 30,

    // Tanpa penjualan selama ini berarti tidak bergerak.
    'idle_days' => 60,
];
