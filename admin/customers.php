<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$allowedRoles = ['super_admin', 'admin']; require_role(...$allowedRoles); $pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $pdo->prepare("UPDATE users SET status=IF(status='active','suspended','active') WHERE id=? AND role='customer'")->execute([(int)($_POST['id'] ?? 0)]);
    flash('success', 'เปลี่ยนสถานะบัญชีลูกค้าแล้ว'); header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}
$q = trim($_GET['q'] ?? ''); $status = $_GET['status'] ?? '';
$where = ["u.role='customer'"]; $args = [];
if ($q !== '') { $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
if (in_array($status, ['active', 'suspended'], true)) { $where[] = 'u.status=?'; $args[] = $status; }
$W = implode(' AND ', $where);
$cnt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $W"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn(), 15, (int)($_GET['page'] ?? 1));
$st = $pdo->prepare("SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS n_orders,
    (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.user_id=u.id AND o.status IN ('paid','preparing','shipped','delivered')) AS spent
    FROM users u WHERE $W ORDER BY u.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$st->execute($args); $rows = $st->fetchAll();
$pageTitle = 'จัดการลูกค้า'; $activeMenu = 'customers';
require __DIR__ . '/../includes/admin_header.php';
?>
<form class="row g-2 mb-3"><div class="col-md-5"><input name="q" class="form-control" placeholder="ค้นหาชื่อ อีเมล หรือเบอร์โทร" value="<?= e($q) ?>"></div>
  <div class="col-md-3"><select name="status" class="form-select" onchange="this.form.submit()"><option value="">ทุกสถานะ</option><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>ใช้งานปกติ</option><option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>ถูกระงับ</option></select></div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">ค้นหา</button></div></form>
<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th>ลูกค้า</th><th>เบอร์โทร</th><th class="text-center">ออเดอร์</th><th class="text-end">ยอดซื้อสะสม</th><th>สมัครเมื่อ</th><th>สถานะ</th><th class="text-end">จัดการ</th></tr></thead><tbody>
  <?php foreach ($rows as $c): ?><tr>
    <td><a class="fw-bold text-decoration-none" href="<?= url('admin/customer_detail.php?id=' . (int)$c['id']) ?>"><?= e($c['full_name']) ?></a><div class="small text-secondary"><?= e($c['email']) ?></div></td>
    <td class="small"><?= e($c['phone'] ?? '—') ?></td><td class="text-center"><?= (int)$c['n_orders'] ?></td><td class="text-end"><?= money($c['spent']) ?></td>
    <td class="small"><?= e(date('d/m/Y', strtotime($c['created_at']))) ?></td>
    <td><?= $c['status'] === 'active' ? '<span class="badge bg-success">ปกติ</span>' : '<span class="badge bg-danger">ระงับ</span>' ?></td>
    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?= url('admin/customer_detail.php?id=' . (int)$c['id']) ?>"><i class="fa fa-eye"></i></a>
      <form method="post" class="d-inline" onsubmit="return confirm('<?= $c['status'] === 'active' ? 'ระงับ' : 'เปิดใช้งาน' ?>บัญชีนี้?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-outline-<?= $c['status'] === 'active' ? 'danger' : 'success' ?>"><i class="fa fa-<?= $c['status'] === 'active' ? 'ban' : 'check' ?>"></i></button></form></td></tr><?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-5">ไม่พบลูกค้า</td></tr><?php endif; ?></tbody></table></div>
  <?php if ($pg['pages'] > 1): ?><div class="card-footer bg-white"><?= render_pagination($pg) ?></div><?php endif; ?></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
