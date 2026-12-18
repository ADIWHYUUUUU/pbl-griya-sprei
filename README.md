# Session Storage on Vercel

PHP's default file-backed sessions are local to one server instance. For Vercel,
set `SESSION_DRIVER=database` in the project environment variables and run
`database/migrations/58_database_sessions.sql` against the same PostgreSQL
database used by the application. This lets requests handled by different
serverless instances share the login session. When `SESSION_DRIVER` is unset,
Vercel automatically uses database sessions; local development defaults to
PHP file sessions.

# Reset Password Customer

Fitur reset password customer memakai OTP 6 digit melalui Brevo. Informasi OTP/reset disimpan pada tabel `password_reset_state`, terpisah dari tabel `"user"`. Pembatasan IP disimpan di file lokal `storage/password-reset-<hash>.json` (tanpa alamat IP mentah).

## Konfigurasi Brevo

Aplikasi memuat `.env` di root proyek melalui `app/config/database.php`. Isi nilai berikut di file `.env` lokal, yang diabaikan Git:

```dotenv
BREVO_API_KEY=
BREVO_SENDER_EMAIL=
BREVO_SENDER_NAME=
PASSWORD_RESET_OTP_SECRET=
```

`BREVO_SENDER_EMAIL` harus merupakan alamat pengirim terverifikasi di Brevo. Buat secret acak minimal 32 karakter dengan:

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Salin hasilnya ke `PASSWORD_RESET_OTP_SECRET`. Aktifkan ekstensi PHP cURL. Aplikasi mengirim melalui `https://api.brevo.com/v3/smtp/email`, timeout 10 detik. Diagnostik pengiriman ditulis ke error log tanpa API key, OTP, atau password.

## Migration PostgreSQL

Untuk database baru, jalankan migration 15 terlebih dahulu, lalu migration 21. Untuk database yang sebelumnya sudah menjalankan migration 15, jalankan migration 21. Migration 21 memindahkan kolom OTP/reset yang ditambahkan migration 15 ke tabel `password_reset_state`, lalu menghapus kolom-kolom tersebut dari `"user"`.

```powershell
psql -h localhost -p 5432 -U postgres -d pbl_siprei -f database/migrations/21_password_reset_state_table.sql
```

Atau buka file `database/migrations/21_password_reset_state_table.sql` di pgAdmin Query Tool pada database aplikasi dan jalankan.

Login persisten **Ingat saya** untuk customer dan admin memerlukan migration `27_remember_me_tokens.sql`. Token berlaku selama 7 hari, disimpan dalam bentuk hash di database, dan dicabut saat logout atau reset password.

```powershell
psql -h localhost -p 5432 -U postgres -d pbl_siprei -f database/migrations/27_remember_me_tokens.sql
```

Jalankan migration tersebut pada database aplikasi sebelum menggunakan fitur **Ingat saya**.

Form admin produk yang baru memerlukan kategori set sarung dan paket pada enum PostgreSQL,
serta kolom biaya set sarung dan tabel harga per ukuran. Jalankan migration berikut pada
database yang dikonfigurasi di `.env`. Migration ini mempertahankan baris produk dan harga
yang sudah ada.

```powershell
psql -f database/migrations/13_kategori_produk_lainnya.sql
psql -f database/migrations/30_kategori_produk_paket_sprei_bedcover.sql
psql -f database/migrations/31_variasi_harga_produk.sql
psql -f database/migrations/32_normalisasi_ukuran_produk.sql
psql -f database/migrations/33_nonaktifkan_stok_pesanan.sql
psql -f database/migrations/34_hapus_view_produk_ukuran_default.sql
psql -f database/migrations/35_produk_terlaris_trigger.sql
psql -f database/migrations/36_hapus_kolom_stok_dipotong.sql
```

Untuk menyamakan perhitungan total pada laporan penjualan dan menampilkan ukuran sarung,
jalankan migration `37_konsistensi_laporan_penjualan.sql` setelah migration sebelumnya.

Atur koneksi `psql` dengan `PGHOST`, `PGPORT`, `PGDATABASE`, dan `PGUSER` sesuai
`DB_HOST`, `DB_PORT`, `DB_NAME`, dan `DB_USER` di `.env`, atau jalankan file SQL
tersebut di editor SQL pada database yang sama. Katalog membaca `public.produk`.
Jika tabel kosong padahal sebelumnya berisi data, pulihkan baris produk dari backup
database asal dengan ID aslinya agar referensi pesanan tetap cocok.

## Uji di Laragon

1. Jalankan Apache dan PostgreSQL di Laragon, isi konfigurasi Brevo, jalankan migration, lalu buka `http://localhost/?page=customer-login`.
2. Klik **Lupa password?**. Masukkan email customer, lalu **Kirim kode**. Halaman OTP menampilkan pesan yang sama untuk email terdaftar/tidak terdaftar: “Jika email terdaftar, kode verifikasi akan dikirim.”
3. Pada akun terdaftar, periksa inbox, masukkan kode 6 digit, lalu klik **Verifikasi**. Kode salah ditolak; setelah 5 percobaan kode gugur. Kode berlaku 10 menit.
4. Untuk menguji kedaluwarsa tanpa menunggu, setelah meminta kode jalankan di pgAdmin:

   ```sql
   UPDATE password_reset_state AS reset
   SET password_reset_otp_expires_at = CURRENT_TIMESTAMP - INTERVAL '1 minute'
   FROM "user" AS account
   WHERE account.id_user = reset.id_user
     AND account.email = 'email-customer-anda';
   ```

