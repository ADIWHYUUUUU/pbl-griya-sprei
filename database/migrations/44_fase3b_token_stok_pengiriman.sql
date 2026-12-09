-- 44_fase3b_token_stok_pengiriman.sql
-- Fase 3 langkah 7 (S4, S5, S6). Jalankan BERSAMAAN dengan patch PHP 3B.
--
-- SEBELUM menjalankan: admin dari .env tidak dipakai lagi. Bila Anda login
-- memakai akun .env dan emailnya belum ada di tabel "user", tambahkan dulu
-- (isi sendiri dari file .env, jangan di-commit):
--
-- INSERT INTO public."user" (nama, email, password, no_hp, role)
-- VALUES ('Admin', '<ADMIN_EMAIL>', '<ADMIN_PASSWORD_HASH>', '<NO_HP>', 'ADMIN');

BEGIN;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM public."user" WHERE role = 'ADMIN') THEN
        RAISE EXCEPTION 'Tidak ada akun ADMIN di tabel user.';
    END IF;
END $$;

-- S4: hapus dependensi transitif di remember_me_tokens
DELETE FROM public.remember_me_tokens WHERE id_user IS NULL;
ALTER TABLE public.remember_me_tokens
    DROP CONSTRAINT IF EXISTS remember_me_tokens_check;
ALTER TABLE public.remember_me_tokens
    ALTER COLUMN id_user SET NOT NULL,
    DROP COLUMN role,
    DROP COLUMN account_email,
    DROP COLUMN account_name;

-- S5: kolom stok sudah tidak dipakai (nilai lama ikut hilang)
ALTER TABLE public.produk DROP COLUMN stok;

-- S6: pesanan terkirim wajib punya nomor resi atau nomor kurir
ALTER TABLE public.pesanan
    ADD CONSTRAINT pesanan_pelacakan_wajib_saat_dikirim CHECK (
        status_pesanan NOT IN ('DIKIRIM', 'SELESAI')
        OR COALESCE(NULLIF(BTRIM(nomor_resi), ''),
                    NULLIF(BTRIM(nomor_telepon_kurir), '')) IS NOT NULL
    );

COMMIT;

-- VERIFIKASI: 8 kolom token, tanpa role/account_email/account_name
SELECT column_name, is_nullable FROM information_schema.columns
WHERE table_schema = 'public' AND table_name = 'remember_me_tokens'
ORDER BY ordinal_position;
