<?php

require_once __DIR__ . '/../app/helpers/storage.php';
require_once __DIR__ . '/../app/helpers/request.php';
require_once __DIR__ . '/../app/helpers/product_pricing.php';
require_once __DIR__ . '/../app/helpers/order_display.php';
require_once __DIR__ . '/../app/services/RememberMeService.php';

$action = $_GET['action'] ?? '';
$action = is_string($action) ? $action : '';
$page = $_GET['page'] ?? 'customer-home';
$page = is_string($page) ? $page : '';
$isAdminRoute = str_starts_with($action !== '' ? $action : $page, 'admin-');

// Di production (Docker/cloud), session file hilang saat container restart.
// Set SESSION_DRIVER=database di env platform agar session tersimpan di database.
$sessionDriver = getenv('SESSION_DRIVER');
$sessionDriver = is_string($sessionDriver) && trim($sessionDriver) !== ''
	? strtolower(trim($sessionDriver))
	: 'files';
if ($sessionDriver === 'database') {
	require_once __DIR__ . '/../app/config/database.php';
	require_once __DIR__ . '/../app/services/DatabaseSessionHandler.php';
	session_set_save_handler(new DatabaseSessionHandler($pdo), true);
	ini_set('session.gc_maxlifetime', '604800');
}

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
$https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
$forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
$secureSessionCookie = ($https !== '' && $https !== 'off' && $https !== '0')
	|| $forwardedProto === 'https'
	|| getenv('VERCEL') === '1';