5. Untuk menguji kode lama, tunggu minimal 60 detik hingga tombol **Kirim ulang kode** aktif, minta kode baru, lalu pastikan kode lama ditolak dan kode terbaru diterima.
6. Akses langsung `http://localhost/?page=customer-password-reset` tanpa verifikasi harus dialihkan kembali ke form lupa password. Setelah OTP benar, buat password baru dan konfirmasi.
7. Login kembali dari halaman login menggunakan password baru. Hash yang disimpan kompatibel dengan `password_verify()` yang sudah dipakai.

Pengiriman email nyata belum teruji sampai API key Brevo dan alamat pengirim terverifikasi diisi pada `.env`.

## Auto-cancel pesanan kedaluwarsa (tanpa pg_cron)

Aplikasi menjalankan auto-cancel dari PHP saat halaman pesanan customer atau halaman pesanan/admin tertentu dibuka. Logika pembatalannya ada di `OrderModel::autoCancelExpiredOrders()` dan tidak memerlukan ekstensi `pg_cron` atau fungsi database `public.auto_cancel_expired_orders()`.

Tanpa scheduler, pesanan yang sudah kedaluwarsa baru dibatalkan saat ada request ke halaman-halaman tersebut. Jadi waktu 48 jam adalah batas kedaluwarsa, bukan jaminan perubahan status tepat pada detik itu.

Untuk pembatalan berkala walaupun tidak ada pengguna yang membuka aplikasi, jadwalkan script PHP ini di scheduler hosting (misalnya cron di Linux atau Task Scheduler di Windows), idealnya setiap lima menit:

```powershell
php scripts/auto_cancel_orders.php
```

Script bisa dijalankan manual dari root proyek untuk menguji atau membatalkan pesanan kedaluwarsa saat itu juga. Script dan pemanggilan dari halaman menggunakan logika PHP yang sama.

Aturan pembatalan:

- `MENUNGGU_VERIFIKASI`: dibatalkan setelah 48 jam sejak `tanggal_pesan`.
- `MENUNGGU_PEMBAYARAN`: dibatalkan setelah 48 jam sejak `tanggal_verifikasi_admin`; bila pembayaran terakhir ditolak, hitungan 48 jam dimulai ulang dari `tanggal_verifikasi` pembayaran yang ditolak.
- Pesanan dengan pembayaran berstatus `MENUNGGU_VERIFIKASI` atau `TERVERIFIKASI` tidak dibatalkan.
- Status selain `MENUNGGU_VERIFIKASI` dan `MENUNGGU_PEMBAYARAN` tidak disentuh.
- Data pesanan dan riwayat pembayaran tidak dihapus.

### Konsistensi waktu

Kolom waktu pesanan dan pembayaran memakai `TIMESTAMP WITHOUT TIME ZONE` dan aplikasi menganggap nilainya UTC. `app/config/database.php` mengatur zona waktu setiap koneksi PostgreSQL ke UTC, dan pengecekan auto-cancel PHP membandingkan batas waktu terhadap UTC secara eksplisit.

## Supabase Storage

Upload baru untuk gambar produk dan bukti pembayaran disimpan di Supabase Storage. Buat bucket `produk` dengan akses **public** dan bucket `bukti-pembayaran` dengan akses **private** di dashboard Supabase. Konfigurasikan URL project dan secret key server-side di `.env`:

```dotenv
SUPABASE_URL=https://<project-ref>.supabase.co
SUPABASE_SECRET_KEY=
SUPABASE_PRODUCT_BUCKET=produk
SUPABASE_PAYMENT_BUCKET=bukti-pembayaran
```

Jangan masukkan secret key ke kode browser atau commit ke Git. Bukti pembayaran private ditampilkan ke Admin melalui signed URL yang berlaku lima menit. Nilai gambar yang sudah tersimpan lokal tetap didukung; upload baru memakai Supabase.

## Alamat Default Checkout

Alamat pengiriman pada checkout disimpan sebagai alamat default akun setelah pesanan berhasil dibuat. Untuk database yang sudah ada, jalankan `database/migrations/18_user_shipping_address.sql` satu kali melalui pgAdmin atau `psql`.

## Harga Produk dan Ukuran

Lebar standar dan harga produk dibaca langsung dari kolom `lebar_standar` dan `harga_dasar` pada tabel `produk`. Ukuran custom tetap dikonfirmasi Admin.

Untuk database yang sudah ada, jalankan `database/migrations/19_enum_jenis_kain_dan_tipe_ukuran.sql` satu kali. Migration ini memastikan `produk.jenis_kain` dan `detail_pesanan.tipe_ukuran` memakai enum yang sudah dipakai aplikasi; tidak menambah kolom dan tidak mengubah dimensi angka.
