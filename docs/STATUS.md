# Status proyek

Terakhir diperbarui: 1 Januari 2027. Aplikasi berjalan lengkap di komputer lokal dan **belum ditayangkan**.

## Masih ditunggu dari Kopi Om

Semuanya diisi di admin, menu **Toko dan QRIS**:

| Yang dibutuhkan | Selama kosong |
| --- | --- |
| QRIS statis toko | Memakai QRIS demo yang tidak bisa dibayar; di production pesanan ditolak |
| Alamat dan link peta (titik jemput kurir) | Pelanggan diarahkan bertanya lewat WhatsApp |
| Jam buka | Tidak ditampilkan |

## Perlu dikonfirmasi

Isi awal master dipilih dari daftar menu, dan semuanya bisa diubah di admin:

1. **Level gula** (Normal, Less, No sugar) dipasang di semua menu, termasuk botol.
2. **Es** (Normal, Split, No ice) hanya dipasang di cup.
3. **Oat milk** Rp2.000 untuk cup, Rp3.000 untuk botol 250 ml, Rp10.000 untuk botol 1 liter.
4. **Extra shot** Rp4.000 hanya untuk kopi cup.
5. **Varian Es Teh** tidak dimasukkan karena tidak ada di menu terbaru. **Dirty Hazelnut Choco botol** juga belum, karena masih "Soon".

## Sudah jadi

- **Beranda:** pemilih minuman dengan cup 3D, profil, poster varian, animasi 2D alur pemesanan, kontak.
- **Pemesanan:** menu per kategori dan sub kategori, sub item per menu, keranjang, checkout.
- **Pembayaran:** QRIS dinamis dengan nominal unik dan batas waktu.
- **Kurir:** dipesan pelanggan sendiri, dengan teks siap salin, kode ambil, data driver, dan link tracking.
- **Admin:** pesanan, produk dengan pratinjau 3D, kategori, sub kategori, sub item, kurir, riwayat penjualan, toko dan QRIS, akun.
- **Kabar WhatsApp** di setiap status pesanan, dengan pesan yang sudah terisi.
- **Peran:** pemilik mengatur semuanya; kasir hanya pesanan dan stok.
- **Postgres dan Docker** untuk semua layanan.

## Belum ada atau belum dicoba

- QRIS dengan merchant asli. Kode QR sudah diuji terbaca dan checksum-nya benar, tetapi belum pernah dibayar sungguhan.
- Link tracking asli dari aplikasi kurir; yang diuji baru link contoh.
- Konfirmasi pembayaran otomatis. Webhook-nya siap dan teruji, tetapi belum disambungkan ke penyedia pembayaran, jadi kasir mengonfirmasi manual.
- Pesan WhatsApp otomatis. Saat ini admin menekan tombol, lalu mengirim pesannya sendiri dari WhatsApp.
- Pengembalian uang. Dilakukan manual di luar aplikasi.
- Unggah foto produk. Menu tampil sebagai cup 3D.
- Login Google dengan Client ID asli. Pemeriksaan tokennya sudah dites, tetapi belum pernah dicoba dengan akun sungguhan.
- Uji di HP fisik dan di server.
- Cadangan otomatis database. `.env` dan data pesanan sengaja tidak masuk Git.

## Keputusan yang sudah diambil

| Keputusan | Alasan |
| --- | --- |
| Laravel dan Go dipakai bersama | Laravel memegang data dan aturan; Go menahan koneksi panjang yang berat untuk PHP |
| Library `dhank77/qris-dinamis` (PHP), bukan paket npm `qris-dinamis` | Paket npm menulis checksum berawalan dua nol kurang digit, sehingga sekitar 1 dari 256 QR tidak valid |
| Potongan Rp1–99 per pesanan | Nominal jadi unik, uang masuk bisa dicocokkan, dan pelanggan tidak pernah membayar lebih |
| Tidak ada integrasi API kurir | Pelanggan memesan dan membayar kurirnya sendiri |
| Alamat pelanggan tidak diminta | Toko tidak membutuhkannya; pelanggan mengisinya di aplikasi kurir |
| Papan pesanan tidak menampilkan kode ambil | Kasir harus menanyakannya ke kurir, supaya kopi tidak salah serah. Kodenya tetap ada di halaman pelanggan yang dikirim lewat WhatsApp |
| Nama dan harga pilihan disalin ke pesanan | Mengubah master tidak mengubah pesanan lama |
| Menu yang pernah dipesan tidak bisa dihapus | Disembunyikan saja, supaya riwayat tetap utuh |
| Login Google dikunci ke ID Google, bukan hanya email | Email yang berpindah tangan tidak ikut membawa akses admin |
| Mengganti QRIS meminta konfirmasi lagi (kata sandi atau Google) | QRIS menentukan ke mana uang pelanggan masuk |

## Disembunyikan

Bagian 3D "isi cup dari bawah ke atas". Tampilkan lagi dengan mengubah `SHOW_INSIDE` menjadi `true` di `frontend/src/pages/Home.tsx`.

## Foto hasil retus

Lima poster dan foto percikan kopi aslinya memuat cup berlogo blok lama. Versi di website dan di `frontend/assets/retus-logo-baru` sudah diganti ke logo biji kopi secara digital. File asli di `frontend/assets/poster` dan `frontend/assets/foto` tidak diubah. Sebaiknya diganti foto cup berlogo baru yang asli.
