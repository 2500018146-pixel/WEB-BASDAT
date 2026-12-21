<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo   = db();
$today = date('Y-m-d');

$guests = $pdo->query('SELECT id, code, full_name FROM guests ORDER BY full_name')->fetchAll();
$rooms  = fetch_rooms($pdo, $today);

$values = [
    'guest_id'   => ctype_digit(get('guest')) ? get('guest') : '',
    'room_id'    => ctype_digit(get('room')) ? get('room') : '',
    'check_in'   => $today,
    'check_out'  => date('Y-m-d', strtotime('+1 day')),
    'res_status' => 'aktif',
    'method'     => 'QRIS',
    'pay_status' => 'pending',
];
$errors = [];

if (is_post()) {
    csrf_check();
    foreach (array_keys($values) as $k) {
        $values[$k] = post($k);
    }

    $guestId = (int)$values['guest_id'];
    $roomId  = (int)$values['room_id'];

    if ($guestId < 1) {
        $errors[] = 'Pilih tamu terlebih dahulu (atau tambah tamu baru).';
    }
    if ($roomId < 1) {
        $errors[] = 'Pilih kamar.';
    }
    if (!is_valid_date($values['check_in']) || !is_valid_date($values['check_out'])) {
        $errors[] = 'Tanggal check-in dan check-out tidak valid.';
    } elseif ($values['check_out'] <= $values['check_in']) {
        $errors[] = 'Tanggal check-out harus setelah tanggal check-in.';
    } elseif (count_nights($values['check_in'], $values['check_out']) > 90) {
        $errors[] = 'Lama menginap maksimal 90 malam per reservasi.';
    }
    if (!in_array($values['res_status'], ['aktif', 'selesai'], true)) {
        $errors[] = 'Status reservasi tidak valid.';
    }
    if (!in_array($values['method'], PAYMENT_METHODS, true)) {
        $errors[] = 'Metode pembayaran tidak valid.';
    }
    if (!in_array($values['pay_status'], ['pending', 'lunas'], true)) {
        $errors[] = 'Status pembayaran tidak valid.';
    }
    if ($values['res_status'] === 'selesai' && $values['pay_status'] !== 'lunas') {
        $errors[] = 'Reservasi berstatus Selesai harus sudah Lunas.';
    }

    if (!$errors) {
        $newId = 0;
        $pdo->beginTransaction();
        try {
            // 1) Kunci baris kamar agar dua resepsionis tidak bisa memesan kamar yang sama bersamaan.
            $st = $pdo->prepare(
                'SELECT r.id, r.room_number, r.status, t.price_per_night
                 FROM rooms r JOIN room_types t ON t.id = r.type_id
                 WHERE r.id = ? FOR UPDATE'
            );
            $st->execute([$roomId]);
            $room = $st->fetch();

            $st = $pdo->prepare('SELECT id FROM guests WHERE id = ?');
            $st->execute([$guestId]);
            $guestOk = (bool)$st->fetch();

            if (!$room) {
                $errors[] = 'Kamar tidak ditemukan.';
            } elseif ($room['status'] === 'perawatan') {
                $errors[] = 'Kamar ' . $room['room_number'] . ' sedang dalam perawatan.';
            }
            if (!$guestOk) {
                $errors[] = 'Tamu tidak ditemukan.';
            }

            // 2) Cek bentrok tanggal: rentang lama bertabrakan jika check_in lama < check_out baru DAN check_out lama > check_in baru.
            if (!$errors) {
                $st = $pdo->prepare(
                    "SELECT code, check_in, check_out FROM reservations
                     WHERE room_id = ? AND status = 'aktif' AND check_in < ? AND check_out > ?
                     LIMIT 1"
                );
                $st->execute([$roomId, $values['check_out'], $values['check_in']]);
                $clash = $st->fetch();
                if ($clash) {
                    $errors[] = 'Kamar ' . $room['room_number'] . ' sudah dipesan pada ' . tgl($clash['check_in']) . ' - ' . tgl($clash['check_out'])
                              . ' (' . $clash['code'] . '). Pilih kamar atau tanggal lain.';
                }
            }

            if (!$errors) {
                $nights = count_nights($values['check_in'], $values['check_out']);
                $amount = $nights * (int)$room['price_per_night'];

                $st = $pdo->prepare(
                    'INSERT INTO reservations (code, guest_id, room_id, check_in, check_out, status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $st->execute(['TMP-' . bin2hex(random_bytes(6)), $guestId, $roomId, $values['check_in'], $values['check_out'],
                              $values['res_status'], current_user()['id']]);
                $newId = (int)$pdo->lastInsertId();

                $st = $pdo->prepare('UPDATE reservations SET code = ? WHERE id = ?');
                $st->execute([seq_code('RSV-', $newId, 3), $newId]);

                $st = $pdo->prepare('INSERT INTO payments (reservation_id, method, amount, status, paid_at) VALUES (?, ?, ?, ?, ?)');
                $st->execute([
                    $newId, $values['method'], $amount, $values['pay_status'],
                    $values['pay_status'] === 'lunas' ? date('Y-m-d H:i:s') : null,
                ]);

                $pdo->commit();
            } else {
                $pdo->rollBack();
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }

        if (!$errors && $newId > 0) {
            flash('success', 'Reservasi ' . seq_code('RSV-', $newId, 3) . ' berhasil disimpan.');
            redirect('receipt.php?id=' . $newId);
        }
    }
}

