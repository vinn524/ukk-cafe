<?php
session_start();
include '../config/koneksi.php';

// 1. Cek apakah session role ada atau kosong
if (!isset($_SESSION['role'])) {
    header("Location: ../login.php");
    exit();
}

// 2. Cek apakah rolenya benar-benar manajer (mengabaikan huruf besar/kecil)
if (strtolower(trim($_SESSION['role'])) !== 'manajer') {
    header("Location: ../login.php");
    exit();
}
// Hitung ringkasan data untuk ditampilkan di dashboard
$q_bahan = mysqli_query($conn, "SELECT COUNT(*) as total FROM bahan");
$d_bahan = mysqli_fetch_assoc($q_bahan);

$q_menu = mysqli_query($conn, "SELECT COUNT(*) as total FROM menu");
$d_menu = mysqli_fetch_assoc($q_menu);

$q_trx = mysqli_query($conn, "SELECT COUNT(*) as total FROM transaksi");
$d_trx = mysqli_fetch_assoc($q_trx);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Manajer - Kedai Kopi Senja</title>
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/bootstrap-icons.css">
    <style>
        body { background-color: #f8f9fa; }
        .sidebar { width: 260px; min-height: 100vh; background: #212529; color: #fff; position: fixed; top: 0; left: 0; display: flex; flex-direction: column; justify-content: space-between; padding: 20px; }
        .sidebar .nav-link { color: #adb5bd; padding: 10px 15px; border-radius: 8px; margin-bottom: 5px; font-weight: 500; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #343a40; color: #fff; }
        .main-content { margin-left: 260px; padding: 30px; }
    </style>
</head>
<body>

    <!-- SIDEBAR -->
    <div class="sidebar">
        <div>
            <h4 class="text-white fw-bold px-2 mb-4 border-bottom pb-3">Kopi Senja</h4>
            <div class="small text-uppercase text-muted px-2 mb-2 fw-bold">Menu Manajer</div>
            <ul class="nav flex-column">
                <li class="nav-item"><a href="dashboard.php" class="nav-link active"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a></li>
                <li class="nav-item"><a href="inventaris & restock.php" class="nav-link"><i class="bi bi-box-seam me-2"></i> Inventaris & Restock</a></li>
                <li class="nav-item"><a href="daftar menu&resep.php" class="nav-link"><i class="bi bi-cup-hot me-2"></i> Daftar Menu & Resep</a></li>
                <li class="nav-item"><a href="laporan.php" class="nav-link"><i class="bi bi-journal-text me-2"></i> Laporan Transaksi</a></li>
            </ul>
        </div>
        <div class="border-top pt-3 px-2">
            <p class="small text-muted mb-1">Login sebagai:</p>
            <strong class="d-block mb-3 text-white"><?= htmlspecialchars($_SESSION['username']); ?></strong>
            <a href="../login.php" class="btn btn-outline-light btn-sm w-100 rounded-pill">Logout</a>
        </div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
            <h3 class="fw-bold text-dark m-0">Dashboard Manajer</h3>
            <span class="text-muted small">Sistem Kedai Kopi Senja</span>
        </div>

        <div class="alert alert-dark shadow-sm mb-4">
            <h5 class="fw-bold mb-1">Selamat Datang, <?= htmlspecialchars($_SESSION['username']); ?>!</h5>
            <p class="mb-0 text-muted small">Gunakan menu di samping atau kartu di bawah untuk mengelola inventaris bahan, daftar menu, dan memantau laporan transaksi kedai.</p>
        </div>

        <!-- Kartu Ringkasan Informasi -->
        <div class="row g-4">
            <div class="col-md-4">
                <div class="card shadow-sm border-0 rounded-4 bg-white p-3">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold mb-1">Total Jenis Bahan Baku</div>
                        <h2 class="fw-bold text-dark mb-0"><?= $d_bahan['total'] ?? 0; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm border-0 rounded-4 bg-white p-3">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold mb-1">Total Menu Tersedia</div>
                        <h2 class="fw-bold text-dark mb-0"><?= $d_menu['total'] ?? 0; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm border-0 rounded-4 bg-white p-3">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold mb-1">Total Transaksi Masuk</div>
                        <h2 class="fw-bold text-dark mb-0"><?= $d_trx['total'] ?? 0; ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>