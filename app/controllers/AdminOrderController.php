<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/OrderModel.php';

/**
 * AdminOrderController — menangani aksi POST dari halaman pesanan admin.
 *
 * Dipakai oleh:
 *   - public/index.php → routing semua aksi admin yang berhubungan dengan pesanan
 *
 * Method yang tersedia:
 *   - detail()       → ambil data satu pesanan (untuk modal popup)
 *   - changeStatus() → ubah status pesanan (misal DIPROSES → DIKIRIM)
 *   - saveResi()     → simpan nomor resi / telepon kurir
 *   - verify()       → verifikasi pesanan dan set tagihan oleh admin
 */
class AdminOrderController
{
    /**
     * Ambil detail satu pesanan berdasarkan ID.
     * Dipanggil di: cek_pesanan.php saat admin klik detail pesanan di modal popup.
     * Return null kalau ID tidak valid atau pesanan tidak ditemukan.
     */
    public function detail(?int $orderId): ?array
    {
        if ($orderId === null || $orderId < 1) {
            return null;
        }

        return (new OrderModel($GLOBALS['pdo']))->getAdminOrderDetail($orderId);
    }

    /**
     * Ubah status pesanan (misal dari DIPROSES ke DIBATALKAN).
     * Dipanggil di: index.php saat form ubah status di-submit.
     *
     * Alur:
     *   1. Cek CSRF token → tolak kalau tidak valid (cegah serangan)
     *   2. Baca id_pesanan dan status_pesanan dari POST
     *   3. Panggil model → model yang memvalidasi apakah transisi status diizinkan
     *   4. Redirect balik ke daftar pesanan dengan pesan sukses/gagal
     */
    public function changeStatus(): void
    {
        // require_admin_post() → pastikan request POST dan sesi admin aktif; exit kalau tidak
        require_admin_post();

        // csrf_token_matches() → cek token tersembunyi di form agar tidak bisa dikirim dari luar aplikasi
        if (!csrf_token_matches()) {
            $_SESSION['admin_order_message'] = [
                'type' => 'error',
                'text' => 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.',
            ];
            header('Location: /?page=admin-orders', true, 303);
            exit;
        }

        $orderId   = read_int($_POST['id_pesanan'] ?? null);
        $newStatus = $_POST['status_pesanan'] ?? null;
        if ($orderId === null || $orderId < 1 || !is_string($newStatus)) {
            $_SESSION['admin_order_message'] = [
                'type' => 'error',
                'text' => 'Data perubahan status tidak valid.',
            ];
            header('Location: /?page=admin-orders', true, 303);
            exit;
        }

        try {
            // Model yang bertanggung jawab memvalidasi apakah transisi status diizinkan.
            // Kalau status tidak boleh diubah (misal SELESAI → DIPROSES), model lempar DomainException.
            (new OrderModel($GLOBALS['pdo']))->changeAdminOrderStatus($orderId, $newStatus, current_user_id());
            $_SESSION['admin_order_message'] = [
                'type' => 'success',
                'text' => 'Status pesanan berhasil diperbarui.',
            ];
        } catch (DomainException $error) {
            $_SESSION['admin_order_message'] = [
                'type' => 'error',
                'text' => $error->getMessage(),
            ];
        }

        header('Location: /?page=admin-orders', true, 303);
        exit;
    }

