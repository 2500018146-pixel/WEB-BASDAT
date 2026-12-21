<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo = db();

if (is_post()) {
    csrf_check();
    $action = post('action');
    $id     = (int)post('id', '0');

    if (in_array($action, ['pay', 'fail'], true) && $id > 0) {
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'SELECT p.id, p.status, rv.code
                 FROM payments p JOIN reservations rv ON rv.id = p.reservation_id
                 WHERE p.id = ? FOR UPDATE'
            );
            $st->execute([$id]);
            $p = $st->fetch();

            if (!$p) {
                $pdo->rollBack();
                flash('error', 'Pembayaran tidak ditemukan.');
            } elseif ($p['status'] !== 'pending') {
                $pdo->rollBack();
                flash('error', 'Hanya pembayaran berstatus Pending yang bisa diubah.');
            } elseif ($action === 'pay') {
                $pdo->prepare("UPDATE payments SET status = 'lunas', paid_at = ? WHERE id = ?")
                    ->execute([date('Y-m-d H:i:s'), $id]);
                $pdo->commit();
                flash('success', 'Pembayaran ' . $p['code'] . ' ditandai Lunas.');
            } else {
                $pdo->prepare("UPDATE payments SET status = 'gagal' WHERE id = ?")->execute([$id]);
                $pdo->commit();
                flash('success', 'Pembayaran ' . $p['code'] . ' ditandai Gagal.');
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }
    redirect('payments.php' . (get('status') !== '' ? '?status=' . urlencode(get('status')) : ''));
}

$status = get('status');
$sql = "SELECT p.id, p.method, p.amount, p.status, p.paid_at,
               rv.id AS rv_id, rv.code, g.full_name, r.room_number
        FROM payments p
        JOIN reservations rv ON rv.id = p.reservation_id
        JOIN guests g ON g.id = rv.guest_id
        JOIN rooms r  ON r.id = rv.room_id";
$params = [];
if (in_array($status, ['pending', 'lunas', 'gagal', 'refund'], true)) {
    $sql .= ' WHERE p.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY p.id DESC LIMIT 200';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$sum = $pdo->query(
    "SELECT COALESCE(SUM(CASE WHEN status = 'lunas' THEN amount END), 0) AS received,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN amount END), 0) AS outstanding
     FROM payments"
)->fetch();

page_header('Pembayaran', 'payments', 'Status pembayaran semua reservasi');
?>
<div class="grid grid-2" style="margin-bottom:20px">
    <div class="card stat"><div class="label">Total Diterima (Lunas)</div><div class="value"><?= e(rupiah($sum['received'])) ?></div></div>
    <div class="card stat"><div class="label">Menunggu Pembayaran</div><div class="value"><?= e(rupiah($sum['outstanding'])) ?></div></div>
</div>

<div class="card">
    <form class="filters" method="get">
        <select name="status" aria-label="Filter status pembayaran">
            <option value="">Semua status</option>
            <?php foreach (['pending' => 'Pending', 'lunas' => 'Lunas', 'gagal' => 'Gagal', 'refund' => 'Refund'] as $k => $l): ?>
                <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-ghost" type="submit">Terapkan</button>
        <?php if ($status !== ''): ?><a class="btn btn-ghost" href="payments.php">Reset</a><?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead><tr><th>Reservasi</th><th>Tamu</th><th>Kamar</th><th>Metode</th><th>Jumlah</th><th>Dibayar</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="8" class="empty">Tidak ada data pembayaran.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><a href="receipt.php?id=<?= (int)$r['rv_id'] ?>"><?= e($r['code']) ?></a></td>
                    <td><?= e($r['full_name']) ?></td>
                    <td><?= e(room_code($r['room_number'])) ?></td>
                    <td><?= e($r['method']) ?></td>
                    <td><?= e(rupiah($r['amount'])) ?></td>
                    <td><?= e($r['paid_at'] ? tgl_waktu($r['paid_at']) : '-') ?></td>
                    <td><?= payment_pill($r['status']) ?></td>
                    <td class="actions">
                        <?php if ($r['status'] === 'pending'): ?>
                            <form method="post" data-confirm="Tandai <?= e($r['code']) ?> sebagai LUNAS?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="pay">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="btn btn-primary btn-sm">Tandai Lunas</button>
                            </form>
                            <form method="post" data-confirm="Tandai pembayaran <?= e($r['code']) ?> GAGAL?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="fail">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Gagal</button>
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
