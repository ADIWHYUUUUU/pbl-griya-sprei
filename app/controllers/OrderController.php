<?php

require_once __DIR__ . '/ProductController.php';
require_once __DIR__ . '/../models/CartModel.php';
require_once __DIR__ . '/../helpers/product_pricing.php';

class OrderController
{
    public function saveShippingAddress(): void
    {
        if (!csrf_token_matches()) {
            $_SESSION['checkout_message'] = 'Sesi keamanan berakhir. Muat ulang halaman dan coba lagi.';
            $_SESSION['checkout_message_type'] = 'error';
            $this->redirect('/?page=customer-checkout');
        }
        $this->requireCustomer();

        $address = $_POST['alamat'] ?? null;
        $addressNote = $_POST['catatan_alamat'] ?? '';
        if (
            !is_string($address)
            || !is_string($addressNote)
            || !$this->isWithinLength($address, 2000)
            || !$this->isWithinLength($addressNote, 1000)
            || trim($address) === ''
        ) {
            $_SESSION['checkout_message'] = 'Alamat lengkap wajib diisi dengan benar.';
            $_SESSION['checkout_message_type'] = 'error';
            $_SESSION['checkout_form'] = [
                'alamat' => is_string($address) ? $address : '',
                'catatan_alamat' => is_string($addressNote) ? $addressNote : '',
                'metode' => is_string($_POST['metode'] ?? null) ? $_POST['metode'] : '',
                'catatan_kirim' => is_string($_POST['catatan_kirim'] ?? null) ? $_POST['catatan_kirim'] : '',
            ];
            $this->redirect('/?page=customer-checkout');
        }

        $userId = filter_var($_SESSION['id_user'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($userId === false || $userId === null) {
            throw new UnexpectedValueException('ID customer tidak valid saat menyimpan alamat.');
        }

        global $pdo;
        require_once __DIR__ . '/../models/UserModel.php';
        (new UserModel($pdo))->updateShippingAddress((int) $userId, trim($address));

        $_SESSION['checkout_message'] = 'Alamat utama berhasil disimpan.';
        $_SESSION['checkout_message_type'] = 'success';
        $_SESSION['checkout_form'] = [
            'alamat' => trim($address),
            'catatan_alamat' => trim($addressNote),
            'metode' => is_string($_POST['metode'] ?? null) ? $_POST['metode'] : '',
            'catatan_kirim' => is_string($_POST['catatan_kirim'] ?? null) ? $_POST['catatan_kirim'] : '',
        ];
        $this->redirect('/?page=customer-checkout');
    }

    public function startCheckout(): void
    {
        if (!csrf_token_matches()) {
            http_response_code(403);
            exit('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
        }
        $this->requireCustomer();

        $cart = $_SESSION['cart'] ?? [];
        $selectedIds = $_POST['item_ids'] ?? null;
        if (!is_array($cart) || !is_array($selectedIds) || $selectedIds === []) {
            $this->setCartMessage('Pilih setidaknya satu produk untuk checkout.', 'error');
            $this->redirect('/?page=customer-cart');
        }

        $validatedIds = [];
        foreach ($selectedIds as $itemId) {
            if (
                !is_string($itemId)
                || !preg_match('/^[a-f0-9]{32}$/D', $itemId)
                || !isset($cart[$itemId])
                || !is_array($cart[$itemId])
            ) {
                $this->setCartMessage('Pilihan produk tidak valid. Pilih kembali dari keranjang.', 'error');
                $this->redirect('/?page=customer-cart');
            }
            $validatedIds[$itemId] = true;
        }

        $_SESSION['checkout_item_ids'] = array_keys($validatedIds);
        $this->redirect('/?page=customer-checkout');
    }

    public function createOrder(): void
    {
        if (!csrf_token_matches()) {
            http_response_code(403);
            exit('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
        }
        $this->requireCustomer();

        $fullCart = $_SESSION['cart'] ?? [];
        $selectedIds = $_SESSION['checkout_item_ids'] ?? [];
        if (!is_array($fullCart) || !is_array($selectedIds) || $selectedIds === []) {
            $this->checkoutError('Pilih produk dari keranjang sebelum checkout.');
        }

        $cart = [];
        foreach ($selectedIds as $itemId) {
            if (
                !is_string($itemId)
                || !preg_match('/^[a-f0-9]{32}$/D', $itemId)
                || !isset($fullCart[$itemId])
                || !is_array($fullCart[$itemId])
            ) {
                $this->checkoutError('Pilihan produk tidak valid. Pilih kembali dari keranjang.');
            }
            $cart[$itemId] = $fullCart[$itemId];
        }

        $productController = new ProductController();
        $items = [];
        $quantitiesByProduct = [];
        $standardQuantitiesByProduct = [];
        foreach ($cart as $itemId => $item) {
            if (!is_string($itemId) || !preg_match('/^[a-f0-9]{32}$/D', $itemId) || !is_array($item)) {
                $this->checkoutError('Data keranjang tidak valid. Periksa kembali keranjang Anda.');
            }

            $productId = filter_var($item['id_produk'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $product = $productId === false ? false : $productController->getProductById($productId);
            $quantity = read_int($item['qtySprei'] ?? null);
            if (!$product || $quantity === null || $quantity < 1 || $quantity > 50) {
                $this->checkoutError('Produk atau jumlah pesanan tidak valid. Periksa kembali keranjang Anda.');
            }

            $category = product_normalize_category((string) $product['kategori_produk']);
            if (
                isset($item['kategori_produk'])
                && (
                    !is_string($item['kategori_produk'])
                    || product_normalize_category($item['kategori_produk']) !== $category
                )
            ) {
                $this->checkoutError('Kategori produk telah berubah. Periksa kembali spesifikasi dari halaman detail.');
            }

            $isPillowBolster = product_is_pillow_bolster_category($category);
            $mode = $isPillowBolster ? 'standard' : ($item['mode'] ?? '');
            if (!in_array($mode, ['standard', 'custom'], true)) {
                $this->checkoutError('Tipe ukuran tidak valid. Periksa kembali keranjang Anda.');
            }

            $dimensions = [
                'panjang' => (int) ($product['panjang_default'] ?? $product['panjang_sarung_bantal_standar']),
                'lebar' => (int) ($product['lebar_default'] ?? $product['lebar_sarung_bantal_standar']),
                'tinggi' => $isPillowBolster ? null : (int) $product['tinggi_standar'],
            ];
            if ($mode === 'standard' && !$isPillowBolster) {
                foreach (['panjang', 'lebar'] as $field) {
                    $value = read_int($item[$field] ?? $dimensions[$field]);
                    if ($value === null || $value < 1) {
                        $this->checkoutError('Ukuran standar produk tidak valid. Pilih kembali dari halaman detail.');
                    }
                    $dimensions[$field] = $value;
                }
            }
            $fabric = is_string($item['jenis_kain'] ?? null)
                ? $item['jenis_kain']
                : (string) ($product['jenis_kain'] ?? '');
            $bedcoverLength = null;
            $bedcoverWidth = null;
            if ($mode === 'custom' && !$isPillowBolster) {
                $customFields = $category === 'BED_COVER'
                    ? ['panjang', 'lebar']
                    : ['panjang', 'lebar', 'tinggi'];
                $customDimensions = $this->readCustomDimensions($item, $customFields);
                if ($customDimensions === null) {
                    $this->checkoutError('Ukuran custom harus berupa angka antara 1 dan 1000 cm.');
                }
                $dimensions = array_merge($dimensions, $customDimensions);
                if ($category === 'SPREI_BED_COVER') {
                    $bedcoverDimensions = $this->readCustomDimensions(
                        $item,
                        ['bedcover_length', 'bedcover_width']
                    );
                    if ($bedcoverDimensions === null) {
                        $this->checkoutError('Ukuran custom bedcover harus berupa angka antara 1 dan 1000 cm.');
                    }
                    $bedcoverLength = $bedcoverDimensions['bedcover_length'];
                    $bedcoverWidth = $bedcoverDimensions['bedcover_width'];
                }
            }

            $allowsExtras = in_array($category, ['SPREI', 'SPREI_BED_COVER'], true);
            $extras = $this->validateExtras($allowsExtras, $item['qtyBantal'] ?? 0, $item['qtyGuling'] ?? 0);
            $note = $item['catatan'] ?? '';
            if ($extras === null || !$this->isValidNote($note)) {
                $this->checkoutError('Spesifikasi produk tidak valid. Periksa kembali keranjang Anda.');
            }
            $pillows = $extras['bantal'];
            $bolsters = $extras['guling'];
            $unitPrice = null;
            if ($mode === 'standard') {
                $unitPrice = product_standard_order_unit_price(
                    $product,
                    $productController->getProductVariants($productId),
                    $dimensions['panjang'],
                    $dimensions['lebar'],
                    $pillows,
                    $bolsters
                );
                if ($unitPrice === null) {
                    $this->checkoutError('Harga ukuran standar tidak tersedia. Periksa kembali pilihan ukuran Anda.');
                }
            }
            $orderNote = trim($note);
            if ($mode === 'custom' && $category === 'BED_COVER') {
                $orderNote = trim($orderNote . ($orderNote === '' ? '' : "\n")
                    . 'Ukuran custom bedcover: ' . $dimensions['panjang'] . ' × ' . $dimensions['lebar'] . ' cm.');
            } elseif ($mode === 'custom' && $category === 'SPREI_BED_COVER') {
                $orderNote = trim($orderNote . ($orderNote === '' ? '' : "\n")
                    . 'Ukuran custom bedcover: ' . $bedcoverLength . ' × ' . $bedcoverWidth . ' cm.');
            }

            $quantitiesByProduct[$productId] = ($quantitiesByProduct[$productId] ?? 0) + $quantity;
            if ($mode === 'standard') {
                $standardQuantitiesByProduct[$productId] = ($standardQuantitiesByProduct[$productId] ?? 0) + $quantity;
            }
            $items[] = [
                'id_produk' => (int) $product['id_produk'],
                'nama_produk' => (string) $product['nama_produk'],
                'kategori_produk' => $category,
                'stok' => (int) $product['stok'],
                'mode' => $mode,
                'jumlah' => $quantity,
                'panjang' => $dimensions['panjang'],
                'lebar' => $dimensions['lebar'],
                'tinggi' => $dimensions['tinggi'],
                'cover_dimensions' => product_standard_cover_dimensions($product),
                'bedcover_length' => $bedcoverLength,
                'bedcover_width' => $bedcoverWidth,
                'bantal' => $pillows,
                'guling' => $bolsters,
                'catatan' => trim($note),
                'catatan_order' => $orderNote,
                'harga_satuan' => $unitPrice,
                'jenis_kain' => $fabric !== '' ? $fabric : null,
            ];
        }

        foreach ($items as $item) {
            if (
                $quantitiesByProduct[$item['id_produk']] > 50
                || ($standardQuantitiesByProduct[$item['id_produk']] ?? 0) > $item['stok']
            ) {
                $this->checkoutError('Jumlah pesanan melebihi stok yang tersedia. Periksa kembali keranjang Anda.');
            }
        }

        $shippingMethods = [
            'instan' => 'INSTANT_GOJEK',
            'jne' => 'EKSPEDISI_JNE',
            'jnt' => 'EKSPEDISI_JNT',
        ];
        $shippingMethod = $_POST['metode'] ?? '';
        if (!is_string($shippingMethod) || !isset($shippingMethods[$shippingMethod])) {
            $this->checkoutError('Pilih metode pengiriman yang valid.');
        }
        if (($_POST['setuju'] ?? '') !== '1') {
            $this->checkoutError('Konfirmasi ukuran wajib disetujui sebelum pesanan dikirim.');
        }

        $fields = [
            'alamat' => [2000, true],
            'catatan_alamat' => [1000, false],
            'catatan_kirim' => [1000, false],
        ];
        $orderData = [];
        foreach ($fields as $field => [$maxLength, $required]) {
            $value = $_POST[$field] ?? '';
            if (!is_string($value) || !$this->isWithinLength($value, $maxLength)) {
                $this->checkoutError('Periksa kembali data pengiriman dan catatan pesanan Anda.');
            }
            $value = trim($value);
            if ($required && $value === '') {
                $this->checkoutError('Alamat pengiriman wajib diisi.');
            }
            $orderData[$field] = $value;
        }

        global $pdo;
        require_once __DIR__ . '/../models/OrderModel.php';
        try {
            $createdOrder = (new OrderModel($pdo))->createOrder(
                [
                    'id_user' => (int) $_SESSION['id_user'],
                    'alamat_pengiriman' => $orderData['alamat'],
                    'catatan_alamat' => $orderData['catatan_alamat'],
                    'metode_pengiriman' => $shippingMethods[$shippingMethod],
                    'catatan_pengiriman' => $orderData['catatan_kirim'],
                    'cart_item_ids' => array_keys($cart),
                ],
                array_map(static function (array $item): array {
                    return [
                        'id_produk' => $item['id_produk'],
                        'kategori_produk' => $item['kategori_produk'],
                        'tipe_ukuran' => match ($item['mode']) {
                            'standard' => 'STANDAR',
                            'custom' => 'CUSTOM',
                        },
                        'jumlah' => $item['jumlah'],
                        'harga_satuan' => $item['harga_satuan'],
                        'panjang' => $item['panjang'],
                        'lebar' => $item['lebar'],
                        'tinggi' => $item['tinggi'],
                        'tambah_sarban' => $item['bantal'],
                        'tambah_sargul' => $item['guling'],
                        ...$item['cover_dimensions'],
                        'catatan_pesanan' => $item['catatan_order'],
                    ];
                }, $items)
            );
        } catch (PDOException $error) {
            // 23514 = stok tidak mencukupi (trigger trg_detail_pesanan_potong_stok)
            if ($error->getCode() === '23514') {
                $this->checkoutError('Stok produk tidak mencukupi. Periksa kembali keranjang Anda.');
            }
            throw $error;
        }
        $orderId = $createdOrder['id_pesanan'];

        foreach (array_keys($cart) as $itemId) {
            unset($_SESSION['cart'][$itemId]);
        }
        if (($_SESSION['cart'] ?? []) === []) {
            unset($_SESSION['cart']);
        }
        unset(
            $_SESSION['checkout_item_ids'],
            $_SESSION['checkout_form'],
            $_SESSION['checkout_message'],
            $_SESSION['checkout_message_type']
        );
        $_SESSION['pesanan_terakhir'] = [
            'id' => $orderId,
            'kode' => $createdOrder['no_invoice'],
            'produk' => array_column($items, 'nama_produk'),
        ];
        $this->redirect('/?page=customer-checkout&berhasil=1');
    }

    public function addToCart(): void
    {
        if (!csrf_token_matches()) {
            http_response_code(403);
            exit('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
        }

        $rawProductId = $_POST['id_produk'] ?? null;
        $productId = is_string($rawProductId) || is_int($rawProductId)
            ? filter_var($rawProductId, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ])
            : false;

        if ($productId === false || $productId === null) {
            $this->setCartMessage('Produk tidak valid.', 'error');
            $this->redirect('/?page=customer-catalog');
        }

        $productController = new ProductController();
        $product = $productController->getProductById($productId);
        if (!$product) {
            http_response_code(404);
            $this->setCartMessage('Produk tidak ditemukan.', 'error');
            $this->redirect('/?page=customer-catalog');
        }

        $category = product_normalize_category((string) $product['kategori_produk']);
        $stock = (int) $product['stok'];
        $quantity = read_int($_POST['qtySprei'] ?? null);
        $isPillowBolster = product_is_pillow_bolster_category($category);
        $mode = $isPillowBolster ? 'standard' : ($_POST['mode'] ?? '');
        if (!in_array($mode, ['standard', 'custom'], true)) {
            $this->setCartMessage('Tipe ukuran tidak valid.', 'error');
            $this->redirect('/?page=customer-detail&id=' . $productId);
        }

        if (
            $quantity === null
            || $quantity < 1
            || $quantity > 50
            || ($mode === 'standard' && ($stock < 1 || $quantity > $stock))
        ) {
            $this->setCartMessage('Jumlah produk melebihi stok yang tersedia.', 'error');
            $this->redirect('/?page=customer-detail&id=' . $productId);
        }

        $dimensions = [
            'length' => (int) ($product['panjang_default'] ?? $product['panjang_sarung_bantal_standar']),
            'width' => (int) ($product['lebar_default'] ?? $product['lebar_sarung_bantal_standar']),
            'height' => $isPillowBolster ? null : (int) $product['tinggi_standar'],
        ];
        $fabric = (string) ($product['jenis_kain'] ?? '');

        if ($mode === 'standard' && !$isPillowBolster) {
            foreach (['length', 'width'] as $field) {
                $value = read_int($_POST[$field] ?? null);
                if ($value === null || $value < 1) {
                    $this->setCartMessage('Ukuran standar tidak valid. Pilih kembali ukuran produk.', 'error');
                    $this->redirect('/?page=customer-detail&id=' . $productId);
                }
                $dimensions[$field] = $value;
            }
        }

        $bedcoverLength = null;
        $bedcoverWidth = null;
        $spreiLength = null;
        $spreiWidth = null;
        if ($mode === 'custom' && !$isPillowBolster) {
            $customFields = $category === 'BED_COVER'
                ? ['length', 'width']
                : ['length', 'width', 'height'];
            $customDimensions = $this->readCustomDimensions($_POST, $customFields);
            if ($customDimensions === null) {
                $this->setCartMessage('Ukuran custom tidak valid. Periksa kembali dimensi yang dimasukkan.', 'error');
                $this->redirect('/?page=customer-detail&id=' . $productId);
            }
            $dimensions = array_merge($dimensions, $customDimensions);
            if ($category === 'BED_COVER') {
                $bedcoverLength = $dimensions['length'];
                $bedcoverWidth = $dimensions['width'];
            } elseif ($category === 'SPREI_BED_COVER') {
                $spreiLength = $dimensions['length'];
                $spreiWidth = $dimensions['width'];
                $bedcoverDimensions = $this->readCustomDimensions(
                    $_POST,
                    ['bedcover_length', 'bedcover_width']
                );
                if ($bedcoverDimensions === null) {
                    $this->setCartMessage('Ukuran custom bedcover tidak valid. Periksa kembali panjang dan lebarnya.', 'error');
                    $this->redirect('/?page=customer-detail&id=' . $productId);
                }
                $bedcoverLength = $bedcoverDimensions['bedcover_length'];
                $bedcoverWidth = $bedcoverDimensions['bedcover_width'];
            }
        }

        $allowsExtras = in_array($category, ['SPREI', 'SPREI_BED_COVER'], true);
        $extras = $this->validateExtras($allowsExtras, $_POST['qtyBantal'] ?? 0, $_POST['qtyGuling'] ?? 0);
        if ($extras === null) {
            $this->setCartMessage('Jumlah sarung tambahan tidak valid.', 'error');
            $this->redirect('/?page=customer-detail&id=' . $productId);
        }
        $quantityPillow = $extras['bantal'];
        $quantityBolster = $extras['guling'];

        $note = $_POST['catatan'] ?? '';
        if (!$this->isValidNote($note)) {
            $this->setCartMessage('Catatan terlalu panjang.', 'error');
            $this->redirect('/?page=customer-detail&id=' . $productId);
        }

        $cart = $_SESSION['cart'] ?? [];
        if (!is_array($cart)) {
            $cart = [];
        }

        $existingQuantity = 0;
        if ($mode === 'standard') {
            foreach ($cart as $cartItem) {
                if (
                    is_array($cartItem)
                    && (int) ($cartItem['id_produk'] ?? 0) === $productId
                    && ($cartItem['mode'] ?? 'standard') === 'standard'
                ) {
                    $existingQuantity += max(0, (int) ($cartItem['qtySprei'] ?? 0));
                }
            }
        }

        if ($mode === 'standard' && $existingQuantity + $quantity > $stock) {
            $this->setCartMessage('Jumlah pesanan di keranjang melebihi stok yang tersedia.', 'error');
            $this->redirect('/?page=customer-detail&id=' . $productId);
        }

        $unitPrice = null;
        if ($mode === 'standard') {
            $savedVariants = $productController->getProductVariants($productId);
            $unitPrice = product_standard_order_unit_price(
                $product,
                $savedVariants,
                $dimensions['length'],
                $dimensions['width'],
                $quantityPillow,
                $quantityBolster
            );
            if ($unitPrice === null) {
                $this->setCartMessage('Harga ukuran standar tidak tersedia. Pilih ukuran lain atau hubungi Admin.', 'error');
                $this->redirect('/?page=customer-detail&id=' . $productId);
            }
            if (in_array($category, ['BED_COVER', 'SPREI_BED_COVER'], true)) {
                foreach (product_standard_variant_options($product, $savedVariants) as $variant) {
                    if (
                        $variant['length'] === $dimensions['length']
                        && $variant['width'] === $dimensions['width']
                    ) {
                        $bedcoverLength = $variant['bedcover_length'];
                        $bedcoverWidth = $variant['bedcover_width'];
                        if ($category === 'SPREI_BED_COVER') {
                            $spreiLength = $variant['bedcover_length'];
                            $spreiWidth = $variant['bedcover_width'];
                        }
                        break;
                    }
                }
            }
        }

        $itemId = bin2hex(random_bytes(16));
        $item = [
            'id_produk' => $productId,
            'nama_produk' => (string) $product['nama_produk'],
            'gambar_produk' => (string) ($product['gambar_produk'] ?? ''),
            'harga_dasar' => (float) $product['harga_dasar'],
            'harga_satuan' => $unitPrice,
            'kategori_produk' => $category,
            'jenis_kain' => $fabric !== '' ? $fabric : null,
            'mode' => $mode,
            'panjang' => $dimensions['length'],
            'lebar' => $dimensions['width'],
            'tinggi' => $dimensions['height'],
            'bedcover_length' => $bedcoverLength,
            'bedcover_width' => $bedcoverWidth,
            'qtySprei' => $quantity,
            'qtyBantal' => $quantityPillow,
            'qtyGuling' => $quantityBolster,
            'catatan' => trim($note),
        ];
        if ($category === 'SPREI_BED_COVER') {
            $item['sprei_length'] = $spreiLength;
            $item['sprei_width'] = $spreiWidth;
        }
        if ($category === 'BED_COVER') {
            $item['tipe_ukuran'] = $mode === 'standard' ? 'STANDAR' : 'CUSTOM';
            $item['jumlah_bedcover'] = $quantity;
            $item['ukuran_kasur'] = $mode === 'standard'
                ? $dimensions['length'] . ' × ' . $dimensions['width'] . ' cm'
                : null;
            $item['ukuran_bedcover'] = $bedcoverLength !== null && $bedcoverWidth !== null
                ? $bedcoverLength . ' × ' . $bedcoverWidth . ' cm'
                : null;
            $item['status_harga'] = $mode === 'custom' ? 'Ditentukan Admin' : null;
            $item['total_harga'] = $unitPrice === null ? null : $unitPrice * $quantity;
        }

        if (($_SESSION['login'] ?? false) !== true || ($_SESSION['role'] ?? '') !== 'CUSTOMER') {
            $pendingCart = $_SESSION['pending_cart'] ?? [];
            if (!is_array($pendingCart)) {
                $pendingCart = [];
            }
            $isDuplicate = false;
            foreach ($pendingCart as $pendingItem) {
                if ($pendingItem === $item) {
                    $isDuplicate = true;
                    break;
                }
            }
            if (!$isDuplicate) {
                $pendingCart[$itemId] = $item;
            }
            $_SESSION['pending_cart'] = $pendingCart;
            $_SESSION['login_return_url'] = '/?page=customer-detail&id=' . $productId;
            $this->setCartMessage('Silakan login dengan akun customer terlebih dahulu. Pesanan Anda akan otomatis masuk ke keranjang setelah login.', 'error');
            $this->redirect('/?page=customer-login');
        }

        $cart[$itemId] = $item;
        $this->persistCartItem($itemId, $item);
        $_SESSION['cart'] = $cart;

        $this->setCartMessage('Produk berhasil ditambahkan ke keranjang.', 'success');
        $this->redirect('/?page=customer-cart');
    }

    public function updateCart(): void
    {
        if (!csrf_token_matches()) {
            http_response_code(403);
            exit('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
        }
        $this->requireCustomer();

        $itemId = $_POST['item_id'] ?? '';
        if (!is_string($itemId) || !preg_match('/^[a-f0-9]{32}$/D', $itemId)) {
            $this->setCartMessage('Item keranjang tidak valid.', 'error');
            $this->redirect('/?page=customer-cart');
        }

        $cart = $_SESSION['cart'] ?? [];
        if (!is_array($cart) || !isset($cart[$itemId]) || !is_array($cart[$itemId])) {
            $this->setCartMessage('Item tersebut tidak ditemukan di keranjang.', 'error');
            $this->redirect('/?page=customer-cart');
        }

        $productId = filter_var($cart[$itemId]['id_produk'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $quantity = read_int($_POST['qtySprei'] ?? null);
        $product = $productId === false ? false : (new ProductController())->getProductById($productId);
        $isEdit = ($_POST['edit_cart'] ?? '') === '1';

        if (!$product || $quantity === null || $quantity < 1) {
            $this->setCartMessage('Produk atau jumlah pesanan tidak valid.', 'error');
            $this->redirect('/?page=customer-cart');
        }

        $category = product_normalize_category((string) $product['kategori_produk']);
        $isPillowBolster = product_is_pillow_bolster_category($category);
        $mode = $isPillowBolster
            ? 'standard'
            : ($isEdit ? ($_POST['mode'] ?? '') : ($cart[$itemId]['mode'] ?? 'standard'));
        if ($isEdit && !in_array($mode, ['standard', 'custom'], true)) {
            $this->setCartMessage('Tipe ukuran tidak valid.', 'error');
            $this->redirect('/?page=customer-cart');
        }

        $stock = (int) $product['stok'];
        $otherStandardQuantity = 0;
        foreach ($cart as $otherId => $cartItem) {
            if (
                $otherId !== $itemId
                && is_array($cartItem)
                && (int) ($cartItem['id_produk'] ?? 0) === $productId
                && ($cartItem['mode'] ?? 'standard') !== 'custom'
            ) {
                $otherStandardQuantity += max(0, (int) ($cartItem['qtySprei'] ?? 0));
            }
        }

        if (
            $quantity > 50
            || ($mode !== 'custom' && (
                $stock < 1
                || $quantity > $stock
                || $otherStandardQuantity + $quantity > $stock
            ))
        ) {
            $this->setCartMessage('Jumlah pesanan melebihi stok yang tersedia.', 'error');
            $this->redirect('/?page=customer-cart');
        }

        $bedcoverLength = $cart[$itemId]['bedcover_length'] ?? null;
        $bedcoverWidth = $cart[$itemId]['bedcover_width'] ?? null;
        $spreiLength = $cart[$itemId]['sprei_length'] ?? null;
        $spreiWidth = $cart[$itemId]['sprei_width'] ?? null;
        if ($isEdit) {
            $keepStandardSize = ($cart[$itemId]['mode'] ?? 'standard') === 'standard';
            $dimensions = [
                'panjang' => (int) ($isPillowBolster
                    ? ($product['panjang_default'] ?? $product['panjang_sarung_bantal_standar'])
                    : ($keepStandardSize ? ($cart[$itemId]['panjang'] ?? $product['panjang_default']) : $product['panjang_default'])),
                'lebar' => (int) ($isPillowBolster
                    ? ($product['lebar_default'] ?? $product['lebar_sarung_bantal_standar'])
                    : ($keepStandardSize ? ($cart[$itemId]['lebar'] ?? $product['lebar_default']) : $product['lebar_default'])),
                'tinggi' => $isPillowBolster
                    ? null
                    : (int) ($keepStandardSize ? ($cart[$itemId]['tinggi'] ?? $product['tinggi_standar']) : $product['tinggi_standar']),
            ];
            $bedcoverLength = null;
            $bedcoverWidth = null;
            if ($mode === 'custom' && !$isPillowBolster) {
                $customFields = $category === 'BED_COVER'
                    ? ['panjang', 'lebar']
                    : ['panjang', 'lebar', 'tinggi'];
                $customDimensions = $this->readCustomDimensions($_POST, $customFields);
                if ($customDimensions === null) {
                    $this->setCartMessage('Ukuran custom tidak valid. Periksa kembali dimensi yang dimasukkan.', 'error');
                    $this->redirect('/?page=customer-cart');
                }
                $dimensions = array_merge($dimensions, $customDimensions);
                if ($category === 'BED_COVER') {
                    $bedcoverLength = $dimensions['panjang'];
                    $bedcoverWidth = $dimensions['lebar'];
                } elseif ($category === 'SPREI_BED_COVER') {
                    $spreiLength = $dimensions['panjang'];
                    $spreiWidth = $dimensions['lebar'];
                    $bedcoverDimensions = $this->readCustomDimensions(
                        $_POST,
                        ['bedcover_length', 'bedcover_width']
                    );
                    if ($bedcoverDimensions === null) {
                        $this->setCartMessage('Ukuran custom bedcover tidak valid. Periksa kembali panjang dan lebarnya.', 'error');
                        $this->redirect('/?page=customer-cart');
                    }
                    $bedcoverLength = $bedcoverDimensions['bedcover_length'];
                    $bedcoverWidth = $bedcoverDimensions['bedcover_width'];
                }
            }

            $allowsExtras = in_array($category, ['SPREI', 'SPREI_BED_COVER'], true);
            $extraSets = $_POST['qtySet'] ?? null;
            $extras = $this->validateExtras(
                $allowsExtras,
                $extraSets ?? ($_POST['qtyBantal'] ?? 0),
                $extraSets ?? ($_POST['qtyGuling'] ?? 0)
            );
            if ($extras === null) {
                $this->setCartMessage('Jumlah sarung tambahan tidak valid.', 'error');
                $this->redirect('/?page=customer-cart');
            }
            $quantityPillow = $extras['bantal'];
            $quantityBolster = $extras['guling'];

            $note = $_POST['catatan'] ?? '';
            if (!$this->isValidNote($note)) {
                $this->setCartMessage('Catatan terlalu panjang.', 'error');
                $this->redirect('/?page=customer-cart');
            }

            $cart[$itemId]['mode'] = $mode;
            $cart[$itemId]['kategori_produk'] = $category;
            $cart[$itemId]['panjang'] = $dimensions['panjang'];
            $cart[$itemId]['lebar'] = $dimensions['lebar'];
            $cart[$itemId]['tinggi'] = $dimensions['tinggi'];
            $cart[$itemId]['bedcover_length'] = $bedcoverLength;
            $cart[$itemId]['bedcover_width'] = $bedcoverWidth;
            $cart[$itemId]['qtyBantal'] = $quantityPillow;
            $cart[$itemId]['qtyGuling'] = $quantityBolster;
            $cart[$itemId]['catatan'] = trim($note);
        }

        $cart[$itemId]['qtySprei'] = $quantity;
        $quantityPillow = (int) ($cart[$itemId]['qtyBantal'] ?? 0);
        $quantityBolster = (int) ($cart[$itemId]['qtyGuling'] ?? 0);
        $savedVariants = [];
        if ($mode === 'custom' && !$isPillowBolster) {
            $cart[$itemId]['harga_satuan'] = null;
        } else {
            $priceLength = (int) ($cart[$itemId]['panjang'] ?? $product['panjang_default'] ?? 0);
            $priceWidth = (int) ($cart[$itemId]['lebar'] ?? $product['lebar_default'] ?? 0);
            $savedVariants = (new ProductController())->getProductVariants($productId);
            $unitPrice = product_standard_order_unit_price(
                $product,
                $savedVariants,
                $priceLength,
                $priceWidth,
                $quantityPillow,
                $quantityBolster
            );
            if ($unitPrice === null) {
                $this->setCartMessage('Harga ukuran standar tidak tersedia. Periksa kembali spesifikasi produk.', 'error');
                $this->redirect('/?page=customer-cart');
            }
            $cart[$itemId]['harga_satuan'] = $unitPrice;
        }
        if (in_array($category, ['BED_COVER', 'SPREI_BED_COVER'], true)) {
            if ($mode === 'standard') {
                foreach (product_standard_variant_options($product, $savedVariants) as $variant) {
                    if (
                        $variant['length'] === (int) ($cart[$itemId]['panjang'] ?? 0)
                        && $variant['width'] === (int) ($cart[$itemId]['lebar'] ?? 0)
                    ) {
                        $bedcoverLength = $variant['bedcover_length'];
                        $bedcoverWidth = $variant['bedcover_width'];
                        if ($category === 'SPREI_BED_COVER') {
                            $spreiLength = $variant['bedcover_length'];
                            $spreiWidth = $variant['bedcover_width'];
                        }
                        break;
                    }
                }
            }
            if ($mode === 'custom' && $category === 'SPREI_BED_COVER') {
                $spreiLength = (int) ($cart[$itemId]['panjang'] ?? 0);
                $spreiWidth = (int) ($cart[$itemId]['lebar'] ?? 0);
            }
            $cart[$itemId]['bedcover_length'] = $bedcoverLength;
            $cart[$itemId]['bedcover_width'] = $bedcoverWidth;
            if ($category === 'SPREI_BED_COVER') {
                $cart[$itemId]['sprei_length'] = $spreiLength;
                $cart[$itemId]['sprei_width'] = $spreiWidth;
            }
            $cart[$itemId]['tipe_ukuran'] = $mode === 'standard' ? 'STANDAR' : 'CUSTOM';
            $cart[$itemId]['jumlah_bedcover'] = $quantity;
            $cart[$itemId]['ukuran_kasur'] = $mode === 'standard'
                ? (int) ($cart[$itemId]['panjang'] ?? 0) . ' × '
                    . (int) ($cart[$itemId]['lebar'] ?? 0) . ' cm'
                : null;
            $cart[$itemId]['ukuran_bedcover'] = $bedcoverLength !== null && $bedcoverWidth !== null
                ? $bedcoverLength . ' × ' . $bedcoverWidth . ' cm'
                : null;
            $cart[$itemId]['status_harga'] = $mode === 'custom' ? 'Ditentukan Admin' : null;
            $cart[$itemId]['total_harga'] = $cart[$itemId]['harga_satuan'] === null
                ? null
                : $cart[$itemId]['harga_satuan'] * $quantity;
        }
        $this->persistCartItem($itemId, $cart[$itemId]);
        $_SESSION['cart'] = $cart;
        $this->setCartMessage(
            $isEdit
                ? 'Pesanan berhasil diperbarui.'
                : 'Jumlah pesanan berhasil diperbarui.',
            'success'
        );
        $this->redirect('/?page=customer-cart');
    }

    public function removeFromCart(): void
    {
        if (!csrf_token_matches()) {
            http_response_code(403);
            exit('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.');
        }
        $this->requireCustomer();

        $itemId = $_POST['item_id'] ?? '';
        if (!is_string($itemId) || !preg_match('/^[a-f0-9]{32}$/D', $itemId)) {
            $this->setCartMessage('Item keranjang tidak valid.', 'error');
            $this->redirect('/?page=customer-cart');
        }

        if (!isset($_SESSION['cart'][$itemId])) {
            $this->setCartMessage('Item tersebut tidak ditemukan di keranjang.', 'error');
            $this->redirect('/?page=customer-cart');
        }

        global $pdo;
        $cartModel = new CartModel($pdo);
        $cartModel->removeItem((int) $_SESSION['id_user'], $itemId);
        unset($_SESSION['cart'][$itemId]);
        $this->setCartMessage('Item berhasil dihapus dari keranjang.', 'success');
        $this->redirect('/?page=customer-cart');
    }

    private function persistCartItem(string $itemId, array $item): void
    {
        global $pdo;

        $userId = filter_var($_SESSION['id_user'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($userId === false || $userId === null) {
            throw new UnexpectedValueException('ID customer tidak valid saat menyimpan keranjang.');
        }

        $cartModel = new CartModel($pdo);
        $cartModel->saveItem($userId, $itemId, $item);
    }

    private function requireCustomer(): void
    {
        if (is_customer_session()) {
            return;
        }

        $this->setCartMessage('Silakan login terlebih dahulu untuk mengakses keranjang.', 'error');
        $this->redirect('/?page=customer-login');
    }

    private function setCartMessage(string $message, string $type): void
    {
        $_SESSION['cart_message'] = $message;
        $_SESSION['cart_message_type'] = $type;
    }

    private function isWithinLength(string $value, int $maxLength): bool
    {
        $characterCount = preg_match_all('/./us', $value, $matches);
        return strlen($value) <= $maxLength * 4
            && $characterCount !== false
            && $characterCount <= $maxLength;
    }

    /**
     * Validasi jumlah sarung bantal/guling tambahan (0-20).
     * Mengembalikan ['bantal' => int, 'guling' => int], atau null bila tidak valid.
     */
    private function validateExtras(bool $allowsExtras, $pillowRaw, $bolsterRaw): ?array
    {
        $pillows = $allowsExtras ? read_int($pillowRaw) : 0;
        $bolsters = $allowsExtras ? read_int($bolsterRaw) : 0;
        if (
            $pillows === null || $pillows < 0 || $pillows > 20 ||
            $bolsters === null || $bolsters < 0 || $bolsters > 20 ||
            $pillows !== $bolsters
        ) {
            return null;
        }

        return ['bantal' => $pillows, 'guling' => $bolsters];
    }

    private function readCustomDimensions(array $source, array $fields): ?array
    {
        $dimensions = [];
        foreach ($fields as $field) {
            $value = read_int($source[$field] ?? null);
            if ($value === null || $value < 1 || $value > 1000) {
                return null;
            }
            $dimensions[$field] = $value;
        }

        return $dimensions;
    }

    /** Validasi catatan pesanan (maksimal 1000 karakter). null bila tidak valid. */
    private function isValidNote($note): bool
    {
        return is_string($note) && $this->isWithinLength($note, 1000);
    }

    private function checkoutError(string $message): void
    {
        $_SESSION['checkout_message'] = $message;
        $_SESSION['checkout_message_type'] = 'error';
        $formFields = ['alamat', 'catatan_alamat', 'metode', 'catatan_kirim'];
        $_SESSION['checkout_form'] = [];
        foreach ($formFields as $field) {
            if (isset($_POST[$field]) && is_string($_POST[$field])) {
                $_SESSION['checkout_form'][$field] = $_POST[$field];
            }
        }

        $this->redirect('/?page=customer-checkout');
    }

    private function redirect(string $url): void
    {
        header('Location: ' . $url, true, 303);
        exit;
    }
}
