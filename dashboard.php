<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo   = db();
$today = date('Y-m-d');

$rooms = fetch_rooms($pdo, $today);
$total = count($rooms);
$terisi = $tersedia = 0;
foreach ($rooms as $r) {
    if ($r['display'] === 'terisi') {
        $terisi++;
    } elseif ($r['display'] === 'tersedia') {
        $tersedia++;
    }
}
$pending = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();

$latest = $pdo->query(
    "SELECT rv.id, rv.code, rv.check_in, rv.check_out, rv.status, g.full_name, r.room_number
     FROM reservations rv
     JOIN guests g ON g.id = rv.guest_id
     JOIN rooms  r ON r.id = rv.room_id
     ORDER BY rv.id DESC
     LIMIT 5"
)->fetchAll();

page_header(
    'Dashboard',
    'dashboard',
    'Ringkasan operasional hotel hari ini',
    '<a class="btn btn-primary" href="reservation-new.php">+ Reservasi Baru</a>'
);
?>
<div class="grid grid-4" style="margin-bottom:20px">
    <div class="card stat"><div class="label">Total Kamar</div><div class="value"><?= $total ?></div></div>
    <div class="card stat"><div class="label">Kamar Tersedia</div><div class="value"><?= $tersedia ?></div></div>
    <div class="card stat"><div class="label">Kamar Terisi</div><div class="value"><?= $terisi ?></div></div>
    <div class="card stat"><div class="label">Pembayaran Pending</div><div class="value"><?= $pending ?></div></div>
</div>

<div class="card">
    <h2>Status Kamar</h2>
    <?php if (!$rooms): ?>
        <p class="empty">Belum ada kamar. <a href="rooms.php?new=1">Tambah kamar</a></p>
    <?php else: ?>
    <div class="grid grid-3">
        <?php foreach ($rooms as $r): ?>
            <div class="mini">
                <h3>Kamar <?= e($r['room_number']) ?></h3>
                <div class="meta"><?= e($r['type_name']) ?> · <?= e(rupiah($r['price_per_night'])) ?></div>
                <?= room_pill($r['display']) ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Reservasi Terbaru</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>ID</th><th>Tamu</th><th>Kamar</th><th>Check-in</th><th>Check-out</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (!$latest): ?>
                <tr><td colspan="6" class="empty">Belum ada reservasi.</td></tr>
            <?php endif; ?>
            <?php foreach ($latest as $row): ?>
                <tr>
                    <td><a href="receipt.php?id=<?= (int)$row['id'] ?>"><?= e($row['code']) ?></a></td>
                    <td><?= e($row['full_name']) ?></td>
                    <td><?= e(room_code($row['room_number'])) ?></td>
                    <td><?= e(tgl($row['check_in'])) ?></td>
                    <td><?= e(tgl($row['check_out'])) ?></td>
                    <td><?= reservation_pill($row['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php page_footer(); ?>
