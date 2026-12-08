BEGIN;

ALTER TABLE public.produk
    ALTER COLUMN panjang_standar DROP NOT NULL,
    ALTER COLUMN lebar_standar DROP NOT NULL;

-- Clear only redundant values on sets that already have both size pairs.
UPDATE public.produk
SET panjang_standar = NULL,
    lebar_standar = NULL
WHERE kategori_produk::text = 'SARUNG_BANTAL_GULING'
  AND panjang_sarung_guling_standar IS NOT NULL
  AND lebar_sarung_guling_standar IS NOT NULL
  AND panjang_standar = panjang_sarung_bantal_standar
  AND lebar_standar = lebar_sarung_bantal_standar;

COMMIT;
