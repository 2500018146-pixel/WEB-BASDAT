<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo    = db();
$errors = [];
$form   = null;

if (is_post()) {
    csrf_check();
    $action = post('action');

    if ($action === 'save') {
        $id      = (int)post('id', '0');
        $name    = post('full_name');
        $phone   = post('phone');
        $email   = post('email');
        $idNum   = post('id_number');
        $address = post('address');
        $return  = post('return');

        if ($name === '' || mb_strlen($name) > 100) {
            $errors['full_name'] = 'Nama wajib diisi (maks. 100 karakter).';
        }
        if (!preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) {
            $errors['phone'] = 'Nomor telepon 8-20 karakter (angka, +, -, spasi).';
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100)) {
            $errors['email'] = 'Format email tidak valid.';
        }
        if ($idNum !== '' && !preg_match('/^[0-9]{8,20}$/', $idNum)) {
            $errors['id_number'] = 'Nomor identitas hanya angka (8-20 digit).';
        }
        if (mb_strlen($address) > 255) {
            $errors['address'] = 'Alamat maksimal 255 karakter.';
        }

        if (!$errors) {
            $emailV = $email !== '' ? $email : null;
            $idV    = $idNum !== '' ? $idNum : null;
            $addrV  = $address !== '' ? $address : null;

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE guests SET full_name = ?, phone = ?, email = ?, id_number = ?, address = ? WHERE id = ?');
                $st->execute([$name, $phone, $emailV, $idV, $addrV, $id]);
                flash('success', 'Data tamu ' . $name . ' diperbarui.');
                redirect('guests.php');
            }

            // Tamu baru: kode T-xx dibuat dari ID di dalam satu transaksi.
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare('INSERT INTO guests (code, full_name, phone, email, id_number, address) VALUES (?, ?, ?, ?, ?, ?)');
                $st->execute(['X' . bin2hex(random_bytes(4)), $name, $phone, $emailV, $idV, $addrV]);
                $newId = (int)$pdo->lastInsertId();
                $up = $pdo->prepare('UPDATE guests SET code = ? WHERE id = ?');
                $up->execute([seq_code('T-', $newId, 2), $newId]);
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            flash('success', 'Tamu ' . $name . ' ditambahkan.');
            redirect($return === 'reservation' ? 'reservation-new.php?guest=' . $newId : 'guests.php');
        }
        $form = ['id' => $id, 'full_name' => $name, 'phone' => $phone, 'email' => $email, 'id_number' => $idNum, 'address' => $address, 'return' => $return];
    } elseif ($action === 'delete') {
        if (!is_admin()) {
            flash('error', 'Hanya admin yang boleh menghapus data tamu.');
            redirect('guests.php');
        }
        $id = (int)post('id', '0');
        try {
            $st = $pdo->prepare('DELETE FROM guests WHERE id = ?');
            $st->execute([$id]);
            flash('success', 'Data tamu dihapus.');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'Tamu ini punya riwayat reservasi sehingga tidak bisa dihapus.');
            } else {
                throw $ex;
            }
        }
        redirect('guests.php');
    }
}

if ($form === null) {
    if (get('new') === '1') {
        $form = ['id' => 0, 'full_name' => '', 'phone' => '', 'email' => '', 'id_number' => '', 'address' => '',
                 'return' => get('return') === 'reservation' ? 'reservation' : ''];
    } elseif (ctype_digit(get('edit'))) {
        $st = $pdo->prepare('SELECT id, full_name, phone, email, id_number, address FROM guests WHERE id = ?');
        $st->execute([(int)get('edit')]);
        $row = $st->fetch();
        if ($row) {
            $form = [
                'id' => $row['id'], 'full_name' => $row['full_name'], 'phone' => $row['phone'],
                'email' => $row['email'] ?? '', 'id_number' => $row['id_number'] ?? '',
                'address' => $row['address'] ?? '', 'return' => '',
            ];
        }
    }
}

