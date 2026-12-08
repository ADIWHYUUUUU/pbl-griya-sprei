-- 40_fase1_format_gambar_dan_invoice.sql
-- Sisa Fase 1 audit: D5 (format no_invoice) dan D6 (format gambar_produk).
-- Jalankan SETELAH 39_hapus_produk_28_30.sql.
-- Tidak ada data yang diubah/dihapus.
-- Bila ada baris yang melanggar, seluruh skrip batal.

BEGIN;

ALTER TABLE public.produk
    ADD CONSTRAINT produk_gambar_format_storage
    CHECK (gambar_produk LIKE 'supabase://%');

-- Menerima format lama (INV-YYYYMMDD-NNNN, pesanan #1, #3, #4, #8) dan format
-- aplikasi sekarang (INV-YYYYMMDD-KATEGORI-IDPRODUK-NNNN).
-- Sengaja tidak memakai NOT VALID untuk menolak format lama: constraint
-- NOT VALID tetap diperiksa saat UPDATE, sehingga status pesanan lama
-- tidak bisa diubah lagi.
ALTER TABLE public.pesanan
    ADD CONSTRAINT pesanan_no_invoice_format
    CHECK (no_invoice ~ '^INV-[0-9]{8}(-(SP|BC|SPBC|SB|SG|SBG)-[0-9]+)?-[0-9]{4,}$');

COMMIT;

-- VERIFIKASI: harus menghasilkan 2 baris
SELECT conname, convalidated FROM pg_constraint
WHERE conname IN ('produk_gambar_format_storage', 'pesanan_no_invoice_format');
