<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$errors = [];

if (is_post()) {
    csrf_check();
    $old  = $_POST['old_password'] ?? '';
    $new  = $_POST['new_password'] ?? '';
    $conf = $_POST['confirm_password'] ?? '';
    $old  = is_string($old) ? $old : '';
    $new  = is_string($new) ? $new : '';
    $conf = is_string($conf) ? $conf : '';

    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([current_user()['id']]);
    $hash = (string)$st->fetchColumn();

    if (!password_verify($old, $hash)) {
        $errors['old_password'] = 'Password lama salah.';
    }
    if (strlen($new) < 8) {
        $errors['new_password'] = 'Password baru minimal 8 karakter.';
    } elseif ($new === $old) {
        $errors['new_password'] = 'Password baru harus berbeda dari yang lama.';
    }
    if ($new !== $conf) {
        $errors['confirm_password'] = 'Konfirmasi password tidak sama.';
    }

    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), current_user()['id']]);
        session_regenerate_id(true);
        flash('success', 'Password berhasil diganti.');
        redirect('dashboard.php');
    }
}

page_header('Ganti Password', '', 'Gunakan password yang kuat dan tidak dipakai di tempat lain');
?>
<div class="card" style="max-width:480px">
    <form method="post" autocomplete="off" novalidate>
        <?= csrf_field() ?>
        <div class="field" style="margin-bottom:14px">
            <label for="old_password">Password Lama</label>
            <input type="password" id="old_password" name="old_password" required>
            <?php if (isset($errors['old_password'])): ?><div class="field-error"><?= e($errors['old_password']) ?></div><?php endif; ?>
        </div>
        <div class="field" style="margin-bottom:14px">
            <label for="new_password">Password Baru</label>
            <input type="password" id="new_password" name="new_password" minlength="8" required>
            <?php if (isset($errors['new_password'])): ?><div class="field-error"><?= e($errors['new_password']) ?></div><?php endif; ?>
        </div>
        <div class="field" style="margin-bottom:14px">
            <label for="confirm_password">Ulangi Password Baru</label>
            <input type="password" id="confirm_password" name="confirm_password" minlength="8" required>
            <?php if (isset($errors['confirm_password'])): ?><div class="field-error"><?= e($errors['confirm_password']) ?></div><?php endif; ?>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Simpan Password</button>
            <a class="btn btn-ghost" href="dashboard.php">Batal</a>
        </div>
    </form>
</div>
<?php page_footer(); ?>
