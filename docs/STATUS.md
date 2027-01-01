# Status proyek

Terakhir diperbarui: 1 Januari 2027. Aplikasi berjalan lengkap di komputer lokal dan **belum ditayangkan**.

## Masih ditunggu dari Kopi Om

Tiga hal ini harus ada sebelum dibuka untuk umum:

| Yang dibutuhkan | Diisi di | Selama kosong |
| --- | --- | --- |
| Teks QRIS statis toko | `QRIS_STATIC` | Memakai QRIS demo yang tidak bisa dibayar |
| Alamat toko (titik jemput kurir) | `STORE_ADDRESS`, `STORE_MAPS_URL` | Pelanggan diarahkan bertanya lewat WhatsApp |
| Jam buka | `STORE_HOURS` | Tidak ditampilkan |

Semuanya di `backend/.env`. Kata sandi kasir juga wajib diganti.

## Perlu dikonfirmasi

Ini dipilih berdasarkan daftar menu dan foto, belum dipastikan:

1. **Oat milk "+2k/+3k/+10k"** diartikan sebagai cup Rp2.000, botol 250 ml Rp3.000, botol 1 liter Rp10.000.
2. **Extra shot** hanya ditawarkan untuk minuman kopi dalam cup.
3. **Varian Es Teh** dikeluarkan karena tidak ada di menu terbaru.
4. **Pilihan panas dan tingkat gula** dimatikan karena tidak tertulis di menu. Sistemnya sudah mendukung (`temps` dan `has_sugar` di seeder).
5. **Dirty Hazelnut Choco botol** belum dijual karena di menu masih "Soon".
6. **Logo di cup 3D** berwarna emas untuk Americano, Dirty Hazelnut Choco, dan Cheese Matcha Latte; cokelat tua untuk yang lain supaya terbaca.

## Sudah jadi

- **Beranda:** pemilih minuman dengan cup 3D, profil, enam poster varian, animasi 2D alur pemesanan, kontak.
- **Pemesanan:** 11 minuman cup dan 8 botol, extra shot dan oat milk, keranjang, checkout.
- **Pembayaran:** QRIS dinamis dengan nominal unik dan batas waktu 30 menit.
- **Kurir:** pilihan GoSend, GrabExpress, Maxim, Lalamove, kurir lain, atau ambil sendiri. Ada teks siap salin, kode ambil, data driver, dan link tracking.
- **Kasir:** konfirmasi uang masuk, antrean, serah terima dengan kode ambil, lacak kurir, harga dan stok.
- **Status langsung** di halaman pelanggan dan kasir.
- **Tampilan HP** dicek di lebar 375 px.

## Belum ada atau belum dicoba

- QRIS dengan merchant asli. Kode QR sudah diuji terbaca dan checksum-nya benar, tetapi belum pernah dibayar sungguhan.
- Link tracking asli dari aplikasi kurir; yang diuji baru link contoh.
- Konfirmasi pembayaran otomatis. Webhook-nya siap dan teruji, tetapi belum disambungkan ke penyedia pembayaran, jadi kasir mengonfirmasi manual.
- Notifikasi WhatsApp atau email ke pelanggan. Pelanggan memantau dari halaman pesanannya.
- Beberapa akun kasir dengan hak berbeda, laporan penjualan, dan pengembalian uang. Pengembalian dilakukan manual di luar aplikasi.
- Mengubah nama menu, menambah menu, atau mengganti tampilan cup dari papan kasir. Saat ini lewat seeder.
- Uji di HP fisik dan di server.
- Cadangan untuk `backend/.env` dan database. Keduanya sengaja tidak masuk Git.

## Keputusan yang sudah diambil

| Keputusan | Alasan |
| --- | --- |
| Laravel dan Go dipakai bersama | Laravel memegang data dan aturan; Go menahan koneksi panjang yang berat untuk PHP |
| Library `dhank77/qris-dinamis` (PHP), bukan paket npm `qris-dinamis` | Paket npm menulis checksum berawalan dua nol kurang digit, sehingga sekitar 1 dari 256 QR tidak valid |
| Potongan Rp1–99 per pesanan | Nominal jadi unik, uang masuk bisa dicocokkan, dan pelanggan tidak pernah membayar lebih |
| Tidak ada integrasi API kurir | Pelanggan memesan dan membayar kurirnya sendiri |
| Alamat pelanggan tidak diminta | Toko tidak membutuhkannya; pelanggan mengisinya di aplikasi kurir |
| Kasir tidak melihat kode ambil | Kasir harus menanyakannya ke kurir, supaya kopi tidak salah serah |

## Disembunyikan

Bagian 3D "isi cup dari bawah ke atas". Tampilkan lagi dengan mengubah `SHOW_INSIDE` menjadi `true` di `frontend/src/pages/Home.tsx`.

## Foto hasil retus

Lima poster dan foto percikan kopi aslinya memuat cup berlogo blok lama. Versi di website dan di `frontend/assets/retus-logo-baru` sudah diganti ke logo biji kopi secara digital. File asli di `frontend/assets/poster` dan `frontend/assets/foto` tidak diubah. Sebaiknya diganti foto cup berlogo baru yang asli.
