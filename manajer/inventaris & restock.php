<?php
session_start();
include '../config/koneksi.php';
include '../config/supplier.php';

if (!isset($_SESSION['role']) || strtolower(trim($_SESSION['role'])) !== 'manajer') {
    header("Location: ../login.php");
    exit;
}

// Pastikan kolom batas_minimum dan tgl_update_harga ada di tabel bahan
$cek_col = mysqli_query($conn, "SHOW COLUMNS FROM bahan LIKE 'batas_minimum'");
if ($cek_col && mysqli_num_rows($cek_col) == 0) {
    mysqli_query($conn, "ALTER TABLE bahan ADD COLUMN batas_minimum DECIMAL(10,2) DEFAULT 0");
}
KolomTanggalHarga($conn);

// Fungsi konversi batas minimum ke satuan dasar bahan (g, ml, pcs)
function konversiBatasMinimum($nilai, $satuan_input, $satuan_dasar) {
    $satuan_input = strtolower(trim($satuan_input));
    $satuan_dasar = strtolower(trim($satuan_dasar));
    $hasil = floatval($nilai);

    if (in_array($satuan_dasar, ['g', 'gram']) && $satuan_input === 'kg') {
        $hasil = $hasil * 1000;
    } elseif ($satuan_dasar === 'kg' && in_array($satuan_input, ['g', 'gram'])) {
        $hasil = $hasil / 1000;
    } elseif ($satuan_dasar === 'ml' && in_array($satuan_input, ['liter', 'l'])) {
        $hasil = $hasil * 1000;
    } elseif (in_array($satuan_dasar, ['liter', 'l']) && $satuan_input === 'ml') {
        $hasil = $hasil / 1000;
    }
    return $hasil;
}

$pesan = "";

// 0. SINKRON HARGA BAHAN DARI SUPPLIER (DENGAN FALLBACK HARGA TERAKHIR + TANGGAL)
if (isset($_POST['sinkron_supplier'])) {
    $resSupplier = sinkronHargaSupplier($conn);
    $alertClass = $resSupplier['ok'] ? 'alert-success' : 'alert-warning';
    $pesan = "<div class='alert {$alertClass} shadow-sm'>" . htmlspecialchars($resSupplier['pesan']) . "</div>";
}

// 1. IMPOR CSV BAHAN (Normalisasi kg->g, liter->ml, batas_minimum awal 0)
if (isset($_POST['import_csv_bahan']) && isset($_FILES['file_csv'])) {
    $file = $_FILES['file_csv']['tmp_name'];
    if (($handle = fopen($file, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        $berhasil = 0;
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($data) < 4) continue;
            $kode   = mysqli_real_escape_string($conn, trim($data[0]));
            $nama   = mysqli_real_escape_string($conn, trim($data[1]));
            $stok   = floatval($data[2]);
            $satuan = strtolower(trim($data[3]));
            $harga  = isset($data[4]) ? floatval($data[4]) : 0;

            if ($satuan == 'kg') {
                $stok = $stok * 1000;
                $harga = $harga / 1000;
                $satuan = 'g';
            } elseif ($satuan == 'liter' || $satuan == 'l') {
                $stok = $stok * 1000;
                $harga = $harga / 1000;
                $satuan = 'ml';
            }

            $cek = mysqli_query($conn, "SELECT id FROM bahan WHERE LOWER(TRIM(nama_bahan)) = LOWER('$nama')");
            if (mysqli_num_rows($cek) == 0) {
                mysqli_query($conn, "INSERT INTO bahan (kode_bahan, nama_bahan, stok, satuan, harga_satuan, batas_minimum) VALUES ('$kode', '$nama', '$stok', '$satuan', '$harga', 0)");
                $berhasil++;
            } else {
                mysqli_query($conn, "UPDATE bahan SET stok='$stok', satuan='$satuan', harga_satuan='$harga' WHERE LOWER(TRIM(nama_bahan)) = LOWER('$nama')");
                $berhasil++;
            }
        }
        fclose($handle);
        $pesan = "<div class='alert alert-success'>Berhasil mengimpor & menormalkan {$berhasil} data bahan dari CSV!</div>";
    }
}

