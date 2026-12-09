<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['role']) || strtolower(trim($_SESSION['role'])) !== 'kasir') {
    header("Location: ../login.php");
    exit();
}

$username_login = $_SESSION['username'] ?? '';
$q_user = mysqli_query($conn, "SELECT id FROM users WHERE username = '$username_login' LIMIT 1");
if ($q_user && mysqli_num_rows($q_user) > 0) {
    $d_user = mysqli_fetch_assoc($q_user);
    $user_id = $d_user['id'];
} else {
    $user_id = 1;
}   

$pesan = "";

// PROSES UBAH STATUS ATAU BATALKAN PESANAN
if (isset($_GET['ubah_status']) && isset($_GET['id'])) {
    $id_trx = intval($_GET['id']);
    $status_baru = trim(mysqli_real_escape_string($conn, $_GET['ubah_status']));

    $q_cek = mysqli_query($conn, "SELECT status FROM transaksi WHERE id = $id_trx LIMIT 1");
    if ($q_cek && mysqli_num_rows($q_cek) > 0) {
        $d_trx = mysqli_fetch_assoc($q_cek);
        $status_lama = trim($d_trx['status'] ?? '');
        if ($status_lama === '') {
            $status_lama = 'Baru';
        }

        // Validasi alur status berjenjang: Baru -> Diproses -> Selesai, atau Baru -> Batal
        $boleh_ubah = false;
        if ($status_lama === 'Baru' && in_array($status_baru, ['Diproses', 'Batal'])) {
            $boleh_ubah = true;
        } elseif ($status_lama === 'Diproses' && $status_baru === 'Selesai') {
            $boleh_ubah = true;
        }

        if (!$boleh_ubah) {
            $pesan = "<div class='alert alert-danger shadow-sm'>Perubahan status dari <strong>{$status_lama}</strong> ke <strong>{$status_baru}</strong> tidak diizinkan!</div>";
        } else {
            if ($status_baru === 'Batal' && $status_lama === 'Baru') {
                $q_detail = mysqli_query($conn, "SELECT * FROM detail_transaksi WHERE transaksi_id = $id_trx");
                while ($det = mysqli_fetch_assoc($q_detail)) {
                    $menu_id = intval($det['menu_id']);
                    $qty = floatval($det['qty']);

                    $m_query = mysqli_query($conn, "SELECT id_menu FROM menu WHERE id = $menu_id LIMIT 1");
                    if ($m_query && $row = mysqli_fetch_assoc($m_query)) {
                        $id_menu_str = mysqli_real_escape_string($conn, $row['id_menu'] ?? ('MNU-' . str_pad($menu_id, 3, '0', STR_PAD_LEFT)));
                        $q_resep = mysqli_query($conn, "SELECT nama_bahan, takaran FROM resep WHERE id_menu = '$id_menu_str' OR id_menu = '$menu_id'");
                        while ($r = mysqli_fetch_assoc($q_resep)) {
                            $nama_bahan = mysqli_real_escape_string($conn, trim($r['nama_bahan']));
                            $kembalian_stok = floatval($r['takaran']) * $qty;
                            mysqli_query($conn, "UPDATE bahan SET stok = stok + $kembalian_stok WHERE LOWER(TRIM(nama_bahan)) COLLATE utf8mb4_general_ci = LOWER('$nama_bahan') COLLATE utf8mb4_general_ci");
                        }
                    }
                }
            }

            mysqli_query($conn, "UPDATE transaksi SET status = '$status_baru' WHERE id = $id_trx");
            $pesan = "<div class='alert alert-success shadow-sm'>Status pesanan #{$id_trx} berhasil diubah menjadi {$status_baru}!</div>";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Riwayat Transaksi - Kedai Kopi Senja</title>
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

    <!-- SIDEBAR -->
    <div class="sidebar">
        <div>
            <h4 class="text-white fw-bold px-2 mb-4 border-bottom pb-3">Kopi Senja</h4>
            <div class="small text-uppercase text-muted px-2 mb-2 fw-bold">Menu Kasir</div>
            <ul class="nav flex-column">
                <li class="nav-item"><a href="transaksi%20kasir.php" class="nav-link"><i class="bi bi-cart-fill me-2"></i> Buat pesanan</a></li>
                <li class="nav-item"><a href="riwayat%20transaksi.php" class="nav-link active"><i class="bi bi-clock-history me-2"></i> Daftar pesanan</a></li>
                <li class="nav-item"><a href="reset%20password%20pelanggan.php" class="nav-link"><i class="bi bi-key-fill me-2"></i> Reset Password</a></li>
            </ul>
        </div>
        <div class="border-top pt-3 px-2">
            <p class="small text-muted mb-1">Login sebagai:</p>
            <strong class="d-block mb-3 text-white"><?= htmlspecialchars($username_login); ?></strong>
            <a href="../logout.php" class="btn btn-outline-light btn-sm w-100 rounded-pill fw-bold">Logout</a>
        </div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
            <h3 class="fw-bold text-dark m-0">Riwayat Transaksi Kasir</h3>
            <span class="text-muted small">Sistem Kedai Kopi Senja</span>
        </div>

        <?= $pesan; ?>

        <div class="card shadow-sm border-0 rounded-4">
            <div class="card-header bg-dark text-white fw-bold py-3 px-4">
                <i class="bi bi-clock-history"></i> Riwayat Pesanan & Transaksi Kasir
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Waktu Transaksi</th>
                                <th>Meja</th>
                                <th>Total Belanja</th>
                                <th>Metode</th>
                                <th>Status Pesanan</th>
                                <th class="text-center">Aksi & Struk</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $q_riwayat = mysqli_query($conn, "SELECT * FROM transaksi WHERE user_id = '$user_id' ORDER BY id DESC");
                            if ($q_riwayat && mysqli_num_rows($q_riwayat) > 0) {
                                while ($r = mysqli_fetch_assoc($q_riwayat)) {
                                    $metode  = $r['metode'] ?? 'Tunai';
                                    $meja    = $r['no_meja'] ?? 'Take Away';
                                    $status  = trim($r['status'] ?? '');
                                    if ($status === '') {
                                        $status = 'Baru';
                                    }

                                    $badge_metode = ($metode == 'Tunai') ? '<span class="badge bg-primary">Tunai</span>' : '<span class="badge bg-success">'.htmlspecialchars($metode).'</span>';

                                    if ($status == 'Baru') {
                                        $badge_status = '<span class="badge bg-warning text-dark">Baru</span>';
                                    } elseif ($status == 'Diproses') {
                                        $badge_status = '<span class="badge bg-info text-dark">Diproses</span>';
                                    } elseif ($status == 'Selesai') {
                                        $badge_status = '<span class="badge bg-success">Selesai</span>';
                                    } else {
                                        $badge_status = '<span class="badge bg-danger">Batal</span>';
                                    }

                                    echo "<tr>
                                        <td>#{$r['id']}</td>
                                        <td>{$r['tanggal']}</td>
                                        <td><span class='badge bg-secondary'>{$meja}</span></td>
                                        <td>Rp " . number_format($r['total_belanja'], 0, ',', '.') . "</td>
                                        <td>{$badge_metode}</td>
                                        <td>{$badge_status}</td>
                                        <td class='text-center'>";

                                    echo "<a href='struk.php?id={$r['id']}' target='_blank' class='btn btn-sm btn-dark me-1 mb-1' title='Cetak Struk'><i class='bi bi-printer'></i> Struk</a>";

                                    if ($status == 'Baru') {
                                        echo "<a href='riwayat%20transaksi.php?id={$r['id']}&ubah_status=Diproses' class='btn btn-sm btn-info me-1 mb-1' title='Proses'>Proses</a>";
                                        echo "<a href='riwayat%20transaksi.php?id={$r['id']}&ubah_status=Batal' class='btn btn-sm btn-danger mb-1' onclick='return confirm(\"Batalkan pesanan ini? Stok akan dikembalikan.\")'>Batal</a>";
                                    } elseif ($status == 'Diproses') {
                                        echo "<a href='riwayat%20transaksi.php?id={$r['id']}&ubah_status=Selesai' class='btn btn-sm btn-success mb-1' title='Selesai'>Selesai</a>";
                                    } else {
                                        echo "<span class='text-muted small d-block'>Selesai / Ditutup</span>";
                                    }

                                    echo "</td></tr>";
                                }
                            } else {
                                echo "<tr><td colspan='7' class='text-center text-muted py-4'>Belum ada riwayat transaksi tercatat atas akun kasir ini.</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>