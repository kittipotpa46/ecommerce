<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
$user = require_login(); $pdo = db();
$status = $_GET['status'] ?? '';
$where = 'user_id=?'; $args = [$user['id']];
if (isset(order_status_map()[$status])) { $where .= ' AND status=?'; $args[] = $status; }
$cnt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE $where"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn(), 8, (int)($_GET['page'] ?? 1));
$st = $pdo->prepare("SELECT o.*, (SELECT COUNT(*) FROM order_items i WHERE i.order_id=o.id) AS n_items, s.tracking_no FROM orders o LEFT JOIN shipping s ON s.order_id=o.id WHERE $where ORDER BY o.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$st->execute($args); $orders = $st->fetchAll();
$pageTitle = 'คำสั่งซื้อของฉัน'; $accountPage = 'orders';
require __DIR__ . '/../includes/frontend_header.php';
?>
<div class="container py-4"><div class="row g-4">
  <div class="col-lg-3"><?php require __DIR__ . '/../includes/account_nav.php'; ?></div>
  <div class="col-lg-9">
    <h4 class="mb-3">คำสั่งซื้อของฉัน</h4>
    <div class="mb-3 d-flex flex-wrap gap-1"><a class="btn btn-sm <?= $status === '' ? 'btn-primary' : 'btn-outline-primary' ?>" href="?">ทั้งหมด</a>
      <?php foreach (order_status_map() as $k => [$lb]): ?><a class="btn btn-sm <?= $status === $k ? 'btn-primary' : 'btn-outline-primary' ?>" href="?status=<?= $k ?>"><?= e($lb) ?></a><?php endforeach; ?></div>
    <?php if (!$orders): ?><div class="text-center text-secondary py-5 bg-white rounded shadow-sm"><i class="fa-solid fa-receipt fa-3x mb-3"></i><p class="mb-0">ไม่พบคำสั่งซื้อ</p></div><?php endif; ?>
    <?php foreach ($orders as $o): ?>
    <div class="card border-0 shadow-sm mb-2"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div><a class="fw-bold text-decoration-none" href="<?= url('frontend/order_detail.php?no=' . urlencode($o['order_no'])) ?>"><?= e($o['order_no']) ?></a>
        <div class="small text-secondary"><?= e(date('d/m/Y H:i', strtotime($o['created_at']))) ?> · <?= (int)$o['n_items'] ?> รายการ<?= $o['tracking_no'] ? ' · พัสดุ ' . e($o['tracking_no']) : '' ?></div></div>
      <div><?= status_badge($o['status']) ?></div><div class="fw-bold text-brand"><?= money($o['total']) ?></div>
      <a class="btn btn-sm btn-outline-primary" href="<?= url('frontend/order_detail.php?no=' . urlencode($o['order_no'])) ?>">รายละเอียด</a>
    </div></div>
    <?php endforeach; ?>
    <div class="mt-3"><?= render_pagination($pg) ?></div>
  </div>
</div></div>
<?php require __DIR__ . '/../includes/frontend_footer.php'; ?>
