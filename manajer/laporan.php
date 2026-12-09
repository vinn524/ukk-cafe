<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['role']) || strtolower(trim($_SESSION['role'])) !== 'manajer') {
    header("Location: ../login.php");
    exit;
}

$tgl_awal  = $_GET['tgl_awal'] ?? date('Y-m-01');
$tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');

// Fitur Export Laporan ke CSV
if (isset($_GET['export_csv'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="laporan_penjualan_kopi_senja.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Nama Menu', 'Terjual (Porsi)', 'Total Pendapatan (Rp)']);
    $q_exp = mysqli_query($conn, "SELECT m.nama_menu, SUM(dt.qty) as total_qty, SUM(dt.subtotal) as total_rp FROM detail_transaksi dt JOIN menu m ON dt.menu_id = m.id JOIN transaksi t ON dt.transaksi_id = t.id WHERE DATE(t.tanggal) BETWEEN '$tgl_awal' AND '$tgl_akhir' AND (t.status != 'Batal' OR t.status IS NULL) GROUP BY m.id");
    while ($row = mysqli_fetch_assoc($q_exp)) {
        fputcsv($out, [$row['nama_menu'], $row['total_qty'], $row['total_rp']]);
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Manajer - Kedai Kopi Senja</title>
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/bootstrap-icons.css">
    <style>
        body { background-color: #f8f9fa; }
        .sidebar { width: 260px; min-height: 100vh; background: #212529; color: #fff; position: fixed; top: 0; left: 0; display: flex; flex-direction: column; justify-content: space-between; padding: 20px; z-index: 100; }
        .sidebar .nav-link { color: #adb5bd; padding: 10px 15px; border-radius: 8px; margin-bottom: 5px; font-weight: 500; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #343a40; color: #fff; }
        .main-content { margin-left: 260px; padding: 30px; }
    </style>
</head>
<body>
    <div class="sidebar">
        <div>
            <h4 class="text-white fw-bold px-2 mb-4 border-bottom pb-3">Kopi Senja</h4>
            <div class="small text-uppercase text-muted px-2 mb-2 fw-bold">Menu Manajer</div>
            <ul class="nav flex-column">
                <li class="nav-item"><a href="dashboard.php" class="nav-link"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a></li>
                <li class="nav-item"><a href="inventaris & restock.php" class="nav-link"><i class="bi bi-box-seam me-2"></i> Inventaris & Restock</a></li>
                <li class="nav-item"><a href="daftar menu&resep.php" class="nav-link"><i class="bi bi-cup-hot me-2"></i> Daftar Menu & Resep</a></li>
                <li class="nav-item"><a href="laporan.php" class="nav-link active"><i class="bi bi-journal-text me-2"></i> Laporan Transaksi</a></li>
            </ul>
        </div>
        <div class="border-top pt-3 px-2">
            <p class="small text-muted mb-1">Login sebagai:</p>
            <strong class="d-block mb-3 text-white"><?= htmlspecialchars($_SESSION['username']); ?></strong>
            <a href="../logout.php" class="btn btn-outline-light btn-sm w-100 rounded-pill fw-bold">Logout</a>
        </div>
    </div>

    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
            <h3 class="fw-bold text-dark m-0">Laporan Penjualan, Margin & Bahan Menipis</h3>
            <span class="text-muted small">Sistem Kedai Kopi Senja</span>
        </div>

        <!-- FILTER PERIODE & EXPORT CSV -->
        <div class="card shadow-sm border-0 rounded-4 mb-4">
            <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-end gap-3">
                <form action="" method="GET" class="row g-2 align-items-end">
                    <div class="col-auto">
                        <label class="small fw-semibold">Dari Tanggal</label>
                        <input type="date" name="tgl_awal" value="<?= $tgl_awal; ?>" class="form-control form-control-sm">
                    </div>
                    <div class="col-auto">
                        <label class="small fw-semibold">Sampai Tanggal</label>
                        <input type="date" name="tgl_akhir" value="<?= $tgl_akhir; ?>" class="form-control form-control-sm">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-dark btn-sm fw-bold">Filter Periode</button>
                        <a href="laporan.php?tgl_awal=<?= $tgl_awal; ?>&tgl_akhir=<?= $tgl_akhir; ?>&export_csv=1" class="btn btn-outline-success btn-sm fw-bold">Export CSV</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <!-- 1. LAPORAN PENJUALAN PER MENU PER PERIODE -->
            <div class="col-lg-7">
                <div class="card shadow-sm border-0 rounded-4 h-100">
                    <div class="card-header bg-dark text-white fw-bold py-3 px-4">1. Penjualan per Menu (Periode Terpilih)</div>
                    <div class="card-body p-4">
                        <table class="table table-bordered table-striped align-middle">
                            <thead class="table-light">
                                <tr><th>Nama Menu</th><th>Jumlah Terjual</th><th>Total Pendapatan</th></tr>
                            </thead>
                            <tbody>
                                <?php
                                $q_jual = mysqli_query($conn, "SELECT m.nama_menu, SUM(dt.qty) as total_qty, SUM(dt.subtotal) as total_rp FROM detail_transaksi dt JOIN menu m ON dt.menu_id = m.id JOIN transaksi t ON dt.transaksi_id = t.id WHERE DATE(t.tanggal) BETWEEN '$tgl_awal' AND '$tgl_akhir' AND (t.status != 'Batal' OR t.status IS NULL) GROUP BY m.id ORDER BY total_qty DESC");
                                if ($q_jual && mysqli_num_rows($q_jual) > 0) {
                                    while ($j = mysqli_fetch_assoc($q_jual)) {
                                        echo "<tr><td>{$j['nama_menu']}</td><td>{$j['total_qty']} porsi</td><td>Rp " . number_format($j['total_rp'], 0, ',', '.') . "</td></tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='3' class='text-center text-muted'>Belum ada penjualan pada periode ini.</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 2. DAFTAR BAHAN MENIPIS -->
            <div class="col-lg-5">
                <div class="card shadow-sm border-0 rounded-4 h-100">
                    <div class="card-header bg-danger text-white fw-bold py-3 px-4">2. Daftar Bahan Menipis (Stok &le; Batas Min.)</div>
                    <div class="card-body p-4">
                        <table class="table table-bordered align-middle">
                            <thead class="table-light">
                                <tr><th>Nama Bahan</th><th>Sisa Stok</th><th>Batas Min.</th></tr>
                            </thead>
                            <tbody>
                                <?php
                                $q_tipis = mysqli_query($conn, "SELECT * FROM bahan WHERE stok <= batas_minimum");
                                if ($q_tipis && mysqli_num_rows($q_tipis) > 0) {
                                    while ($tp = mysqli_fetch_assoc($q_tipis)) {
                                        echo "<tr class='table-danger'><td>{$tp['nama_bahan']}</td><td class='fw-bold'>{$tp['stok']} {$tp['satuan']}</td><td>{$tp['batas_minimum']} {$tp['satuan']}</td></tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='3' class='text-center text-success'>Semua stok bahan dalam kondisi aman.</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. LAPORAN MARGIN PER MENU -->
        <div class="card shadow-sm border-0 rounded-4">
            <div class="card-header bg-dark text-white fw-bold py-3 px-4">3. Laporan HPP & Margin Keuntungan per Menu</div>
            <div class="card-body p-4">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-light">
                        <tr><th>Nama Menu</th><th>Harga Jual</th><th>HPP (Modal Resep)</th><th>Margin Bersih</th></tr>
                    </thead>
                    <tbody>
                        <?php
                        $q_mrg = mysqli_query($conn, "SELECT * FROM menu");
                        while ($mm = mysqli_fetch_assoc($q_mrg)) {
                            $id_m_str = $mm['id_menu'] ?? ('MNU-' . str_pad($mm['id'], 3, '0', STR_PAD_LEFT));
                            
                            // Mengatasi error collation dengan menyamakan kolasi menggunakan COLLATE utf8mb4_general_ci
                            $qh = mysqli_query($conn, "SELECT SUM(r.takaran * b.harga_satuan) as total_hpp FROM resep r JOIN bahan b ON r.nama_bahan COLLATE utf8mb4_general_ci = b.nama_bahan COLLATE utf8mb4_general_ci WHERE r.id_menu = '$id_m_str'");
                            $dh = mysqli_fetch_assoc($qh);
                            $hpp_val = floatval($dh['total_hpp'] ?? $mm['hpp']);
                            $mrg_val = floatval($mm['harga_jual']) - $hpp_val;
                            echo "<tr><td>{$mm['nama_menu']}</td><td>Rp " . number_format($mm['harga_jual'], 0, ',', '.') . "</td><td>Rp " . number_format($hpp_val, 0, ',', '.') . "</td><td class='text-success fw-bold'>Rp " . number_format($mrg_val, 0, ',', '.') . "</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script src="../assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>