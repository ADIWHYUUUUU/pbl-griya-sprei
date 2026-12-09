-- 50_fase4b2_state_ke_database.sql
-- Fase 4B bagian 2 (K3): state yang tadinya disimpan di file JSON folder storage/
-- (hilang saat restart di Vercel/Docker) dipindah ke tabel.
-- Jalankan BERSAMAAN dengan patch PHP 4B-2.
-- Data lama di file JSON tidak dipindahkan: customer yang belum tercatat dianggap
-- sudah melihat semua pesanannya, dan hitungan percobaan login/reset mulai dari nol.

BEGIN;

-- Pesanan yang sudah dilihat customer (notifikasi "ada update" di beranda dan header)
CREATE TABLE public.pesanan_dilihat (
    id_pesanan   INTEGER PRIMARY KEY
        REFERENCES public.pesanan (id_pesanan) ON DELETE CASCADE,
    tanda        VARCHAR(200) NOT NULL,
    dilihat_pada TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Pembatasan percobaan login gagal (per peran dan hash email)
CREATE TABLE public.percobaan_login (
    peran            VARCHAR(20) NOT NULL,
    kunci            VARCHAR(64) NOT NULL,
    jumlah           INTEGER NOT NULL DEFAULT 0 CHECK (jumlah >= 0),
    kedaluwarsa_pada TIMESTAMPTZ NOT NULL,
    PRIMARY KEY (peran, kunci)
);

-- Pembatasan permintaan reset password per IP (hash), maksimal 20 per jam
CREATE TABLE public.batas_reset_password_ip (
    kunci  VARCHAR(64) PRIMARY KEY,
    mulai  TIMESTAMPTZ NOT NULL DEFAULT now(),
    jumlah INTEGER NOT NULL CHECK (jumlah >= 0)
);

COMMIT;

-- VERIFIKASI: 3 tabel
SELECT table_name FROM information_schema.tables
WHERE table_schema = 'public'
  AND table_name IN ('pesanan_dilihat', 'percobaan_login', 'batas_reset_password_ip');
