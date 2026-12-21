<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$id = ctype_digit(get('id')) ? (int)get('id') : 0;

$st = db()->prepare(
    "SELECT rv.id, rv.code, rv.check_in, rv.check_out, rv.status, rv.created_at,
            g.code AS guest_code, g.full_name, g.phone,
            r.room_number, t.name AS type_name, t.price_per_night,
            p.method, p.amount, p.status AS pay_status, p.paid_at,
            u.full_name AS staff
     FROM reservations rv
     JOIN guests g     ON g.id = rv.guest_id
     JOIN rooms r      ON r.id = rv.room_id
     JOIN room_types t ON t.id = r.type_id
     JOIN users u      ON u.id = rv.created_by
     LEFT JOIN payments p ON p.reservation_id = rv.id
     WHERE rv.id = ?"
);
$st->execute([$id]);
$rv = $st->fetch();

if (!$rv) {
    http_response_code(404);
    page_header('Reservasi tidak ditemukan', 'reservations');
    echo '<div class="card"><p>Data reservasi tidak ada.</p><a class="btn btn-primary" href="reservations.php">Kembali</a></div>';
    page_footer();
    exit;
}

$nights = count_nights($rv['check_in'], $rv['check_out']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bukti <?= e($rv['code']) ?> · <?= e($APP['name']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="receipt-actions no-print">
    <?= flash_render() ?>
</div>
<div class="receipt-actions no-print">
    <button class="btn btn-primary" type="button" onclick="window.print()">Cetak Bukti</button>
    <a class="btn btn-ghost" href="reservations.php">Daftar Reservasi</a>
    <a class="btn btn-ghost" href="dashboard.php">Dashboard</a>
</div>

<div class="receipt">
    <div class="brand">Hotel<span>Ku</span></div>
    <h1 style="font-size:22px;margin-top:6px">Bukti Reservasi</h1>
    <dl>
        <dt>No. Reservasi</dt><dd><?= e($rv['code']) ?></dd>
        <dt>Status</dt><dd><?= reservation_pill($rv['status']) ?></dd>
        <dt>Tamu</dt><dd><?= e($rv['full_name']) ?> (<?= e($rv['guest_code']) ?>)</dd>
        <dt>Telepon</dt><dd><?= e($rv['phone']) ?></dd>
        <dt>Kamar</dt><dd><?= e(room_code($rv['room_number'])) ?> · <?= e($rv['type_name']) ?></dd>
        <dt>Check-in</dt><dd><?= e(tgl($rv['check_in'])) ?></dd>
        <dt>Check-out</dt><dd><?= e(tgl($rv['check_out'])) ?></dd>
        <dt>Lama menginap</dt><dd><?= $nights ?> malam × <?= e(rupiah($rv['price_per_night'])) ?></dd>
        <dt>Metode bayar</dt><dd><?= e($rv['method'] ?? '-') ?></dd>
        <dt>Status bayar</dt><dd><?= payment_pill((string)($rv['pay_status'] ?? '')) ?></dd>
        <dt>Dicatat oleh</dt><dd><?= e($rv['staff']) ?> · <?= e(tgl_waktu($rv['created_at'])) ?></dd>
    </dl>
    <div class="total"><span>Total</span><span><?= e(rupiah($rv['amount'] ?? 0)) ?></span></div>
    <p class="note">Dicetak <?= e(tgl_waktu(date('Y-m-d H:i:s'))) ?>. Dokumen ini dibuat oleh sistem HotelKu.</p>
</div>
</body>
</html>
