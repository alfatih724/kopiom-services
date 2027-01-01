# Panduan

## Untuk kasir

Buka `/admin`, lalu masuk. Papan berubah sendiri saat ada pesanan baru.

1. **Cek uang masuk.** Cari nominal yang persis sama di aplikasi merchant QRIS. Tekan "Uang sudah masuk" kalau ada, atau "Belum masuk" kalau tidak ada.
2. **Antre.** Tekan "Mulai buat".
3. **Dibuat.** Tekan "Siap diambil" setelah kopi jadi. Pelanggan langsung diberi tahu untuk memesan kurir.
4. **Siap diambil.** Tanyakan kode ambil ke kurir, ketik, lalu tekan "Serahkan". "Lacak kurir" muncul kalau pelanggan mengisi link tracking.

Uang masuk setelah batas bayar lewat? Cari pesanannya di "Terakhir selesai", lalu tekan "Uang ternyata masuk".

Membatalkan pesanan yang sudah dibayar tidak mengembalikan uang secara otomatis.

## Mengubah menu

- **Harga dan stok:** di bagian "Menu" pada papan kasir.
- **Nama, menu baru, tambahan, dan tampilan cup:** di `backend/database/seeders/DatabaseSeeder.php`, lalu jalankan `php artisan db:seed` dari folder `backend`. Harga semua menu akan kembali ke isi seeder, jadi samakan dulu. Menu yang dihapus dari seeder tetap ada di database; tandai habis di papan kasir.

Arti isian `visual` pada seeder:

| Isian | Arti |
| --- | --- |
| `layers` | Warna dan tinggi lapisan dari dasar ke atas; jumlah tinggi sekitar 0.9 |
| `marble` | Seberapa bercampur, 0 sampai 1 |
| `streak` | Warna sirup yang meleleh di dinding cup |
| `topping` | Warna taburan di atas |
| `print` | Warna logo di cup: `gelap` atau `emas` |
| `word`, `backdrop` | Kata besar di belakang cup dan warna latar |

## Memasang QRIS toko

1. Scan stiker QRIS statis dengan pembaca QR biasa, lalu salin teksnya. Teksnya diawali `000201`.
2. Tempel ke `QRIS_STATIC` di `backend/.env`.
3. Dari folder `backend`, jalankan `php artisan qris:check`. Nama merchant dan NMID harus milik toko.
4. Coba bayar satu pesanan bernilai kecil, lalu pastikan uangnya masuk ke toko.

## Menutup pesanan online sementara

Ubah `STORE_ACCEPTING_ORDERS=false` di `backend/.env`. Menu tetap bisa dilihat.

## Menayangkan ke server

Langkah ini belum pernah dicoba; anggap sebagai daftar periksa.

1. Lengkapi bagian "Masih ditunggu" di [STATUS.md](STATUS.md).
2. Di `backend/.env` isi `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, dan `FRONTEND_URL` dengan alamat situs. Gunakan `APP_KEY` dan `REALTIME_SECRET` baru.
3. Ganti `ADMIN_PASSWORD`. Seeder menolak kata sandi bawaan di production.
4. Siapkan MySQL atau PostgreSQL di `DB_*`, lalu jalankan `php artisan migrate --seed --force` satu kali.
5. Jalankan `npm run build --prefix frontend`. Hasilnya di `frontend/dist`.
6. Jalankan layanan Go dengan `go build` di folder `realtime`. Ia membaca `REALTIME_SECRET` dari environment, atau dari file yang ditunjuk `ENV_FILE`.
7. Atur web server: sajikan `frontend/dist` dan arahkan alamat lain ke `index.html`, teruskan `/api` ke Laravel, teruskan `/stream` ke Go dengan buffering dimatikan, dan jangan buka `/internal` ke internet.
8. Pasang cron `php artisan schedule:run` tiap menit.
9. Gunakan HTTPS, lalu siapkan cadangan database harian.