// 2. TAMBAH BAHAN MANUAL (Anti Duplikat)
if (isset($_POST['tambah_bahan'])) {
    $kode    = mysqli_real_escape_string($conn, trim($_POST['kode_bahan']));
    $nama    = mysqli_real_escape_string($conn, trim($_POST['nama_bahan']));
    $stok    = floatval($_POST['stok']);
    $sat_raw = strtolower(trim($_POST['satuan']));
    $satuan  = mysqli_real_escape_string($conn, $sat_raw);
    $harga   = floatval($_POST['harga_satuan']);
    $sat_min = $_POST['satuan_batas_min'] ?? $sat_raw;
    $min     = konversiBatasMinimum($_POST['batas_minimum'] ?? 0, $sat_min, $sat_raw);

    $cek = mysqli_query($conn, "SELECT id FROM bahan WHERE LOWER(TRIM(nama_bahan)) = LOWER('$nama')");
    if (mysqli_num_rows($cek) > 0) {
        $pesan = "<div class='alert alert-danger'>Gagal: Nama bahan '{$nama}' sudah terdaftar!</div>";
    } else {
        mysqli_query($conn, "INSERT INTO bahan (kode_bahan, nama_bahan, stok, satuan, harga_satuan, batas_minimum) VALUES ('$kode', '$nama', '$stok', '$satuan', '$harga', '$min')");
        header("Location: inventaris%20%26%20restock.php");
        exit;
    }
}

// 3. UPDATE BAHAN & BATAS MINIMUM
if (isset($_POST['edit_bahan'])) {
    $id      = intval($_POST['id_bahan']);
    $kode    = mysqli_real_escape_string($conn, trim($_POST['kode_bahan']));
    $nama    = mysqli_real_escape_string($conn, trim($_POST['nama_bahan']));
    $stok    = floatval($_POST['stok']);
    $sat_raw = strtolower(trim($_POST['satuan']));
    $satuan  = mysqli_real_escape_string($conn, $sat_raw);
    $harga   = floatval($_POST['harga_satuan']);
    $sat_min = $_POST['satuan_batas_min'] ?? $sat_raw;
    $min     = konversiBatasMinimum($_POST['batas_minimum'] ?? 0, $sat_min, $sat_raw);

    mysqli_query($conn, "UPDATE bahan SET kode_bahan='$kode', nama_bahan='$nama', stok='$stok', satuan='$satuan', harga_satuan='$harga', batas_minimum='$min' WHERE id='$id'");
    header("Location: inventaris%20%26%20restock.php");
    exit;
}

// 4. HAPUS BAHAN
if (isset($_GET['hapus_bahan'])) {
    $id = intval($_GET['hapus_bahan']);
    mysqli_query($conn, "DELETE FROM bahan WHERE id = $id");
    header("Location: inventaris%20%26%20restock.php");
    exit();
}

