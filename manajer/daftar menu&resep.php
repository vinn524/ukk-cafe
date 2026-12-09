<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['role']) || strtolower(trim($_SESSION['role'])) !== 'manajer') {
    header("Location: ../login.php");
    exit;
}

// Pastikan kolom status aktif ada di tabel menu
$cek_status = mysqli_query($conn, "SHOW COLUMNS FROM menu LIKE 'status'");
if ($cek_status && mysqli_num_rows($cek_status) == 0) {
    mysqli_query($conn, "ALTER TABLE menu ADD COLUMN status VARCHAR(20) DEFAULT 'Aktif'");
}

$pesan = "";

// 1. IMPOR CSV KATEGORI
if (isset($_POST['import_kategori']) && isset($_FILES['csv_kategori'])) {
    if (($handle = fopen($_FILES['csv_kategori']['tmp_name'], "r")) !== FALSE) {
        fgetcsv($handle, 1000, ",");
        $jml = 0;
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($data) < 2) continue;
            $kat_id = mysqli_real_escape_string($conn, trim($data[0]));
            $kat_nm = mysqli_real_escape_string($conn, trim($data[1]));
            mysqli_query($conn, "INSERT IGNORE INTO master_kategori_menu (id_kategori, nama_kategori) VALUES ('$kat_id', '$kat_nm')");
            $jml++;
        }
        fclose($handle);
        $pesan = "<div class='alert alert-success'>Berhasil impor {$jml} data kategori menu dari CSV!</div>";
    }
}

// 2. IMPOR CSV MENU
if (isset($_POST['import_menu']) && isset($_FILES['csv_menu'])) {
    if (($handle = fopen($_FILES['csv_menu']['tmp_name'], "r")) !== FALSE) {
        fgetcsv($handle, 1000, ",");
        $jml = 0;
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($data) < 4) continue;
            $id_m   = mysqli_real_escape_string($conn, trim($data[0]));
            $nama_m = mysqli_real_escape_string($conn, trim($data[1]));
            $kat_m  = mysqli_real_escape_string($conn, trim($data[2]));
            $jual   = floatval($data[3]);
            mysqli_query($conn, "INSERT INTO menu (id_menu, nama_menu, kategori, harga_jual, hpp, status) VALUES ('$id_m', '$nama_m', '$kat_m', '$jual', 0, 'Aktif')");
            $jml++;
        }
        fclose($handle);
        $pesan = "<div class='alert alert-success'>Berhasil impor {$jml} data menu dari CSV!</div>";
    }
}

// 3. IMPOR CSV RESEP (Pencocokan typo dengan similar_text & abaikan bahan tidak dikenal)
if (isset($_POST['import_resep']) && isset($_FILES['csv_resep'])) {
    $daftar_bahan = [];
    $qb = mysqli_query($conn, "SELECT nama_bahan, satuan FROM bahan");
    while ($rb = mysqli_fetch_assoc($qb)) {
        $daftar_bahan[] = $rb;
    }

    if (($handle = fopen($_FILES['csv_resep']['tmp_name'], "r")) !== FALSE) {
        fgetcsv($handle, 1000, ",");
        $jml = 0;
        $diabaikan = 0;
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($data) < 3) continue;
            $id_m      = mysqli_real_escape_string($conn, trim($data[0]));
            $bahan_csv = trim($data[1]);
            $takaran   = floatval($data[2]);

            $bahan_cocok = null;
            $satuan_cocok = 'g';
            $skor_tertinggi = 0;

            foreach ($daftar_bahan as $db_b) {
                similar_text(strtolower($bahan_csv), strtolower($db_b['nama_bahan']), $persen);
                if ($persen > $skor_tertinggi) {
                    $skor_tertinggi = $persen;
                    $bahan_cocok = $db_b['nama_bahan'];
                    $satuan_cocok = $db_b['satuan'];
                }
            }

            if ($skor_tertinggi >= 70 && $bahan_cocok !== null) {
                $bahan_fix = mysqli_real_escape_string($conn, $bahan_cocok);
                mysqli_query($conn, "INSERT INTO resep (id_menu, nama_bahan, takaran, satuan) VALUES ('$id_m', '$bahan_fix', '$takaran', '$satuan_cocok')");
                $jml++;
            } else {
                $diabaikan++;
            }
        }
        fclose($handle);
        $pesan = "<div class='alert alert-success'>Impor resep selesai: {$jml} resep berhasil masuk, {$diabaikan} bahan tak dikenal diabaikan.</div>";
    }
}

