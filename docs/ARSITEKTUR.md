# Arsitektur

```
Browser ──/api──────► Laravel (8000) ──► database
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
| GET | `/api/store` | Info toko, daftar kurir, menu | 120 |
| POST | `/api/orders` | Membuat pesanan | 20 |
| GET | `/api/orders/{token}` | Melihat pesanan | 120 |
| POST | `/api/orders/{token}/claim-paid` | "Saya sudah bayar" | 20 |
| POST | `/api/orders/{token}/cancel` | Batal sebelum membayar | 20 |
| POST | `/api/orders/{token}/courier` | Kurir, driver, pelat, link tracking | 20 |

Kasir, dengan `Authorization: Bearer <token>` dari login. Token berlaku 16 jam.

| Metode | Alamat | Kegunaan |
| --- | --- | --- |
| POST | `/api/admin/login` | Masuk (5 percobaan per menit) |
| POST | `/api/admin/logout` | Keluar |
| GET | `/api/admin/orders` | Pesanan aktif, 20 terakhir selesai, uang tak cocok |
| POST | `/api/admin/orders/{id}/status` | Mengubah status |
| POST | `/api/admin/payments/{id}/resolve` | Menandai uang tak cocok sudah ditangani |
| PATCH | `/api/admin/products/{id}` | Mengubah harga atau stok |

Contoh membuat pesanan:

```json
{
  "customer_name": "Budi",
  "customer_phone": "081234567890",
  "fulfilment": "courier",
  "courier_code": "gosend",
  "note": null,
  "items": [{ "product_id": 1, "qty": 2, "addons": ["extra_shot", "oat_milk"] }]
}
```

Layanan Go: `GET /stream?ticket=...` untuk browser, `POST /internal/events` khusus Laravel, dan `GET /healthz`. Tiket dibuat Laravel, hanya berlaku untuk satu channel, dan habis dalam 6 jam.

## Database

Lokal memakai SQLite (`backend/database/database.sqlite`).

| Tabel | Isi |
| --- | --- |
| `products` | Menu, harga, stok, tambahan (`addons`), tampilan cup (`visual`) |
| `orders` | Pesanan, nominal unik, status, kode ambil, data kurir, `tracking_url` |
| `order_items` | Isi pesanan; `price` sudah termasuk tambahan |
| `payment_notifications` | Uang masuk dari webhook |
| `users` | Akun kasir |

## Susunan kode

**Backend**

| Lokasi | Isi |
| --- | --- |
| `config/kopiom.php` | Info toko, daftar kurir, batas waktu |
| `app/Services/OrderService.php` | Aturan pesanan dan pencocokan uang |
| `app/Services/QrisService.php` | Pembuatan QRIS |
| `app/Services/Realtime.php` | Tiket dan event ke Go |
| `routes/console.php` | `qris:check` dan `orders:expire` (tiap menit) |
| `database/seeders/DatabaseSeeder.php` | Menu, harga, dan tampilan cup |

**Frontend** (`frontend/src`, repo [kopiom-apps](https://github.com/alfatih724/kopiom-apps))

| Lokasi | Isi |
| --- | --- |
| `pages/` | Beranda, menu, checkout, pesanan, kasir |
| `three/liquid.ts` | Isi cup: lapisan, campuran, dan lelehan sirup |
| `three/Drink.tsx` | Cup, botol, logo, es, topping |
| `three/Stage.tsx` | Cahaya dan gerak cup |
| `lib/slots.ts` | Menentukan di mana cup 3D berdiri |
| `components/OrderStory.tsx` | Animasi 2D alur pemesanan |
| `lib/store.ts` | Keranjang, tersimpan di perangkat pelanggan |
| `index.css` | Warna merek, huruf, tombol |

Halaman menaruh `<CupSlot>` di tata letak biasa, lalu satu kanvas 3D membawa cup ke slot yang paling dekat ke tengah layar. Perangkat tanpa WebGL mendapat gambar cup datar. Pengguna yang mengaktifkan "kurangi gerakan" tidak mendapat animasi otomatis.

Warna merek: marun `#280b0b` dan krem `#f8dfb3`. Huruf: Archivo.