    /**
     * Simpan nomor resi pengiriman atau nomor telepon kurir Gojek.
     * Dipanggil di: index.php saat form input resi di-submit.
     * Halaman form: app/views/admin/input_nomor_resi.php
     *
     * Alur:
     *   1. Cek CSRF token
     *   2. Tentukan apakah metode pengiriman Gojek atau ekspedisi biasa
     *   3. Validasi format nomor — Gojek pakai regex nomor telepon, ekspedisi pakai regex teks bebas
     *   4. Cek checkbox konfirmasi (admin harus centang sebelum bisa simpan)
     *   5. Simpan ke database → status otomatis berubah ke DIKIRIM
     *   6. Redirect ke daftar resi kalau berhasil, kembali ke form kalau gagal
     */
    public function saveResi(): void
    {
        require_admin_post();

        $orderId = read_int($_POST['id_pesanan'] ?? null);
        // Tentukan halaman tujuan redirect jika terjadi error
        $redirect = $orderId !== null && $orderId > 0
            ? '/?page=admin-resi-input&id=' . $orderId
            : '/?page=admin-resi-list';

        if (!csrf_token_matches()) {
            $_SESSION['admin_order_message'] = [
                'type' => 'error',
                'text' => 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.',
            ];
            header('Location: ' . $redirect, true, 303);
            exit;
        }

        // Nama field bisa 'nomor_pengiriman' atau 'nomor_resi' tergantung versi form
        $tracking      = $_POST['nomor_pengiriman'] ?? $_POST['nomor_resi'] ?? null;
        $shippingNote  = $_POST['catatan_pengiriman'] ?? '';
        $trackingValue = is_string($tracking) ? trim($tracking) : '';

        $orderModel  = new OrderModel($GLOBALS['pdo']);
        $orderDetail = $orderId !== null && $orderId > 0
            ? $orderModel->getAdminOrderDetail($orderId)
            : null;

        // Bedakan Gojek vs ekspedisi — karena format validasinya berbeda
        $isGojek = ($orderDetail['metode_pengiriman'] ?? '') === 'INSTANT_GOJEK';

        // Gojek: harus format nomor telepon (+62 / 08...)
        // Ekspedisi: teks bebas, maksimal 50 karakter, tanpa karakter kontrol
        $validTracking = $isGojek
            ? preg_match('/^\+?[0-9][0-9\s\-]{7,18}$/', $trackingValue) === 1
            : preg_match('/^[^\x00-\x1F\x7F]{1,50}$/u', $trackingValue) === 1;

        if (
            $orderId === null
            || $orderId < 1
            || ($_POST['konfirmasi'] ?? null) !== '1' // checkbox konfirmasi belum dicentang
            || !is_string($tracking)
            || $trackingValue === ''
            || !$validTracking
            || !is_string($shippingNote)
        ) {
            $_SESSION['admin_order_message'] = [
                'type' => 'error',
                'text' => $isGojek
                    ? 'Konfirmasi pengiriman diperlukan. Masukkan nomor telepon kurir Gojek yang valid.'
                    : 'Konfirmasi pengiriman diperlukan. Masukkan nomor resi J&T atau JNE (maksimal 50 karakter).',
            ];
            header('Location: ' . $redirect, true, 303);
            exit;
        }

        // Simpan ke database; model juga otomatis ubah status pesanan ke DIKIRIM
        $updated = $orderModel->saveShipmentDetails(
            $orderId,
            trim($tracking),
            trim($shippingNote),
            $isGojek,
            current_user_id() // ID admin yang sedang login — dicatat sebagai log
        );

        $_SESSION['admin_order_message'] = $updated
            ? ['type' => 'success', 'text' => $isGojek
                ? 'Nomor telepon kurir Gojek berhasil disimpan dan status pesanan diperbarui menjadi dikirim.'
                : 'Nomor resi berhasil disimpan dan status pesanan diperbarui menjadi dikirim.']
            : ['type' => 'error', 'text' => 'Pesanan tidak ditemukan, belum siap dikirim, atau belum memiliki pembayaran terverifikasi.'];

        // Berhasil → ke daftar resi; gagal → kembali ke form yang sama
        header(
            'Location: ' . ($updated ? '/?page=admin-resi-list' : $redirect),
            true,
            303
        );
        exit;
    }

    /**
     * Verifikasi pesanan baru dan set tagihan (harga, ongkir, diskon).
     * Dipanggil di: index.php saat admin submit form verifikasi pesanan.
     * Halaman form: app/views/admin/verifikasi_pesanan.php
     *
     * Alur:
     *   1. Baca harga[] (array per item), ongkir, diskon dari form
     *   2. Validasi semua nilai lewat readAmount() — harus angka 0 s.d. 9.999.999.999
     *   3. Kirim ke model → model simpan tagihan dan ubah status ke MENUNGGU_PEMBAYARAN
     *   4. Redirect ke daftar pesanan kalau berhasil
     */
    public function verify(): void
    {
        require_admin_post();

        $orderId = read_int($_POST['id_pesanan'] ?? null);
        if ($orderId === null || $orderId < 1) {
            http_response_code(400);
            exit('ID pesanan tidak valid.');
        }

        $redirect = '/?page=admin-order-verification&id=' . $orderId;
        if (!csrf_token_matches()) {
            $_SESSION['admin_order_message'] = [
                'type' => 'error',
                'text' => 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.',
            ];
            header('Location: ' . $redirect, true, 303);
            exit;
        }

        // harga[] → array harga per item pesanan (bisa lebih dari satu produk)
        $unitPrices = is_array($_POST['harga'] ?? null) ? $_POST['harga'] : [];
        $shipping   = $this->readAmount($_POST['ongkir'] ?? null);
        $discount   = $this->readAmount($_POST['diskon'] ?? null);

        if ($unitPrices === [] || $shipping === null || $discount === null) {
            $_SESSION['admin_order_message'] = [
                'type' => 'error',
                'text' => 'Periksa kembali harga produk, ongkos kirim, dan diskon.',
            ];
            header('Location: ' . $redirect, true, 303);
            exit;
        }

        try {
            $updated = (new OrderModel($GLOBALS['pdo']))->verifyOrder(
                $orderId,
                $unitPrices,
                $shipping,
                $discount,
                current_user_id()
            );
        } catch (DomainException $error) {
            // Model lempar DomainException kalau pesanan sudah tidak bisa diverifikasi
            $_SESSION['admin_order_message'] = ['type' => 'error', 'text' => $error->getMessage()];
            header('Location: ' . $redirect, true, 303);
            exit;
        }

        $_SESSION['admin_order_message'] = $updated
            ? ['type' => 'success', 'text' => 'Pesanan berhasil diverifikasi dan tagihan telah disimpan.']
            : ['type' => 'error', 'text' => 'Pesanan sudah tidak menunggu verifikasi atau tidak ditemukan.'];

        header(
            'Location: ' . ($updated ? '/?page=admin-orders' : $redirect),
            true,
            303
        );
        exit;
    }

    /**
     * Validasi dan konversi nilai uang dari input form.
     * Dipakai oleh verify() untuk ongkir dan diskon.
     * Return null kalau nilai tidak valid (bukan angka, negatif, atau terlalu besar).
     */
    private function readAmount($value): ?int
    {
        $amount = read_int($value);
        // Batas atas 9.999.999.999 (hampir 10 miliar) — cukup untuk harga sprei custom apapun
        return $amount !== null && $amount >= 0 && $amount <= 9999999999
            ? $amount
            : null;
    }
}