// 4. AKTIFKAN / NONAKTIFKAN MENU
if (isset($_GET['toggle_status']) && isset($_GET['id'])) {
    $id_m = intval($_GET['id']);
    $st_baru = ($_GET['toggle_status'] == 'Aktif') ? 'Nonaktif' : 'Aktif';
    mysqli_query($conn, "UPDATE menu SET status = '$st_baru' WHERE id = $id_m");
    header("Location: daftar%20menu%26resep.php");
    exit;
}

// 5. TAMBAH MENU MANUAL
if (isset($_POST['tambah_menu'])) {
    $id_m     = mysqli_real_escape_string($conn, $_POST['id_menu']);
    $menu     = mysqli_real_escape_string($conn, $_POST['nama_menu']);
    $kategori = mysqli_real_escape_string($conn, $_POST['kategori']);
    $jual     = floatval($_POST['harga_jual']);
    mysqli_query($conn, "INSERT INTO menu (id_menu, nama_menu, kategori, hpp, harga_jual, status) VALUES ('$id_m', '$menu', '$kategori', 0, '$jual', 'Aktif')");
    header("Location: daftar%20menu%26resep.php");
    exit;
}

// 6. TAMBAH KOMPOSISI RESEP MANUAL
if (isset($_POST['tambah_resep'])) {
    $id_m    = mysqli_real_escape_string($conn, $_POST['id_menu']);
    $bahan   = mysqli_real_escape_string($conn, $_POST['nama_bahan']);
    $takaran = floatval($_POST['takaran']);
    $qb = mysqli_query($conn, "SELECT satuan FROM bahan WHERE nama_bahan = '$bahan' LIMIT 1");
    $sat = ($rb = mysqli_fetch_assoc($qb)) ? $rb['satuan'] : 'g';
    mysqli_query($conn, "INSERT INTO resep (id_menu, nama_bahan, takaran, satuan) VALUES ('$id_m', '$bahan', '$takaran', '$sat')");
    header("Location: daftar%20menu%26resep.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daftar Menu & Resep - Kedai Kopi Senja</title>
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
                <li class="nav-item"><a href="inventaris%20%26%20restock.php" class="nav-link"><i class="bi bi-box-seam me-2"></i> Inventaris & Restock</a></li>
                <li class="nav-item"><a href="daftar%20menu%26resep.php" class="nav-link active"><i class="bi bi-cup-hot me-2"></i> Daftar Menu & Resep</a></li>
                <li class="nav-item"><a href="laporan.php" class="nav-link"><i class="bi bi-journal-text me-2"></i> Laporan Transaksi</a></li>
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
            <h3 class="fw-bold text-dark m-0">Daftar Menu, Kategori, & Komposisi Resep</h3>
            <span class="text-muted small">Sistem Kedai Kopi Senja</span>
        </div>

        <?= $pesan; ?>

        <!-- BOX IMPOR CSV MENU, KATEGORI & RESEP -->
        <div class="card shadow-sm border-0 rounded-4 mb-4">
            <div class="card-header bg-secondary text-white fw-bold py-2 px-4">Impor Data Awal CSV (Kategori, Menu, & Resep)</div>
            <div class="card-body p-4 row g-3">
                <div class="col-md-4">
                    <form action="" method="POST" enctype="multipart/form-data">
                        <label class="small fw-bold mb-1">1. master_kategori_menu.csv</label>
                        <div class="input-group input-group-sm">
                            <input type="file" name="csv_kategori" accept=".csv" class="form-control" required>
                            <button type="submit" name="import_kategori" class="btn btn-dark">Impor</button>
                        </div>
                    </form>
                </div>
                <div class="col-md-4">
                    <form action="" method="POST" enctype="multipart/form-data">
                        <label class="small fw-bold mb-1">2. menu.csv</label>
                        <div class="input-group input-group-sm">
                            <input type="file" name="csv_menu" accept=".csv" class="form-control" required>
                            <button type="submit" name="import_menu" class="btn btn-dark">Impor</button>
                        </div>
                    </form>
                </div>
                <div class="col-md-4">
                    <form action="" method="POST" enctype="multipart/form-data">
                        <label class="small fw-bold mb-1">3. resep.csv (Auto-Fix Typo)</label>
                        <div class="input-group input-group-sm">
                            <input type="file" name="csv_resep" accept=".csv" class="form-control" required>
                            <button type="submit" name="import_resep" class="btn btn-dark">Impor</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- TABEL MENU & RESEP DI SAMPING -->
        <div class="card shadow-sm border-0 rounded-4 mb-4">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3 px-4">
                <h5 class="mb-0">Daftar Menu, Resep, HPP, & Margin</h5>
                <button class="btn btn-light btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalMenu">+ Tambah Menu</button>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>ID Menu</th>
                                <th>Nama Menu</th>
                                <th>Resep (Bahan & Takaran)</th>
                                <th>Kategori</th>
                                <th>HPP (Dari Resep)</th>
                                <th>Harga Jual</th>
                                <th>Margin</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $data_menu = mysqli_query($conn, "SELECT * FROM menu");
                            if ($data_menu && mysqli_num_rows($data_menu) > 0) {
                                while ($m = mysqli_fetch_assoc($data_menu)) {
                                    $id_angka = intval($m['id']);
                                    $id_menu_disp = $m['id_menu'] ?? ('MNU-' . str_pad($id_angka, 3, '0', STR_PAD_LEFT));
                                    $id_menu_esc = mysqli_real_escape_string($conn, $id_menu_disp);
                                    $kat_menu = $m['kategori'] ?? '-';
                                    $status_m = $m['status'] ?? 'Aktif';

                                    // Ambil daftar bahan & takaran resep menu ini untuk ditampilkan di samping nama menu
                                    $q_list_resep = mysqli_query($conn, "SELECT nama_bahan, takaran, satuan FROM resep WHERE id_menu = '$id_menu_esc' OR id_menu = '$id_angka'");
                                    $resep_items = [];
                                    if ($q_list_resep && mysqli_num_rows($q_list_resep) > 0) {
                                        while ($rl = mysqli_fetch_assoc($q_list_resep)) {
                                            $sat_tampil = !empty($rl['satuan']) ? " " . htmlspecialchars($rl['satuan']) : "";
                                            $resep_items[] = htmlspecialchars($rl['nama_bahan']) . " (" . htmlspecialchars($rl['takaran']) . $sat_tampil . ")";
                                        }
                                    }
                                    $resep_tampil = !empty($resep_items)
                                        ? "<ul class='list-unstyled mb-0 small'><li>" . implode("</li><li>", $resep_items) . "</li></ul>"
                                        : "<span class='text-muted small fst-italic'>Belum ada resep</span>";

                                    $q_hpp = mysqli_query($conn, "SELECT SUM(r.takaran * b.harga_satuan) as total_hpp FROM resep r JOIN bahan b ON r.nama_bahan COLLATE utf8mb4_general_ci = b.nama_bahan COLLATE utf8mb4_general_ci WHERE r.id_menu = '$id_menu_esc' OR r.id_menu = '$id_angka'");
                                    $d_hpp = mysqli_fetch_assoc($q_hpp);
                                    $hpp_aktual = floatval($d_hpp['total_hpp'] ?? $m['hpp']);
                                    $margin = floatval($m['harga_jual']) - $hpp_aktual;

                                    $badge_st = ($status_m == 'Aktif') ? "<span class='badge bg-success'>Aktif</span>" : "<span class='badge bg-secondary'>Nonaktif</span>";
                                    $btn_st = ($status_m == 'Aktif') ? "Nonaktifkan" : "Aktifkan";

                                    echo "<tr>
                                        <td>{$id_menu_disp}</td>
                                        <td class='fw-bold'>" . htmlspecialchars($m['nama_menu']) . "</td>
                                        <td>{$resep_tampil}</td>
                                        <td>" . htmlspecialchars($kat_menu) . "</td>
                                        <td>Rp " . number_format($hpp_aktual, 0, ',', '.') . "</td>
                                        <td>Rp " . number_format($m['harga_jual'], 0, ',', '.') . "</td>
                                        <td class='text-success fw-bold'>Rp " . number_format($margin, 0, ',', '.') . "</td>
                                        <td>{$badge_st}</td>
                                        <td><a href='daftar%20menu%26resep.php?id={$m['id']}&toggle_status={$status_m}' class='btn btn-sm btn-outline-dark'>{$btn_st}</a></td>
                                    </tr>";
                                }
                            } else {
                                echo "<tr><td colspan='9' class='text-center text-muted'>Belum ada data menu.</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TABEL RESEP -->
        <div class="card shadow-sm border-0 rounded-4">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3 px-4">
                <h5 class="mb-0">Daftar Komposisi Resep</h5>
                <button class="btn btn-light btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalResep">+ Tambah Resep</button>
            </div>
            <div class="card-body p-4">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-light">
                        <tr><th>ID Menu</th><th>Nama Bahan</th><th>Takaran</th><th>Satuan</th></tr>
                    </thead>
                    <tbody>
                        <?php
                        $data_resep = mysqli_query($conn, "SELECT * FROM resep");
                        if ($data_resep && mysqli_num_rows($data_resep) > 0) {
                            while ($r = mysqli_fetch_assoc($data_resep)) {
                                echo "<tr><td>{$r['id_menu']}</td><td>{$r['nama_bahan']}</td><td>{$r['takaran']}</td><td>{$r['satuan']}</td></tr>";
                            }
                        } else {
                            echo "<tr><td colspan='4' class='text-center text-muted'>Belum ada data resep.</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL TAMBAH MENU -->
    <div class="modal fade" id="modalMenu" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header"><h5 class="modal-title fw-bold">Tambah Menu</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form action="" method="POST"><div class="modal-body">
                <div class="mb-2"><label class="small fw-semibold">ID Menu (Contoh: MNU-001)</label><input type="text" name="id_menu" class="form-control" required></div>
                <div class="mb-2"><label class="small fw-semibold">Nama Menu</label><input type="text" name="nama_menu" class="form-control" required></div>
                <div class="mb-2"><label class="small fw-semibold">Kategori</label><input type="text" name="kategori" class="form-control" value="Minuman" required></div>
                <div class="mb-2"><label class="small fw-semibold">Harga Jual (Rp)</label><input type="number" step="any" name="harga_jual" class="form-control" required></div>
            </div>
            <div class="modal-footer"><button type="submit" name="tambah_menu" class="btn btn-dark">Simpan</button></div></form>
        </div></div>
    </div>

    <!-- MODAL TAMBAH RESEP -->
    <div class="modal fade" id="modalResep" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header"><h5 class="modal-title fw-bold">Tambah Komposisi Resep</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form action="" method="POST"><div class="modal-body">
                <div class="mb-2"><label class="small fw-semibold">ID Menu (Contoh: MNU-001)</label><input type="text" name="id_menu" class="form-control" required></div>
                <div class="mb-2"><label class="small fw-semibold">Pilih Bahan</label>
                    <select name="nama_bahan" class="form-select" required>
                        <?php
                        $qb2 = mysqli_query($conn, "SELECT nama_bahan, satuan FROM bahan");
                        while ($b2 = mysqli_fetch_assoc($qb2)) {
                            echo "<option value='{$b2['nama_bahan']}'>{$b2['nama_bahan']} ({$b2['satuan']})</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="mb-2"><label class="small fw-semibold">Takaran</label><input type="number" step="any" name="takaran" class="form-control" required></div>
            </div>
            <div class="modal-footer"><button type="submit" name="tambah_resep" class="btn btn-dark">Simpan</button></div></form>
        </div></div>
    </div>
    <script src="../assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>