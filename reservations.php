<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo = db();

// ---- Aksi: check-out (selesai) / batalkan ----
if (is_post()) {
    csrf_check();
    $action = post('action');
    $id     = (int)post('id', '0');

    if (in_array($action, ['checkout', 'cancel'], true) && $id > 0) {
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'SELECT rv.id, rv.code, rv.status, p.status AS pay_status
                 FROM reservations rv LEFT JOIN payments p ON p.reservation_id = rv.id
                 WHERE rv.id = ? FOR UPDATE'
            );
            $st->execute([$id]);
            $rv = $st->fetch();

            if (!$rv) {
                $pdo->rollBack();
                flash('error', 'Reservasi tidak ditemukan.');
            } elseif ($rv['status'] !== 'aktif') {
                $pdo->rollBack();
                flash('error', 'Hanya reservasi berstatus Aktif yang bisa diubah.');
            } elseif ($action === 'checkout') {
                if ($rv['pay_status'] !== 'lunas') {
                    $pdo->rollBack();
                    flash('error', 'Check-out ditolak: pembayaran ' . $rv['code'] . ' belum lunas.');
                } else {
                    $pdo->prepare("UPDATE reservations SET status = 'selesai' WHERE id = ?")->execute([$id]);
                    $pdo->commit();
                    flash('success', $rv['code'] . ' selesai. Kamar kembali tersedia.');
                }
            } else { // cancel
                $pdo->prepare("UPDATE reservations SET status = 'dibatalkan' WHERE id = ?")->execute([$id]);
                if ($rv['pay_status'] === 'lunas') {
                    $pdo->prepare("UPDATE payments SET status = 'refund' WHERE reservation_id = ?")->execute([$id]);
                } elseif ($rv['pay_status'] === 'pending') {
                    $pdo->prepare("UPDATE payments SET status = 'gagal' WHERE reservation_id = ?")->execute([$id]);
                }
                $pdo->commit();
                flash('success', $rv['code'] . ' dibatalkan.');
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }
    redirect('reservations.php' . (get('status') !== '' ? '?status=' . urlencode(get('status')) : ''));
}

// ---- Daftar + filter ----
$status = get('status');
$q      = get('q');

$sql = "SELECT rv.id, rv.code, rv.check_in, rv.check_out, rv.status,
               g.full_name, r.room_number, t.name AS type_name,
               p.amount, p.status AS pay_status
        FROM reservations rv
        JOIN guests g     ON g.id = rv.guest_id
        JOIN rooms r      ON r.id = rv.room_id
        JOIN room_types t ON t.id = r.type_id
        LEFT JOIN payments p ON p.reservation_id = rv.id
        WHERE 1 = 1";
$params = [];
if (in_array($status, ['aktif', 'selesai', 'dibatalkan'], true)) {
    $sql .= ' AND rv.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $sql .= ' AND (g.full_name LIKE ? OR rv.code LIKE ? OR r.room_number LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
$sql .= ' ORDER BY rv.id DESC LIMIT 200';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

page_header('Reservasi', 'reservations', 'Semua reservasi tamu', '<a class="btn btn-primary" href="reservation-new.php">+ Reservasi Baru</a>');
?>
<div class="card">
    <form class="filters" method="get">
        <input type="search" name="q" placeholder="Cari tamu, kode, atau kamar" value="<?= e($q) ?>">
        <select name="status" aria-label="Filter status">
            <option value="">Semua status</option>
            <?php foreach (['aktif' => 'Aktif', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan'] as $k => $l): ?>
                <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-ghost" type="submit">Terapkan</button>
        <?php if ($q !== '' || $status !== ''): ?><a class="btn btn-ghost" href="reservations.php">Reset</a><?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>ID</th><th>Tamu</th><th>Kamar</th><th>Check-in</th><th>Check-out</th><th>Total</th><th>Bayar</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="9" class="empty">Tidak ada reservasi.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><a href="receipt.php?id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?></a></td>
                    <td><?= e($r['full_name']) ?></td>
                    <td title="<?= e($r['type_name']) ?>"><?= e(room_code($r['room_number'])) ?></td>
                    <td><?= e(tgl($r['check_in'])) ?></td>
                    <td><?= e(tgl($r['check_out'])) ?></td>
                    <td><?= e(rupiah($r['amount'])) ?></td>
                    <td><?= payment_pill((string)$r['pay_status']) ?></td>
                    <td><?= reservation_pill($r['status']) ?></td>
                    <td class="actions">
                        <a class="btn btn-ghost btn-sm" href="receipt.php?id=<?= (int)$r['id'] ?>">Bukti</a>
                        <?php if ($r['status'] === 'aktif'): ?>
                            <form method="post" data-confirm="Check-out <?= e($r['code']) ?> sekarang?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="checkout">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="btn btn-ghost btn-sm">Check-out</button>
                            </form>
                            <form method="post" data-confirm="Batalkan <?= e($r['code']) ?>? Pembayaran akan ditandai gagal/refund.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="cancel">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Batal</button>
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
