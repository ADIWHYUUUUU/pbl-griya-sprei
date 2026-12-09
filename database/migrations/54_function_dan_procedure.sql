-- 54_function_dan_procedure.sql
-- Kriteria dosen: minimal memakai function atau stored procedure.
-- Selain function trigger, migration ini menambah satu function yang dapat dipanggil langsung:
--   fn_laporan_penjualan_bulanan(tahun, bulan): ringkasan omzet bulanan dari pembayaran terverifikasi
-- Aplikasi PHP belum memanggilnya; dipakai untuk laporan lewat SQL.
-- Tidak mengubah tabel atau data. Aman dijalankan ulang (CREATE OR REPLACE).

BEGIN;

CREATE OR REPLACE FUNCTION public.fn_laporan_penjualan_bulanan(p_tahun integer, p_bulan integer)
RETURNS TABLE (jumlah_pesanan bigint, omzet numeric, rata_rata_per_pesanan numeric)
LANGUAGE plpgsql
STABLE
AS $fn$
BEGIN
    IF p_bulan NOT BETWEEN 1 AND 12 THEN
        RAISE EXCEPTION 'Bulan harus 1 sampai 12, diterima %.', p_bulan;
    END IF;

    RETURN QUERY
    SELECT COUNT(DISTINCT b.id_pesanan),
           COALESCE(SUM(b.nominal_transfer), 0),
           COALESCE(ROUND(SUM(b.nominal_transfer) / NULLIF(COUNT(DISTINCT b.id_pesanan), 0), 2), 0)
    FROM public.pembayaran b
    WHERE b.status_pembayaran = 'TERVERIFIKASI'
      AND date_trunc('month', b.tanggal_verifikasi AT TIME ZONE 'Asia/Jakarta')
          = make_date(p_tahun, p_bulan, 1)::timestamp;
END;
$fn$;

COMMIT;

-- CONTOH PEMANGGILAN
-- SELECT * FROM fn_laporan_penjualan_bulanan(2026, 12);
