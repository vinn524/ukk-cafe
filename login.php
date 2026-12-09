<?php
session_start();
include 'config/koneksi.php';

$error = "";

if (isset($_POST['login'])) {
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $password = $_POST['password'];

    $query = mysqli_query($conn, "SELECT * FROM users WHERE username = '$username'");
    
    if (mysqli_num_rows($query) > 0) {
        $data = mysqli_fetch_assoc($query);
        
        // Mendukung password teks biasa maupun hash
    if ($password === $data['password'] || password_verify($password, $data['password'])) {
        $_SESSION['username'] = $data['username'];
        $_SESSION['role'] = strtolower($data['role']); 
            
            // Diarahkan langsung ke file dashboard.php yang baru
            if ($_SESSION['role'] == 'manajer') {
                header("Location: manajer/dashboard.php");
                exit;
            } else if ($_SESSION['role'] == 'kasir') {
                header("Location: kasir/dashboard.php");
                exit;
            }
        } else {
            $error = "Username atau password salah!";
        }
    } else {
        $error = "Username atau password salah!";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Kedai Kopi Senja</title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
</head>
<body class="bg-light d-flex align-items-center justify-content-center vh-100">

    <div class="card shadow-lg p-4 border-0 rounded-4" style="width: 400px;">
        <div class="text-center mb-4">
            <h3 class="fw-bold text-dark">Kopi Senja</h3>
            <p class="text-muted small">Silakan login sesuai akun Anda</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2 text-center small" role="alert">
                <?= $error; ?>
            </div>
        <?php endif; ?>

        <form action="" method="POST">
            <div class="mb-3">
                <label class="form-label fw-semibold">Username</label>
                <input type="text" name="username" class="form-control rounded-pill px-3" placeholder="Masukkan username" required>
            </div>
            
            <div class="mb-3">
                <label class="form-label fw-semibold">Password</label>
                <input type="password" name="password" class="form-control rounded-pill px-3" placeholder="Masukkan password" required>
            </div>

            <button type="submit" name="login" class="btn btn-dark w-100 rounded-pill py-2 fw-bold mt-2 shadow-sm">Masuk Sistem</button>
        </form>
    </div>

    <script src="assets/js/bootstrap.bundle.min.js"></script>
</body>
</html>