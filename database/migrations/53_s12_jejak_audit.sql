-- 53_s12_jejak_audit.sql
-- S12 (audit): jejak audit. Sebelumnya tidak tercatat siapa admin yang menetapkan
-- harga/ongkir/diskon, siapa yang memverifikasi atau menolak pembayaran, dan kapan
-- status pesanan berubah.
--   * pesanan.diverifikasi_oleh      : admin yang menetapkan harga/ongkir/diskon
--   * pembayaran.diverifikasi_oleh   : admin yang memverifikasi/menolak pembayaran
--   * riwayat_status_pesanan         : satu baris untuk setiap perubahan status,
--                                      diisi otomatis oleh trigger
-- Jalankan BERSAMAAN dengan patch PHP S12.
--
-- Pelaku perubahan status dibaca dari setelan sesi 'siprei.id_user' yang dipasang
-- aplikasi di dalam transaksi (SELECT set_config('siprei.id_user', '<id>', true)).
-- Bila kosong (misalnya auto-cancel oleh cron) pelaku dicatat NULL = sistem.
-- Riwayat sebelum migration ini tidak diketahui; yang dicatat untuk pesanan lama
-- hanya baris awal "pesanan dibuat" (status awal selalu MENUNGGU_VERIFIKASI).

BEGIN;

-- 1. Siapa yang memverifikasi
ALTER TABLE public.pesanan
    ADD COLUMN diverifikasi_oleh INTEGER
        REFERENCES public."user" (id_user) ON DELETE RESTRICT;

ALTER TABLE public.pembayaran
    ADD COLUMN diverifikasi_oleh INTEGER
        REFERENCES public."user" (id_user) ON DELETE RESTRICT,
    ADD CONSTRAINT pembayaran_verifikator_setelah_diputuskan
        CHECK (diverifikasi_oleh IS NULL OR status_pembayaran <> 'MENUNGGU_VERIFIKASI');

CREATE INDEX idx_pesanan_diverifikasi_oleh ON public.pesanan (diverifikasi_oleh);
CREATE INDEX idx_pembayaran_diverifikasi_oleh ON public.pembayaran (diverifikasi_oleh);

-- 2. Riwayat status pesanan
CREATE TABLE public.riwayat_status_pesanan (
    id_riwayat   BIGSERIAL   PRIMARY KEY,
    id_pesanan   INTEGER     NOT NULL
        REFERENCES public.pesanan (id_pesanan) ON DELETE CASCADE,
    status_lama  public.status_pesanan_enum,
    status_baru  public.status_pesanan_enum NOT NULL,
    diubah_oleh  INTEGER
        REFERENCES public."user" (id_user) ON DELETE RESTRICT,
    diubah_pada  TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT riwayat_status_berubah
        CHECK (status_lama IS DISTINCT FROM status_baru)
);

CREATE INDEX idx_riwayat_status_pesanan
    ON public.riwayat_status_pesanan (id_pesanan, diubah_pada, id_riwayat);
CREATE INDEX idx_riwayat_status_diubah_oleh
    ON public.riwayat_status_pesanan (diubah_oleh);

-- 3. Trigger pencatat
CREATE FUNCTION public.catat_riwayat_status_pesanan()
RETURNS trigger
LANGUAGE plpgsql
AS $fn$
DECLARE
    v_pelaku INTEGER;
BEGIN
    IF TG_OP = 'INSERT' THEN
        INSERT INTO public.riwayat_status_pesanan (id_pesanan, status_lama, status_baru, diubah_oleh, diubah_pada)
        VALUES (NEW.id_pesanan, NULL, NEW.status_pesanan, NEW.id_user, NEW.tanggal_pesan);
    ELSE
        v_pelaku := NULLIF(current_setting('siprei.id_user', true), '')::integer;
        INSERT INTO public.riwayat_status_pesanan (id_pesanan, status_lama, status_baru, diubah_oleh)
        VALUES (NEW.id_pesanan, OLD.status_pesanan, NEW.status_pesanan, v_pelaku);
    END IF;
    RETURN NULL;
END;
$fn$;

CREATE TRIGGER trg_riwayat_status_dibuat
    AFTER INSERT ON public.pesanan
    FOR EACH ROW
    EXECUTE FUNCTION public.catat_riwayat_status_pesanan();

CREATE TRIGGER trg_riwayat_status_berubah
    AFTER UPDATE OF status_pesanan ON public.pesanan
    FOR EACH ROW
    WHEN (OLD.status_pesanan IS DISTINCT FROM NEW.status_pesanan)
    EXECUTE FUNCTION public.catat_riwayat_status_pesanan();

-- 4. Baris awal untuk pesanan yang sudah ada
INSERT INTO public.riwayat_status_pesanan (id_pesanan, status_lama, status_baru, diubah_oleh, diubah_pada)
SELECT id_pesanan, NULL, 'MENUNGGU_VERIFIKASI', id_user, tanggal_pesan
FROM public.pesanan
ORDER BY id_pesanan;

COMMIT;

-- VERIFIKASI 1: 2 trigger riwayat + 1 trigger rekening (dari migration 51)
SELECT tgname FROM pg_trigger
WHERE tgname IN ('trg_riwayat_status_dibuat', 'trg_riwayat_status_berubah');

-- VERIFIKASI 2: jumlah baris riwayat awal sama dengan jumlah pesanan
SELECT (SELECT COUNT(*) FROM public.riwayat_status_pesanan) AS riwayat,
       (SELECT COUNT(*) FROM public.pesanan) AS pesanan;
