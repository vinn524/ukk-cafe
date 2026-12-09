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
    $q_fallback = mysqli_query($conn, "SELECT id FROM users WHERE role = 'kasir' LIMIT 1");
    $d_fallback = mysqli_fetch_assoc($q_fallback);
    $user_id = $d_fallback['id'] ?? 1;
}

$pesan = "";

// Cek stok bahan untuk 1 porsi menu
function cekMenuBisaDipesan($conn, $menu_row) {
    $id_angka = intval($menu_row['id']);
    $id_str   = mysqli_real_escape_string($conn, trim($menu_row['id_menu'] ?? ''));

    $where_resep = ($id_str !== '') ? "(id_menu = '$id_str' OR id_menu = '$id_angka')" : "id_menu = '$id_angka'";
    $q_resep = mysqli_query($conn, "SELECT nama_bahan, takaran FROM resep WHERE $where_resep");

    if (!$q_resep || mysqli_num_rows($q_resep) == 0) {
        return ['bisa' => false, 'alasan' => 'Belum ada resep'];
    }

    while ($r = mysqli_fetch_assoc($q_resep)) {
        $nb = mysqli_real_escape_string($conn, trim($r['nama_bahan']));
        $butuh = floatval($r['takaran']);

        $qb = mysqli_query($conn, "SELECT stok FROM bahan WHERE LOWER(TRIM(nama_bahan)) COLLATE utf8mb4_general_ci = LOWER('$nb') COLLATE utf8mb4_general_ci LIMIT 1");
        if ($qb && mysqli_num_rows($qb) > 0) {
            $db = mysqli_fetch_assoc($qb);
            if (floatval($db['stok']) < $butuh) {
                return ['bisa' => false, 'alasan' => 'Habis'];
            }
        }
    }
    return ['bisa' => true, 'alasan' => ''];
}

// 1. TAMBAH MENU KE KERANJANG
if (isset($_GET['tambah'])) {
    $id_menu = intval($_GET['tambah']);
    $query_m = mysqli_query($conn, "SELECT * FROM menu WHERE id = $id_menu");
    if ($menu = mysqli_fetch_assoc($query_m)) {
        $status_m = $menu['status'] ?? 'Aktif';
        $id_menu_str = $menu['id_menu'] ?? ('MNU-' . str_pad($menu['id'], 3, '0', STR_PAD_LEFT));
        $cek = cekMenuBisaDipesan($conn, $menu);

        if (strtolower($status_m) === 'nonaktif') {
            $pesan = "<div class='alert alert-warning shadow-sm'>Menu <strong>" . htmlspecialchars($menu['nama_menu']) . "</strong> sedang nonaktif dan tidak dapat dipesan.</div>";
        } elseif (!$cek['bisa']) {
            $pesan = "<div class='alert alert-danger shadow-sm'>Menu <strong>" . htmlspecialchars($menu['nama_menu']) . "</strong> tidak dapat dipesan ({$cek['alasan']}).</div>";
        } else {
            $harga_menu = $menu['harga'] ?? ($menu['harga_jual'] ?? 0);
            if (!isset($_SESSION['keranjang'][$id_menu])) {
                $_SESSION['keranjang'][$id_menu] = [
                    'id' => $menu['id'],
                    'id_menu' => $id_menu_str,
                    'nama_menu' => $menu['nama_menu'],
                    'harga' => $harga_menu,
                    'jumlah' => 1
                ];
            } else {
                $_SESSION['keranjang'][$id_menu]['jumlah'] += 1;
            }
            header("Location: transaksi%20kasir.php");
            exit();
        }
    }
}

// 2. HAPUS ITEM DARI KERANJANG
if (isset($_GET['hapus'])) {
    $id_menu = intval($_GET['hapus']);
    unset($_SESSION['keranjang'][$id_menu]);
    header("Location: transaksi%20kasir.php");
    exit();
}

// 3. KOSONGKAN KERANJANG
if (isset($_GET['clear'])) {
    unset($_SESSION['keranjang']);
    header("Location: transaksi%20kasir.php");
    exit();
}