page_header('Reservasi Baru', 'reservations', 'Check-in tamu dan pembayaran dalam satu alur');
?>
<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="post" novalidate>
    <?= csrf_field() ?>
    <div class="layout-2">
        <div class="card">
            <h2>Data Reservasi</h2>
            <div class="form-grid">
                <div class="field">
                    <label for="guest_id">Tamu</label>
                    <select id="guest_id" name="guest_id" required>
                        <option value="">Pilih tamu</option>
                        <?php foreach ($guests as $g): ?>
                            <option value="<?= (int)$g['id'] ?>" <?= (string)$values['guest_id'] === (string)$g['id'] ? 'selected' : '' ?>>
                                <?= e($g['code']) ?> · <?= e($g['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="room_id">Kamar</label>
                    <select id="room_id" name="room_id" required>
                        <option value="" data-price="0" data-number="">Pilih kamar</option>
                        <?php foreach ($rooms as $r): ?>
                            <option value="<?= (int)$r['id'] ?>"
                                    data-price="<?= (int)$r['price_per_night'] ?>"
                                    data-number="<?= e($r['room_number']) ?>"
                                    <?= $r['display'] === 'perawatan' ? 'disabled' : '' ?>
                                    <?= (string)$values['room_id'] === (string)$r['id'] ? 'selected' : '' ?>>
                                <?= e(room_code($r['room_number'])) ?> · <?= e($r['type_name']) ?> · <?= e(ucfirst($r['display'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint">Ketersediaan sebenarnya dicek per tanggal saat disimpan.</div>
                </div>
                <div class="field">
                    <label for="check_in">Tanggal Check-in</label>
                    <input type="date" id="check_in" name="check_in" value="<?= e($values['check_in']) ?>" required>
                </div>
                <div class="field">
                    <label for="check_out">Tanggal Check-out</label>
                    <input type="date" id="check_out" name="check_out" value="<?= e($values['check_out']) ?>" required>
                </div>
                <div class="field">
                    <label for="res_status">Status Reservasi</label>
                    <select id="res_status" name="res_status">
                        <option value="aktif" <?= $values['res_status'] === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="selesai" <?= $values['res_status'] === 'selesai' ? 'selected' : '' ?>>Selesai (pencatatan data lampau)</option>
                    </select>
                </div>
                <div class="field" style="align-self:end">
                    <a class="inline-link" href="guests.php?new=1&amp;return=reservation">+ Tamu baru</a>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Pembayaran</h2>
            <div class="pay-room" id="sumRoom">Pilih kamar dan tanggal</div>
            <div class="pay-total" id="sumTotal">Rp 0</div>
            <div class="field" style="margin-bottom:14px">
                <label for="method">Metode Pembayaran</label>
                <select id="method" name="method">
                    <?php foreach (PAYMENT_METHODS as $m): ?>
                        <option value="<?= e($m) ?>" <?= $values['method'] === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin-bottom:16px">
                <label for="pay_status">Status Pembayaran</label>
                <select id="pay_status" name="pay_status">
                    <option value="pending" <?= $values['pay_status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="lunas" <?= $values['pay_status'] === 'lunas' ? 'selected' : '' ?>>Lunas</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Simpan Reservasi</button>
        </div>
    </div>
</form>
<?php page_footer(); ?>
