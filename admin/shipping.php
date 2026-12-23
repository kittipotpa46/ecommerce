<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$me = require_role(...STAFF_ROLES); $pdo = db();
$isAdmin = in_array($me['role'], ['super_admin', 'admin'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_settings') {
    csrf_verify();
    if (!$isAdmin) { http_response_code(403); exit('403'); }
    $num = fn($k) => max(0, (float)($_POST[$k] ?? 0));
    $carriers = implode("\n", array_unique(array_filter(array_map(fn($c) => mb_substr(trim($c), 0, 100), explode("\n", $_POST['carriers'] ?? '')))));
    $up = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
    foreach (['shipping_fee_default', 'shipping_express_extra', 'free_shipping_min'] as $k) $up->execute([$k, (string)$num($k)]);
    $up->execute(['carriers', $carriers]);
    flash('success', 'บันทึกการตั้งค่าการจัดส่งแล้ว'); redirect('admin/shipping.php');
}
$status = $_GET['status'] ?? ''; $q = trim($_GET['q'] ?? '');
$where = ["o.status IN ('paid','preparing','shipped','delivered') OR (o.payment_method='cod' AND o.status='pending_verify')"]; $args = [];
$where = ['(' . $where[0] . ')'];
if ($me['role'] === 'staff') { $where[] = 'o.assigned_staff_id=?'; $args[] = $me['id']; }
if (in_array($status, ['paid', 'preparing', 'shipped', 'delivered'], true)) { $where[] = 'o.status=?'; $args[] = $status; }
if ($q !== '') { $where[] = '(o.order_no LIKE ? OR s.tracking_no LIKE ?)'; array_push($args, "%$q%", "%$q%"); }
$W = implode(' AND ', $where);
$cnt = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN shipping s ON s.order_id=o.id WHERE $W"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn(), 12, (int)($_GET['page'] ?? 1));
$st = $pdo->prepare("SELECT o.id, o.order_no, o.status, o.recipient_name, o.shipping_address, s.carrier, s.tracking_no, s.shipped_at FROM orders o JOIN shipping s ON s.order_id=o.id WHERE $W ORDER BY FIELD(o.status,'preparing','paid','pending_verify','shipped','delivered'), o.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$st->execute($args); $rows = $st->fetchAll();
$carriers = array_filter(array_map('trim', explode("\n", get_setting('carriers', "Kerry Express\nFlash Express\nไปรษณีย์ไทย\nJ&T Express"))));
$pageTitle = 'จัดการการจัดส่ง'; $activeMenu = 'shipping';
require __DIR__ . '/../includes/admin_header.php';
$back = 'admin/shipping.php' . ($status ? '?status=' . $status : '');
?>
<?php if ($isAdmin): ?><div class="card stat-card mb-3"><div class="card-header bg-white fw-bold">ตั้งค่าค่าจัดส่งและบริษัทขนส่ง</div><div class="card-body">
  <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="save_settings">
    <div class="col-md-2"><label class="form-label small mb-0">ค่าส่งมาตรฐาน (฿)</label><input type="number" step="0.01" min="0" name="shipping_fee_default" class="form-control form-control-sm" value="<?= e(get_setting('shipping_fee_default', '50')) ?>"></div>
    <div class="col-md-2"><label class="form-label small mb-0">ส่งด่วนเพิ่ม (฿)</label><input type="number" step="0.01" min="0" name="shipping_express_extra" class="form-control form-control-sm" value="<?= e(get_setting('shipping_express_extra', '50')) ?>"></div>
    <div class="col-md-2"><label class="form-label small mb-0">ส่งฟรีเมื่อครบ (฿, 0=ปิด)</label><input type="number" step="0.01" min="0" name="free_shipping_min" class="form-control form-control-sm" value="<?= e(get_setting('free_shipping_min', '1000')) ?>"></div>
    <div class="col-md-4"><label class="form-label small mb-0">บริษัทขนส่ง (บรรทัดละ 1 ราย)</label><textarea name="carriers" rows="3" class="form-control form-control-sm"><?= e(implode("\n", $carriers)) ?></textarea></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary btn-sm w-100">บันทึก</button></div></form></div></div><?php endif; ?>

<form class="row g-2 mb-3"><div class="col-md-4"><input name="q" class="form-control" placeholder="เลขที่ออเดอร์ / เลขพัสดุ" value="<?= e($q) ?>"></div>
  <div class="col-md-3"><select name="status" class="form-select" onchange="this.form.submit()"><option value="">ทุกสถานะ</option><?php foreach (['paid', 'preparing', 'shipped', 'delivered'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(order_status_map()[$s][0]) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">ค้นหา</button></div></form>
<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th>ออเดอร์</th><th>ผู้รับ / ที่อยู่</th><th>สถานะ</th><th style="min-width:300px">ขนส่ง / เลขพัสดุ</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><a class="fw-bold text-decoration-none" href="<?= url('admin/order_detail.php?id=' . (int)$r['id']) ?>"><?= e($r['order_no']) ?></a></td>
      <td class="small"><div><?= e($r['recipient_name']) ?></div><div class="text-secondary"><?= e(mb_strimwidth($r['shipping_address'], 0, 60, '…')) ?></div></td><td><?= status_badge($r['status']) ?></td>
      <td><form method="post" action="<?= url('admin/order_action.php') ?>" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="order_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="action" value="shipping_save">
        <input name="carrier" list="cl" class="form-control form-control-sm" placeholder="ขนส่ง" value="<?= e($r['carrier'] ?? '') ?>"><input name="tracking_no" class="form-control form-control-sm" placeholder="เลขพัสดุ" value="<?= e($r['tracking_no'] ?? '') ?>"><button class="btn btn-sm btn-outline-primary"><i class="fa fa-save"></i></button></form></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= url('admin/print.php?type=label&id=' . (int)$r['id']) ?>" title="พิมพ์ใบปะหน้า"><i class="fa fa-print"></i></a></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-secondary py-5">ไม่มีรายการจัดส่ง</td></tr><?php endif; ?></tbody></table></div>
  <?php if ($pg['pages'] > 1): ?><div class="card-footer bg-white"><?= render_pagination($pg) ?></div><?php endif; ?></div>
<datalist id="cl"><?php foreach ($carriers as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
