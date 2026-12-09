-- 49_fase4b_status_dan_autocancel.sql
-- Fase 4B bagian 1 (K2 dan K4).
--   K2: logika auto-cancel hanya satu, yaitu OrderModel::autoCancelExpiredOrders()
--       di PHP (sesuai README). Fungsi SQL yang menduplikasinya dihapus.
--   K4: pengaman di database untuk perpindahan status pesanan.

BEGIN;

-- K2
DROP FUNCTION IF EXISTS public.auto_cancel_expired_orders();

-- K4: pesanan berstatus final tidak boleh diubah, dan status diproses/dikirim/selesai
-- hanya boleh bila ada pembayaran TERVERIFIKASI.
CREATE OR REPLACE FUNCTION public.validasi_status_pesanan()
RETURNS trigger
LANGUAGE plpgsql
AS $validasi$
BEGIN
    IF OLD.status_pesanan::text IN ('SELESAI', 'DIBATALKAN') THEN
        RAISE EXCEPTION 'Pesanan % sudah berstatus final (%) dan tidak dapat diubah.',
            OLD.id_pesanan, OLD.status_pesanan;
    END IF;

    IF NEW.status_pesanan::text IN ('DIPROSES', 'DIKIRIM', 'SELESAI')
       AND NOT EXISTS (
            SELECT 1 FROM public.pembayaran b
            WHERE b.id_pesanan = NEW.id_pesanan
              AND b.status_pembayaran::text = 'TERVERIFIKASI'
       ) THEN
        RAISE EXCEPTION 'Pesanan % belum memiliki pembayaran terverifikasi.', NEW.id_pesanan;
    END IF;

    RETURN NEW;
END;
$validasi$;

DROP TRIGGER IF EXISTS trg_validasi_status_pesanan ON public.pesanan;
CREATE TRIGGER trg_validasi_status_pesanan
    BEFORE UPDATE OF status_pesanan ON public.pesanan
    FOR EACH ROW
    WHEN (OLD.status_pesanan IS DISTINCT FROM NEW.status_pesanan)
    EXECUTE FUNCTION public.validasi_status_pesanan();

COMMIT;

-- VERIFIKASI: fungsi lama hilang (0 baris), trigger baru dan trigger terlaris ada (2 baris)
SELECT proname FROM pg_proc WHERE proname = 'auto_cancel_expired_orders';
SELECT tgname FROM pg_trigger
WHERE tgname IN ('trg_validasi_status_pesanan', 'trg_update_produk_jumlah_terjual');
