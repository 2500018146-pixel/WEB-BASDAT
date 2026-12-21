<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo   = db();
$today = date('Y-m-d');

$types = $pdo->query('SELECT id, name, price_per_night FROM room_types ORDER BY price_per_night, name')->fetchAll();
$typeIds = array_map(fn($t) => (int)$t['id'], $types);

$errors = [];
$form   = null;   // data form yang sedang ditampilkan (null = form tersembunyi)

if (is_post()) {
    csrf_check();
    $action = post('action');

    if ($action === 'save') {
        $id     = (int)post('id', '0');
        $number = post('room_number');
        $typeId = (int)post('type_id', '0');
        $floor  = post('floor', '1');
        $status = post('status', 'tersedia');
        $notes  = post('notes');

        if (!preg_match('/^[A-Za-z0-9\-]{1,10}$/', $number)) {
            $errors['room_number'] = 'Nomor kamar 1-10 karakter (huruf, angka, strip).';
        }
        if (!in_array($typeId, $typeIds, true)) {
            $errors['type_id'] = 'Pilih tipe kamar.';
        }
        if (!ctype_digit($floor) || (int)$floor < 1 || (int)$floor > 99) {
            $errors['floor'] = 'Lantai harus angka 1-99.';
        }
        if (!in_array($status, ['tersedia', 'perawatan'], true)) {
            $errors['status'] = 'Status tidak valid.';
        }
        if (mb_strlen($notes) > 255) {
            $errors['notes'] = 'Catatan maksimal 255 karakter.';
        }

        if (!$errors && $status === 'perawatan' && $id > 0) {
            $c = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE room_id = ? AND status = 'aktif' AND check_out >= ?");
            $c->execute([$id, $today]);
            if ((int)$c->fetchColumn() > 0) {
                $errors['status'] = 'Kamar masih punya reservasi aktif; selesaikan/batalkan dulu sebelum perawatan.';
            }
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $st = $pdo->prepare('UPDATE rooms SET room_number = ?, type_id = ?, floor = ?, status = ?, notes = ? WHERE id = ?');
                    $st->execute([$number, $typeId, (int)$floor, $status, $notes !== '' ? $notes : null, $id]);
                    flash('success', 'Data kamar ' . $number . ' diperbarui.');
                } else {
                    $st = $pdo->prepare('INSERT INTO rooms (room_number, type_id, floor, status, notes) VALUES (?, ?, ?, ?, ?)');
                    $st->execute([$number, $typeId, (int)$floor, $status, $notes !== '' ? $notes : null]);
                    flash('success', 'Kamar ' . $number . ' ditambahkan.');
                }
                redirect('rooms.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errors['room_number'] = 'Nomor kamar sudah dipakai.';
                } else {
                    throw $ex;
                }
            }
        }
        $form = ['id' => $id, 'room_number' => $number, 'type_id' => $typeId, 'floor' => $floor, 'status' => $status, 'notes' => $notes];
    } elseif ($action === 'delete') {
        if (!is_admin()) {
            flash('error', 'Hanya admin yang boleh menghapus kamar.');
            redirect('rooms.php');
        }
        $id = (int)post('id', '0');
        try {
            $st = $pdo->prepare('DELETE FROM rooms WHERE id = ?');
            $st->execute([$id]);
            flash('success', 'Kamar dihapus.');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'Kamar tidak bisa dihapus karena sudah punya riwayat reservasi. Ubah statusnya menjadi Perawatan bila tidak dipakai.');
            } else {
                throw $ex;
            }
        }
        redirect('rooms.php');
    }
}

// Tampilkan form tambah / ubah
if ($form === null) {
    if (get('new') === '1') {
        $form = ['id' => 0, 'room_number' => '', 'type_id' => $typeIds[0] ?? 0, 'floor' => '1', 'status' => 'tersedia', 'notes' => ''];
    } elseif (ctype_digit(get('edit'))) {
        $st = $pdo->prepare('SELECT id, room_number, type_id, floor, status, notes FROM rooms WHERE id = ?');
        $st->execute([(int)get('edit')]);
        $row = $st->fetch();
        if ($row) {
            $form = $row;
            $form['notes'] = $row['notes'] ?? '';
        }
    }
}

