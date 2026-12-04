# Frontend POS Minimarket

Next.js 16 + shadcn/ui (Base UI) + Tailwind CSS 4. Berbicara dengan backend Laravel
di folder induk lewat `/api/*`, yang diteruskan Next.js ke `LARAVEL_URL`
(lihat `next.config.ts`), jadi CORS tidak perlu diatur.

## Menjalankan

```bash
# 1. Backend (dari folder induk): database + API
docker start pos-system-laravel-pgsql-1
php artisan serve --port=8000

# 2. Frontend (dari folder ini)
cp .env.example .env.local   # sesuaikan LARAVEL_URL kalau perlu
npm install
npm run dev -- --port 3100
```

Buka http://localhost:3100 dan masuk dengan akun dari `DatabaseSeeder`.
Data produk demo berasal dari `MasterDataSeeder`.

## Halaman

| Route | Isi |
|---|---|
| `/login` | Login (token Bearer Sanctum, disimpan di `localStorage`) |
| `/kasir` | Layar kasir: scan barcode, keranjang, cari manual, pembayaran tunai |

Menu Produk, Stok, dan Laporan masih "segera".

## Layar kasir

- Kolom scan selalu fokus. Scanner barcode bekerja seperti keyboard: kode lalu Enter.
- `3*8996001600146` menambahkan 3 buah sekaligus.
- `F2` cari produk manual, `F9` bayar, `Esc` batalkan transaksi.
- `↑` `↓` pilih barang di keranjang, `Delete` hapus barang terpilih, `+` `−` ubah jumlahnya
  (fokus tetap di kolom scan; `+`/`−`/`Delete` hanya aktif saat kolom scan kosong).
- Error dari `GET /products/lookup` (`BARCODE_NOT_FOUND`, `PRODUCT_INACTIVE`,
  `PRICE_NOT_SET`, …) tampil sebagai notifikasi plus bunyi pendek.
- **Mode demo:** pembayaran belum disimpan ke server. Endpoint penjualan dibuat di Fase 6.

## Struktur

```
src/
├── app/
│   ├── login/            halaman login
│   └── (app)/            halaman yang butuh login (sidebar + guard)
│       └── kasir/        layar kasir
├── components/
│   ├── kasir/            keranjang, dialog cari produk, dialog bayar
│   └── ui/               komponen shadcn/ui
└── lib/
    ├── api.ts            klien API + tipe respons
    ├── auth.tsx          sesi login
    └── outlet.tsx        gerai aktif (admin: gerai aktif pertama)
```
