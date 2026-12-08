BEGIN;

ALTER TABLE public.produk
    ADD COLUMN panjang_sarung_bantal_standar INTEGER,
    ADD COLUMN lebar_sarung_bantal_standar INTEGER,
    ADD COLUMN panjang_sarung_guling_standar INTEGER,
    ADD COLUMN lebar_sarung_guling_standar INTEGER,
    ADD CONSTRAINT produk_ukuran_bantal_guling_positif CHECK (
        (panjang_sarung_bantal_standar IS NULL OR panjang_sarung_bantal_standar > 0)
        AND (lebar_sarung_bantal_standar IS NULL OR lebar_sarung_bantal_standar > 0)
        AND (panjang_sarung_guling_standar IS NULL OR panjang_sarung_guling_standar > 0)
        AND (lebar_sarung_guling_standar IS NULL OR lebar_sarung_guling_standar > 0)
    ),
    ADD CONSTRAINT produk_ukuran_bantal_guling_berpasangan CHECK (
        ((panjang_sarung_bantal_standar IS NULL) = (lebar_sarung_bantal_standar IS NULL))
        AND ((panjang_sarung_guling_standar IS NULL) = (lebar_sarung_guling_standar IS NULL))
    );

ALTER TABLE public.detail_pesanan
    ADD COLUMN panjang_sarung_bantal INTEGER,
    ADD COLUMN lebar_sarung_bantal INTEGER,
    ADD COLUMN panjang_sarung_guling INTEGER,
    ADD COLUMN lebar_sarung_guling INTEGER;

COMMIT;
