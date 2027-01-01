# Kopi Om: services

Layanan pemesanan online Kopi Om by Uni Sari: Laravel untuk menu, pesanan, dan QRIS, serta Go untuk status langsung. Tampilannya ada di repo [kopiom-apps](https://github.com/alfatih724/kopiom-apps).

Pelanggan membayar kopi dengan QRIS, lalu memesan dan membayar kurirnya sendiri.

| Dokumen | Isi |
| --- | --- |
| [docs/STATUS.md](docs/STATUS.md) | **Mulai dari sini kalau mau melanjutkan.** Yang sudah jadi, yang masih ditunggu, keputusan yang perlu dikonfirmasi |
| [docs/ARSITEKTUR.md](docs/ARSITEKTUR.md) | Cara kerja sistem, alur status, API, database, susunan kode |
| [docs/PANDUAN.md](docs/PANDUAN.md) | Panduan kasir, mengubah menu, dan menayangkan ke server |

| Folder | Isi | Port lokal |
| --- | --- | --- |
| `frontend` | Repo terpisah, [kopiom-apps](https://github.com/alfatih724/kopiom-apps): React, three.js, dan aset merek | 5173 |
| `backend` | Laravel: menu, pesanan, QRIS, kasir, database | 8000 |
| `realtime` | Go: koneksi langsung (SSE) untuk status pesanan | 8090 |

## Menjalankan dengan Docker

Salin `.env.example` ke `.env`, lalu isi `APP_KEY`, `DB_PASSWORD`, `REALTIME_SECRET`, `ADMIN_EMAIL`, dan `ADMIN_PASSWORD`.

Komputer lokal, dengan Postgres bawaan:

```powershell
docker compose --profile db up -d --build
```

Production, dengan Postgres yang sudah ada (isi `DB_HOST` dan kawan-kawannya di `.env`):

```powershell
docker compose up -d --build
```

Situs terbuka di http://localhost:8088. Migrasi dan isi awal menu berjalan sendiri. Rincian server ada di [docs/PANDUAN.md](docs/PANDUAN.md).

## Menjalankan untuk pengembangan

Perlu PHP 8.3+, Composer, Go 1.25+, Node 20.19+, dan Docker untuk Postgres. Nyalakan database, cukup sekali:

```powershell
npm run db
```

Lalu semua layanan:

```powershell
npm run dev
```

- Website: http://localhost:5173
- Admin: http://localhost:5173/admin, dengan `ADMIN_EMAIL` dan `ADMIN_PASSWORD` dari `backend/.env`

Semua tes:

```powershell
npm test
```

Tanpa `frontend`, pakai `npm run dev:services` dan `npm run test:services`.

### Di komputer baru

1. Clone kedua repo. `kopiom-apps` diletakkan di dalam `kopiom-services` dengan nama `frontend`:

   ```powershell
   git clone https://github.com/alfatih724/kopiom-services
   ```

   ```powershell
   git clone https://github.com/alfatih724/kopiom-apps kopiom-services/frontend
   ```

2. Di folder `kopiom-services`, jalankan `npm run setup`.
3. Salin `.env.example` ke `.env` dan isi `DB_PASSWORD`. Salin `backend/.env.example` ke `backend/.env`, pakai `DB_PASSWORD` yang sama, lalu isi `REALTIME_SECRET` dengan minimal 32 karakter acak.
4. Jalankan `npm run db`, `npm run artisan key:generate`, lalu `npm run artisan -- migrate --seed`.

### Perintah artisan

Pakai `npm run artisan -- <perintah>`. Skrip ini mengaktifkan driver Postgres bila belum aktif di PHP lokal, tanpa mengubah `php.ini`.

| Perintah | Akibat |
| --- | --- |
| `migrate` | Aman. Menambah perubahan struktur |
| `db:seed` | Aman. Hanya mengisi menu kalau master masih kosong |
| `migrate:fresh` | **Menghapus semua data, termasuk pesanan** |
