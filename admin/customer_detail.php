<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$allowedRoles = ['super_admin', 'admin']; require_role(...$allowedRoles); $pdo = db();
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT * FROM users WHERE id=? AND role='customer'"); $st->execute([$id]); $c = $st->fetch();
if (!$c) { flash('danger', 'ไม่พบลูกค้า'); redirect('admin/customers.php'); }
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'toggle') {
        $pdo->prepare("UPDATE users SET status=IF(status='active','suspended','active') WHERE id=?")->execute([$id]);
        flash('success', 'เปลี่ยนสถานะบัญชีแล้ว'); redirect('admin/customer_detail.php?id=' . $id);
    }
    $name = trim($_POST['full_name'] ?? ''); $phone = trim($_POST['phone'] ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 150) $errors[] = 'กรุณากรอกชื่อ-นามสกุล';
    if ($phone !== '' && !preg_match('/^[0-9\-]{9,15}$/', $phone)) $errors[] = 'เบอร์โทรศัพท์ไม่ถูกต้อง';
    if (!$errors) { $pdo->prepare("UPDATE users SET full_name=?, phone=? WHERE id=?")->execute([$name, $phone ?: null, $id]); flash('success', 'บันทึกข้อมูลลูกค้าแล้ว'); redirect('admin/customer_detail.php?id=' . $id); }
}
$ord = $pdo->prepare("SELECT id, order_no, total, status, created_at FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 20"); $ord->execute([$id]); $orders = $ord->fetchAll();
$sum = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN status IN ('paid','preparing','shipped','delivered') THEN total END),0) spent FROM orders WHERE user_id=?"); $sum->execute([$id]); $sum = $sum->fetch();
$ad = $pdo->prepare("SELECT * FROM user_addresses WHERE user_id=? ORDER BY is_default DESC, id"); $ad->execute([$id]); $addrs = $ad->fetchAll();
$pageTitle = 'ลูกค้า: ' . $c['full_name']; $activeMenu = 'customers';
require __DIR__ . '/../includes/admin_header.php';
?>
<a href="<?= url('admin/customers.php') ?>" class="small"><i class="fa fa-arrow-left"></i> กลับรายชื่อลูกค้า</a>
<div class="row g-3 mt-1">
  <div class="col-lg-4">
    <div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">ข้อมูลลูกค้า</div><div class="card-body">
      <?php if ($errors): ?><div class="alert alert-danger py-2 small"><?= e(implode(' / ', $errors)) ?></div><?php endif; ?>
      <form method="post"><?= csrf_field() ?><label class="form-label small mb-0">ชื่อ-นามสกุล</label><input name="full_name" class="form-control form-control-sm mb-2" value="<?= e($_POST['full_name'] ?? $c['full_name']) ?>" required>
        <label class="form-label small mb-0">อีเมล</label><input class="form-control form-control-sm mb-2" value="<?= e($c['email']) ?>" disabled>
        <label class="form-label small mb-0">เบอร์โทร</label><input name="phone" class="form-control form-control-sm mb-3" value="<?= e($_POST['phone'] ?? $c['phone']) ?>">
        <button class="btn btn-primary btn-sm w-100">บันทึก</button></form>
      <hr><div class="d-flex justify-content-between align-items-center"><span>สถานะ: <?= $c['status'] === 'active' ? '<span class="badge bg-success">ปกติ</span>' : '<span class="badge bg-danger">ระงับ</span>' ?></span>
        <form method="post" onsubmit="return confirm('ยืนยันการเปลี่ยนสถานะบัญชี?')"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><button class="btn btn-sm btn-outline-<?= $c['status'] === 'active' ? 'danger' : 'success' ?>"><?= $c['status'] === 'active' ? 'ระงับบัญชี' : 'เปิดใช้งาน' ?></button></form></div></div></div>
    <div class="card stat-card"><div class="card-header bg-white fw-bold">ที่อยู่จัดส่ง</div><div class="card-body small">
      <?php foreach ($addrs as $a): ?><div class="mb-2"><?= e($a['recipient_name']) ?> <?= $a['is_default'] ? '<span class="badge bg-primary">หลัก</span>' : '' ?><div class="text-secondary"><?= e(trim($a['address_line'] . ' ' . $a['subdistrict'] . ' ' . $a['district'] . ' ' . $a['province'] . ' ' . $a['postcode'])) ?></div></div><?php endforeach; ?>
      <?php if (!$addrs): ?><span class="text-secondary">ยังไม่มีที่อยู่</span><?php endif; ?></div></div></div>
  <div class="col-lg-8">
    <div class="row g-3 mb-3"><div class="col-6"><div class="card stat-card"><div class="card-body"><div class="text-secondary small">จำนวนคำสั่งซื้อ</div><div class="fs-4 fw-bold"><?= (int)$sum['n'] ?></div></div></div></div>
      <div class="col-6"><div class="card stat-card"><div class="card-body"><div class="text-secondary small">ยอดซื้อสะสม (ชำระแล้ว)</div><div class="fs-4 fw-bold text-brand"><?= money($sum['spent']) ?></div></div></div></div></div>
    <div class="card stat-card"><div class="card-header bg-white fw-bold">ประวัติการสั่งซื้อ (20 รายการล่าสุด)</div><div class="table-responsive"><table class="table mb-0 align-middle"><tbody>
      <?php foreach ($orders as $o): ?><tr><td><a class="fw-bold text-decoration-none" href="<?= url('admin/order_detail.php?id=' . (int)$o['id']) ?>"><?= e($o['order_no']) ?></a></td><td class="small"><?= e(date('d/m/Y H:i', strtotime($o['created_at']))) ?></td><td><?= status_badge($o['status']) ?></td><td class="text-end"><?= money($o['total']) ?></td></tr><?php endforeach; ?>
      <?php if (!$orders): ?><tr><td class="text-center text-secondary py-4">ยังไม่มีคำสั่งซื้อ</td></tr><?php endif; ?></tbody></table></div></div>
  </div></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
