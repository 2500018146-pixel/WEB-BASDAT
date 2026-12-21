<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error    = null;
$username = '';

if (is_post()) {
    csrf_check();
    $username = post('username');
    $password = $_POST['password'] ?? '';
    if ($username === '' || !is_string($password) || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $error = attempt_login($username, $password);
        if ($error === null) {
            redirect('dashboard.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · <?= e($APP['name']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="login-wrap">
    <section class="login-hero">
        <div class="brand">Hotel<span>Ku</span></div>
        <h1>Kelola hotel, tamu, dan reservasi dalam satu tempat.</h1>
        <p>Sistem Informasi Hotel untuk resepsionis: cek kamar, catat reservasi, proses pembayaran.</p>
    </section>
    <section class="login-form">
        <form class="login-card" method="post" autocomplete="off" novalidate>
            <h2>Masuk</h2>
            <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <?= csrf_field() ?>
            <div class="field">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" placeholder="username resepsionis" value="<?= e($username) ?>" maxlength="50" required autofocus>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Masuk</button>
        </form>
    </section>
</div>
</body>
</html>
