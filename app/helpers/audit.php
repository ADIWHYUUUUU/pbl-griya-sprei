<?php

// =====================================================================
// Jejak audit (S12). Trigger riwayat_status_pesanan membaca pelaku dari
// setelan sesi 'siprei.id_user'. Setelan ini bersifat lokal terhadap
// transaksi (parameter ketiga set_config = true), jadi HARUS dipanggil
// di dalam transaksi sebelum UPDATE status. Tanpa pelaku (null), riwayat
// mencatat NULL yang berarti sistem, misalnya auto-cancel.
// =====================================================================

function set_audit_actor(PDO $pdo, ?int $userId): void
{
    $statement = $pdo->prepare("SELECT set_config('siprei.id_user', :id, true)");
    $statement->execute([':id' => $userId === null ? '' : (string) $userId]);
}
