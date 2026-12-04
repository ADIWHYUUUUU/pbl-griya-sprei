BEGIN;

LOCK TABLE public.produk, public.produk_variasi IN ACCESS EXCLUSIVE MODE;

-- Pertahankan ukuran dan harga lama meskipun spesifikasi pelengkap belum diketahui.
ALTER TABLE public.produk_variasi
    DROP CONSTRAINT produk_variasi_spesifikasi_valid,
    ADD CONSTRAINT produk_variasi_spesifikasi_valid CHECK (
        (jenis_variasi = 'SPREI' AND panjang_bedcover IS NULL AND lebar_bedcover IS NULL)
        OR
        (jenis_variasi IN ('BED_COVER', 'PAKET') AND isi_sarung IS NULL
            AND ((panjang_bedcover IS NULL) = (lebar_bedcover IS NULL)))
    );

WITH ukuran_katalog (panjang_kasur, panjang_bedcover, panjang_bedcover_paket) AS (
    VALUES (90, 150, 150), (100, 150, 150), (120, 150, 150),
           (140, 150, 150), (160, 200, 200), (180, 200, 225), (200, 225, 225)
), produk_lama AS (
    SELECT p.*, CASE p.kategori_produk::text
        WHEN 'SPREI' THEN 'SPREI'
        WHEN 'BED_COVER' THEN 'BED_COVER'
        WHEN 'SPREI_BED_COVER' THEN 'PAKET'
    END AS jenis_variasi
    FROM public.produk AS p
    WHERE p.panjang_standar IS NOT NULL AND p.lebar_standar IS NOT NULL
)
INSERT INTO public.produk_variasi (
    id_produk, jenis_variasi, panjang_kasur, lebar_kasur,
    panjang_bedcover, lebar_bedcover, isi_sarung, harga
)
SELECT p.id_produk, p.jenis_variasi, p.panjang_standar, p.lebar_standar,
    CASE p.jenis_variasi
        WHEN 'BED_COVER' THEN k.panjang_bedcover
        WHEN 'PAKET' THEN k.panjang_bedcover_paket
    END,
    CASE WHEN p.jenis_variasi <> 'SPREI' AND k.panjang_kasur IS NOT NULL THEN 240 END,
    CASE WHEN p.jenis_variasi = 'SPREI' AND k.panjang_kasur IS NOT NULL THEN
        CASE WHEN k.panjang_kasur >= 160 THEN 2 ELSE 1 END
    END,
    p.harga_dasar
FROM produk_lama AS p
LEFT JOIN ukuran_katalog AS k ON k.panjang_kasur = p.panjang_standar AND p.lebar_standar = 200
WHERE p.jenis_variasi IS NOT NULL
    AND NOT EXISTS (
        SELECT 1 FROM public.produk_variasi AS v
        WHERE v.id_produk = p.id_produk AND v.jenis_variasi = p.jenis_variasi
    );

UPDATE public.produk
SET panjang_sarung_bantal_standar = panjang_standar,
    lebar_sarung_bantal_standar = lebar_standar
WHERE kategori_produk::text IN ('SARUNG_BANTAL', 'SARUNG_BANTAL_GULING')
    AND panjang_sarung_bantal_standar IS NULL
    AND panjang_standar IS NOT NULL AND lebar_standar IS NOT NULL;

UPDATE public.produk
SET panjang_sarung_guling_standar = panjang_standar,
    lebar_sarung_guling_standar = lebar_standar
WHERE kategori_produk::text = 'SARUNG_GULING'
    AND panjang_sarung_guling_standar IS NULL
    AND panjang_standar IS NOT NULL AND lebar_standar IS NOT NULL;

ALTER TABLE public.produk
    DROP COLUMN panjang_standar,
    DROP COLUMN lebar_standar;

CREATE VIEW public.v_produk_ukuran_default
WITH (security_invoker = true) AS
SELECT p.*,
    COALESCE(v.panjang_kasur, p.panjang_sarung_bantal_standar, p.panjang_sarung_guling_standar) AS panjang_default,
    COALESCE(v.lebar_kasur, p.lebar_sarung_bantal_standar, p.lebar_sarung_guling_standar) AS lebar_default
FROM public.produk AS p
LEFT JOIN LATERAL (
    SELECT v.panjang_kasur, v.lebar_kasur
    FROM public.produk_variasi AS v
    WHERE v.id_produk = p.id_produk
        AND v.jenis_variasi = CASE p.kategori_produk::text
            WHEN 'SPREI' THEN 'SPREI'
            WHEN 'BED_COVER' THEN 'BED_COVER'
            WHEN 'SPREI_BED_COVER' THEN 'PAKET'
        END
    ORDER BY v.harga, v.panjang_kasur, v.lebar_kasur
    LIMIT 1
) AS v ON TRUE;

COMMIT;
