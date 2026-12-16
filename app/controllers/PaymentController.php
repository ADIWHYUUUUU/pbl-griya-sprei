<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/upload.php';
require_once __DIR__ . '/../models/PaymentModel.php';

class PaymentController
{
    private PaymentModel $model;

    public function __construct()
    {
        $this->model = new PaymentModel($GLOBALS['pdo']);
    }

    public function getOrder(?int $orderId): ?array
    {
        $userId = filter_var($_SESSION['id_user'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($orderId === null || $orderId < 1 || $userId === false || $userId === null) {
            return null;
        }

        return $this->model->getCustomerOrder($orderId, $userId);
    }

    public function submit(): void
    {
        ensure_session_started();
        if (!is_customer_session()) {
            http_response_code(403);
            exit('Akses ditolak.');
        }
        require_post_method();

        $orderId = filter_var($_POST['id_pesanan'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($orderId === false || $orderId === null) {
            $this->setError(null, 'Pesanan tidak valid.');
        }

        if (!csrf_token_matches()) {
            $this->setError($orderId, 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
        }

        $order = $this->getOrder($orderId);
        if (!$order) {
            http_response_code(404);
            exit('Pesanan tidak ditemukan.');
        }
        if ($order['status_pesanan'] !== 'MENUNGGU_PEMBAYARAN') {
            $this->setError($orderId, 'Pesanan ini belum dapat menerima pembayaran.');
        }
        if ($order['payment'] && $order['payment']['status_pembayaran'] !== 'DITOLAK') {
            $this->setError($orderId, 'Pembayaran sebelumnya masih diproses atau sudah diverifikasi.');
        }
        if ((int) $order['pembayaran_kedaluwarsa'] === 1) {
            $this->setError($orderId, 'Batas waktu pembayaran sudah lewat.');
        }

        $config = require __DIR__ . '/../config/payment.php';
        $method = $_POST['metode_pembayaran'] ?? '';
        if (!is_string($method) || !isset($config['accounts'][$method])) {
            $this->setError($orderId, 'Pilih metode pembayaran yang valid.');
        }

        $rawAmount = $_POST['nominal_transfer'] ?? '';
        if (!is_string($rawAmount) || !is_numeric($rawAmount)) {
            $this->setError($orderId, 'Nominal transfer harus berupa angka yang valid.');
        }
        $amount = (float) $rawAmount;
        $subtotal = array_sum(array_map(
            static fn (array $item): float => (float) $item['jumlah'] * (float) $item['harga_satuan'],
            $order['items']
        ));
        $principal = (float) ($order['tagihan_pokok'] ?: $subtotal);
        $total = max(0, $principal + (float) $order['ongkir'] - (float) $order['diskon']);
        if ($amount <= 0 || $amount > 9999999999.99 || abs($amount - $total) >= 0.01) {
            $this->setError($orderId, 'Nominal transfer harus sama dengan total tagihan.');
        }

        // Nama pemilik rekening WAJIB; nomor rekening OPSIONAL (tetapi bila diisi harus angka).
        $senderName = $this->getTrimmedText('nama_pemilik_pengirim', 100, 'Nama pemilik rekening maksimal 100 karakter.', $orderId);
        if ($senderName === '') {
            $this->setError($orderId, 'Nama pemilik rekening pengirim wajib diisi.', 'nama_pemilik_pengirim');
        }
        $senderAccount = $this->getTrimmedText('nomor_rekening_pengirim', 50, 'Nomor rekening pengirim maksimal 50 karakter.', $orderId);
        $senderAccount = preg_replace('/[\s\-]+/', '', $senderAccount) ?? '';
        if ($senderAccount !== '' && preg_match('/^[0-9]{3,50}$/', $senderAccount) !== 1) {
            $this->setError($orderId, 'Nomor rekening pengirim hanya boleh berisi angka (3 sampai 50 digit).', 'nomor_rekening_pengirim');
        }

        $file = $_FILES['bukti_transfer'] ?? null;
        if (!is_array($file)) {
            $this->setError($orderId, 'Bukti transfer wajib diunggah.', 'bukti_transfer');
        }

        try {
            $upload = save_upload(
                $file,
                SupabaseStorageService::paymentBucket(),
                2 * 1024 * 1024,
                [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                ]
            );
        } catch (InvalidArgumentException $error) {
            $this->setError($orderId, $error->getMessage(), 'bukti_transfer');
        } catch (RuntimeException $error) {
            $this->setError($orderId, $error->getMessage());
        }

        try {
            $this->model->create($orderId, $method, $amount, $upload, $senderName, $senderAccount);
        } catch (DomainException $error) {
            $this->removeUpload($upload['path']);
            $this->setError($orderId, $error->getMessage());
        } catch (Throwable $error) {
            $this->removeUpload($upload['path']);
            throw $error;
        }

        $_SESSION['payment_message'] = 'Bukti pembayaran berhasil dikirim dan sedang menunggu verifikasi Admin.';
        $_SESSION['payment_message_type'] = 'success';
        $this->redirect($orderId);
    }

    private function setError(?int $orderId, string $message, ?string $field = null): never
    {
        $_SESSION['payment_message'] = $message;
        $_SESSION['payment_message_type'] = 'error';
        if ($field === null) {
            unset($_SESSION['payment_error_field']);
        } else {
            $_SESSION['payment_error_field'] = $field;
        }
        $_SESSION['payment_form'] = [
            'metode_pembayaran' => is_string($_POST['metode_pembayaran'] ?? null)
                ? $_POST['metode_pembayaran']
                : '',
            'nominal_transfer' => is_string($_POST['nominal_transfer'] ?? null)
                ? $_POST['nominal_transfer']
                : '',
            'nama_pemilik_pengirim' => is_string($_POST['nama_pemilik_pengirim'] ?? null)
                ? $_POST['nama_pemilik_pengirim']
                : '',
            'nomor_rekening_pengirim' => is_string($_POST['nomor_rekening_pengirim'] ?? null)
                ? $_POST['nomor_rekening_pengirim']
                : '',
        ];
        $this->redirect($orderId);
    }

    private function getTrimmedText(string $key, int $maxLength, string $errorMessage, int $orderId): string
    {
        $value = $_POST[$key] ?? '';
        if (!is_string($value)) {
            $this->setError($orderId, $errorMessage, $key);
        }

        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            $this->setError($orderId, $errorMessage, $key);
        }

        return $value;
    }

    private function removeUpload(string $relativePath): void
    {
        try {
            delete_uploaded_file($relativePath, 'bukti-transfer');
        } catch (Throwable $error) {
            error_log('[payment-upload] Failed to remove uploaded proof after database failure: ' . $error->getMessage());
        }
    }

    private function redirect(?int $orderId): never
    {
        if ($orderId === null) {
            header('Location: /?page=customer-orders', true, 303);
            exit;
        }

        header('Location: /?page=customer-payment&id=' . $orderId, true, 303);
        exit;
    }
}
