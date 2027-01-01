# Arsitektur

```
Browser ──/api──────► Laravel (8000) ──► Postgres
   ▲                      │
   │                      │ event bertanda tangan saat status berubah
   └──/stream (SSE)── Go (8090) ◄──┘
```

Laravel satu-satunya sumber data. Go tidak menyimpan apa pun: ia hanya memberi tahu browser bahwa ada perubahan, lalu browser mengambil data terbaru dari Laravel. Kalau Go mati, halaman tetap menyegarkan diri tiap 15 detik.

Event hanya berisi kode dan status pesanan, tanpa nama, nomor HP, atau token pelanggan.

## Alur status pesanan

```
pending_payment ──► payment_review ──► paid ──► preparing ──► ready ──► handed_over
```

| Dari | Bisa menjadi |
| --- | --- |
| `pending_payment` | `payment_review` (pelanggan menekan "Saya sudah bayar"), `paid`, `expired`, `cancelled` |
| `payment_review` | `paid`, `pending_payment` (uang belum masuk; waktu bayar diulang), `cancelled` |
| `expired` | `paid` (uang ternyata masuk) |
| `paid` | `preparing`, `cancelled` |
| `preparing` | `ready`, `cancelled` |
| `ready` | `handed_over`, wajib dengan kode ambil yang benar |

Aturannya di `backend/app/Enums/OrderStatus.php`. Perubahan hanya lewat `OrderService::transition()`, yang menolak dua perubahan bersamaan.

## Pembayaran

1. `OrderService` menghitung subtotal dari harga di database; harga dari browser diabaikan.
2. Subtotal dipotong Rp1–99 sampai nominalnya belum dipakai pesanan lain. Kolom `payable_key` yang unik menjamin satu nominal menunjuk satu pesanan. Maksimal 99 pesanan dengan subtotal sama bisa menunggu bersamaan.
3. `QrisService` mengunci nominal itu ke QRIS statis toko.
4. Uang masuk dikonfirmasi kasir, atau lewat webhook.

Nominal pesanan yang sudah tidak menunggu pembayaran baru boleh dipakai lagi 2 jam setelah batas bayarnya, supaya pembayaran telat tidak masuk ke pesanan orang lain.

### Webhook uang masuk

Aktif kalau `PAYMENT_WEBHOOK_SECRET` diisi.

```
POST /api/payments/webhook
X-Timestamp: <unix detik, selisih maksimal 5 menit>
X-Signature: hex(hmac_sha256("<timestamp>.<body>", PAYMENT_WEBHOOK_SECRET))

{"reference": "ID-TRANSAKSI-UNIK", "amount": 39951}
```

`reference` yang sama hanya diproses sekali. Uang yang tidak cocok, pembayaran ganda, atau pembayaran untuk pesanan batal muncul sebagai peringatan di papan kasir.

## API

Pelanggan. `{token}` adalah 40 karakter acak; siapa pun yang memegangnya bisa membuka pesanan itu.

| Metode | Alamat | Kegunaan | Batas per menit |
| --- | --- | --- | --- |
| GET | `/api/store` | Info toko, kurir, kategori, sub item, menu | 120 |
| POST | `/api/orders` | Membuat pesanan | 20 |
| GET | `/api/orders/{token}` | Melihat pesanan | 120 |
| POST | `/api/orders/{token}/claim-paid` | "Saya sudah bayar" | 20 |
| POST | `/api/orders/{token}/cancel` | Batal sebelum membayar | 20 |
| POST | `/api/orders/{token}/courier` | Kurir, driver, pelat, link tracking | 20 |

Kasir, dengan `Authorization: Bearer <token>` dari login. Token berlaku 16 jam.

| Metode | Alamat | Kegunaan | Peran |
| --- | --- | --- | --- |
| GET | `/api/admin/login` | Cara masuk yang tersedia | |
| POST | `/api/admin/login/google` | Masuk dengan Google, khusus akun terdaftar | |
| POST | `/api/admin/login`, `/logout` | Masuk dengan kata sandi (bila masih aktif) dan keluar | |
| GET | `/api/admin/me` | Akun yang sedang masuk | Semua |
| PUT | `/api/admin/password` | Ganti kata sandi sendiri | Semua |
| GET | `/api/admin/orders` | Pesanan aktif, 20 terakhir selesai, uang tak cocok | Semua |
| POST | `/api/admin/orders/{id}/status` | Mengubah status | Semua |
| POST | `/api/admin/orders/{id}/notified` | Mencatat pelanggan sudah dikabari | Semua |
| POST | `/api/admin/payments/{id}/resolve` | Uang tak cocok sudah ditangani | Semua |
| GET | `/api/admin/catalog` | Semua master | Semua |
| PATCH | `/api/admin/products/{id}/stock` | Tersedia atau habis | Semua |
| POST, PUT, DELETE | `/api/admin/products`, `/option-groups` | Produk dan sub item | Pemilik |
| POST, PUT, DELETE | `/api/admin/categories`, `/subcategories`, `/couriers` | Master sederhana | Pemilik |
| PUT | `/api/admin/reorder/{type}` | Urutan tampil | Pemilik |
| GET | `/api/admin/history` | Penjualan dan riwayat | Pemilik |
| GET, PUT | `/api/admin/settings`, `/settings/qris` | Toko dan QRIS | Pemilik |
| GET, POST, PUT | `/api/admin/users` | Akun | Pemilik |

Contoh membuat pesanan:

```json
{
  "customer_name": "Budi",
  "customer_phone": "081234567890",
  "fulfilment": "courier",
  "courier_code": "gosend",
  "note": null,
  "items": [{ "product_id": 1, "qty": 2, "options": [1, 4, 7] }]
}
```

