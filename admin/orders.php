<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$me = require_role(...STAFF_ROLES); $pdo = db();
$q = trim($_GET['q'] ?? ''); $status = $_GET['status'] ?? ''; $from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? '';
$where = ['1=1']; $args = [];
if ($me['role'] === 'staff') { $where[] = 'o.assigned_staff_id=?'; $args[] = $me['id']; }
if ($q !== '') { $where[] = '(o.order_no LIKE ? OR o.recipient_name LIKE ? OR u.email LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
if (isset(order_status_map()[$status])) { $where[] = 'o.status=?'; $args[] = $status; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'DATE(o.created_at)>=?'; $args[] = $from; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'DATE(o.created_at)<=?'; $args[] = $to; }
$W = implode(' AND ', $where);
$cnt = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.user_id WHERE $W"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn(), 15, (int)($_GET['page'] ?? 1));
$st = $pdo->prepare("SELECT o.*, u.email, s.full_name AS staff_name FROM orders o JOIN users u ON u.id=o.user_id LEFT JOIN users s ON s.id=o.assigned_staff_id WHERE $W ORDER BY o.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$st->execute($args); $orders = $st->fetchAll();
$payLabel = ['bank_transfer' => 'โอนเงิน', 'promptpay' => 'PromptPay', 'cod' => 'COD'];
$pageTitle = 'จัดการคำสั่งซื้อ'; $activeMenu = 'orders';
require __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($me['role'] === 'staff'): ?><div class="alert alert-info py-2 small">แสดงเฉพาะคำสั่งซื้อที่ได้รับมอบหมายให้คุณ</div><?php endif; ?>
<form class="card stat-card mb-3"><div class="card-body row g-2">
  <div class="col-md-3"><input name="q" class="form-control" placeholder="เลขที่ออเดอร์ / ชื่อ / อีเมล" value="<?= e($q) ?>"></div>
  <div class="col-md-3"><select name="status" class="form-select"><option value="">ทุกสถานะ</option><?php foreach (order_status_map() as $k => [$lb]): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($lb) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><input type="date" name="from" class="form-control" value="<?= e($from) ?>" title="ตั้งแต่วันที่"></div>
  <div class="col-6 col-md-2"><input type="date" name="to" class="form-control" value="<?= e($to) ?>" title="ถึงวันที่"></div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-primary"><i class="fa fa-search me-1"></i>ค้นหา</button></div></div></form>
<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th>เลขที่</th><th>ลูกค้า</th><th>วันที่</th><th class="text-end">ยอดรวม</th><th>ชำระเงิน</th><th>สถานะ</th><th>ผู้รับผิดชอบ</th><th></th></tr></thead><tbody>
  <?php foreach ($orders as $o): ?>
    <tr><td class="fw-bold"><?= e($o['order_no']) ?></td><td><div><?= e($o['recipient_name']) ?></div><div class="small text-secondary"><?= e($o['email']) ?></div></td>
      <td class="small text-nowrap"><?= e(date('d/m/Y H:i', strtotime($o['created_at']))) ?></td><td class="text-end"><?= money($o['total']) ?></td>
      <td class="small"><?= e($payLabel[$o['payment_method']]) ?></td><td><?= status_badge($o['status']) ?></td><td class="small"><?= e($o['staff_name'] ?? '—') ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= url('admin/order_detail.php?id=' . (int)$o['id']) ?>">จัดการ</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$orders): ?><tr><td colspan="8" class="text-center text-secondary py-5">ไม่พบคำสั่งซื้อ</td></tr><?php endif; ?></tbody></table></div>
  <?php if ($pg['pages'] > 1): ?><div class="card-footer bg-white"><?= render_pagination($pg) ?></div><?php endif; ?></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
