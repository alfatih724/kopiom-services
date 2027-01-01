# Panduan

## Pesanan (kasir dan pemilik)

Buka `/admin`. Papan berubah sendiri saat ada pesanan baru.

1. **Cek uang masuk.** Cari nominal yang persis sama di aplikasi merchant QRIS. Tekan "Uang sudah masuk" kalau ada, atau "Belum masuk" kalau tidak ada.
2. **Antre.** Tekan "Mulai buat".
3. **Dibuat.** Tekan "Siap diambil" setelah kopi jadi.
4. **Siap diambil.** Tanyakan kode ambil ke kurir, ketik, lalu tekan "Serahkan".

Di setiap tahap ada tombol **Kabari lewat WhatsApp**. WhatsApp terbuka dengan pesan yang sudah terisi sesuai status dan link halaman pesanan; tinggal tekan kirim. Setelah ditekan, tombolnya berubah menjadi "Sudah dikabari" di semua perangkat.

Uang masuk setelah batas bayar lewat? Cari pesanannya di "Terakhir selesai", lalu tekan "Uang ternyata masuk". Membatalkan pesanan yang sudah dibayar tidak mengembalikan uang secara otomatis.

Kasir juga bisa menandai menu habis di halaman **Produk**.

## Mengatur menu (pemilik)

| Halaman | Isi |
| --- | --- |
| **Kategori** | Kemasan (Cup, Botol 250 ml, Botol 1 liter) yang menjadi tab di menu, dan sub kategori (Kopi, Non kopi) |
| **Sub item** | Kelompok pilihan seperti level gula, es, dan tambahan berbayar. Atur wajib atau tidak, pilihan bawaan, batas jumlah, dan tambahan harga |
| **Produk** | Nama, harga, kategori, sub item yang ditawarkan, dan tampilan cup 3D dengan pratinjau langsung |
| **Kurir** | Pilihan kurir di checkout |
| **Toko dan QRIS** | Alamat, jam buka, buka-tutup pesanan online, batas waktu bayar, QRIS |
| **Riwayat** | Penjualan per rentang tanggal, menu paling laku, cari pesanan |
| **Akun** | Akun kasir dan pemilik |

Urutan diatur dengan tombol panah. Yang dinonaktifkan hilang dari menu pelanggan tanpa menghapus riwayat.

## Memasang QRIS toko

1. Scan stiker QRIS statis dengan pembaca QR biasa, lalu salin seluruh teksnya. Diawali `000201`.
2. Buka **Toko dan QRIS**, tempel, isi kata sandimu, lalu simpan.
3. Pastikan nama merchant dan NMID yang muncul milik toko.
4. Coba bayar satu pesanan bernilai kecil, lalu pastikan uangnya masuk.

## Mengaktifkan Cloudflare Turnstile

Pemeriksaan bot dasar selalu aktif. Kalau masih ada pesanan palsu, tambahkan Turnstile:

1. Di dashboard Cloudflare, buka Turnstile, lalu buat widget mode **Managed** untuk alamat situs.
2. Isi `TURNSTILE_SITE_KEY` dan `TURNSTILE_SECRET` di `.env`.
3. Jalankan `docker compose up -d`.

## Menayangkan ke server

1. Di server, clone `kopiom-services`, lalu clone `kopiom-apps` ke dalamnya dengan nama `frontend`.
2. Siapkan database dan pengguna kosong di Postgres yang sudah ada.
3. Salin `.env.example` ke `.env`, lalu isi:
   - `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, dan `DB_SSLMODE=require` bila server mewajibkan SSL
   - `APP_URL` dan `FRONTEND_URL` dengan alamat situs
   - `APP_KEY`, `REALTIME_SECRET`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`
4. Jalankan `docker compose up -d --build`. Jangan pakai `--profile db`, karena itu menyalakan Postgres baru.
5. Arahkan reverse proxy dengan HTTPS ke port `WEB_PORT`. Untuk `/stream`, matikan buffering.
6. Masuk ke `/admin`, ganti kata sandi, pasang QRIS, lalu uji bayar.

**Kalau Postgres juga berjalan di Docker pada server yang sama,** `localhost` tidak akan sampai ke sana dari dalam container. Gabungkan jaringannya lewat file `compose.override.yml`, lalu isi `DB_HOST` dengan nama container Postgres:

```yaml
networks:
  default:
    name: nama-jaringan-postgres
    external: true
```

Memperbarui versi: tarik perubahan terbaru di kedua repo, lalu jalankan lagi perintah yang sama. Cadangkan database lebih dulu dengan `pg_dump`.

### Layanan di compose

| Layanan | Tugas |
| --- | --- |
| `web` | Situs, dan satu-satunya yang membuka port |
| `api` | Laravel |
| `scheduler` | Menutup pesanan yang lewat batas bayar, tiap menit |
| `realtime` | Status langsung |
| `migrate` | Memperbarui struktur database, lalu selesai |
| `postgres` | Hanya dengan `--profile db` |