// 4. PROSES CHECKOUT
if (isset($_POST['checkout'])) {
    if (!empty($_SESSION['keranjang'])) {
        $kebutuhan_total = [];
        foreach ($_SESSION['keranjang'] as $item) {
            $mid_num = intval($item['id']);
            $mid_str = mysqli_real_escape_string($conn, $item['id_menu']);
            $qty_item = intval($item['jumlah']);

            $q_res = mysqli_query($conn, "SELECT nama_bahan, takaran FROM resep WHERE id_menu = '$mid_str' OR id_menu = '$mid_num'");
            while ($rr = mysqli_fetch_assoc($q_res)) {
                $key_b = strtolower(trim($rr['nama_bahan']));
                $kebutuhan_total[$key_b] = ($kebutuhan_total[$key_b] ?? 0) + (floatval($rr['takaran']) * $qty_item);
            }
        }

        $stok_kurang_msg = [];
        foreach ($kebutuhan_total as $nama_b_key => $butuh_qty) {
            $nb_esc = mysqli_real_escape_string($conn, $nama_b_key);
            $qb_cek = mysqli_query($conn, "SELECT nama_bahan, stok, satuan FROM bahan WHERE LOWER(TRIM(nama_bahan)) COLLATE utf8mb4_general_ci = '$nb_esc' COLLATE utf8mb4_general_ci LIMIT 1");
            if ($row_b = mysqli_fetch_assoc($qb_cek)) {
                if (floatval($row_b['stok']) < $butuh_qty) {
                    $stok_kurang_msg[] = "{$row_b['nama_bahan']} (butuh {$butuh_qty} {$row_b['satuan']}, sisa {$row_b['stok']} {$row_b['satuan']})";
                }
            }
        }

        if (!empty($stok_kurang_msg)) {
            $pesan = "<div class='alert alert-danger shadow-sm'><strong>Pesanan ditolak!</strong> Stok bahan tidak cukup: " . implode(', ', $stok_kurang_msg) . "</div>";
        } else {
            $subtotal_belanja = 0;
            foreach ($_SESSION['keranjang'] as $item) {
                $subtotal_belanja += $item['harga'] * $item['jumlah'];
            }

            // Perhitungan Service 5% dan Pajak 10%
            $service       = $subtotal_belanja * 0.05;
            $pajak         = ($subtotal_belanja + $service) * 0.10;
            $total_belanja = $subtotal_belanja + $service + $pajak;

            $bayar     = floatval($_POST['bayar'] ?? 0);
            $metode    = mysqli_real_escape_string($conn, $_POST['metode']);
            $no_meja   = mysqli_real_escape_string($conn, $_POST['no_meja'] ?? 'Take Away');
            $tanggal   = date('Y-m-d H:i:s');
            $total_hpp = 0;

            if ($metode != 'Tunai') {
                $bayar = $total_belanja;
                $kembalian = 0;
            } else {
                $kembalian = $bayar - $total_belanja;
            }

            if ($bayar < $total_belanja && $metode == 'Tunai') {
                $pesan = "<div class='alert alert-danger shadow-sm'>Uang pembayaran kurang dari total belanja!</div>";
            } else {
                $query_trx = "INSERT INTO transaksi (user_id, tanggal, total_belanja, total_hpp, bayar, kembalian, metode, no_meja, status) VALUES ('$user_id', '$tanggal', '$total_belanja', '$total_hpp', '$bayar', '$kembalian', '$metode', '$no_meja', 'Baru')";
                if (mysqli_query($conn, $query_trx)) {
                    $id_transaksi_baru = mysqli_insert_id($conn);

                    foreach ($_SESSION['keranjang'] as $item) {
                        $menu_id     = intval($item['id']);
                        $id_menu_str = mysqli_real_escape_string($conn, $item['id_menu']);
                        $qty         = intval($item['jumlah']);
                        $subtotal    = $item['harga'] * $qty;

                        mysqli_query($conn, "INSERT INTO detail_transaksi (transaksi_id, menu_id, qty, subtotal) VALUES ('$id_transaksi_baru', '$menu_id', '$qty', '$subtotal')");

                        $query_resep = mysqli_query($conn, "SELECT nama_bahan, takaran FROM resep WHERE id_menu = '$id_menu_str' OR id_menu = '$menu_id'");
                        if ($query_resep && mysqli_num_rows($query_resep) > 0) {
                            while ($r = mysqli_fetch_assoc($query_resep)) {
                                $nama_bahan      = mysqli_real_escape_string($conn, trim($r['nama_bahan']));
                                $total_kebutuhan = floatval($r['takaran']) * $qty;
                                mysqli_query($conn, "UPDATE bahan SET stok = stok - $total_kebutuhan WHERE LOWER(TRIM(nama_bahan)) COLLATE utf8mb4_general_ci = LOWER('$nama_bahan') COLLATE utf8mb4_general_ci");
                            }
                        }
                    }

                    unset($_SESSION['keranjang']);
                    $pesan = "<div class='alert alert-success shadow-sm'>Transaksi Berhasil! Meja: {$no_meja}. Stok bahan otomatis terpotong. ID Transaksi: #{$id_transaksi_baru}</div>";
                } else {
                    $pesan = "<div class='alert alert-danger shadow-sm'>Gagal menyimpan transaksi: " . mysqli_error($conn) . "</div>";
                }
            }
        }
    } else {
        $pesan = "<div class='alert alert-warning shadow-sm'>Keranjang belanja masih kosong!</div>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Transaksi Kedai Kopi Senja</title>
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
                <li class="nav-item"><a href="transaksi%20kasir.php" class="nav-link active"><i class="bi bi-cart-fill me-2"></i> Buat pesanan</a></li>
                <li class="nav-item"><a href="riwayat%20transaksi.php" class="nav-link"><i class="bi bi-clock-history me-2"></i> Daftar pesanan</a></li>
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
            <h3 class="fw-bold text-dark m-0">Panel Transaksi Kasir</h3>
            <span class="text-muted small">Sistem Kedai Kopi Senja</span>
        </div>

        <?= $pesan; ?>
        <div class="row g-4">
            <!-- Daftar Menu -->
            <div class="col-lg-7">
                <div class="card shadow-sm border-0 rounded-4">
                    <div class="card-header bg-dark text-white fw-bold py-3 px-4">
                        <i class="bi bi-cup-hot"></i> Daftar Menu Kedai Kopi Senja
                    </div>
                    <div class="card-body p-4 bg-white">
                        <div class="row g-3">
                            <?php
                            $menus = mysqli_query($conn, "SELECT * FROM menu");
                            if ($menus && mysqli_num_rows($menus) > 0) {
                                while ($m = mysqli_fetch_assoc($menus)) {
                                    $harga = $m['harga'] ?? ($m['harga_jual'] ?? 0);
                                    $status_m = $m['status'] ?? 'Aktif';
                                    $cek = cekMenuBisaDipesan($conn, $m);
                                    $bisa = (strtolower($status_m) !== 'nonaktif') && $cek['bisa'];
                                    $label_habis = (strtolower($status_m) === 'nonaktif') ? 'Nonaktif' : ($cek['alasan'] ?: 'Habis');
                            ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card h-100 border shadow-sm rounded-3 <?= !$bisa ? 'bg-light opacity-75' : ''; ?>">
                                        <div class="card-body d-flex flex-column justify-content-between text-center p-3">
                                            <div>
                                                <h6 class="card-title fw-bold text-dark mb-1"><?= htmlspecialchars($m['nama_menu']); ?></h6>
                                                <p class="text-primary fw-semibold small mb-3">Rp <?= number_format($harga, 0, ',', '.'); ?></p>
                                            </div>
                                            <?php if ($bisa) { ?>
                                                <a href="transaksi%20kasir.php?tambah=<?= $m['id']; ?>" class="btn btn-sm btn-dark w-100 fw-semibold">
                                                    <i class="bi bi-plus-circle"></i> Pilih Menu
                                                </a>
                                            <?php } else { ?>
                                                <button type="button" class="btn btn-sm btn-secondary w-100 fw-semibold" disabled>
                                                    <?= htmlspecialchars($label_habis); ?>
                                                </button>
                                            <?php } ?>
                                        </div>
                                    </div>
                                </div>
                            <?php 
                                }
                            } else {
                                echo "<div class='col-12 text-center text-muted py-4'>Belum ada menu tersedia di database.</div>";
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Keranjang & Pembayaran -->
            <div class="col-lg-5">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
                    <div class="card-header bg-dark text-white fw-bold py-3 px-4 d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-cart-check"></i> Keranjang Belanja</span>
                        <?php if (!empty($_SESSION['keranjang'])) { ?>
                            <a href="transaksi%20kasir.php?clear=true" class="btn btn-sm btn-outline-light py-0 px-2 fw-semibold">Kosongkan</a>
                        <?php } ?>
                    </div>
                    <div class="card-body p-4 bg-white">
                        <div class="table-responsive mb-3" style="max-height: 180px; overflow-y: auto;">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Menu</th>
                                        <th>Qty</th>
                                        <th>Subtotal</th>
                                        <th class="text-center">#</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $subtotal_keseluruhan = 0;
                                    if (!empty($_SESSION['keranjang'])) {
                                        foreach ($_SESSION['keranjang'] as $item) {
                                            $subtotal = $item['harga'] * $item['jumlah'];
                                            $subtotal_keseluruhan += $subtotal;
                                            echo "<tr>
                                                <td class='fw-semibold small'>" . htmlspecialchars($item['nama_menu']) . "</td>
                                                <td class='small'>{$item['jumlah']}</td>
                                                <td class='small'>Rp " . number_format($subtotal, 0, ',', '.') . "</td>
                                                <td class='text-center'><a href='transaksi%20kasir.php?hapus={$item['id']}' class='text-danger' title='Hapus'><i class='bi bi-trash-fill'></i></a></td>
                                            </tr>";
                                        }
                                    } else {
                                        echo "<tr><td colspan='4' class='text-center text-muted py-3 small'>Keranjang masih kosong</td></tr>";
                                    }

                                    $service     = $subtotal_keseluruhan * 0.05;
                                    $pajak       = ($subtotal_keseluruhan + $service) * 0.10;
                                    $total_akhir = $subtotal_keseluruhan + $service + $pajak;
                                    ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="bg-light p-3 rounded-3 mb-3 small">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Subtotal:</span>
                                <span class="fw-semibold">Rp <?= number_format($subtotal_keseluruhan, 0, ',', '.'); ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Service (5%):</span>
                                <span class="fw-semibold">Rp <?= number_format($service, 0, ',', '.'); ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Pajak (10%):</span>
                                <span class="fw-semibold">Rp <?= number_format($pajak, 0, ',', '.'); ?></span>
                            </div>
                            <div class="d-flex justify-content-between border-top pt-2 text-dark fw-bold">
                                <span>Total Pembayaran:</span>
                                <span class="text-success fs-6">Rp <?= number_format($total_akhir, 0, ',', '.'); ?></span>
                            </div>
                        </div>

                        <form action="" method="POST">
                            <div class="mb-3">
                                <label class="form-label fw-semibold text-secondary small">Nomor Meja / Tipe Pesanan</label>
                                <select name="no_meja" class="form-select" required>
                                    <option value="Take Away">Take Away (Bawa Pulang)</option>
                                    <option value="Meja 01">Meja 01</option>
                                    <option value="Meja 02">Meja 02</option>
                                    <option value="Meja 03">Meja 03</option>
                                    <option value="Meja 04">Meja 04</option>
                                    <option value="Meja 05">Meja 05</option>
                                </select>
                            </div>

                            <input type="hidden" name="total_belanja" value="<?= $total_akhir; ?>">

                            <div class="mb-3">
                                <label class="form-label fw-semibold text-secondary small">Metode Pembayaran</label>
                                <select name="metode" id="metodePembayaran" class="form-select" required>
                                    <option value="Tunai">Tunai (Cash)</option>
                                    <option value="QRIS">QRIS</option>
                                    <option value="GoPay">GoPay</option>
                                    <option value="DANA">DANA</option>
                                    <option value="OVO">OVO</option>
                                </select>
                            </div>

                            <div class="mb-3" id="formTunai">
                                <label class="form-label fw-semibold text-secondary small">Uang Tunai Diterima (Rp)</label>
                                <input type="number" name="bayar" class="form-control" placeholder="Masukkan jumlah uang kasir">
                            </div>

                            <button type="submit" name="checkout" class="btn btn-dark w-100 fw-bold py-2 shadow-sm">
                                <i class="bi bi-shield-check"></i> Proses & Selesaikan Transaksi
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        const selectMetode = document.getElementById('metodePembayaran');
        const formTunai = document.getElementById('formTunai');

        if (selectMetode) {
            selectMetode.addEventListener('change', function() {
                if (this.value === 'Tunai') {
                    formTunai.style.display = 'block';
                } else {
                    formTunai.style.display = 'none';
                }
            });
        }
    </script>
    <script src="../assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>