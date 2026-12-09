<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['role']) || strtolower(trim($_SESSION['role'])) !== 'kasir') {
    header("Location: ../login.php");
    exit();
}

$id_trx = intval($_GET['id'] ?? 0);

$q_trx = mysqli_query($conn, "SELECT t.*, u.username FROM transaksi t JOIN users u ON t.user_id = u.id WHERE t.id = $id_trx LIMIT 1");
if (!$q_trx || mysqli_num_rows($q_trx) == 0) {
    echo "Transaksi tidak ditemukan!";
    exit();
}
$trx = mysqli_fetch_assoc($q_trx);

$q_detail = mysqli_query($conn, "SELECT dt.*, m.nama_menu FROM detail_transaksi dt JOIN menu m ON dt.menu_id = m.id WHERE dt.transaksi_id = $id_trx");
$subtotal = 0;
$items = [];
while ($d = mysqli_fetch_assoc($q_detail)) {
    $subtotal += $d['subtotal'];
    $items[] = $d;
}

// Perhitungan Service (5%) dan Pajak (10%) sesuai dokumen klien
$service = $subtotal * 0.05;
$pajak = ($subtotal + $service) * 0.10;
$total_akhir = $subtotal + $service + $pajak;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Struk Transaksi #<?= $trx['id']; ?> - Kedai Kopi Senja</title>
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css">
    <style>
        body { background: #eee; font-family: 'Courier New', Courier, monospace; }
        .struk-box { max-width: 400px; margin: 30px auto; background: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        @media print {
            body { background: #fff; }
            .struk-box { box-shadow: none; margin: 0; max-width: 100%; padding: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>

    <div class="struk-box">
        <div class="text-center mb-3 border-bottom pb-2">
            <h5 class="fw-bold mb-1">KEDAI KOPI SENJA</h5>
            <p class="small text-muted mb-0">Jl. Ruko Sekolah No. 03, Katapang</p>
            <p class="small text-muted">Telp: 0812-3456-7890</p>
        </div>

        <div class="small mb-3">
            <div class="d-flex justify-content-between"><span>No. Transaksi:</span> <strong>#<?= $trx['id']; ?></strong></div>
            <div class="d-flex justify-content-between"><span>Waktu:</span> <span><?= $trx['tanggal']; ?></span></div>
            <div class="d-flex justify-content-between"><span>Kasir:</span> <span><?= htmlspecialchars($trx['username']); ?></span></div>
            <div class="d-flex justify-content-between"><span>Meja / Tipe:</span> <span><?= htmlspecialchars($trx['no_meja']); ?></span></div>
        </div>

        <div class="border-top border-bottom py-2 mb-2 small">
            <table class="w-100">
                <thead>
                    <tr class="border-bottom">
                        <th class="text-start pb-1">Item</th>
                        <th class="text-center pb-1">Qty</th>
                        <th class="text-end pb-1">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item) { ?>
                        <tr>
                            <td class="text-start pt-1"><?= htmlspecialchars($item['nama_menu']); ?></td>
                            <td class="text-center pt-1"><?= $item['qty']; ?></td>
                            <td class="text-end pt-1">Rp <?= number_format($item['subtotal'], 0, ',', '.'); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

        <div class="small mb-3">
            <div class="d-flex justify-content-between mb-1"><span>Subtotal:</span> <span>Rp <?= number_format($subtotal, 0, ',', '.'); ?></span></div>
            <div class="d-flex justify-content-between mb-1"><span>Service (5%):</span> <span>Rp <?= number_format($service, 0, ',', '.'); ?></span></div>
            <div class="d-flex justify-content-between mb-1"><span>Pajak (10%):</span> <span>Rp <?= number_format($pajak, 0, ',', '.'); ?></span></div>
            <div class="d-flex justify-content-between border-top pt-2 fw-bold fs-6">
                <span>TOTAL:</span>
                <span>Rp <?= number_format($total_akhir, 0, ',', '.'); ?></span>
            </div>
            <div class="d-flex justify-content-between mt-1"><span>Metode (<?= htmlspecialchars($trx['metode']); ?>):</span> <span>Rp <?= number_format($trx['bayar'], 0, ',', '.'); ?></span></div>
            <div class="d-flex justify-content-between"><span>Kembalian:</span> <span>Rp <?= number_format($trx['kembalian'], 0, ',', '.'); ?></span></div>
        </div>

        <div class="text-center small border-top pt-3 mb-4">
            <p class="mb-0 fw-semibold">Terima Kasih sudah membeli );</p>
            <p class="text-muted" style="font-size: 11px;">Silakan datang kembali di Kedai Kopi Senja</p>
        </div>

        <div class="d-grid gap-2 no-print">
            <button onclick="window.print()" class="btn btn-dark btn-sm fw-bold">Cetak Struk (Print)</button>
            <a href="riwayat%20transaksi.php" class="btn btn-outline-secondary btn-sm">Kembali ke Riwayat</a>
        </div>
    </div>

</body>
</html>