$rooms = fetch_rooms($pdo, $today);

$actions = '<a class="btn btn-primary" href="rooms.php?new=1">+ Kamar Baru</a>';
if (is_admin()) {
    $actions .= '<a class="btn btn-ghost" href="room-types.php">Kelola Tipe Kamar</a>';
}
page_header('Data Kamar', 'rooms', 'Daftar kamar, tipe, harga, dan status saat ini', $actions);
?>

<?php if ($form !== null): ?>
<div class="card">
    <h2><?= (int)$form['id'] > 0 ? 'Ubah Kamar' : 'Kamar Baru' ?></h2>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
        <div class="form-grid">
            <div class="field">
                <label for="room_number">Nomor Kamar</label>
                <input type="text" id="room_number" name="room_number" value="<?= e($form['room_number']) ?>" maxlength="10" required>
                <?php if (isset($errors['room_number'])): ?><div class="field-error"><?= e($errors['room_number']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="type_id">Tipe Kamar</label>
                <select id="type_id" name="type_id" required>
                    <?php foreach ($types as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= (int)$form['type_id'] === (int)$t['id'] ? 'selected' : '' ?>>
                            <?= e($t['name']) ?> · <?= e(rupiah($t['price_per_night'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['type_id'])): ?><div class="field-error"><?= e($errors['type_id']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="floor">Lantai</label>
                <input type="number" id="floor" name="floor" min="1" max="99" value="<?= e($form['floor']) ?>" required>
                <?php if (isset($errors['floor'])): ?><div class="field-error"><?= e($errors['floor']) ?></div><?php endif; ?>
            </div>
            <div class="field">
                <label for="status">Kondisi Kamar</label>
                <select id="status" name="status">
                    <option value="tersedia" <?= $form['status'] === 'tersedia' ? 'selected' : '' ?>>Siap dipakai</option>
                    <option value="perawatan" <?= $form['status'] === 'perawatan' ? 'selected' : '' ?>>Perawatan (tidak bisa dipesan)</option>
                </select>
                <div class="hint">Status "Terisi" otomatis dari reservasi aktif.</div>
                <?php if (isset($errors['status'])): ?><div class="field-error"><?= e($errors['status']) ?></div><?php endif; ?>
            </div>
            <div class="field full">
                <label for="notes">Catatan (opsional)</label>
                <input type="text" id="notes" name="notes" value="<?= e($form['notes']) ?>" maxlength="255">
                <?php if (isset($errors['notes'])): ?><div class="field-error"><?= e($errors['notes']) ?></div><?php endif; ?>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Simpan</button>
            <a class="btn btn-ghost" href="rooms.php">Batal</a>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>Kamar</th><th>Tipe</th><th>Lantai</th><th>Harga / malam</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rooms): ?>
                <tr><td colspan="6" class="empty">Belum ada kamar.</td></tr>
            <?php endif; ?>
            <?php foreach ($rooms as $r): ?>
                <tr>
                    <td><strong><?= e(room_code($r['room_number'])) ?></strong></td>
                    <td><?= e($r['type_name']) ?></td>
                    <td><?= (int)$r['floor'] ?></td>
                    <td><?= e(rupiah($r['price_per_night'])) ?></td>
                    <td><?= room_pill($r['display']) ?></td>
                    <td class="actions">
                        <?php if ($r['display'] === 'tersedia'): ?>
                            <a class="btn btn-ghost btn-sm" href="reservation-new.php?room=<?= (int)$r['id'] ?>">Pesan</a>
                        <?php endif; ?>
                        <a class="btn btn-ghost btn-sm" href="rooms.php?edit=<?= (int)$r['id'] ?>">Ubah</a>
                        <?php if (is_admin()): ?>
                        <form method="post" data-confirm="Hapus kamar <?= e($r['room_number']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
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
