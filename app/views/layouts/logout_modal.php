<?php
$logoutModalRole = ($logoutRole ?? 'CUSTOMER') === 'ADMIN' ? 'ADMIN' : 'CUSTOMER';
$logoutModalAction = $logoutModalRole === 'ADMIN' ? 'admin-logout' : 'customer-logout';
?>
<form
    action="/?action=<?= htmlspecialchars($logoutModalAction, ENT_QUOTES, 'UTF-8') ?>"
    method="POST"
    data-logout-form>
    <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars((string) ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    <dialog
        class="logout-dialog"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="logoutDialogTitle"
        aria-describedby="logoutDialogDescription"
        data-logout-dialog>
        <h2 id="logoutDialogTitle">Keluar dari akun?</h2>
        <p id="logoutDialogDescription"><?= $logoutModalRole === 'ADMIN'
                ? 'Anda perlu masuk lagi untuk mengelola toko.'
                : 'Anda perlu masuk lagi untuk memesan dan melihat Pesanan Saya.' ?></p>
        <p class="logout-dialog__error" role="alert" data-logout-error hidden>Gagal keluar. Coba lagi.</p>
        <div class="logout-dialog__actions">
            <button type="button" class="logout-dialog__cancel" data-logout-cancel>Batal</button>
            <button type="submit" class="logout-dialog__confirm" data-logout-confirm>
                <span data-logout-confirm-label>Keluar</span>
            </button>
        </div>
    </dialog>
</form>
