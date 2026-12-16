-- Memindahkan alamat pengiriman dan catatan alamat dari tabel pesanan ke tabel "user".
-- Jalankan satu kali. Backup database dulu: riwayat alamat per pesanan akan hilang.
BEGIN;

ALTER TABLE "user"
    ADD COLUMN IF NOT EXISTS alamat_pengiriman TEXT,
    ADD COLUMN IF NOT EXISTS catatan_alamat TEXT;

-- Isi alamat akun yang masih kosong dari pesanan terbaru.
UPDATE "user" AS u
SET alamat_pengiriman = t.alamat_pengiriman
FROM (
    SELECT DISTINCT ON (id_user) id_user, alamat_pengiriman
    FROM pesanan
    ORDER BY id_user, tanggal_pesan DESC, id_pesanan DESC
) AS t
WHERE u.id_user = t.id_user
  AND COALESCE(u.alamat_pengiriman, '') = '';

-- Ambil catatan dari pesanan terbaru yang alamatnya sama dengan alamat akun.
UPDATE "user" AS u
SET catatan_alamat = t.catatan_alamat
FROM (
    SELECT DISTINCT ON (p.id_user) p.id_user, p.catatan_alamat
    FROM pesanan AS p
    JOIN "user" AS a ON a.id_user = p.id_user
                    AND a.alamat_pengiriman = p.alamat_pengiriman
    ORDER BY p.id_user, p.tanggal_pesan DESC, p.id_pesanan DESC
) AS t
WHERE u.id_user = t.id_user;

ALTER TABLE pesanan
    DROP COLUMN alamat_pengiriman,
    DROP COLUMN catatan_alamat;

COMMIT;
