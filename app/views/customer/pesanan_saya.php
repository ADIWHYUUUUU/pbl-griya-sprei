<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../models/OrderModel.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rupiah($amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

require_once __DIR__ . '/../../helpers/order_display.php';
require_once __DIR__ . '/../../helpers/product_pricing.php';
require_once __DIR__ . '/../../controllers/ProductController.php';

/**
 * Menebak kategori item pesanan dari data yang sudah tersimpan, tanpa kolom kategori di database.
 * Hanya mengembalikan kategori bila hasilnya pasti satu; bila ragu, null (nama tampil tanpa kategori).
 */
function orderItemCategory(array $item, ProductController $products, array &$cache): ?string
{
    // Hanya sarung bantal & guling yang disimpan tanpa tinggi.
    if ($item['tinggi'] === null) {
        return 'SARUNG_BANTAL_GULING';
    }

    $hasExtraSets = (int) $item['tambah_sarban'] > 0;
    $hasBedcoverNote = str_contains($item['catatan'], 'Ukuran custom bedcover:');

    if ($item['tipe_ukuran'] === 'CUSTOM') {
        // Saat checkout, catatan ini selalu ditambahkan untuk bedcover dan paket custom, tidak untuk sprei.
        if (!$hasBedcoverNote) {
            return 'SPREI';
        }
        // Bedcover tidak bisa memakai set sarung tambahan.
        return $hasExtraSets ? 'SPREI_BED_COVER' : null;
    }

    // Standar: cocokkan harga satuan dengan harga varian setiap kategori.
    $price = $item['harga_satuan'];
    $productId = (int) $item['id_produk'];
    if ($price === null || $productId < 1) {
        return null;
    }
    if (!array_key_exists($productId, $cache)) {
        $product = $products->getProductById($productId);
        $cache[$productId] = $product
            ? ['product' => $product, 'variants' => $products->getProductVariants($productId)]
            : null;
    }
    if ($cache[$productId] === null) {
        return null;
    }

    $matches = [];
    foreach (['SPREI', 'BED_COVER', 'SPREI_BED_COVER'] as $category) {
        if ($category === 'BED_COVER' && $hasExtraSets) {
            continue;
        }
        $expected = product_standard_order_unit_price(
            array_merge($cache[$productId]['product'], ['kategori_produk' => $category]),
            $cache[$productId]['variants'],
            (int) $item['panjang'],
            (int) $item['lebar'],
            (int) $item['tambah_sarban'],
            (int) $item['tambah_sargul']
        );
        if ($expected !== null && abs($expected - $price) < 0.5) {
            $matches[] = $category;
        }
    }

    return count($matches) === 1 ? $matches[0] : null;
}

$customerId = filter_var($_SESSION['id_user'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($customerId === false || $customerId === null) {
    http_response_code(403);
    exit('Akun customer tidak valid.');
}

// Customer sedang membuka Pesanan Saya: semua update dianggap sudah dibaca
require_once __DIR__ . '/../../helpers/order_updates.php';
orderUpdatesMarkSeen($customerId);

$requestedSearch = $_GET['cari'] ?? '';
$cari = is_string($requestedSearch) ? trim($requestedSearch) : '';
$orders = (new OrderModel($pdo))->getCustomerOrders($customerId);
$productLookup = new ProductController();
$productCache = [];
foreach ($orders as &$order) {
    foreach ($order['produk'] as &$item) {
        $itemCategory = orderItemCategory($item, $productLookup, $productCache);
        if ($itemCategory !== null) {
            $item['nama'] = product_category_label($itemCategory) . ' – ' . $item['nama'];
        }
    }
    unset($item);
}
unset($order);
if ($cari !== '') {
    $orders = array_values(array_filter($orders, static function (array $order) use ($cari): bool {
        $productNames = implode(' ', array_column($order['produk'], 'nama'));
        return stripos($order['kode'], $cari) !== false
            || stripos($productNames, $cari) !== false;
    }));
}

$orderStatusLabels = [
    'MENUNGGU_VERIFIKASI' => ['Menunggu Verifikasi Admin', 'tunggu'],
    'MENUNGGU_PEMBAYARAN' => ['Menunggu Pembayaran', 'info'],
    'DIPROSES' => ['Diproses', 'proses'],
    'DIKIRIM' => ['Dikirim', 'proses'],
    'SELESAI' => ['Selesai', 'selesai'],
    'DIBATALKAN' => ['Dibatalkan', 'tolak'],
];
$requestedStatus = $_GET['status'] ?? '';
$statusFilter = is_string($requestedStatus) && isset($orderStatusLabels[$requestedStatus]) ? $requestedStatus : '';
$hasMatchingOrders = $statusFilter === ''
    ? $orders !== []
    : in_array($statusFilter, array_column($orders, 'status_pesanan'), true);
$hasFilters = $cari !== '' || $statusFilter !== '';
$statusFilters = ['' => 'Semua'] + array_map(static fn (array $status): string => $status[0], $orderStatusLabels);
$statusFilters['MENUNGGU_VERIFIKASI'] = 'Menunggu Verifikasi';
$shippingLabels = [
    'INSTANT_GOJEK' => 'Gojek / Grab Express',
    'EKSPEDISI_JNE' => 'JNE Express',
    'EKSPEDISI_JNT' => 'J&T Express',
];
$paymentMethodLabels = [
    'TRANSFER_BCA' => 'Transfer BCA',
    'TRANSFER_BRI' => 'Transfer BRI',
    'TRANSFER_BSI' => 'Transfer BSI',
    'TRANSFER_MANDIRI' => 'Transfer Mandiri',
];
foreach ($orders as &$order) {
    $productNames = array_column($order['produk'], 'nama');
    $extras = [];
    foreach ($order['produk'] as $product) {
        if ($product['tambah_sarban'] > 0) {
            $extras[] = $product['tambah_sarban'] . ' sarung bantal';
        }
        if ($product['tambah_sargul'] > 0) {
            $extras[] = $product['tambah_sargul'] . ' sarung guling';
        }
    }

    $order['tagihan_final'] = !in_array($order['status_pesanan'], ['MENUNGGU_VERIFIKASI', 'DIBATALKAN'], true);
    $order['lunas'] = $order['status_pembayaran'] === 'TERVERIFIKASI'
        || in_array($order['status_pesanan'], ['DIPROSES', 'DIKIRIM', 'SELESAI'], true);
    $order['nama_produk'] = $productNames === [] ? 'Produk tidak tersedia' : implode(', ', $productNames);
    $order['tambahan'] = $extras === [] ? '-' : implode(', ', array_unique($extras));
    $order['gambar'] = '';
    foreach ($order['produk'] as $product) {
        if ($product['gambar'] !== '') {
            $order['gambar'] = product_image_url($product['gambar']);
            break;
        }
    }

}
unset($order);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php require __DIR__ . '/../layouts/head-common.php'; ?>
    <title>Pesanan Saya - Griya Sprei</title>
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/customer/pesanan_saya.css?v=<?= filemtime(__DIR__ . '/../../../public/assets/css/customer/pesanan_saya.css') ?>">
</head>
<body class="pesanan-saya-page">
    <?php require __DIR__ . '/../layouts/header.php'; ?>

    <main class="container">
        <div class="isi">
            <nav class="breadcrumb">
                <a href="/?page=customer-home">Beranda</a> /
                <b>Pesanan Saya</b>
            </nav>

            <h1 class="judul-halaman">Pesanan Saya</h1>
            <p class="sub-judul">Pantau status pesanan, tagihan, pembayaran, dan pengiriman Anda.</p>

            <form method="get" action="/" class="kotak-cari kartu" role="search">
                <input type="hidden" name="page" value="customer-orders">
                <input type="hidden" name="status" id="statusPesanan" value="<?= e($statusFilter) ?>"<?= $statusFilter === '' ? ' disabled' : '' ?>>
                <label class="sr-only" for="cariPesanan">Cari nomor invoice atau nama produk</label>
                <input id="cariPesanan" type="search" name="cari" placeholder="Cari nomor invoice atau nama produk..." value="<?= e($cari) ?>">
                <button type="submit" class="tombol">Cari</button>
            </form>

            <nav class="filter-pesanan" aria-label="Filter status pesanan">
                <?php foreach ($statusFilters as $status => $label): ?>
                    <?php $filterQuery = array_filter(['page' => 'customer-orders', 'status' => $status, 'cari' => $cari], static fn (string $value): bool => $value !== ''); ?>
                    <a class="filter-pesanan-chip" data-status-filter="<?= e($status) ?>" href="/?<?= e(http_build_query($filterQuery)) ?>" <?= $status === $statusFilter ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="kartu kosong" id="pesananKosong"<?= $hasMatchingOrders ? ' hidden' : '' ?>>
                <p id="pesananKosongMessage"><?= $hasFilters ? 'Pesanan tidak ditemukan.' : 'Anda belum memiliki pesanan.' ?></p>
                <a href="/?page=customer-orders" class="tombol" id="resetStatusPesanan"<?= $hasFilters ? '' : ' hidden' ?>>Tampilkan Semua</a>
                <a href="/?page=customer-catalog" class="tombol" id="mulaiBelanja"<?= $hasFilters ? ' hidden' : '' ?>>Mulai Belanja</a>
            </div>

            <?php foreach ($orders as $order): ?>
                <?php
                $waitingForPayment = $order['status_pesanan'] === 'MENUNGGU_PEMBAYARAN';
                $rejected = $order['status_pembayaran'] === 'DITOLAK';
                $rejectionReason = $rejected ? trim($order['catatan_admin']) : '';
                if ($rejectionReason !== '' && !preg_match('/[.!?…]$/u', $rejectionReason)) {
                    $rejectionReason .= '.';
                }
                $unpaid = $waitingForPayment && $order['status_pembayaran'] === '';
                $needsPayment = $unpaid || ($waitingForPayment && $rejected);
                $secondsRemaining = $needsPayment
                    ? (new DateTimeImmutable($order['batas_pembayaran'], new DateTimeZone('UTC')))->getTimestamp() - time()
                    : 0;
                [$cardStatusLabel, $cardStatusClass] = $orderStatusLabels[$order['status_pesanan']]
                    ?? [$order['status_pesanan'], 'netral'];
                $paymentMethod = $paymentMethodLabels[$order['metode_pembayaran']] ?? '';
                $paymentBank = $paymentMethod !== '' ? ' (' . substr($paymentMethod, strlen('Transfer ')) . ')' : '';
                [$paymentLabel, $paymentClass] = match (true) {
                    $order['status_pesanan'] === 'DIBATALKAN' => ['Dibatalkan', 'netral'],
                    $rejected => ['Pembayaran Ditolak', 'tolak'],
                    $order['status_pembayaran'] === 'MENUNGGU_VERIFIKASI' => ['Menunggu Verifikasi Pembayaran' . $paymentBank, 'tunggu'],
                    $order['lunas'] => ['Terverifikasi' . $paymentBank, 'lunas'],
                    $unpaid => ['Belum Dibayar', 'tunggu'],
                    default => ['Belum Ada Tagihan', 'netral'],
                };
                [$shippingLabel, $shippingClass] = match ($order['status_pesanan']) {
                    'DIPROSES' => ['Sedang Dikemas', 'proses'],
                    'DIKIRIM' => ['Dikirim', 'info'],
                    'SELESAI' => ['Selesai Dikirim', 'selesai'],
                    'DIBATALKAN' => ['Tidak Dikirim', 'netral'],
                    default => ['Belum Dikirim', 'netral'],
                };
                ?>
                <article class="kartu pesanan" data-pesanan-card="<?= e($order['status_pesanan']) ?>"<?= $statusFilter !== '' && $order['status_pesanan'] !== $statusFilter ? ' hidden' : '' ?>>
                    <div class="pesanan-kepala">
                        <div class="info-waktu">
                            <b>[<?= e($order['kode']) ?>]</b>
                            <span>· Dipesan: <?= e(tanggal($order['tanggal_pesan'])) ?> WIB</span>
                        </div>
                        <span class="badge badge-<?= e($cardStatusClass) ?>"><?= e($cardStatusLabel) ?></span>
                    </div>

                    <div class="pesanan-isi">
                        <?php if ($order['gambar'] !== ''): ?>
                            <img src="<?= e($order['gambar']) ?>" alt="" class="foto-produk">
                        <?php else: ?>
                            <div class="foto-produk foto-kosong" aria-hidden="true">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                                    <rect x="3" y="4" width="18" height="16" rx="2" />
                                    <circle cx="9" cy="10" r="2" />
                                    <path d="m21 16-5-5-9 9" />
                                </svg>
                            </div>
                        <?php endif; ?>

                        <div class="info-produk">
                            <h3><?= e($order['nama_produk']) ?></h3>
                            <?php foreach ($order['produk'] as $product): ?>
                                <?php $coverSizes = product_cover_size_labels($product); ?>
                                <?php if ($coverSizes !== []): ?>
                                    <?php foreach ($coverSizes as $label => $size): ?>
                                        <p><small><?= e($label) ?>:</small> <?= e($size) ?></p>
                                    <?php endforeach; ?>
                                    <p><?= (int) $product['jumlah'] ?> set</p>
                                <?php else: ?>
                                <p>
                                    <small><?= e($product['tipe_ukuran'] === 'CUSTOM' ? 'Custom' : 'Standar') ?>:</small>
                                    <?= (int) $product['panjang'] ?> × <?= (int) $product['lebar'] ?><?= $product['tinggi'] === null ? '' : ' × ' . (int) $product['tinggi'] ?> cm
                                    · <?= (int) $product['jumlah'] ?> pcs
                                </p>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if ($order['tambahan'] !== '-'): ?>
                                <p><small>Kelengkapan:</small> <?= e($order['tambahan']) ?></p>
                            <?php endif; ?>
                            <?php
                                $shippingTracking = $order['metode_pengiriman'] === 'INSTANT_GOJEK'
                                    ? ($order['nomor_telepon_kurir'] ?? '')
                                    : ($order['nomor_resi'] ?? '');
                            ?>
                            <p>
                                Pengiriman: <?= e($shippingLabels[$order['metode_pengiriman']] ?? $order['metode_pengiriman']) ?>
                                <?php if ($shippingTracking !== ''): ?>
                                    · <?= $order['metode_pengiriman'] === 'INSTANT_GOJEK' ? 'Telepon kurir:' : 'Resi:' ?> <?= e($shippingTracking) ?>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="info-tagihan">
                            <?php if ($order['tagihan_final']): ?>
                                <small>Total Tagihan</small>
                                <b class="nominal"><?= e(rupiah($order['total'])) ?></b>
                                <small>
                                    <?php if ($order['diskon'] > 0): ?>
                                        Diskon −<?= e(rupiah($order['diskon'])) ?> ·
                                    <?php endif; ?>
                                    Ongkir <?= e(rupiah($order['ongkir'])) ?>
                                </small>
                            <?php else: ?>
                                <small>Total Tagihan</small>
                                <b class="belum">Belum ditetapkan</b>
                                <small>Tagihan resmi akan muncul setelah pesanan diperiksa Admin.</small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="pesanan-status">
                        <div class="pesanan-status-item">
                            <span>Pembayaran</span>
                            <span class="badge badge-<?= e($paymentClass) ?>"><?= e($paymentLabel) ?></span>
                        </div>
                        <div class="pesanan-status-item">
                            <span>Pengiriman</span>
                            <span class="badge badge-<?= e($shippingClass) ?>"><?= e($shippingLabel) ?></span>
                        </div>
                    </div>

                    <?php if ($needsPayment): ?>
                        <div class="kotak-status <?= $unpaid ? 'kotak-tenggat' : 'kotak-tolak' ?>">
                            <?php if ($rejected): ?>
                                <?= $rejectionReason !== ''
                                    ? 'Bukti ditolak Admin: ' . e($rejectionReason)
                                    : 'Bukti ditolak Admin.' ?>
                            <?php endif; ?>
                            <?php if ($secondsRemaining > 0): ?>
                                <?php if ($rejected): ?>
                                    Unggah ulang sebelum <b><?= e(tanggal($order['batas_pembayaran'])) ?> WIB</b>,
                                    atau pesanan dibatalkan otomatis.
                                <?php else: ?>
                                    Bayar sebelum <b><?= e(tanggal($order['batas_pembayaran'])) ?> WIB</b>
                                    (sisa <?= e(sisaWaktuPembayaran($secondsRemaining)) ?>).
                                    Pesanan dibatalkan otomatis jika belum dibayar dalam 2×24 jam sejak diverifikasi Admin.
                                <?php endif; ?>
                            <?php else: ?>
                                Batas waktu <?= $rejected ? 'unggah ulang bukti' : 'pembayaran' ?> telah lewat pada
                                <b><?= e(tanggal($order['batas_pembayaran'])) ?> WIB</b>.
                            <?php endif; ?>
                        </div>
                    <?php elseif ($waitingForPayment && $order['status_pembayaran'] === 'MENUNGGU_VERIFIKASI'): ?>
                        <div class="kotak-status kotak-tunggu">
                            <p>Bukti pembayaran Anda sedang menunggu verifikasi Admin.</p>
                        </div>
                    <?php elseif ($order['status_pesanan'] === 'DIKIRIM'): ?>
                        <div class="kotak-status kotak-tunggu">Sudah menerima paketnya? Konfirmasi agar pesanan ditandai selesai.</div>
                    <?php elseif ($order['status_pesanan'] === 'DIBATALKAN'): ?>
                        <div class="kotak-status kotak-tunggu">
                            <?= e(orderCancelMessage($order['dibatalkan_oleh'] ?? '', $order['status_sebelum_batal'] ?? '')) ?>
                        </div>
                    <?php elseif ($order['status_pesanan'] === 'MENUNGGU_VERIFIKASI'): ?>
                        <div class="kotak-status kotak-tunggu">
                            <p>Pesanan Anda sedang diperiksa Admin. Tagihan resmi akan muncul setelah verifikasi.</p>
                        </div>
                    <?php endif; ?>

                    <?php
                    $detailAction = '/?page=customer-order-detail&id=' . (int) $order['id_pesanan'];
                    $firstProductId = (int) ($order['produk'][0]['id_produk'] ?? 0);
                    $reorderUrl = $firstProductId > 0
                        ? '/?page=customer-detail&id=' . $firstProductId
                        : '/?page=customer-catalog';
                    ?>
                    <div class="pesanan-aksi">
                        <div class="kiri">
                            <a class="tombol tombol-garis" href="<?= e($detailAction) ?>">Lihat Detail</a>

                            <?php if ($needsPayment && $secondsRemaining > 0): ?>
                                <a class="tombol" href="/?page=customer-payment&amp;id=<?= (int) $order['id_pesanan'] ?>">
                                    <?= $order['status_pembayaran'] === 'DITOLAK' ? 'Unggah Ulang Bukti' : 'Bayar Sekarang' ?>
                                </a>
                            <?php endif; ?>

                            <?php if ($order['status_pesanan'] === 'MENUNGGU_VERIFIKASI'): ?>
                                <form method="post" action="<?= e($detailAction) ?>" onsubmit="return confirm('Batalkan pesanan ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                    <button type="submit" class="tombol tombol-garis" name="intent" value="cancel">Batalkan Pesanan</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($order['status_pesanan'] === 'DIKIRIM'): ?>
                                <?= courier_dialog_button($order['metode_pengiriman'], $shippingTracking, $order['kode']) ?>
                                <form method="post" action="<?= e($detailAction) ?>" onsubmit="return confirm('Konfirmasi paket sudah diterima?')">
                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                    <button type="submit" class="tombol" name="intent" value="receive">Pesanan Diterima</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($order['status_pesanan'] === 'SELESAI'): ?>
                                <a class="tombol" href="<?= e($reorderUrl) ?>">Pesan Lagi</a>
                            <?php endif; ?>

                            <?php if ($order['status_pesanan'] === 'DIBATALKAN'): ?>
                                <a class="tombol tombol-garis" href="<?= e($reorderUrl) ?>">Pesan Ulang</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
            <nav class="pagination" id="paginationPesanan" aria-label="Halaman pesanan"></nav>
        </div>
        <?php require __DIR__ . '/../layouts/dialog_kurir.php'; ?>
    </main>

    <script src="/assets/js/customer/dialog_kurir.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/customer/dialog_kurir.js') ?>"></script>
    <script src="/assets/js/customer/pesanan_saya.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/customer/pesanan_saya.js') ?>"></script>
    <?php require __DIR__ . '/../layouts/footer.php'; ?>
</body>
</html>
