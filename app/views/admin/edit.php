<?php
require_admin_view();

require_once __DIR__ . '/../../controllers/ProductController.php';

$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($id === false || $id === null) {
    http_response_code(400);
    exit('ID produk tidak valid.');
}

$controller = new ProductController();
$product = $controller->getProductById($id);

if (!$product) {
    http_response_code(404);
    exit('Produk tidak ditemukan.');
}
$product['variasi'] = $controller->getProductVariants($id);
$product['kategori_jual'] = array_column($controller->getCatalogProductTypes($id), 'kategori_produk');

$isEdit = true;
require __DIR__ . '/product-form.php';
