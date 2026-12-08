<?php
/**
 * Dialog "Lacak Paket" / "Hubungi Kurir". Isinya diisi oleh dialog_kurir.js dari
 * atribut data-* tombol pemicu (lihat courier_dialog_button() di helpers/order_display.php).
 */
?>
<div class="dialog-latar" id="dialogKurir" hidden>
    <div class="dialog-kurir" role="dialog" aria-modal="true" aria-labelledby="dialogKurirJudul">
        <h2 id="dialogKurirJudul" data-dialog-judul></h2>
        <p class="dialog-kode" data-dialog-pesanan></p>
        <dl class="dialog-info">
            <div>
                <dt data-dialog-label-1></dt>
                <dd class="dialog-nilai" data-dialog-nilai-1></dd>
            </div>
            <div>
                <dt data-dialog-label-2></dt>
                <dd class="dialog-nilai-besar"><a data-dialog-nilai-2></a></dd>
            </div>
        </dl>
        <p class="dialog-catatan" data-dialog-catatan></p>
        <div class="dialog-aksi">
            <button type="button" class="tombol" data-dialog-salin></button>
            <button type="button" class="tombol tombol-garis" data-dialog-tutup>Tutup</button>
        </div>
        <p class="sr-only" role="status" aria-live="polite" data-dialog-status></p>
    </div>
</div>
