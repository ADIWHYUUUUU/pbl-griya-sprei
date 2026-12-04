<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/upload.php';
require_once __DIR__ . '/../helpers/product_pricing.php';
require_once __DIR__ . '/../models/ProductModel.php';

class ProductController
{
    private $model;

    public function __construct()
    {
        global $pdo;

        $this->model = new ProductModel($pdo);
    }

    private function readStandardCoverSizes(bool $isPillowBolster): array
    {
        $sizes = [];
        foreach ([
            'panjang_sarung_bantal_standar',
            'lebar_sarung_bantal_standar',
            'panjang_sarung_guling_standar',
            'lebar_sarung_guling_standar',
        ] as $field) {
            $input = $_POST[$field] ?? null;
            $sizes[$field] = $isPillowBolster
                ? (is_string($input) || is_int($input)
                    ? filter_var($input, FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1, 'max_range' => 2147483647],
                    ])
                    : false)
                : null;
        }

        return $sizes;
    }

    private function readPostText(string $field, string $default = ''): string
    {
        $value = $_POST[$field] ?? $default;
        if (!is_string($value)) {
            http_response_code(400);
            exit('Data produk tidak valid.');
        }

        return trim($value);
    }

    private function authorizeAdminPost(bool $redirectOnFailure = false)
    {
        ensure_session_started();

        if (!is_admin_session()) {
            if ($redirectOnFailure) {
                header('Location: /?page=admin-login&reason=product-delete', true, 303);
                exit;
            }

            http_response_code(403);
            exit('Akses ditolak.');
        }

        require_post_method();

        if (!csrf_token_matches()) {
            if ($redirectOnFailure) {
                $_SESSION['product_delete_error'] = 'Formulir hapus sudah tidak berlaku. Silakan klik Hapus lagi.';
                header('Location: /?page=admin-products', true, 303);
                exit;
            }

            http_response_code(403);
            exit('Token CSRF tidak valid.');
        }
    }

    public function getAllProducts()
    {
        return $this->model->getAllProducts();
    }

    public function getFeaturedProducts()
    {
        return $this->model->getFeaturedProducts();
    }

    // =========================================
    // READ - PRODUK BERDASARKAN ID
    // =========================================
    public function getProductById($id)
    {
        return $this->model->getProductById($id);
    }

    public function getProductVariants($id): array
    {
        return $this->model->getProductVariants($id);
    }

    private function readProductVariants(
        string $category,
        array $product
    ): array {
        $variantType = product_category_variant_type($category);
        if ($variantType === null) {
            return [];
        }

        $catalog = product_variant_sizes($category, $product['variasi'] ?? []);
        $allSubmitted = $_POST['variasi'] ?? [];
        if (!is_array($allSubmitted)) {
            http_response_code(400);
            exit('Data variasi produk tidak valid.');
        }
        $submitted = $allSubmitted[$category] ?? [];
        if (!is_array($submitted)) {
            http_response_code(400);
            exit('Data variasi produk tidak valid.');
        }

        $savedPrices = [];
        foreach ($product['variasi'] ?? [] as $variation) {
            if (($variation['jenis_variasi'] ?? '') === $variantType) {
                $key = (int) $variation['panjang_kasur'] . 'x' . (int) $variation['lebar_kasur'];
                $savedPrices[$key] = $variation;
            }
        }

        $variants = [];
        foreach ($catalog as $key => $size) {
            $priceInput = $submitted[$key] ?? '';
            if (!is_string($priceInput)) {
                http_response_code(400);
                exit('Harga variasi produk tidak valid.');
            }

            $priceInput = trim($priceInput);
            $saved = $savedPrices[$key] ?? null;
            if ($priceInput === '' && $saved !== null) {
                $price = (float) $saved['harga'];
            } elseif ($priceInput === '') {
                continue;
            } elseif (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $priceInput)) {
                http_response_code(400);
                exit('Harga harus berupa angka rupiah yang valid.');
            } else {
                $price = (float) $priceInput;
            }

            if (!is_finite($price) || $price <= 0 || $price > 9999999999.99) {
                http_response_code(400);
                exit('Harga variasi harus lebih dari Rp0 dan tidak melebihi batas database.');
            }

            $variants[] = [
                'jenis_variasi' => $variantType,
                'panjang_kasur' => $size['length'],
                'lebar_kasur' => $size['width'],
                'panjang_bedcover' => $size['bedcover_length'],
                'lebar_bedcover' => $size['bedcover_width'],
                'isi_sarung' => $size['included_sets'],
                'harga' => $price,
            ];
        }

        $newSizes = $_POST['ukuran_baru'][$category] ?? [];
        if (!is_array($newSizes) || count($newSizes) > 30) {
            http_response_code(400);
            exit('Maksimal 30 ukuran baru per kategori dalam satu kali simpan.');
        }
        foreach ($newSizes as $row) {
            if (!is_array($row)) {
                http_response_code(400);
                exit('Data ukuran baru tidak valid.');
            }
            $fields = $category === 'SPREI'
                ? ['panjang_kasur' => 2147483647, 'lebar_kasur' => 2147483647, 'isi_sarung' => 2]
                : ['panjang_kasur' => 2147483647, 'lebar_kasur' => 2147483647, 'panjang_bedcover' => 2147483647, 'lebar_bedcover' => 2147483647];
            $variant = [
                'jenis_variasi' => $variantType,
                'panjang_bedcover' => null,
                'lebar_bedcover' => null,
                'isi_sarung' => null,
            ];
            foreach ($fields as $field => $max) {
                $raw = $row[$field] ?? null;
                $value = is_string($raw) ? filter_var($raw, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1, 'max_range' => $max],
                ]) : false;
                if ($value === false) {
                    http_response_code(400);
                    exit('Lengkapi ukuran baru dengan angka yang valid.');
                }
                $variant[$field] = $value;
            }

            $key = $variant['panjang_kasur'] . 'x' . $variant['lebar_kasur'];
            if (isset($catalog[$key])) {
                http_response_code(400);
                exit('Ukuran ' . str_replace('x', ' × ', $key) . ' cm sudah ada di kategori ' . product_category_label($category) . '. Isi harga pada baris yang tersedia.');
            }
            $price = $row['harga'] ?? null;
            if (!is_string($price) || !preg_match('/^\d+(?:\.\d{1,2})?$/D', $price) || (float) $price <= 0 || (float) $price > 9999999999.99) {
                http_response_code(400);
                exit('Harga ukuran baru tidak valid.');
            }
            $catalog[$key] = true;
            $variants[] = $variant + ['harga' => (float) $price];
        }

        return $variants;
    }

    private function readExtraSetPrice(array $product = []): float
    {
        $rawPrice = $_POST['tambahan_set_sarung_harga'] ?? ($product['tambahan_set_sarung_harga'] ?? '0');
        if (!is_string($rawPrice) && !is_numeric($rawPrice)) {
            http_response_code(400);
            exit('Biaya tambahan sarung tidak valid.');
        }

        $rawPrice = trim((string) $rawPrice);
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $rawPrice)) {
            http_response_code(400);
            exit('Biaya tambahan sarung tidak valid.');
        }
        $price = (float) $rawPrice;
        if (!is_finite($price) || $price < 0 || $price > 9999999999.99) {
            http_response_code(400);
            exit('Biaya tambahan sarung di luar batas yang diizinkan.');
        }

        return $price;
    }

    // =========================================
    // CREATE - SIMPAN PRODUK
    // =========================================
    public function store()
    {
        $this->authorizeAdminPost();

        $nama = $this->readPostText('nama_produk');
        $submitted = $_POST['kategori_produk'] ?? [];
        if (is_string($submitted)) {
            $submitted = [product_normalize_category($submitted)];
        }
        $allowed = ['SPREI', 'BED_COVER', 'SPREI_BED_COVER', 'SARUNG_BANTAL_GULING'];
        if (!is_array($submitted) || !$submitted) {
            http_response_code(400);
            exit('Pilih minimal satu kategori produk.');
        }
        foreach ($submitted as $category) {
            if (!in_array($category, $allowed, true)) {
                http_response_code(400);
                exit('Kategori produk tidak valid.');
            }
        }
        $categories = array_intersect($allowed, $submitted);
        $jenisKain = $this->readPostText('jenis_kain');
        $motif = $this->readPostText('motif');
        $deskripsi = $this->readPostText('deskripsi');
        $stockInput = $_POST['stok'] ?? null;
        $stok = filter_var(
            (is_string($stockInput) || is_int($stockInput)) ? $stockInput : '',
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 2147483647]]
        );
        if (
            $nama === '' || strlen($nama) > 150 ||
            !in_array($jenisKain, ['TENCEL', 'KATUN_JEPANG', 'KATUN_LOKAL', 'MICROTENCEL', 'MICROTEX'], true) ||
            $stok === false
        ) {
            http_response_code(400);
            exit('Data produk tidak valid. Periksa kembali form.');
        }

        $extraSetPrice = array_intersect($categories, ['SPREI', 'SPREI_BED_COVER'])
            ? $this->readExtraSetPrice()
            : 0;
        $products = [];
        foreach ($categories as $category) {
            $isPillowBolster = $category === 'SARUNG_BANTAL_GULING';
            $variants = $this->readProductVariants($category, []);
            $lowestVariant = null;
            foreach ($variants as $variant) {
                if ($lowestVariant === null || $variant['harga'] < $lowestVariant['harga']) {
                    $lowestVariant = $variant;
                }
            }
            if (!$isPillowBolster && $lowestVariant === null) {
                http_response_code(400);
                exit('Isi minimal satu harga untuk kategori ' . product_category_label($category) . '.');
            }

            $coverSizes = $this->readStandardCoverSizes($isPillowBolster);
            $price = $isPillowBolster
                ? filter_var($this->readPostText('harga_dasar'), FILTER_VALIDATE_FLOAT)
                : $lowestVariant['harga'];
            $height = match ($category) {
                'SARUNG_BANTAL_GULING' => null,
                'SPREI' => filter_var($this->readPostText('tinggi_standar'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1, 'max_range' => 1000],
                ]),
                default => product_default_height_for_fabric($jenisKain),
            };
            if (
                $height === false || in_array(false, $coverSizes, true) ||
                $price === false || !is_finite($price) || $price <= 0 || $price > 9999999999.99
            ) {
                http_response_code(400);
                exit('Data kategori ' . product_category_label($category) . ' tidak valid.');
            }

            $products[] = [
                'nama_produk' => $nama,
                'kategori_produk' => $category,
                'jenis_kain' => $jenisKain,
                'motif' => $motif,
                'tinggi_standar' => $height,
                ...$coverSizes,
                'harga_dasar' => $price,
                'tambahan_set_sarung_harga' => in_array($category, ['SPREI', 'SPREI_BED_COVER'], true) ? $extraSetPrice : 0,
                'stok' => $stok,
                'deskripsi' => $deskripsi,
                'variasi' => $variants,
            ];
        }

        // Validasi upload gambar
        if (
            !isset($_FILES['gambar_produk']) ||
            $_FILES['gambar_produk']['error'] !== UPLOAD_ERR_OK
        ) {
            http_response_code(400);
            exit('Gambar produk wajib diunggah.');
        }

        $file = $_FILES['gambar_produk'];

        if ($file['size'] > 2 * 1024 * 1024) {
            http_response_code(400);
            exit('Ukuran gambar maksimal 2 MB.');
        }

        $allowedMime = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
        ];

        if (@getimagesize($file['tmp_name']) === false) {
            http_response_code(400);
            exit('File bukan gambar yang valid.');
        }

        try {
            $upload = save_upload(
                $file,
                SupabaseStorageService::productBucket(),
                2 * 1024 * 1024,
                $allowedMime
            );
        } catch (InvalidArgumentException $error) {
            http_response_code(400);
            exit($error->getMessage());
        } catch (Throwable $error) {
            error_log('[CREATE PRODUCT IMAGE UPLOAD] ' . $error->getMessage());
            http_response_code(502);
            exit(
                'Gambar gagal diunggah ke Supabase Storage. Detail: '
                . htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            );
        }
        $gambarName = $upload['path'];

        try {
            $this->model->createProducts($products, $gambarName);
        } catch (Throwable $e) {

            try {
                delete_uploaded_file($gambarName, 'produk');
            } catch (Throwable $cleanupError) {
                error_log('[CREATE PRODUCT IMAGE CLEANUP] ' . $cleanupError->getMessage());
            }

            error_log('[CREATE PRODUCT] ' . $e->getMessage());

            http_response_code(500);
            exit('Produk gagal disimpan.');
        }

        header('Location: /?page=admin-products&success=created', true, 303);
        exit;
    }

    // =========================================
    // UPDATE - PROSES EDIT PRODUK + GAMBAR
    // =========================================
    public function update($id)
    {
        $this->authorizeAdminPost();

        // Validasi ID
        $id = is_string($id) || is_int($id)
            ? filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
            ])
            : false;

        if ($id === false || $id === null) {
            http_response_code(400);
            exit('ID produk tidak valid.');
        }

        // Ambil data produk lama
        $product = $this->model->getProductById($id);

        if (!$product) {
            http_response_code(404);
            exit('Produk tidak ditemukan.');
        }
        $product['variasi'] = $this->model->getProductVariants($id);

        // =====================================
        // AMBIL INPUT FORM
        // =====================================

        $savedCategory = product_normalize_category($product['kategori_produk']);
        $nama = $this->readPostText('nama_produk');
        $kategori = product_normalize_category($this->readPostText('kategori_produk', $savedCategory));
        $jenisKain = $this->readPostText('jenis_kain');
        $motif = $this->readPostText('motif');
        $deskripsi = $this->readPostText('deskripsi');

        $isPillowBolster = $kategori === 'SARUNG_BANTAL_GULING';
        $coverSizes = $this->readStandardCoverSizes($isPillowBolster);
        $variants = $this->readProductVariants($kategori, $product);
        $lowestVariant = $variants === [] ? null : array_reduce(
            $variants,
            static fn ($lowest, $variant) => $lowest === null || $variant['harga'] < $lowest['harga'] ? $variant : $lowest
        );
        $heightInput = $_POST['tinggi_standar'] ?? null;
        $tinggi = $isPillowBolster
            ? null
            : ((is_string($heightInput) || is_int($heightInput))
                ? filter_var($heightInput, FILTER_VALIDATE_INT)
                : false);

        if (in_array($kategori, ['BED_COVER', 'SPREI_BED_COVER'], true) && !array_key_exists('tinggi_standar', $_POST)) {
            $savedHeight = (int) ($product['tinggi_standar'] ?? 0);
            $tinggi = $savedCategory === $kategori && $savedHeight > 0
                ? $savedHeight
                : product_default_height_for_fabric($jenisKain);
        }

        $basePriceInput = $_POST['harga_dasar'] ?? null;
        $harga = $isPillowBolster
            ? ((is_string($basePriceInput) || is_int($basePriceInput))
                ? filter_var($basePriceInput, FILTER_VALIDATE_FLOAT)
                : false)
            : ($lowestVariant['harga'] ?? false);

        $stockInput = $_POST['stok'] ?? null;
        $stok = filter_var(
            (is_string($stockInput) || is_int($stockInput)) ? $stockInput : '',
            FILTER_VALIDATE_INT
        );

        if (
            $nama === '' ||
            strlen($nama) > 150 ||
            !in_array($kategori, ['SPREI', 'BED_COVER', 'SPREI_BED_COVER', 'SARUNG_BANTAL_GULING'], true) ||
            !in_array($jenisKain, ['TENCEL', 'KATUN_JEPANG', 'KATUN_LOKAL', 'MICROTENCEL', 'MICROTEX'], true) ||
            in_array(false, $coverSizes, true) ||
            (!$isPillowBolster && ($tinggi === false || $tinggi <= 0)) ||
            ($isPillowBolster && ($harga === false || !is_finite((float) $harga) || $harga <= 0)) ||
            (!$isPillowBolster && $variants === []) ||
            (is_float($harga) && (!is_finite($harga) || $harga <= 0 || $harga > 9999999999.99)) ||
            $stok === false || $stok < 0
        ) {
            http_response_code(400);
            exit('Data produk tidak valid. Periksa kembali form.');
        }
        $extraSetPrice = $this->readExtraSetPrice($product);

        // =====================================
        // PROSES GAMBAR PRODUK
        // =====================================

        // Secara default, gunakan gambar lama
        $gambarName = $product['gambar_produk'];

        $newUploadPath = null;

        // Jika admin mengunggah gambar baru
        if (isset($_FILES['gambar_produk'])) {

            $file = $_FILES['gambar_produk'];

            if ($file['error'] !== UPLOAD_ERR_NO_FILE) {

                if ($file['error'] !== UPLOAD_ERR_OK) {
                    http_response_code(400);
                    exit('Gambar gagal diunggah.');
                }
                if ($file['size'] > 2 * 1024 * 1024) {
                    http_response_code(400);
                    exit('Ukuran gambar maksimal 2 MB.');
                }

                $allowedMime = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                ];

                if (@getimagesize($file['tmp_name']) === false) {
                    http_response_code(400);
                    exit('File bukan gambar yang valid.');
                }

                try {
                    $upload = save_upload(
                        $file,
                        SupabaseStorageService::productBucket(),
                        2 * 1024 * 1024,
                        $allowedMime
                    );
                } catch (InvalidArgumentException $error) {
                    http_response_code(400);
                    exit($error->getMessage());
                } catch (Throwable $error) {
                    error_log('[UPDATE PRODUCT IMAGE UPLOAD] ' . $error->getMessage());
                    http_response_code(502);
                    exit(
                        'Gambar gagal diunggah ke Supabase Storage. Detail: '
                        . htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    );
                }

                $gambarName = $upload['path'];
                $newUploadPath = $upload['path'];
            }
        }

        // =====================================
        // DATA UNTUK MODEL
        // =====================================

        $data = [
            'nama_produk'     => $nama,
            'kategori_produk' => $kategori,
            'jenis_kain'      => $jenisKain,
            'motif'           => $motif,
            'tinggi_standar'  => $tinggi,
            ...$coverSizes,
            'harga_dasar'     => $harga,
            'tambahan_set_sarung_harga' => $extraSetPrice,
            'stok'            => $stok,
            'deskripsi'       => $deskripsi,

            // Wajib dikirim agar tidak terjadi
            // Undefined array key "gambar_produk"
            'gambar_produk'   => $gambarName,
            'variasi'         => $variants,
        ];

        // =====================================
        // UPDATE DATABASE
        // =====================================

        try {

            $saved = $this->model->updateProduct($id, $data);

            if (!$saved) {
                throw new RuntimeException('Update produk gagal.');
            }
        } catch (Throwable $e) {

            // Hapus gambar baru jika database gagal diperbarui
            if ($newUploadPath !== null) {
                try {
                    delete_uploaded_file($newUploadPath, 'produk');
                } catch (Throwable $cleanupError) {
                    error_log('[UPDATE PRODUCT IMAGE CLEANUP] ' . $cleanupError->getMessage());
                }
            }

            error_log('[UPDATE PRODUCT] ' . $e->getMessage());

            http_response_code(500);
            exit('Produk gagal diperbarui. Periksa terminal PHP.');
        }

        // Gambar lama tidak dihapus otomatis.

        // =====================================
        // REDIRECT SETELAH BERHASIL
        // =====================================

        header('Location: /?page=admin-products&success=updated', true, 303);
        exit;
    }

    // =========================================
    // DELETE - HAPUS PRODUK
    // =========================================
    public function delete($id)
    {
        $this->authorizeAdminPost(true);

        $id = filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ]);

        if ($id === false || $id === null) {
            http_response_code(400);
            exit('ID produk tidak valid.');
        }

        try {
            $deletedProduct = $this->model->deleteProduct($id);
        } catch (Throwable $e) {
            if ($e instanceof PDOException && (string) $e->getCode() === '23503') {
                $_SESSION['product_delete_error'] = 'Produk masih tercatat di riwayat pesanan sehingga tidak bisa dihapus.';
            } else {
                error_log('[DELETE PRODUCT] ' . $e->getMessage());
                $_SESSION['product_delete_error'] = 'Produk gagal dihapus. Silakan coba lagi.';
            }
            header('Location: /?page=admin-products', true, 303);
            exit;
        }

        if ($deletedProduct === false) {
            $_SESSION['product_delete_error'] = 'Produk tidak ditemukan atau sudah dihapus.';
            header('Location: /?page=admin-products', true, 303);
            exit;
        }

        try {
            $photoPath = (string) ($deletedProduct['gambar_produk'] ?? '');
            if ($photoPath !== '' && !$this->model->hasProductImage($photoPath)) {
                delete_uploaded_file($photoPath, 'produk');
            }
        } catch (Throwable $cleanupError) {
            error_log('[DELETE PRODUCT IMAGE CLEANUP] ' . $cleanupError->getMessage());
        }

        header('Location: /?page=admin-products&success=deleted', true, 303);
        exit;
    }
}
