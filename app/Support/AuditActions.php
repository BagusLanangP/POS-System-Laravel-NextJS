<?php

namespace App\Support;

/**
 * Katalog aksi audit: kode → label Indonesia dan grup. Satu-satunya tempat
 * label, dipakai filter, halaman log, dan CSV. Aksi yang belum terdaftar
 * tetap tampil dengan kodenya.
 */
final class AuditActions
{
    /**
     * @return array<string, array{label: string, group: string}>
     */
    public static function catalog(): array
    {
        return [
            'sale.created' => ['label' => 'Penjualan dibuat', 'group' => 'Penjualan'],
            'sale.voided' => ['label' => 'Penjualan dibatalkan (void)', 'group' => 'Penjualan'],
            'sale.cancelled' => ['label' => 'Transaksi dibatalkan sebelum bayar', 'group' => 'Penjualan'],
            'void.pin_failed' => ['label' => 'PIN void salah', 'group' => 'Keamanan'],

            'shift.opened' => ['label' => 'Shift dibuka', 'group' => 'Shift'],
            'shift.closed' => ['label' => 'Shift ditutup', 'group' => 'Shift'],

            'cash.recorded' => ['label' => 'Kas masuk/keluar dicatat', 'group' => 'Shift'],
            'cash.cancelled' => ['label' => 'Catatan kas dibatalkan', 'group' => 'Shift'],
            'cash_category.created' => ['label' => 'Kategori kas ditambah', 'group' => 'Shift'],
            'cash_category.updated' => ['label' => 'Kategori kas diubah', 'group' => 'Shift'],

            'stock.initialized' => ['label' => 'Stok awal diisi', 'group' => 'Stok'],
            'stock.received' => ['label' => 'Barang masuk', 'group' => 'Stok'],
            'stock.opname' => ['label' => 'Stok opname', 'group' => 'Stok'],
            'stock.minimum_changed' => ['label' => 'Batas stok diubah', 'group' => 'Stok'],
            'stock.reconciled' => ['label' => 'Stok direkonsiliasi', 'group' => 'Stok'],

            'supplier.created' => ['label' => 'Supplier ditambah', 'group' => 'Stok'],
            'supplier.updated' => ['label' => 'Supplier diubah', 'group' => 'Stok'],

            'price.updated' => ['label' => 'Harga diubah', 'group' => 'Harga & promo'],
            'price.deleted' => ['label' => 'Harga dihapus', 'group' => 'Harga & promo'],
            'promo.created' => ['label' => 'Promo dibuat', 'group' => 'Harga & promo'],
            'promo.updated' => ['label' => 'Promo diubah', 'group' => 'Harga & promo'],

            'product.created' => ['label' => 'Produk ditambah', 'group' => 'Produk & kategori'],
            'product.updated' => ['label' => 'Produk diubah', 'group' => 'Produk & kategori'],
            'category.created' => ['label' => 'Kategori ditambah', 'group' => 'Produk & kategori'],
            'category.updated' => ['label' => 'Kategori diubah', 'group' => 'Produk & kategori'],
            'category.deleted' => ['label' => 'Kategori dihapus', 'group' => 'Produk & kategori'],
            'barcode.added' => ['label' => 'Barcode ditambah', 'group' => 'Produk & kategori'],
            'barcode.primary_changed' => ['label' => 'Barcode utama diganti', 'group' => 'Produk & kategori'],
            'barcode.deleted' => ['label' => 'Barcode dihapus', 'group' => 'Produk & kategori'],

            'outlet.created' => ['label' => 'Gerai ditambah', 'group' => 'Gerai'],
            'outlet.updated' => ['label' => 'Gerai diubah', 'group' => 'Gerai'],

            'user.created' => ['label' => 'Pengguna dibuat', 'group' => 'Pengguna'],
            'user.updated' => ['label' => 'Pengguna diubah', 'group' => 'Pengguna'],
            'user.pin_reset' => ['label' => 'PIN pengguna direset', 'group' => 'Pengguna'],
            'user.login_pin_reset' => ['label' => 'PIN login kasir direset', 'group' => 'Pengguna'],

            'auth.login' => ['label' => 'Login', 'group' => 'Keamanan'],
            'auth.logout' => ['label' => 'Logout', 'group' => 'Keamanan'],
            'auth.login_failed' => ['label' => 'Login gagal', 'group' => 'Keamanan'],

            'audit.exported' => ['label' => 'Log diunduh', 'group' => 'Log aktivitas'],
            'audit.purged' => ['label' => 'Log dibersihkan', 'group' => 'Log aktivitas'],
            'audit.purge_pin_failed' => ['label' => 'PIN pembersihan log salah', 'group' => 'Keamanan'],

            'backup.completed' => ['label' => 'Backup berhasil', 'group' => 'Sistem'],
            'backup.failed' => ['label' => 'Backup gagal', 'group' => 'Sistem'],
        ];
    }

    public static function label(string $code): string
    {
        return self::catalog()[$code]['label'] ?? $code;
    }

    public static function group(string $code): string
    {
        return self::catalog()[$code]['group'] ?? 'Lainnya';
    }
}