session_set_cookie_params([
	'lifetime' => 0,
	'path' => '/',
	'secure' => $secureSessionCookie,
	'httponly' => true,
	'samesite' => 'Lax',
]);
if (session_status() === PHP_SESSION_NONE) {
	session_name($isAdminRoute ? 'GRIYASPREIADMIN' : 'GRIYASPREICUSTOMER');
	session_start();
}
if (empty($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$rememberRole = $isAdminRoute ? 'ADMIN' : 'CUSTOMER';
$rememberCookie = RememberMeService::cookieName($rememberRole);
$rememberRestored = false;
if (
	($_SESSION['login'] ?? false) !== true
	&& isset($_COOKIE[$rememberCookie])
) {
	try {
		require_once __DIR__ . '/../app/config/database.php';
		$rememberRestored = (new RememberMeService($pdo))->restore($rememberRole);

		if ($rememberRestored && $rememberRole === 'CUSTOMER') {
			require_once __DIR__ . '/../app/models/CartModel.php';
			$cartModel = new CartModel($pdo);
			$userId = (int) $_SESSION['id_user'];
			$storedCart = $cartModel->getCart($userId);
			$sessionCart = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
			$pendingCart = is_array($_SESSION['pending_cart'] ?? null) ? $_SESSION['pending_cart'] : [];
			$cart = array_replace($storedCart, $sessionCart, $pendingCart);
			foreach ($cart as $itemId => $item) {
				if (is_string($itemId) && is_array($item)) {
					$cartModel->saveItem($userId, $itemId, $item);
				}
			}
			unset($_SESSION['pending_cart']);
			if ($cart !== []) {
				$_SESSION['cart'] = $cart;
			}
			if ($pendingCart !== []) {
				$_SESSION['cart_message'] = 'Pesanan Anda berhasil ditambahkan ke keranjang.';
				$_SESSION['cart_message_type'] = 'success';
			}
		}
	} catch (Throwable $error) {
		error_log('[remember-me] Session restoration failed: ' . get_class($error) . '.');
		http_response_code(500);
		// Endpoint action (login, cart, dll.) mengharapkan JSON; kirim JSON agar
		// JS tidak masuk catch block dengan "Terjadi kesalahan saat login".
		if ($action !== '') {
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['success' => false, 'message' => 'Sesi gagal dipulihkan. Muat ulang halaman dan coba lagi.']);
		} else {
			echo 'Login persisten gagal dipulihkan. Silakan coba lagi.';
		}
		exit;
	}
}
if ($rememberRestored && $action === '') {
	if ($rememberRole === 'CUSTOMER' && $page === 'customer-login') {
		header('Location: /?page=customer-home', true, 303);
		exit;
	}
	if ($rememberRole === 'ADMIN' && $page === 'admin-login') {
		header('Location: /?page=admin-dashboard', true, 303);
		exit;
	}
}
if (
	($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
	&& ($_SESSION['login'] ?? false) === true
	&& in_array($_SESSION['role'] ?? '', ['CUSTOMER', 'ADMIN'], true)
) {
	header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
	header('Pragma: no-cache');
	header('Expires: 0');
}

$actions = [
	'customer-login' => 'login',
	'customer-register' => 'register',
	'admin-login' => 'loginAdmin',
	'admin-register' => 'registerAdmin',
	'customer-logout' => 'logoutCustomer',
	'admin-logout' => 'logoutAdmin',
];
$passwordResetActions = [
	'customer-password-reset-request' => 'requestCode',
	'customer-password-reset-resend' => 'resendCode',
	'customer-password-reset-verify' => 'verifyCode',
	'customer-password-reset-save' => 'savePassword',
	'admin-password-reset-request' => 'requestCode',
	'admin-password-reset-resend' => 'resendCode',
	'admin-password-reset-verify' => 'verifyCode',
	'admin-password-reset-save' => 'savePassword',
];
if ($action !== '') {
	$isLogout = in_array($action, ['customer-logout', 'admin-logout'], true);
	$productActions = [
		'admin-product-store',
		'admin-product-update',
		'admin-product-delete',
	];
	$isProductAction = in_array($action, $productActions, true);
	$isCartAction = in_array($action, ['customer-cart-add', 'customer-cart-update', 'customer-cart-remove', 'customer-checkout-start'], true);
	$isOrderAction = $action === 'customer-order-create';
	$isShippingAddressAction = $action === 'customer-shipping-address-save';
	$isPaymentAction = $action === 'customer-payment-submit';
	$adminOrderActions = ['admin-order-verify-save', 'admin-order-status-save'];
	$isAdminOrderAction = in_array($action, $adminOrderActions, true);
	$isAdminResiAction = $action === 'admin-order-resi-save';
	$adminPaymentActions = ['admin-payment-verify-save'];
	$isAdminPaymentAction = in_array($action, $adminPaymentActions, true);
	$isPasswordResetAction = isset($passwordResetActions[$action]);
	if (!$isLogout && !$isProductAction && !$isCartAction && !$isOrderAction && !$isShippingAddressAction && !$isAdminOrderAction && !$isAdminResiAction && !$isPaymentAction && !$isAdminPaymentAction) {
		header('Content-Type: application/json; charset=utf-8');
	}

	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		header('Allow: POST');
		http_response_code(405);
		echo json_encode(['success' => false, 'message' => 'Metode request tidak diizinkan.']);
		exit;
	}

	if (!isset($actions[$action]) && !$isProductAction && !$isCartAction && !$isOrderAction && !$isShippingAddressAction && !$isAdminOrderAction && !$isAdminResiAction && !$isPaymentAction && !$isAdminPaymentAction && !$isPasswordResetAction) {
		http_response_code(404);
		echo json_encode(['success' => false, 'message' => 'Endpoint tidak ditemukan.']);
		exit;
	}

	try {
		if ($isAdminPaymentAction) {
			require_once __DIR__ . '/../app/controllers/AdminPaymentController.php';
			(new AdminPaymentController())->verifySave();
		} elseif ($isPaymentAction) {
			require_once __DIR__ . '/../app/controllers/PaymentController.php';
			(new PaymentController())->submit();
		} elseif ($isAdminResiAction) {
			require_once __DIR__ . '/../app/controllers/AdminOrderController.php';
			(new AdminOrderController())->saveResi();
		} elseif ($isAdminOrderAction) {
			require_once __DIR__ . '/../app/controllers/AdminOrderController.php';
			$controller = new AdminOrderController();
			if ($action === 'admin-order-status-save') {
				$controller->changeStatus();
			} else {
				$controller->verify();
			}
		} elseif ($isShippingAddressAction) {
			require_once __DIR__ . '/../app/controllers/OrderController.php';
			(new OrderController())->saveShippingAddress();
		} elseif ($isCartAction || $isOrderAction) {
			require_once __DIR__ . '/../app/controllers/OrderController.php';
			$controller = new OrderController();
			if ($isOrderAction) {
				$controller->createOrder();
			} elseif ($action === 'customer-checkout-start') {
				$controller->startCheckout();
			} elseif ($action === 'customer-cart-add') {
				$controller->addToCart();
			} elseif ($action === 'customer-cart-update') {
				$controller->updateCart();
			} else {
				$controller->removeFromCart();
			}
		} elseif ($isProductAction) {
			require_once __DIR__ . '/../app/controllers/ProductController.php';
			$controller = new ProductController();
			if ($action === 'admin-product-store') {
				$controller->store();
			} elseif ($action === 'admin-product-update') {
				$controller->update($_POST['id_produk'] ?? null);
			} else {
				$controller->delete($_POST['id_produk'] ?? null);
			}
		} elseif ($isPasswordResetAction) {
			require_once __DIR__ . '/../app/controllers/PasswordResetController.php';
			$controller = new PasswordResetController($isAdminRoute);
			$controller->{$passwordResetActions[$action]}();
		} else {
			require_once __DIR__ . '/../app/controllers/AuthController.php';
			$controller = new AuthController(!$isLogout);
			$controller->{$actions[$action]}();
		}
	} catch (Throwable $error) {
		if ($isPasswordResetAction) {
			$sqlState = $error instanceof PDOException ? (string) $error->getCode() : '';
			error_log(
				'[password-reset] Request failed: ' . get_class($error)
				. ($sqlState !== '' ? '; SQLSTATE ' . $sqlState : '') . '.'
			);
		} else {
			error_log($error->getMessage());
		}
		http_response_code(500);
		if ($isPasswordResetAction) {
			$message = in_array($sqlState ?? '', ['42703', '42P01'], true)
				? 'Kolom reset password belum tersedia. Jalankan migration database terlebih dahulu.'
				: 'Permintaan gagal diproses. Silakan periksa konfigurasi dan error log server.';
			echo json_encode(['success' => false, 'message' => $message]);
		} elseif ($isCartAction) {
			echo 'Keranjang gagal diproses. Silakan coba lagi.';
		} elseif ($isShippingAddressAction) {
			$_SESSION['checkout_message'] = 'Alamat gagal disimpan. Silakan coba lagi.';
			$_SESSION['checkout_message_type'] = 'error';
			$_SESSION['checkout_form'] = [
				'alamat' => is_string($_POST['alamat'] ?? null) ? $_POST['alamat'] : '',
				'catatan_alamat' => is_string($_POST['catatan_alamat'] ?? null) ? $_POST['catatan_alamat'] : '',
				'metode' => is_string($_POST['metode'] ?? null) ? $_POST['metode'] : '',
				'catatan_kirim' => is_string($_POST['catatan_kirim'] ?? null) ? $_POST['catatan_kirim'] : '',
			];
			header('Location: /?page=customer-checkout', true, 303);
		} elseif ($isOrderAction) {
			$_SESSION['checkout_message'] = 'Pesanan gagal disimpan. Silakan coba lagi.';
			$_SESSION['checkout_message_type'] = 'error';
			header('Location: /?page=customer-checkout', true, 303);
		} elseif ($isProductAction) {
			echo 'Produk gagal disimpan. Silakan coba lagi.';
		} elseif ($isPaymentAction) {
			$_SESSION['payment_message'] = 'Pembayaran gagal diproses. Silakan coba lagi.';
			$_SESSION['payment_message_type'] = 'error';
			$_SESSION['payment_form'] = $_POST;
			$query = ['page' => 'customer-payment'];
			if (isset($_POST['id_pesanan']) && is_string($_POST['id_pesanan'])) {
				$query['id'] = $_POST['id_pesanan'];
			}
			header('Location: /?' . http_build_query($query), true, 303);
		} elseif ($action === 'admin-order-verify-save') {
			$_SESSION['admin_order_message'] = [
				'type' => 'error',
				'text' => 'Verifikasi pesanan gagal disimpan. Silakan coba lagi.',
			];
			$query = ['page' => 'admin-order-verification'];
			if (isset($_POST['id_pesanan']) && is_string($_POST['id_pesanan'])) {
				$query['id'] = $_POST['id_pesanan'];
			} else {
				$query['page'] = 'admin-orders';
			}
			header('Location: /?' . http_build_query($query), true, 303);
		} elseif ($action === 'admin-order-status-save') {
			$_SESSION['admin_order_message'] = [
				'type' => 'error',
				'text' => 'Perubahan status pesanan gagal disimpan. Silakan coba lagi.',
			];
			header('Location: /?page=admin-orders', true, 303);
		} elseif ($isAdminResiAction) {
			$_SESSION['admin_order_message'] = [
				'type' => 'error',
				'text' => 'Nomor pengiriman gagal disimpan. Silakan coba lagi.',
			];
			$query = ['page' => 'admin-resi-list'];
			if (isset($_POST['id_pesanan']) && is_string($_POST['id_pesanan'])) {
				$query = ['page' => 'admin-resi-input', 'id' => $_POST['id_pesanan']];
			}
			header('Location: /?' . http_build_query($query), true, 303);
		} elseif ($isAdminPaymentAction) {
			$_SESSION['admin_payment_message'] = 'Pembayaran gagal diproses. Silakan coba lagi.';
			$_SESSION['admin_payment_message_type'] = 'error';
			header('Location: /?page=admin-payments', true, 303);
		} else {
			echo json_encode(['success' => false, 'message' => 'Permintaan gagal diproses. Silakan coba lagi.']);
		}
	}
	exit;
}

$pages = require __DIR__ . '/../routes/web.php';

$orderPages = ['customer-orders', 'customer-order-detail', 'pesanan.php', 'pesananSaya.php', 'riwayatPesanan.php'];
if (
	in_array($page, $orderPages, true)
	&& (($_SESSION['login'] ?? false) !== true || ($_SESSION['role'] ?? '') !== 'CUSTOMER')
) {
	$_SESSION['cart_message'] = 'Silakan login dengan akun customer untuk mengakses Pesanan Saya.';
	$_SESSION['cart_message_type'] = 'error';
	header('Location: /?page=customer-login', true, 303);
	exit;
}

$autoCancelPages = array_merge($orderPages, [
	'admin-orders', 'admin-order-verification', 'admin-payments',
	'admin-resi-list', 'admin-resi-input', 'admin-dashboard',
]);
if (in_array($page, $autoCancelPages, true)) {
	try {
		require_once __DIR__ . '/../app/config/database.php';
		require_once __DIR__ . '/../app/models/OrderModel.php';
		(new OrderModel($pdo))->autoCancelExpiredOrders();
	} catch (Throwable $autoCancelError) {
		error_log('[auto-cancel] ' . $autoCancelError->getMessage());
	}
}

if (!isset($pages[$page])) {
	http_response_code(404);
	echo 'Halaman tidak ditemukan.';
	exit;
}

$passwordResetPrefix = $isAdminRoute ? 'admin' : 'customer';
if (in_array($page, ["{$passwordResetPrefix}-password-otp", "{$passwordResetPrefix}-password-reset"], true)) {
	try {
		require_once __DIR__ . '/../app/controllers/PasswordResetController.php';
		$passwordResetController = new PasswordResetController($isAdminRoute);
		$canAccess = $page === "{$passwordResetPrefix}-password-otp"
			? $passwordResetController->canVerify()
			: $passwordResetController->canReset();
		if (!$canAccess) {
			header("Location: /?page={$passwordResetPrefix}-password-forgot", true, 303);
			exit;
		}
	} catch (Throwable $error) {
		error_log('[password-reset] Page access check failed: ' . get_class($error) . '.');
		http_response_code(500);
		echo 'Halaman reset kata sandi gagal dimuat. Silakan coba lagi.';
		exit;
	}
}

if (
	in_array($page, ['customer-cart', 'customer-checkout', 'customer-payment'], true)
	&& (($_SESSION['login'] ?? false) !== true || ($_SESSION['role'] ?? '') !== 'CUSTOMER')
) {
	$_SESSION['cart_message'] = 'Silakan login dengan akun customer terlebih dahulu untuk melanjutkan pesanan.';
	$_SESSION['cart_message_type'] = 'error';
	header('Location: /?page=customer-login', true, 303);
	exit;
}

require $pages[$page];