// 5. RESTOCK / STOK MASUK
if (isset($_POST['restock'])) {
    $id     = intval($_POST['id_bahan']);
    $tambah = floatval($_POST['tambah_stok']);
    mysqli_query($conn, "UPDATE bahan SET stok = stok + $tambah WHERE id = '$id'");
    $pesan = "<div class='alert alert-success'>Stok masuk berhasil ditambahkan!</div>";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Inventaris Kedai Kopi Senja</title>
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
                <li class="nav-item"><a href="inventaris%20%26%20restock.php" class="nav-link active"><i class="bi bi-box-seam me-2"></i> Inventaris & Restock</a></li>
                <li class="nav-item"><a href="daftar%20menu%26resep.php" class="nav-link"><i class="bi bi-cup-hot me-2"></i> Daftar Menu & Resep</a></li>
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
            <h3 class="fw-bold text-dark m-0">Inventaris Bahan Baku & Restock</h3>
            <div class="d-flex align-items-center gap-2">
                <form action="" method="POST" class="d-inline">
                    <button type="submit" name="sinkron_supplier" class="btn btn-outline-primary btn-sm fw-bold">
                        <i class="bi bi-cloud-arrow-down"></i> Sinkron Harga Supplier
                    </button>
                </form>
                <span class="text-muted small">Sistem Kedai Kopi Senja</span>
            </div>
        </div>

        <?= $pesan; ?>

        <!-- BOX IMPOR CSV BAHAN -->
        <div class="card shadow-sm border-0 rounded-4 mb-4">
            <div class="card-header bg-secondary text-white fw-bold py-2 px-4">Impor Data CSV Bahan</div>
            <div class="card-body p-4">
                <form action="" method="POST" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                    <input type="file" name="file_csv" accept=".csv" class="form-control form-control-sm" required>
                    <button type="submit" name="import_csv_bahan" class="btn btn-dark btn-sm fw-bold text-nowrap">Impor bahan.csv</button>
                </form>
            </div>
        </div>

        <!-- TABEL INVENTARIS -->
        <div class="card shadow-sm border-0 rounded-4 mb-4">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3 px-4">
                <h5 class="mb-0">Data Stok Bahan Baku</h5>
                <button class="btn btn-light btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalBahan">+ Tambah Bahan</button>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Bahan</th>
                                <th>Stok</th>
                                <th>Batas Min.</th>
                                <th>Satuan</th>
                                <th>Harga Satuan</th>
                                <th>Update Harga</th>
                                <th>Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $data_bahan = mysqli_query($conn, "SELECT * FROM bahan");
                            if ($data_bahan && mysqli_num_rows($data_bahan) > 0) {
                                while ($b = mysqli_fetch_assoc($data_bahan)) {
                                    $min = floatval($b['batas_minimum'] ?? 0);
                                    $menipis = ($b['stok'] <= $min);
                                    $status_badge = $menipis ? "<span class='badge bg-danger'>Menipis</span>" : "<span class='badge bg-success'>Aman</span>";
                                    $tgl_harga = !empty($b['tgl_update_harga']) ? htmlspecialchars($b['tgl_update_harga']) : 'Belum tersinkron';
                                    echo "<tr>
                                        <td>" . htmlspecialchars($b['kode_bahan']) . "</td>
                                        <td>" . htmlspecialchars($b['nama_bahan']) . "</td>
                                        <td class='fw-bold'>{$b['stok']}</td>
                                        <td>{$min}</td>
                                        <td>" . htmlspecialchars($b['satuan']) . "</td>
                                        <td>Rp " . number_format($b['harga_satuan'], 0, ',', '.') . "</td>
                                        <td><span class='small text-muted'>{$tgl_harga}</span></td>
                                        <td>{$status_badge}</td>
                                        <td class='text-center'>
                                            <button class='btn btn-warning btn-sm text-dark fw-bold px-2 py-1' data-bs-toggle='modal' data-bs-target='#editBahan{$b['id']}'>Edit</button>
                                            <a href='inventaris%20%26%20restock.php?hapus_bahan={$b['id']}' class='btn btn-danger btn-sm fw-bold px-2 py-1' onclick='return confirm(\"Hapus bahan ini?\")'>Hapus</a>
                                        </td>
                                    </tr>";

                                    echo '<div class="modal fade" id="editBahan'.$b['id'].'" tabindex="-1">
                                        <div class="modal-dialog"><div class="modal-content rounded-4 border-0 shadow">
                                            <div class="modal-header"><h5 class="modal-title fw-bold">Edit Bahan & Batas Minimum</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                            <form action="" method="POST"><div class="modal-body text-start">
                                                <input type="hidden" name="id_bahan" value="'.$b['id'].'">
                                                <div class="mb-2"><label class="small fw-semibold">Kode Bahan</label><input type="text" name="kode_bahan" class="form-control" value="'.htmlspecialchars($b['kode_bahan']).'" required></div>
                                                <div class="mb-2"><label class="small fw-semibold">Nama Bahan</label><input type="text" name="nama_bahan" class="form-control" value="'.htmlspecialchars($b['nama_bahan']).'" required></div>
                                                <div class="mb-2"><label class="small fw-semibold">Stok ('.htmlspecialchars($b['satuan']).')</label><input type="number" step="any" name="stok" class="form-control" value="'.$b['stok'].'" required></div>
                                                <div class="mb-2">
                                                    <label class="small fw-semibold">Batas Minimum Stok</label>
                                                    <div class="input-group">
                                                        <input type="number" step="any" name="batas_minimum" class="form-control" value="'.$min.'" required>
                                                        <select name="satuan_batas_min" class="form-select" style="max-width: 110px;">
                                                            <option value="g" '.($b['satuan'] == 'g' ? 'selected' : '').'>g</option>
                                                            <option value="kg">kg</option>
                                                            <option value="ml" '.($b['satuan'] == 'ml' ? 'selected' : '').'>ml</option>
                                                            <option value="liter">liter</option>
                                                            <option value="pcs" '.($b['satuan'] == 'pcs' ? 'selected' : '').'>pcs</option>
                                                        </select>
                                                    </div>
                                                    <small class="text-muted">Otomatis disimpan dalam satuan dasar bahan ('.htmlspecialchars($b['satuan']).').</small>
                                                </div>
                                                <div class="mb-2"><label class="small fw-semibold">Satuan Dasar (g/ml/pcs)</label><input type="text" name="satuan" class="form-control" value="'.htmlspecialchars($b['satuan']).'" required></div>
                                                <div class="mb-2"><label class="small fw-semibold">Harga Satuan (Rp)</label><input type="number" step="any" name="harga_satuan" class="form-control" value="'.$b['harga_satuan'].'" required></div>
                                            </div>
                                            <div class="modal-footer"><button type="submit" name="edit_bahan" class="btn btn-warning fw-bold">Simpan</button></div></form>
                                        </div></div>
                                    </div>';
                                }
                            } else {
                                echo "<tr><td colspan='9' class='text-center text-muted py-3'>Belum ada data bahan baku.</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- FORM RESTOCK -->
        <div class="card shadow-sm border-0 rounded-4">
            <div class="card-header bg-dark text-white py-3 px-4"><h5 class="mb-0">Pencatatan Stok Masuk (Pembelian Bahan)</h5></div>
            <div class="card-body p-4">
                <form action="" method="POST" class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Pilih Bahan</label>
                        <select name="id_bahan" class="form-select" required>
                            <option value="">-- Pilih Bahan Baku --</option>
                            <?php
                            $pilihan = mysqli_query($conn, "SELECT * FROM bahan");
                            while ($p = mysqli_fetch_assoc($pilihan)) {
                                echo "<option value='{$p['id']}'>{$p['nama_bahan']} (Stok: {$p['stok']} {$p['satuan']})</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Jumlah Pembelian / Stok Masuk</label>
                        <input type="number" step="any" name="tambah_stok" class="form-control" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" name="restock" class="btn btn-dark w-100 fw-bold">Catat Stok</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL TAMBAH BAHAN -->
    <div class="modal fade" id="modalBahan" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header"><h5 class="modal-title fw-bold">Tambah Bahan Baku</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form action="" method="POST"><div class="modal-body">
                <div class="mb-2"><label class="small fw-semibold">Kode Bahan</label><input type="text" name="kode_bahan" class="form-control" required></div>
                <div class="mb-2"><label class="small fw-semibold">Nama Bahan</label><input type="text" name="nama_bahan" class="form-control" required></div>
                <div class="mb-2"><label class="small fw-semibold">Stok Awal</label><input type="number" step="any" name="stok" class="form-control" required></div>
                <div class="mb-2">
                    <label class="small fw-semibold">Batas Minimum</label>
                    <div class="input-group">
                        <input type="number" step="any" name="batas_minimum" class="form-control" value="0" required>
                        <select name="satuan_batas_min" class="form-select" style="max-width: 110px;">
                            <option value="g">g</option>
                            <option value="kg">kg</option>
                            <option value="ml">ml</option>
                            <option value="liter">liter</option>
                            <option value="pcs">pcs</option>
                        </select>
                    </div>
                </div>
                <div class="mb-2"><label class="small fw-semibold">Satuan Dasar (g/ml/pcs)</label><input type="text" name="satuan" class="form-control" required></div>
                <div class="mb-2"><label class="small fw-semibold">Harga Satuan (Rp)</label><input type="number" step="any" name="harga_satuan" class="form-control" required></div>
            </div>
            <div class="modal-footer"><button type="submit" name="tambah_bahan" class="btn btn-dark">Simpan</button></div></form>
        </div></div>
    </div>
    <script src="../assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>