Layanan Go: `GET /stream?ticket=...` untuk browser, `POST /internal/events` khusus Laravel, dan `GET /healthz`. Tiket dibuat Laravel, hanya berlaku untuk satu channel, dan habis dalam 6 jam.

## Penjagaan bot di order

`OrderGuard` memeriksa sebelum pesanan dibuat:

| Pemeriksaan | Aturan |
| --- | --- |
| Kolom jebakan `website` | Harus kosong; tidak terlihat oleh manusia |
| `guard_token` dari `GET /api/order-guard` | Bertanda tangan, sekali pakai, berumur 3 detik sampai 2 jam |
| Pesanan belum dibayar | Maksimal 3 per nomor HP |
| `turnstile_token` | Hanya bila kunci Turnstile diisi. Kalau Cloudflare tidak bisa dihubungi, pesanan tetap diterima |

Batas per alamat IP sengaja longgar (20 permintaan per menit), karena pelanggan seluler sering berbagi satu IP. Login dibatasi per akun dan per IP.

## Cache

| Isi | Cara |
| --- | --- |
| Menu di server | JSON jadi, 10 menit, langsung dibuang oleh `FlushStoreCache` setiap ada perubahan dari admin |
| Menu di browser | `ETag`: kalau belum berubah, dijawab 304 tanpa isi. Salinan terakhir juga langsung tampil saat situs dibuka lagi |
| JS, CSS, huruf | Satu tahun, karena nama filenya berisi hash |
| Logo dan foto `/brand` | Tujuh hari. Kalau mengganti gambar, pakai nama file baru |
| Pesanan dan admin | Tidak pernah disimpan |

## Database

Postgres 17. Tes berjalan di SQLite supaya cepat, dan bisa dijalankan di Postgres dengan `DB_CONNECTION=pgsql DB_DATABASE=kopiom_test npm run artisan test`.

| Tabel | Isi |
| --- | --- |
| `categories`, `subcategories` | Kemasan dan pengelompokan menu; `vessel` menentukan bentuk 3D |
| `products` | Menu, harga, stok, tampilan cup (`visual`) |
| `option_groups`, `options` | Sub item dan pilihannya |
| `option_group_product` | Sub item yang dipakai tiap menu |
| `couriers` | Pilihan kurir |
| `settings` | Pengaturan toko dan QRIS; menang atas nilai di `.env` |
| `orders` | Pesanan, nominal unik, status, kode ambil, data kurir, `tracking_url`, `wa_notified_status` |
| `order_items` | Isi pesanan; `price` sudah termasuk pilihan, dan `options` salinan nama serta harganya |
| `payment_notifications` | Uang masuk dari webhook |
| `users` | Akun dengan peran `owner` atau `cashier` |

## Susunan kode

**Backend**

| Lokasi | Isi |
| --- | --- |
| `app/Http/Controllers/Admin/` | Halaman admin |
| `app/Services/StoreSettings.php` | Pengaturan toko |
| `config/kopiom.php` | Nilai awal pengaturan, zona waktu |
| `app/Services/OrderService.php` | Aturan pesanan dan pencocokan uang |
| `app/Services/QrisService.php` | Pembuatan QRIS |
| `app/Services/Realtime.php` | Tiket dan event ke Go |
| `routes/console.php` | `qris:check` dan `orders:expire` (tiap menit) |
| `database/seeders/DatabaseSeeder.php` | Isi awal master, hanya saat masih kosong |

**Frontend** (`frontend/src`, repo [kopiom-apps](https://github.com/alfatih724/kopiom-apps))

| Lokasi | Isi |
| --- | --- |
| `pages/` | Beranda, menu, checkout, pesanan |
| `admin/` | Halaman admin |
| `three/liquid.ts` | Isi cup: lapisan, campuran, dan lelehan sirup |
| `three/Drink.tsx` | Cup, botol, logo, es, topping |
| `three/Stage.tsx` | Three-point lighting, ruang studio yang dipantulkan cup, dan gerak cup |
| `three/occlusion.ts` | Ambient occlusion yang dihitung di material |
| `lib/slots.ts` | Menentukan di mana cup 3D berdiri |
| `components/OrderStory.tsx` | Animasi 2D alur pemesanan |
| `lib/store.ts` | Keranjang, tersimpan di perangkat pelanggan |
| `index.css` | Warna merek, huruf, tombol |

Halaman menaruh `<CupSlot>` di tata letak biasa, lalu satu kanvas 3D membawa cup ke slot yang paling dekat ke tengah layar. Perangkat tanpa WebGL mendapat gambar cup datar. Pengguna yang mengaktifkan "kurangi gerakan" tidak mendapat animasi otomatis.

Warna merek: marun `#280b0b` dan krem `#f8dfb3`. Huruf: Archivo.

### Cahaya dan material 3D

- **Cahaya utama** hangat dari kanan depan, **pengisi** lembut dari kiri, **tepi** dari belakang.
- **Pantulan** berasal dari ruang studio buatan yang dindingnya mengikuti warna latar minuman, dirender ulang hanya saat minuman diganti. Kekuatannya diatur lewat `environmentIntensity`; `envMapIntensity` pada material tidak berpengaruh untuk pantulan dari scene.
- **Ambient occlusion** dihitung dari bentuk objek, bukan satu layar penuh (SSAO), supaya ringan di HP dan tetap bekerja di kanvas transparan.
- **Metalness** hanya dipakai logo emas (0.5). Plastik, es, kopi, dan susu bukan logam, jadi nilainya 0; bedanya ada di roughness.
