<?php
require __DIR__ . '/includes/bootstrap.php';
require_admin();   // hanya admin yang boleh mengubah harga / tipe kamar

$pdo    = db();
$errors = [];
$form   = null;

if (is_post()) {
    csrf_check();
    $action = post('action');

    if ($action === 'save') {
        $id    = (int)post('id', '0');
        $name  = post('name');
        $price = post('price_per_night');
        $cap   = post('capacity', '2');
        $desc  = post('description');

        if ($name === '' || mb_strlen($name) > 50) {
            $errors['name'] = 'Nama tipe wajib diisi (maks. 50 karakter).';
        }
        if (!ctype_digit($price) || (int)$price > 100000000) {
            $errors['price_per_night'] = 'Harga harus berupa angka (rupiah, tanpa titik).';
        }
        if (!ctype_digit($cap) || (int)$cap < 1 || (int)$cap > 20) {
            $errors['capacity'] = 'Kapasitas 1-20 orang.';
        }
        if (mb_strlen($desc) > 255) {
            $errors['description'] = 'Deskripsi maksimal 255 karakter.';
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $st = $pdo->prepare('UPDATE room_types SET name = ?, price_per_night = ?, capacity = ?, description = ? WHERE id = ?');
                    $st->execute([$name, (int)$price, (int)$cap, $desc !== '' ? $desc : null, $id]);
                    flash('success', 'Tipe kamar diperbarui. Harga baru berlaku untuk reservasi berikutnya.');
                } else {
                    $st = $pdo->prepare('INSERT INTO room_types (name, price_per_night, capacity, description) VALUES (?, ?, ?, ?)');
                    $st->execute([$name, (int)$price, (int)$cap, $desc !== '' ? $desc : null]);
                    flash('success', 'Tipe kamar ditambahkan.');
                }
                redirect('room-types.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errors['name'] = 'Nama tipe sudah ada.';
                } else {
                    throw $ex;
                }
            }
        }
        $form = ['id' => $id, 'name' => $name, 'price_per_night' => $price, 'capacity' => $cap, 'description' => $desc];
    } elseif ($action === 'delete') {
        $id = (int)post('id', '0');
        try {
            $st = $pdo->prepare('DELETE FROM room_types WHERE id = ?');
            $st->execute([$id]);
            flash('success', 'Tipe kamar dihapus.');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'Tipe ini masih dipakai oleh kamar, jadi tidak bisa dihapus.');
            } else {
                throw $ex;
            }
        }
        redirect('room-types.php');
    }
}

if ($form === null) {
    if (get('new') === '1') {
        $form = ['id' => 0, 'name' => '', 'price_per_night' => '', 'capacity' => '2', 'description' => ''];
    } elseif (ctype_digit(get('edit'))) {
        $st = $pdo->prepare('SELECT id, name, price_per_night, capacity, description FROM room_types WHERE id = ?');
        $st->execute([(int)get('edit')]);
        $row = $st->fetch();
        if ($row) {
            $form = $row;
            $form['description'] = $row['description'] ?? '';
        }
    }
}

$types = $pdo->query(
    'SELECT t.id, t.name, t.price_per_night, t.capacity, t.description, COUNT(r.id) AS room_count
     FROM room_types t LEFT JOIN rooms r ON r.type_id = t.id
     GROUP BY t.id, t.name, t.price_per_night, t.capacity, t.description
     ORDER BY t.price_per_night'
)->fetchAll();

page_header(
    'Tipe Kamar',
    'rooms',
    'Harga per malam dan kapasitas tiap tipe (khusus admin)',
    '<a class="btn btn-primary" href="room-types.php?new=1">+ Tipe Baru</a><a class="btn btn-ghost" href="rooms.php">Kembali ke Data Kamar</a>'
);
?>
<?php if ($form !== null): ?>
<div class="card">
    <h2><?= (int)$form['id'] > 0 ? 'Ubah Tipe Kamar' : 'Tipe Kamar Baru' ?></h2>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
        <div class="form-grid">
            <div class="field">
                <label for="name">Nama Tipe</label>
                <input type="text" id="name" name="name" value="<?= e($form['name']) ?>" maxlength="50" required>
                <?php if (isset($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="price_per_night">Harga per Malam (Rp)</label>
                <input type="number" id="price_per_night" name="price_per_night" min="0" step="1000" value="<?= e($form['price_per_night']) ?>" required>
                <?php if (isset($errors['price_per_night'])): ?><div class="field-error"><?= e($errors['price_per_night']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="capacity">Kapasitas (orang)</label>
                <input type="number" id="capacity" name="capacity" min="1" max="20" value="<?= e($form['capacity']) ?>" required>
                <?php if (isset($errors['capacity'])): ?><div class="field-error"><?= e($errors['capacity']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="description">Deskripsi (opsional)</label>
                <input type="text" id="description" name="description" value="<?= e($form['description']) ?>" maxlength="255">
                <?php if (isset($errors['description'])): ?><div class="field-error"><?= e($errors['description']) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Simpan</button>
            <a class="btn btn-ghost" href="room-types.php">Batal</a>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>Tipe</th><th>Harga / malam</th><th>Kapasitas</th><th>Jumlah kamar</th><th>Deskripsi</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($types as $t): ?>
                <tr>
                    <td><strong><?= e($t['name']) ?></strong></td>
                    <td><?= e(rupiah($t['price_per_night'])) ?></td>
                    <td><?= (int)$t['capacity'] ?> orang</td>
                    <td><?= (int)$t['room_count'] ?></td>
                    <td class="wrap"><?= e($t['description']) ?></td>
                    <td class="actions">
                        <a class="btn btn-ghost btn-sm" href="room-types.php?edit=<?= (int)$t['id'] ?>">Ubah</a>
                        <form method="post" data-confirm="Hapus tipe <?= e($t['name']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php page_footer(); ?>