$q = get('q');
$sql = 'SELECT g.id, g.code, g.full_name, g.phone, g.email, COUNT(rv.id) AS stays
        FROM guests g LEFT JOIN reservations rv ON rv.guest_id = g.id';
$params = [];
if ($q !== '') {
    $sql .= ' WHERE g.full_name LIKE ? OR g.code LIKE ? OR g.phone LIKE ?';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params = [$like, $like, $like];
}
$sql .= ' GROUP BY g.id, g.code, g.full_name, g.phone, g.email ORDER BY g.id DESC LIMIT 300';
$st = $pdo->prepare($sql);
$st->execute($params);
$guests = $st->fetchAll();

page_header('Data Tamu', 'guests', 'Daftar tamu hotel dan riwayat menginap', '<a class="btn btn-primary" href="guests.php?new=1">+ Tamu Baru</a>');
?>

<?php if ($form !== null): ?>
<div class="card">
    <h2><?= (int)$form['id'] > 0 ? 'Ubah Data Tamu' : 'Tamu Baru' ?></h2>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
        <input type="hidden" name="return" value="<?= e($form['return']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="full_name">Nama Lengkap</label>
                <input type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" maxlength="100" required>
                <?php if (isset($errors['full_name'])): ?><div class="field-error"><?= e($errors['full_name']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="phone">Nomor Telepon</label>
                <input type="text" id="phone" name="phone" value="<?= e($form['phone']) ?>" maxlength="20" required>
                <?php if (isset($errors['phone'])): ?><div class="field-error"><?= e($errors['phone']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="email">Email (opsional)</label>
                <input type="email" id="email" name="email" value="<?= e($form['email']) ?>" maxlength="100">
                <?php if (isset($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="id_number">No. Identitas / NIK (opsional)</label>
                <input type="text" id="id_number" name="id_number" value="<?= e($form['id_number']) ?>" maxlength="20" inputmode="numeric">
                <?php if (isset($errors['id_number'])): ?><div class="field-error"><?= e($errors['id_number']) ?></div><?php endif; ?>
            </div>
            <div class="field full">
                <label for="address">Alamat (opsional)</label>
                <input type="text" id="address" name="address" value="<?= e($form['address']) ?>" maxlength="255">
                <?php if (isset($errors['address'])): ?><div class="field-error"><?= e($errors['address']) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Simpan</button>
            <a class="btn btn-ghost" href="<?= $form['return'] === 'reservation' ? 'reservation-new.php' : 'guests.php' ?>">Batal</a>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <form class="filters" method="get">
        <input type="search" name="q" placeholder="Cari nama, kode, atau telepon" value="<?= e($q) ?>">
        <button class="btn btn-ghost" type="submit">Cari</button>
        <?php if ($q !== ''): ?><a class="btn btn-ghost" href="guests.php">Reset</a><?php endif; ?>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>ID</th><th>Nama</th><th>Telepon</th><th>Email</th><th>Menginap</th><th></th></tr></thead>
            <tbody>
            <?php if (!$guests): ?>
                <tr><td colspan="6" class="empty">Tidak ada data tamu.</td></tr>
            <?php endif; ?>
            <?php foreach ($guests as $g): ?>
                <tr>
                    <td><?= e($g['code']) ?></td>
                    <td><strong><?= e($g['full_name']) ?></strong></td>
                    <td><?= e($g['phone']) ?></td>
                    <td><?= e($g['email'] ?: '-') ?></td>
                    <td><?= (int)$g['stays'] ?>x</td>
                    <td class="actions">
                        <a class="btn btn-ghost btn-sm" href="reservation-new.php?guest=<?= (int)$g['id'] ?>">Reservasi</a>
                        <a class="btn btn-ghost btn-sm" href="guests.php?edit=<?= (int)$g['id'] ?>">Ubah</a>
                        <?php if (is_admin()): ?>
                        <form method="post" data-confirm="Hapus data tamu <?= e($g['full_name']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php page_footer(); ?>
