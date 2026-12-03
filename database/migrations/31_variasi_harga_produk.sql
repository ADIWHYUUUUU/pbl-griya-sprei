ALTER TABLE public.produk
    ADD COLUMN IF NOT EXISTS tambahan_set_sarung_harga NUMERIC(12, 2) NOT NULL DEFAULT 0;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'produk_tambahan_set_sarung_harga_nonnegative'
          AND conrelid = 'public.produk'::regclass
    ) THEN
        ALTER TABLE public.produk
            ADD CONSTRAINT produk_tambahan_set_sarung_harga_nonnegative
            CHECK (tambahan_set_sarung_harga >= 0);
    END IF;
END
$$;

CREATE TABLE IF NOT EXISTS public.produk_variasi (
    id_variasi BIGSERIAL PRIMARY KEY,
    id_produk INTEGER NOT NULL REFERENCES public.produk(id_produk) ON DELETE CASCADE,
    jenis_variasi VARCHAR(20) NOT NULL
        CHECK (jenis_variasi IN ('SPREI', 'BED_COVER', 'PAKET')),
    panjang_kasur INTEGER NOT NULL CHECK (panjang_kasur > 0),
    lebar_kasur INTEGER NOT NULL CHECK (lebar_kasur > 0),
    panjang_bedcover INTEGER CHECK (panjang_bedcover > 0),
    lebar_bedcover INTEGER CHECK (lebar_bedcover > 0),
    isi_sarung SMALLINT CHECK (isi_sarung IN (1, 2)),
    harga NUMERIC(12, 2) NOT NULL CHECK (harga > 0),
    CONSTRAINT produk_variasi_spesifikasi_valid CHECK (
        (
            jenis_variasi = 'SPREI'
            AND panjang_bedcover IS NULL
            AND lebar_bedcover IS NULL
            AND isi_sarung IS NOT NULL
        )
        OR (
            jenis_variasi IN ('BED_COVER', 'PAKET')
            AND panjang_bedcover IS NOT NULL
            AND lebar_bedcover IS NOT NULL
            AND isi_sarung IS NULL
        )
    ),
    CONSTRAINT produk_variasi_ukuran_unik
        UNIQUE (id_produk, jenis_variasi, panjang_kasur, lebar_kasur)
);

CREATE INDEX IF NOT EXISTS produk_variasi_id_produk_idx
    ON public.produk_variasi (id_produk);
