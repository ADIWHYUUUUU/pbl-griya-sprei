-- 52_s8_invoice_atomik.sql
-- S8 (audit 3NF): no_invoice tidak lagi memuat kode kategori dan id produk dari item
-- pertama. Format tunggal dan atomik: INV-YYYYMMDD-NNNN (nomor urut per hari).
-- Kategori dan produk dibaca dari detail_pesanan, bukan dari nomor invoice.
-- Jalankan BERSAMAAN dengan patch PHP S8 (OrderModel::createInvoice).
--
-- Invoice lama ikut diseragamkan (bukan sekadar ditandai): tanggal pada invoice
-- dipertahankan, nomor urutnya disusun ulang berdasarkan id_pesanan. Constraint
-- NOT VALID sengaja tidak dipakai karena tetap diperiksa saat UPDATE, sehingga
-- status pesanan lama tidak bisa diubah (lihat catatan di migration 40).
-- Akibatnya nomor invoice lama BERUBAH; beri tahu pelanggan bila ada yang sudah
-- menyimpan nomor lama.

BEGIN;

-- 0. Semua invoice harus berawalan INV-YYYYMMDD dan tidak boleh kosong.
DO $cek$
DECLARE v_jumlah integer;
BEGIN
    SELECT COUNT(*) INTO v_jumlah
    FROM public.pesanan
    WHERE no_invoice IS NULL OR no_invoice !~ '^INV-[0-9]{8}';
    IF v_jumlah > 0 THEN
        RAISE EXCEPTION 'S8 dibatalkan: % pesanan punya no_invoice kosong atau tidak berawalan INV-YYYYMMDD.', v_jumlah;
    END IF;
END
$cek$;

ALTER TABLE public.pesanan DROP CONSTRAINT pesanan_no_invoice_format;

-- 1. Simpan tanggal dari invoice lama, lalu beri nomor sementara agar tidak
--    bentrok dengan UNIQUE saat nomor saling bertukar.
CREATE TEMP TABLE invoice_lama ON COMMIT DROP AS
SELECT id_pesanan,
       no_invoice AS no_invoice_lama,
       substring(no_invoice FROM '^INV-([0-9]{8})') AS tanggal
FROM public.pesanan;

UPDATE public.pesanan SET no_invoice = 'TMP-' || id_pesanan::text;

-- 2. Nomor urut baru per tanggal, mengikuti urutan id_pesanan.
UPDATE public.pesanan p
SET no_invoice = 'INV-' || n.tanggal || '-' || lpad(n.urut::text, 4, '0')
FROM (
    SELECT id_pesanan, tanggal,
           row_number() OVER (PARTITION BY tanggal ORDER BY id_pesanan) AS urut
    FROM invoice_lama
) n
WHERE p.id_pesanan = n.id_pesanan;

-- 3. Format baru berlaku untuk SEMUA baris (sudah bersih, jadi tanpa NOT VALID).
ALTER TABLE public.pesanan
    ALTER COLUMN no_invoice SET NOT NULL,
    ADD CONSTRAINT pesanan_no_invoice_format
        CHECK (no_invoice ~ '^INV-[0-9]{8}-[0-9]{4,}$');

-- Tabel pemetaan lama -> baru untuk catatan (hanya tampil saat skrip dijalankan).
SELECT l.no_invoice_lama, p.no_invoice AS no_invoice_baru, p.id_pesanan
FROM invoice_lama l
JOIN public.pesanan p ON p.id_pesanan = l.id_pesanan
ORDER BY p.id_pesanan;

COMMIT;

-- VERIFIKASI: harus 0 baris (tidak ada invoice di luar format baru)
SELECT id_pesanan, no_invoice FROM public.pesanan
WHERE no_invoice !~ '^INV-[0-9]{8}-[0-9]{4,}$';
-- VERIFIKASI: harus 0 baris (tidak ada nomor ganda)
SELECT no_invoice, COUNT(*) FROM public.pesanan GROUP BY 1 HAVING COUNT(*) > 1;
