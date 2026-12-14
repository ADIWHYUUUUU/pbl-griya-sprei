-- 55_hapus_status_pelunasan_enum.sql
-- Menghapus tipe enum status_pelunasan_enum (BELUM_LUNAS, LUNAS).
-- Hasil pemeriksaan: tidak dipakai kolom mana pun, tidak disebut function atau view,
-- dan tidak dirujuk kode PHP maupun migration 01 sampai 54 (sisa skema lama di database live).
-- DROP TYPE tanpa CASCADE: bila ternyata masih ada yang bergantung, skrip gagal dan
-- tidak ada yang berubah. Aman dijalankan ulang (IF EXISTS), termasuk di database baru
-- yang tidak pernah memiliki tipe ini.

BEGIN;

DROP TYPE IF EXISTS public.status_pelunasan_enum;

COMMIT;

-- VERIFIKASI: harus 0 baris
SELECT typname FROM pg_type WHERE typname = 'status_pelunasan_enum';
