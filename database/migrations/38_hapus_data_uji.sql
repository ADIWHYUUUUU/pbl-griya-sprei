-- =====================================================================
-- 37_hapus_data_uji.sql
-- Menghapus data uji dan data tidak konsisten yang ditemukan pada audit.
-- Jalankan SETELAH 36_pembersihan_aman.sql.
--
-- PERINGATAN: penghapusan tidak bisa dibatalkan setelah COMMIT.
--   1. Backup dulu, dan uji di salinan (restore backup_db_pbl ke database baru).
--   2. Skrip ini belum pernah dijalankan (PostgreSQL tidak tersedia saat disusun).
-- Tiap DELETE punya pengaman (no_invoice / role / status) supaya tidak
-- menghapus baris lain bila id-nya ternyata berbeda di database tujuan.
-- =====================================================================

BEGIN;

-- ---------------------------------------------------------------------
-- 1. Pesanan #16 (DIPROSES) dan #17 (DIKIRIM): tanpa pembayaran terverifikasi,
--    invoice format lama GS-..., kemungkinan data uji.
--    Status diubah ke DIBATALKAN dulu agar trigger trg_update_produk_jumlah_terjual
--    mengurangi produk.jumlah_terjual (trigger tidak aktif untuk DELETE).
--    detail_pesanan ikut terhapus (ON DELETE CASCADE). Keduanya tidak punya
--    baris pembayaran, jadi tidak terhalang FK RESTRICT.
-- ---------------------------------------------------------------------
UPDATE public.pesanan
SET status_pesanan = 'DIBATALKAN'
WHERE id_pesanan IN (16, 17)
  AND no_invoice LIKE 'GS-%'
  AND status_pesanan IN ('DIPROSES', 'DIKIRIM')
  AND NOT EXISTS (SELECT 1 FROM public.pembayaran b WHERE b.id_pesanan = pesanan.id_pesanan);

DELETE FROM public.pesanan p
WHERE p.id_pesanan IN (16, 17)
  AND p.no_invoice LIKE 'GS-%'
  AND p.status_pesanan = 'DIBATALKAN'
  AND NOT EXISTS (SELECT 1 FROM public.pembayaran b WHERE b.id_pesanan = p.id_pesanan);

-- ---------------------------------------------------------------------
-- 2. Pesanan #2 (SELESAI, Gojek tanpa nomor kurir). PERHATIAN: ini pesanan
--    lama yang SUDAH DIBAYAR (430.000 terverifikasi, ditambah 1 pembayaran
--    ditolak) dan tidak punya detail. Pembayarannya ikut dihapus karena FK
--    pembayaran -> pesanan bersifat RESTRICT.
--    Jika ingin mempertahankannya, hapus atau beri komentar blok ini.
-- ---------------------------------------------------------------------
DELETE FROM public.pembayaran
WHERE id_pesanan = 2
  AND EXISTS (SELECT 1 FROM public.pesanan p
              WHERE p.id_pesanan = 2 AND p.no_invoice LIKE 'INV-%' AND p.status_pesanan = 'SELESAI');

DELETE FROM public.pesanan
WHERE id_pesanan = 2
  AND no_invoice LIKE 'INV-%'
  AND status_pesanan = 'SELESAI'
  AND NOT EXISTS (SELECT 1 FROM public.pembayaran b WHERE b.id_pesanan = pesanan.id_pesanan);

-- ---------------------------------------------------------------------
-- 3. Akun admin uji: Admin1 (11), Test Admin (12), testingadmin (13).
--    Ketiganya tidak punya pesanan. Token ingat-saya, status reset password,
--    dan keranjangnya ikut terhapus (ON DELETE CASCADE).
--    Akun "admin" (id 23, gmail.com) TIDAK dihapus karena belum jelas apakah
--    akun uji; tambahkan 23 ke daftar bila memang uji.
-- ---------------------------------------------------------------------
DELETE FROM public."user" u
WHERE u.id_user IN (11, 12, 13)
  AND u.role = 'ADMIN'
  AND NOT EXISTS (SELECT 1 FROM public.pesanan p WHERE p.id_user = u.id_user);

-- ---------------------------------------------------------------------
-- 4. TIDAK DILAKUKAN: produk #28, #29, #30
--    Ketiganya dipakai oleh 26 baris detail pesanan (termasuk pesanan aktif:
--    #28, #29 DIPROSES; #34, #47 DIKIRIM; #32, #35 MENUNGGU_PEMBAYARAN).
--    FK detail_pesanan -> produk adalah RESTRICT, jadi DELETE akan gagal,
--    dan memaksanya berarti menghapus pesanan-pesanan itu juga.
--    File gambarnya ada di public/uploads/produk/ (format lama, bukan rusak).
--
-- 5. TIDAK DILAKUKAN: 48 pesanan DIBATALKAN
--    Menghapus semuanya menyisakan sekitar 14 pesanan, di bawah "jumlah
--    memadai" untuk demo. Putuskan berapa yang dipertahankan, lalu pakai
--    pola ini (contoh: hapus yang dibatalkan dan tidak punya pembayaran,
--    dan lebih lama dari 30 hari). Pesanan DIBATALKAN tidak memengaruhi
--    jumlah_terjual, jadi aman dihapus langsung:
--
--    DELETE FROM public.pesanan p
--    WHERE p.status_pesanan = 'DIBATALKAN'
--      AND p.tanggal_pesan < now() - interval '30 days'
--      AND NOT EXISTS (SELECT 1 FROM public.pembayaran b WHERE b.id_pesanan = p.id_pesanan);
-- ---------------------------------------------------------------------

COMMIT;

-- =====================================================================
-- VERIFIKASI (jalankan setelah COMMIT)
-- =====================================================================
-- a. Harus 0 baris (pesanan #16, #17, #2 sudah hilang):
--    SELECT id_pesanan FROM public.pesanan WHERE id_pesanan IN (16, 17, 2);
-- b. Harus 0 baris (akun uji sudah hilang):
--    SELECT id_user, nama FROM public."user" WHERE id_user IN (11, 12, 13);
-- c. Harus 0 baris (jumlah_terjual tetap sinkron):
--    SELECT pr.id_produk, pr.jumlah_terjual, COALESCE(x.q, 0) AS seharusnya
--    FROM public.produk pr LEFT JOIN (
--        SELECT d.id_produk, SUM(d.jumlah) q FROM public.detail_pesanan d
--        JOIN public.pesanan p USING (id_pesanan)
--        WHERE p.status_pesanan IN ('DIPROSES', 'DIKIRIM', 'SELESAI') GROUP BY 1) x USING (id_produk)
--    WHERE pr.jumlah_terjual <> COALESCE(x.q, 0);
-- d. Harus 0 baris (tidak ada pesanan berjalan tanpa pembayaran terverifikasi):
--    SELECT p.id_pesanan FROM public.pesanan p
--    WHERE p.status_pesanan IN ('DIPROSES', 'DIKIRIM', 'SELESAI')
--      AND NOT EXISTS (SELECT 1 FROM public.pembayaran b
--                      WHERE b.id_pesanan = p.id_pesanan AND b.status_pembayaran = 'TERVERIFIKASI');
--    Catatan: pesanan lama #1, #3, #4 punya pembayaran terverifikasi tetapi tanpa
--    detail, jadi tidak muncul di sini, tetapi tetap muncul di query "tanpa detail".
