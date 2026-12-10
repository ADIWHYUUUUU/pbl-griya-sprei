-- 54_function_buat_no_invoice.sql
-- Kriteria dosen: minimal memakai function atau stored procedure.
-- Function fn_buat_no_invoice() membuat nomor invoice berikutnya (INV-YYYYMMDD-NNNN,
-- urut per hari menurut WIB). Dipanggil aplikasi pada setiap checkout oleh
-- OrderModel::createInvoice(), menggantikan perhitungan nomor di PHP (S8).
-- Dikunci per hari dengan advisory lock transaksi, jadi harus dipanggil di dalam
-- transaksi checkout; dua checkout bersamaan tidak mendapat nomor yang sama.
-- Jalankan BERSAMAAN dengan patch PHP (OrderModel). Tidak mengubah tabel atau data.
-- Aman dijalankan ulang. Baris DROP di bawah membersihkan percobaan function laporan
-- (fn_laporan_penjualan_bulanan) bila pernah dibuat.

BEGIN;

DROP FUNCTION IF EXISTS public.fn_laporan_penjualan_bulanan(integer, integer);

CREATE OR REPLACE FUNCTION public.fn_buat_no_invoice()
RETURNS character varying
LANGUAGE plpgsql
AS $fn$
DECLARE
    v_tanggal text := to_char(now() AT TIME ZONE 'Asia/Jakarta', 'YYYYMMDD');
    v_urut    integer;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtext('invoice-' || v_tanggal));

    SELECT COALESCE(MAX(substring(no_invoice FROM '([0-9]+)$')::integer), 0) + 1
    INTO v_urut
    FROM public.pesanan
    WHERE no_invoice LIKE 'INV-' || v_tanggal || '-%';

    RETURN 'INV-' || v_tanggal || '-' || lpad(v_urut::text, 4, '0');
END;
$fn$;

COMMIT;

-- CONTOH PEMANGGILAN (di dalam transaksi checkout)
-- SELECT fn_buat_no_invoice();
