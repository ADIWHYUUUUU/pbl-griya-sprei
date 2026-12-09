-- 51_s7_rekening_pengirim.sql
-- S7 (audit 3NF): nama_pemilik_pengirim dan nomor_rekening_pengirim tidak lagi
-- disimpan di tabel pembayaran. Keduanya dipindah ke tabel baru rekening_pengirim,
-- dan pembayaran hanya menyimpan kuncinya (id_rekening_pengirim).
--
-- Aturan bisnis (keputusan 2026-12-09):
--   * nama pemilik rekening WAJIB diisi pada pembayaran baru
--   * nomor rekening OPSIONAL
-- Jalankan BERSAMAAN dengan patch PHP S7 (PaymentModel, PaymentController, view).
-- Data lama: pembayaran yang tidak punya nama pengirim tetap id_rekening_pengirim = NULL
-- (tidak ada nama yang bisa dikarang). Hanya pembayaran BARU yang diwajibkan.
-- Seluruh skrip batal bila ada baris yang tidak bisa dipindahkan dengan benar.

BEGIN;

-- 0. Pemeriksaan awal: nomor rekening tanpa nama tidak dapat dipindahkan
--    (kolom nama_pemilik di tabel baru NOT NULL).
DO $cek$
DECLARE v_jumlah integer;
BEGIN
    SELECT COUNT(*) INTO v_jumlah
    FROM public.pembayaran
    WHERE NULLIF(btrim(nama_pemilik_pengirim), '') IS NULL
      AND NULLIF(regexp_replace(COALESCE(nomor_rekening_pengirim, ''), '[^0-9]', '', 'g'), '') IS NOT NULL;
    IF v_jumlah > 0 THEN
        RAISE EXCEPTION 'S7 dibatalkan: % pembayaran punya nomor rekening tetapi tanpa nama pemilik. Lengkapi atau kosongkan nomornya dulu.', v_jumlah;
    END IF;
END
$cek$;

-- 1. Tabel baru. Satu baris = satu rekening milik satu pelanggan.
CREATE TABLE public.rekening_pengirim (
    id_rekening    SERIAL       PRIMARY KEY,
    id_user        INTEGER      NOT NULL
        REFERENCES public."user" (id_user) ON DELETE RESTRICT,
    nama_pemilik   VARCHAR(100) NOT NULL,
    nomor_rekening VARCHAR(50),
    dibuat_pada    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CONSTRAINT rekening_pengirim_nama_tidak_kosong
        CHECK (btrim(nama_pemilik) <> ''),
    CONSTRAINT rekening_pengirim_nomor_angka
        CHECK (nomor_rekening IS NULL OR nomor_rekening ~ '^[0-9]{3,50}$'),
    -- Rekening yang sama milik pelanggan yang sama dipakai ulang, bukan digandakan.
    CONSTRAINT rekening_pengirim_unik
        UNIQUE NULLS NOT DISTINCT (id_user, nama_pemilik, nomor_rekening)
);

-- 2. Pindahkan data lama (nomor dinormalkan menjadi angka saja).
INSERT INTO public.rekening_pengirim (id_user, nama_pemilik, nomor_rekening)
SELECT DISTINCT
       p.id_user,
       btrim(b.nama_pemilik_pengirim),
       NULLIF(regexp_replace(COALESCE(b.nomor_rekening_pengirim, ''), '[^0-9]', '', 'g'), '')
FROM public.pembayaran b
JOIN public.pesanan p ON p.id_pesanan = b.id_pesanan
WHERE NULLIF(btrim(b.nama_pemilik_pengirim), '') IS NOT NULL;

-- 3. Kunci tamu di pembayaran + sambungkan baris lama.
ALTER TABLE public.pembayaran
    ADD COLUMN id_rekening_pengirim INTEGER
        REFERENCES public.rekening_pengirim (id_rekening) ON DELETE RESTRICT;

UPDATE public.pembayaran b
SET id_rekening_pengirim = r.id_rekening
FROM public.pesanan p, public.rekening_pengirim r
WHERE p.id_pesanan = b.id_pesanan
  AND r.id_user = p.id_user
  AND r.nama_pemilik = btrim(b.nama_pemilik_pengirim)
  AND r.nomor_rekening IS NOT DISTINCT FROM
      NULLIF(regexp_replace(COALESCE(b.nomor_rekening_pengirim, ''), '[^0-9]', '', 'g'), '');

-- 4. Pastikan tidak ada nama yang tertinggal tanpa sambungan, baru kolom lama dibuang.
DO $cek$
DECLARE v_jumlah integer;
BEGIN
    SELECT COUNT(*) INTO v_jumlah
    FROM public.pembayaran
    WHERE NULLIF(btrim(nama_pemilik_pengirim), '') IS NOT NULL
      AND id_rekening_pengirim IS NULL;
    IF v_jumlah > 0 THEN
        RAISE EXCEPTION 'S7 dibatalkan: % pembayaran gagal disambungkan ke rekening_pengirim.', v_jumlah;
    END IF;
END
$cek$;

ALTER TABLE public.pembayaran
    DROP COLUMN nama_pemilik_pengirim,
    DROP COLUMN nomor_rekening_pengirim;

CREATE INDEX idx_pembayaran_rekening ON public.pembayaran (id_rekening_pengirim);
CREATE INDEX idx_rekening_pengirim_user ON public.rekening_pengirim (id_user);

-- 5. Pembayaran BARU wajib punya rekening pengirim (berarti nama pemilik wajib),
--    dan rekening itu harus milik pelanggan pemilik pesanan.
--    Berupa trigger INSERT (bukan CHECK) supaya pembayaran lama yang tanpa nama
--    tetap bisa diproses/diubah statusnya.
CREATE FUNCTION public.wajib_rekening_pengirim()
RETURNS trigger
LANGUAGE plpgsql
AS $fn$
BEGIN
    IF NEW.id_rekening_pengirim IS NULL THEN
        RAISE EXCEPTION 'Pembayaran baru wajib mencatat nama pemilik rekening pengirim.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM public.rekening_pengirim r
        JOIN public.pesanan p ON p.id_user = r.id_user
        WHERE r.id_rekening = NEW.id_rekening_pengirim
          AND p.id_pesanan = NEW.id_pesanan
    ) THEN
        RAISE EXCEPTION 'Rekening pengirim bukan milik pelanggan pemilik pesanan %.', NEW.id_pesanan;
    END IF;

    RETURN NEW;
END;
$fn$;

CREATE TRIGGER trg_pembayaran_wajib_rekening
    BEFORE INSERT ON public.pembayaran
    FOR EACH ROW
    EXECUTE FUNCTION public.wajib_rekening_pengirim();

COMMIT;

-- VERIFIKASI 1: kolom lama hilang (0 baris), kolom baru ada (1 baris)
SELECT column_name FROM information_schema.columns
WHERE table_schema = 'public' AND table_name = 'pembayaran'
  AND column_name IN ('nama_pemilik_pengirim', 'nomor_rekening_pengirim');
SELECT column_name FROM information_schema.columns
WHERE table_schema = 'public' AND table_name = 'pembayaran'
  AND column_name = 'id_rekening_pengirim';

-- VERIFIKASI 2: isi rekening_pengirim dan sambungannya
SELECT r.id_rekening, r.id_user, r.nama_pemilik, r.nomor_rekening,
       COUNT(b.id_pembayaran) AS jumlah_pembayaran
FROM public.rekening_pengirim r
LEFT JOIN public.pembayaran b ON b.id_rekening_pengirim = r.id_rekening
GROUP BY r.id_rekening ORDER BY r.id_rekening;
