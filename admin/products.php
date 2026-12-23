<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$allowedRoles = ['super_admin', 'admin'];
require_role(...$allowedRoles);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($action === 'toggle') {
        $pdo->prepare("UPDATE products SET status = IF(status='active','inactive','active') WHERE id=?")->execute([$id]);
        flash('success', 'เปลี่ยนสถานะสินค้าแล้ว');
    } elseif ($action === 'delete') {
        $used = $pdo->prepare("SELECT COUNT(*) FROM order_items WHERE product_id=?"); $used->execute([$id]);
        if ($used->fetchColumn() > 0) {   // มีประวัติการสั่งซื้อ → ลบจริงไม่ได้ ใช้ปิดการขายแทน
            $pdo->prepare("UPDATE products SET status='inactive' WHERE id=?")->execute([$id]);
            flash('warning', 'สินค้านี้มีประวัติคำสั่งซื้อ จึงไม่สามารถลบได้ — ระบบปิดการขายให้แทน');
        } else {
            $im = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id=?"); $im->execute([$id]);
            $files = $im->fetchAll(PDO::FETCH_COLUMN);
            $pdo->prepare("DELETE FROM products WHERE id=?")->execute([$id]);
            foreach ($files as $f) remove_upload($f);
            flash('success', 'ลบสินค้าเรียบร้อยแล้ว');
        }
    }
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

$q = trim($_GET['q'] ?? ''); $cat = (int)($_GET['cat'] ?? 0);
$status = $_GET['status'] ?? ''; $stockF = $_GET['stock'] ?? '';
$where = ['1=1']; $args = [];
if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
if ($cat) { $where[] = '(p.category_id=? OR c.parent_id=?)'; $args[] = $cat; $args[] = $cat; }
if (in_array($status, ['active', 'inactive'], true)) { $where[] = 'p.status=?'; $args[] = $status; }
if ($stockF === 'low') $where[] = 'p.stock>0 AND p.stock<=p.min_stock';
if ($stockF === 'out') $where[] = 'p.stock=0';
$W = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE $W"); $cnt->execute($args);
$pg = paginate((int)$cnt->fetchColumn(), 10, (int)($_GET['page'] ?? 1));
$st = $pdo->prepare("SELECT p.*, c.name AS cat_name,
    (SELECT image_path FROM product_images i WHERE i.product_id=p.id ORDER BY is_primary DESC, sort_order, id LIMIT 1) AS thumb
    FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE $W ORDER BY p.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$st->execute($args); $products = $st->fetchAll();

$pageTitle = 'จัดการสินค้า'; $activeMenu = 'products';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3"><span class="text-secondary">พบ <?= $pg['total'] ?> รายการ</span>
  <a class="btn btn-primary" href="<?= url('admin/product_form.php') ?>"><i class="fa fa-plus me-1"></i>เพิ่มสินค้า</a></div>

<form class="card stat-card mb-3"><div class="card-body row g-2">
  <div class="col-md-4"><input name="q" class="form-control" placeholder="ค้นหาชื่อหรือรหัสสินค้า (SKU)" value="<?= e($q) ?>"></div>
  <div class="col-md-3"><select name="cat" class="form-select"><option value="0">ทุกหมวดหมู่</option><?= category_options($pdo, $cat) ?></select></div>
  <div class="col-6 col-md-2"><select name="status" class="form-select"><option value="">ทุกสถานะ</option><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>เปิดขาย</option><option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>ปิดขาย</option></select></div>
  <div class="col-6 col-md-2"><select name="stock" class="form-select"><option value="">ทุกสต็อก</option><option value="low" <?= $stockF === 'low' ? 'selected' : '' ?>>ใกล้หมด</option><option value="out" <?= $stockF === 'out' ? 'selected' : '' ?>>หมดสต็อก</option></select></div>
  <div class="col-md-1 d-grid"><button class="btn btn-outline-primary"><i class="fa fa-search"></i></button></div>
</div></form>

<div class="card stat-card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead class="table-light"><tr><th style="width:70px">รูป</th><th>สินค้า</th><th>หมวดหมู่</th><th class="text-end">ราคา</th><th>สต็อก</th><th>สถานะ</th><th class="text-end">จัดการ</th></tr></thead>
  <tbody>
  <?php foreach ($products as $p): ?>
    <tr>
      <td><img src="<?= e(img_url($p['thumb'])) ?>" width="56" height="56" class="rounded border" style="object-fit:cover" alt=""></td>
      <td><div class="fw-bold"><?= e($p['name']) ?></div><div class="small text-secondary"><?= e($p['sku']) ?></div></td>
      <td class="small"><?= e($p['cat_name'] ?? '—') ?></td>
      <td class="text-end"><?php if ($p['sale_price'] !== null): ?><div class="text-danger fw-bold"><?= money($p['sale_price']) ?></div><div class="small text-decoration-line-through text-secondary"><?= money($p['price']) ?></div><?php else: ?><?= money($p['price']) ?><?php endif; ?></td>
      <td><?= stock_badge((int)$p['stock'], (int)$p['min_stock']) ?></td>
      <td><?= $p['status'] === 'active' ? '<span class="badge bg-success">เปิดขาย</span>' : '<span class="badge bg-secondary">ปิดขาย</span>' ?></td>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-outline-primary" href="<?= url('admin/product_form.php?id=' . (int)$p['id']) ?>" title="แก้ไข"><i class="fa fa-pen"></i></a>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="เปิด/ปิดขาย"><i class="fa fa-power-off"></i></button></form>
        <form method="post" class="d-inline" onsubmit="return confirm('ยืนยันการลบสินค้า “<?= e($p['name']) ?>”?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="ลบ"><i class="fa fa-trash"></i></button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$products): ?><tr><td colspan="7" class="text-center text-secondary py-5"><i class="fa-solid fa-box-open fa-2x mb-2 d-block"></i>ไม่พบสินค้า</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($pg['pages'] > 1): ?><div class="card-footer bg-white"><?= render_pagination($pg) ?></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
