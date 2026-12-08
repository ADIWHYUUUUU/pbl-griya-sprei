-- 41_fase2_samakan_skema.sql
-- Fase 2 audit: menyamakan hasil migration dengan skema database live.
-- Aman dijalankan di database live (sebagian besar tidak mengubah apa pun)
-- maupun di database baru yang dibangun dari migration 01-40.

BEGIN;

-- 1. pesanan.tagihan_pokok: NOT NULL DEFAULT 0
UPDATE public.pesanan SET tagihan_pokok = 0 WHERE tagihan_pokok IS NULL;
ALTER TABLE public.pesanan
    ALTER COLUMN tagihan_pokok SET DEFAULT 0,
    ALTER COLUMN tagihan_pokok SET NOT NULL;

-- 2. Tanggal verifikasi: nullable, tanpa default
ALTER TABLE public.pesanan
    ALTER COLUMN tanggal_verifikasi_admin DROP NOT NULL,
    ALTER COLUMN tanggal_verifikasi_admin DROP DEFAULT;
ALTER TABLE public.pembayaran
    ALTER COLUMN tanggal_verifikasi DROP NOT NULL,
    ALTER COLUMN tanggal_verifikasi DROP DEFAULT;

-- 3. pembayaran.bukti_ukuran: INTEGER
ALTER TABLE public.pembayaran ALTER COLUMN bukti_ukuran TYPE INTEGER;

-- 4. password_reset_state: PK id_password_reset, id_user UNIQUE
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = 'public'
                     AND table_name = 'password_reset_state'
                     AND column_name = 'id_password_reset') THEN
        ALTER TABLE public.password_reset_state
            DROP CONSTRAINT password_reset_state_pkey,
            ADD COLUMN id_password_reset BIGINT GENERATED ALWAYS AS IDENTITY,
            ADD CONSTRAINT password_reset_state_pkey PRIMARY KEY (id_password_reset),
            ADD CONSTRAINT password_reset_state_id_user_key UNIQUE (id_user);
    END IF;
END $$;

-- 5. kategori_produk_enum: buang label SARUNG_BANTAL dan SARUNG_GULING
--    yang tidak ada di live. Gagal (dan batal) bila ada data yang memakainya.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_enum
               WHERE enumtypid = 'public.kategori_produk_enum'::regtype
                 AND enumlabel IN ('SARUNG_BANTAL', 'SARUNG_GULING')) THEN
        ALTER TYPE public.kategori_produk_enum RENAME TO kategori_produk_enum_lama;
        CREATE TYPE public.kategori_produk_enum AS ENUM
            ('SPREI', 'BED_COVER', 'SARUNG_BANTAL_GULING', 'SPREI_BED_COVER');
        ALTER TABLE public.produk
            ALTER COLUMN kategori_produk TYPE public.kategori_produk_enum
            USING kategori_produk::text::public.kategori_produk_enum;
        DROP TYPE public.kategori_produk_enum_lama;
    END IF;
END $$;

-- 6. Index yang ada di live tetapi tidak tercatat di migration
CREATE INDEX IF NOT EXISTS idx_pembayaran_status ON public.pembayaran (status_pembayaran);
CREATE INDEX IF NOT EXISTS idx_pesanan_status    ON public.pesanan (status_pesanan);
-- Redundan dengan idx_pembayaran_latest_by_order
DROP INDEX IF EXISTS public.idx_pembayaran_pesanan;

COMMIT;

-- VERIFIKASI
SELECT table_name, column_name, data_type, is_nullable, column_default
FROM information_schema.columns
WHERE table_schema = 'public'
  AND (table_name, column_name) IN (
      ('pesanan', 'tagihan_pokok'), ('pesanan', 'tanggal_verifikasi_admin'),
      ('pembayaran', 'tanggal_verifikasi'), ('pembayaran', 'bukti_ukuran'),
      ('password_reset_state', 'id_password_reset'))
ORDER BY 1, 2;
