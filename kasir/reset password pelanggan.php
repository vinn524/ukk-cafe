<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['role']) || strtolower(trim($_SESSION['role'])) !== 'kasir') {
    header("Location: ../login.php");
    exit();
}

$username_login = $_SESSION['username'] ?? '';
$pesan_reset = "";

if (isset($_POST['proses_reset'])) {
    $id_target     = mysqli_real_escape_string($conn, $_POST['id_target']);
    $password_baru = mysqli_real_escape_string($conn, $_POST['password_baru']);

    $query_update = "UPDATE pelanggan SET password = '$password_baru' WHERE id = '$id_target'";
    if (mysqli_query($conn, $query_update)) {
        $pesan_reset = "<div class='alert alert-success shadow-sm'>Password akun pelanggan berhasil direset!</div>";
    } else {
        $pesan_reset = "<div class='alert alert-danger shadow-sm'>Gagal mereset password pelanggan: " . mysqli_error($conn) . "</div>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Reset Password Pelanggan - Kedai Kopi Senja</title>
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
                <li class="nav-item"><a href="riwayat%20transaksi.php" class="nav-link"><i class="bi bi-clock-history me-2"></i> Daftar pesanan</a></li>
                <li class="nav-item"><a href="reset%20password%20pelanggan.php" class="nav-link active"><i class="bi bi-key-fill me-2"></i> Reset Password</a></li>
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
            <h3 class="fw-bold text-dark m-0">Form Reset Password Pelanggan</h3>
            <span class="text-muted small">Sistem Kedai Kopi Senja</span>
        </div>

        <div class="row justify-content-center">
            <div class="col-md-7">
                <div class="card shadow-sm border-0 rounded-4">
                    <div class="card-header bg-dark text-white fw-bold py-3 px-4">
                        <i class="bi bi-key-fill"></i> Reset Kredensial Pelanggan
                    </div>
                    <div class="card-body p-4">
                        <?= $pesan_reset; ?>
                        <form action="" method="POST">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Pilih Pelanggan</label>
                                <select name="id_target" class="form-select" required>
                                    <option value="">-- Pilih Akun Pelanggan --</option>
                                    <?php
                                    $get_pelanggan = mysqli_query($conn, "SELECT * FROM pelanggan");
                                    if ($get_pelanggan && mysqli_num_rows($get_pelanggan) > 0) {
                                        while ($p = mysqli_fetch_assoc($get_pelanggan)) {
                                            $id_pelanggan = $p['id'] ?? ($p['id_pelanggan'] ?? '');
                                            $nama_pelanggan = $p['nama_pelanggan'] ?? ($p['nama'] ?? ($p['username'] ?? 'Pelanggan #' . $id_pelanggan));
                                            echo "<option value='{$id_pelanggan}'>{$nama_pelanggan}</option>";
                                        }
                                    } else {
                                        echo "<option value='' disabled>Belum ada data pelanggan di database</option>";
                                    }
                                    ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Password Baru Pelanggan</label>
                                <input type="text" name="password_baru" class="form-control" placeholder="Masukkan password baru pelanggan" required>
                                <small class="text-muted">Password baru akan langsung memperbarui kredensial akun pelanggan tersebut di database.</small>
                            </div>

                            <button type="submit" name="proses_reset" class="btn btn-dark w-100 fw-bold py-2 shadow-sm">
                                <i class="bi bi-shield-lock-fill"></i> Reset Password Pelanggan
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>