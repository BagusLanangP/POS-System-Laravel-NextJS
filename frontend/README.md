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
| `/kasir` | Layar kasir: scan barcode, keranjang, cari manual, pembayaran |
| `/produk` | Produk (khusus admin): daftar, tambah/ubah produk, barcode, harga di gerai aktif |
| `/laporan` | Laporan harian (admin, kepala toko, supervisor): angka gerai dan per kasir, selisih kas |

Menu Stok masih "segera".

## Halaman produk

- Hanya admin. Role lain melihat "Halaman ini untuk admin."
- Kolom cari menerima nama, SKU, atau barcode persis (bisa langsung di-scan).
- **Tambah produk:** scan barcode ke kolom Barcode (Enter menambah ke daftar, tidak menyimpan
  form), lalu isi SKU, nama, kategori, satuan, dan harga jual. **Simpan & tambah lagi** untuk
  input berturut-turut. Produk tanpa harga ditandai **Belum ada harga** dan belum bisa dijual.
- **Ubah produk:** SKU tidak bisa diubah. Tambah, ★ utama, dan hapus barcode langsung tersimpan.
  Mengosongkan harga tidak menghapus harga yang ada.

## Layar kasir

- Kolom scan selalu fokus. Scanner barcode bekerja seperti keyboard: kode lalu Enter.
- `3*8996001600146` menambahkan 3 buah sekaligus.
- `F2` cari produk manual, `F9` bayar, `Esc` batalkan transaksi.
- `↑` `↓` pilih barang di keranjang, `Delete` hapus barang terpilih, `+` `−` ubah jumlahnya
  (fokus tetap di kolom scan; `+`/`−`/`Delete` hanya aktif saat kolom scan kosong).
- Error dari `GET /products/lookup` (`BARCODE_NOT_FOUND`, `PRODUCT_INACTIVE`,
  `PRICE_NOT_SET`, …) tampil sebagai notifikasi plus bunyi pendek.
- **Shift:** hanya akun kasir yang bisa jualan. Kasir membuka shift (modal awal laci) sebelum
  scan, dan menutupnya dari **Menu → Tutup shift** (hitung buta: angka seharusnya baru tampil
  setelah uang laci dimasukkan).
- **Pembayaran:** Tunai, QRIS, atau EDC (QRIS/EDC wajib nomor referensi). Transaksi disimpan
  ke `POST /api/v1/sales`; total dan kembalian di layar memakai angka dari server.
- **Koneksi putus saat bayar:** transaksi yang belum dikonfirmasi disimpan di `localStorage`
  (`pos.pendingCheckout.<userId>`, per kasir). Setelah refresh, layar menampilkan **Kirim ulang** dengan
  `client_uuid` yang sama, jadi transaksi tidak tercatat dua kali.

- **Void (batalkan transaksi):** dari **Menu → Transaksi shift ini**, tekan **Batalkan** pada
  transaksi, isi alasan, lalu supervisor/kepala toko mengetik username dan PIN-nya. Stok kembali,
  uang tunai keluar dari hitungan laci, dan struk bertanda **DIBATALKAN** dicetak. Hanya transaksi
  di shift yang masih terbuka. 5 kali PIN salah mengunci PIN supervisor itu 15 menit.

## Printer struk

Struk dicetak dari browser setelah pembayaran (dan bisa dicetak ulang dari
**Menu → Transaksi shift ini**). Tidak ada baris PPN: toko belum PKP.

1. Pasang driver printer thermal di Windows, lalu jadikan **printer default**.
2. Pilih lebar kertas di **Menu → Kertas 58 mm / 80 mm** (disimpan per PC, default 80 mm).
3. Supaya struk langsung keluar tanpa dialog print, jalankan Chrome dengan opsi
   `--kiosk-printing`, misalnya buat shortcut:

   ```
   "C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk-printing http://<alamat-server>:3100/kasir
   ```

   Tanpa opsi itu, kasir cukup menekan Enter di dialog print.

## Struktur

```
src/
├── app/
│   ├── login/            halaman login
│   └── (app)/            halaman yang butuh login (sidebar + guard)
│       └── kasir/        layar kasir
├── components/
│   ├── kasir/            keranjang, shift, dialog bayar, struk
│   ├── produk/           tabel produk, panel tambah/ubah, editor barcode
│   ├── laporan/          ringkasan harian dan tabel per kasir
│   └── ui/               komponen shadcn/ui
└── lib/
    ├── api.ts            klien API + tipe respons
    ├── auth.tsx          sesi login
    ├── printer-settings.ts  lebar kertas struk (per PC)
    └── outlet.tsx        gerai aktif (admin: gerai aktif pertama)
```
